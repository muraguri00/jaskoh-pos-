<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseInvoice;
use App\Models\SaleItem;
use App\Models\Supplier;
use App\Services\CloudSyncService;
use App\Services\InvoiceVerification\InvoiceVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class InventoryInvoiceController extends Controller
{
    /**
     * Display all stored supplier invoices and intelligent stock & order analysis.
     */
    public function index(Request $request): Response
    {
        $tenant = $this->currentTenant($request);
        $tenantId = $tenant->id;

        // 1. Invoices Archive List
        $invoices = PurchaseInvoice::where('tenant_id', $tenantId)
            ->with(['purchase.supplier', 'purchase.user', 'supplier', 'verifiedBy'])
            ->latest('id')
            ->get()
            ->map(fn (PurchaseInvoice $inv) => [
                'id' => $inv->id,
                'invoiceNumber' => $inv->invoice_number,
                'cuInvoiceNumber' => $inv->cu_invoice_number ?? $inv->invoice_number,
                'cuSerialNumber' => $inv->cu_serial_number ?? $inv->control_unit_code,
                'invoiceDate' => $inv->invoice_date?->format('Y-m-d') ?? 'N/A',
                'taxPin' => $inv->tax_pin,
                'controlUnitCode' => $inv->control_unit_code,
                'sellerName' => $inv->seller_name,
                'sellerPin' => $inv->seller_pin,
                'buyerName' => $inv->buyer_name,
                'buyerPin' => $inv->buyer_pin,
                'currency' => $inv->currency ?? 'KES',
                'taxBreakdown' => $inv->tax_breakdown,
                'extractedItems' => $inv->extracted_items,
                'lookupProvider' => $inv->lookup_provider,
                'verificationStatus' => $inv->verification_status ?? 'UNVERIFIED',
                'importSource' => $inv->import_source ?? (! empty($inv->file_path) ? 'FILE_UPLOAD' : 'MANUAL_ENTRY'),
                'reviewStatus' => $inv->review_status ?? 'REVIEWED',
                'retrievalTimestamp' => $inv->retrieval_timestamp?->format('Y-m-d H:i'),
                'subtotal' => (float) $inv->subtotal,
                'taxAmount' => (float) $inv->tax_amount,
                'totalAmount' => (float) $inv->total_amount,
                'poExpectedTotal' => (float) $inv->po_expected_total,
                'varianceAmount' => (float) $inv->variance_amount,
                'reconciliationStatus' => $inv->reconciliation_status,
                'status' => $inv->status,
                'filePath' => $inv->file_path,
                'fileName' => $inv->file_name ?? basename($inv->file_path),
                'mimeType' => $inv->mime_type ?? 'image/jpeg',
                'fileSize' => (int) $inv->file_size,
                'hasDocument' => ! empty($inv->file_path) && $inv->file_path !== 'stored',
                'verifiedAt' => $inv->verified_at?->format('Y-m-d H:i'),
                'verifiedByName' => $inv->verifiedBy?->name ?? 'System',
                'notes' => $inv->notes,
                'supplier' => $inv->supplier ? [
                    'id' => $inv->supplier->id,
                    'name' => $inv->supplier->name,
                    'phone' => $inv->supplier->phone,
                    'email' => $inv->supplier->email,
                    'address' => $inv->supplier->address,
                    'taxPin' => $inv->supplier->tax_pin,
                ] : ($inv->purchase?->supplier ? [
                    'id' => $inv->purchase->supplier->id,
                    'name' => $inv->purchase->supplier->name,
                    'phone' => $inv->purchase->supplier->phone,
                    'email' => $inv->purchase->supplier->email,
                    'address' => $inv->purchase->supplier->address,
                    'taxPin' => $inv->purchase->supplier->tax_pin,
                ] : null),
                'purchase' => $inv->purchase ? [
                    'id' => $inv->purchase->id,
                    'poNumber' => $inv->purchase->po_number,
                    'lpoNumber' => $inv->purchase->lpo_number,
                    'documentType' => $inv->purchase->document_type ?? 'PO',
                    'lpoPurpose' => $inv->purchase->lpo_purpose,
                    'refNumber' => $inv->purchase->document_type === 'LPO'
                        ? ($inv->purchase->lpo_number ?? $inv->purchase->po_number)
                        : $inv->purchase->po_number,
                    'status' => $inv->purchase->status,
                    'amount' => (float) $inv->purchase->total_amount,
                    'orderDate' => $inv->purchase->order_date?->format('Y-m-d'),
                    'itemsDescription' => $inv->purchase->items_description,
                    'notes' => $inv->purchase->notes,
                ] : null,
            ]);

        // 2. Purchase orders available for linking
        $purchases = Purchase::where('tenant_id', $tenantId)
            ->with(['supplier', 'invoice'])
            ->latest('id')
            ->get()
            ->map(fn (Purchase $p) => [
                'id' => $p->id,
                'poNumber' => $p->po_number,
                'lpoNumber' => $p->lpo_number,
                'documentType' => $p->document_type ?? 'PO',
                'refNumber' => $p->document_type === 'LPO' ? ($p->lpo_number ?? $p->po_number) : $p->po_number,
                'supplier' => $p->supplier?->name ?? 'Direct Merchant',
                'supplier_id' => $p->supplier_id,
                'status' => $p->status,
                'amount' => (float) $p->total_amount,
                'date' => $p->order_date?->format('Y-m-d'),
                'items' => $p->items_description,
                'hasInvoice' => (bool) $p->invoice,
                'invoiceNumber' => $p->invoice?->invoice_number,
            ]);

        // 3. Active Suppliers
        $suppliers = Supplier::where('tenant_id', $tenantId)
            ->where('status', 'Active')
            ->orderBy('name')
            ->get(['id', 'name']);

        // 4. Archive Statistics
        $totalInvoices = $invoices->count();
        $totalAmount = $invoices->sum('totalAmount');
        $archivedDocs = $invoices->where('hasDocument', true)->count();
        $verifiedCount = $invoices->where('status', 'Verified')->count();

        // 5. Intelligent Stock & Order Analysis ("according to how the stock is going")
        $totalProducts = Product::where('tenant_id', $tenantId)->count();
        $totalStockUnits = (int) Product::where('tenant_id', $tenantId)->sum('stock_quantity');
        $totalStockValue = (float) (Product::where('tenant_id', $tenantId)
            ->selectRaw('SUM(stock_quantity * cost_price) as val')
            ->value('val') ?? 0);

        $lowStockCount = Product::where('tenant_id', $tenantId)
            ->whereRaw('stock_quantity <= reorder_level AND stock_quantity > 0')
            ->count();

        $outOfStockCount = Product::where('tenant_id', $tenantId)
            ->where('stock_quantity', '<=', 0)
            ->count();

        // Sales burn rate in the last 30 days per product
        $recentSalesMap = SaleItem::whereHas('sale', function ($q) use ($tenantId) {
            $q->where('tenant_id', $tenantId)->where('created_at', '>=', now()->subDays(30));
        })
            ->select('product_id', DB::raw('SUM(quantity) as total_sold'))
            ->groupBy('product_id')
            ->pluck('total_sold', 'product_id')
            ->all();

        // Products needing reorder attention
        $reorderAttention = Product::where('tenant_id', $tenantId)
            ->where(function ($q) {
                $q->whereRaw('stock_quantity <= reorder_level')
                    ->orWhere('stock_quantity', '<=', 5);
            })
            ->orderBy('stock_quantity', 'asc')
            ->take(15)
            ->get()
            ->map(function (Product $prod) use ($recentSalesMap) {
                $sold30 = (int) ($recentSalesMap[$prod->id] ?? 0);
                $recReorder = max(($prod->reorder_level * 2) - $prod->stock_quantity, 10);

                return [
                    'id' => $prod->id,
                    'name' => $prod->name,
                    'sku' => $prod->sku,
                    'category' => $prod->category,
                    'currentStock' => $prod->stock_quantity,
                    'reorderLevel' => $prod->reorder_level,
                    'costPrice' => (float) $prod->cost_price,
                    'status' => $prod->stock_quantity <= 0 ? 'Out of Stock' : 'Low Stock',
                    'recent30DaySales' => $sold30,
                    'recommendedReorder' => $recReorder,
                    'estimatedReorderCost' => (float) ($recReorder * $prod->cost_price),
                ];
            });

        // Supplier spend breakdown from stored invoices
        $supplierSpend = PurchaseInvoice::where('purchase_invoices.tenant_id', $tenantId)
            ->whereNotNull('purchase_invoices.supplier_id')
            ->join('suppliers', 'purchase_invoices.supplier_id', '=', 'suppliers.id')
            ->select('suppliers.name', DB::raw('SUM(purchase_invoices.total_amount) as total_billed'), DB::raw('COUNT(purchase_invoices.id) as invoice_count'))
            ->groupBy('suppliers.name')
            ->orderByDesc('total_billed')
            ->take(6)
            ->get()
            ->map(fn ($row) => [
                'supplierName' => $row->name,
                'totalBilled' => (float) $row->total_billed,
                'invoiceCount' => (int) $row->invoice_count,
            ]);

        return Inertia::render('inventory/Invoices', [
            'invoices' => $invoices,
            'purchases' => $purchases,
            'suppliers' => $suppliers,
            'catalogProducts' => Product::where('tenant_id', $tenantId)
                ->where('status', 'Active')
                ->orderBy('name')
                ->take(150)
                ->get(['id', 'name', 'sku', 'cost_price', 'selling_price']),
            'stats' => [
                'totalInvoices' => $totalInvoices,
                'totalAmount' => $totalAmount,
                'archivedDocs' => $archivedDocs,
                'verifiedCount' => $verifiedCount,
            ],
            'stockAnalysis' => [
                'totalProducts' => $totalProducts,
                'totalStockUnits' => $totalStockUnits,
                'totalStockValue' => $totalStockValue,
                'lowStockCount' => $lowStockCount,
                'outOfStockCount' => $outOfStockCount,
                'reorderAttention' => $reorderAttention,
                'supplierSpend' => $supplierSpend,
            ],
        ]);
    }

    /**
     * Upload and store a physical supplier invoice document directly.
     */
    public function upload(Request $request): RedirectResponse|JsonResponse
    {
        $tenant = $this->currentTenant($request);
        $user = $request->user();

        $validated = $request->validate([
            'invoice_file' => 'required|file|mimes:jpeg,png,webp,jpg,pdf|max:10240',
            'invoice_number' => 'nullable|string|max:100',
            'invoice_date' => 'nullable|date',
            'total_amount' => 'nullable|numeric|min:0',
            'supplier_id' => 'nullable|integer',
            'purchase_id' => 'nullable|integer',
            'tax_pin' => 'nullable|string|max:50',
            'control_unit_code' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
        ]);

        $file = $request->file('invoice_file');
        $fileName = $file->getClientOriginalName();
        $mimeType = $file->getClientMimeType();
        $fileSize = $file->getSize();

        $tenantDir = "tenants/{$tenant->id}/invoices/".date('Y/m');
        $filePath = $file->store($tenantDir, 'local');

        $purchase = null;
        if (! empty($validated['purchase_id'])) {
            $purchase = Purchase::where('tenant_id', $tenant->id)->find($validated['purchase_id']);
        }

        $invNumber = ! empty($validated['invoice_number'])
            ? trim($validated['invoice_number'])
            : ($purchase ? 'INV-'.($purchase->lpo_number ?? $purchase->po_number) : 'INV-'.time());

        $invDate = $validated['invoice_date'] ?? now()->toDateString();
        $supplierId = $validated['supplier_id'] ?? ($purchase?->supplier_id ?? null);
        $totalAmount = isset($validated['total_amount']) ? (float) $validated['total_amount'] : ($purchase ? (float) $purchase->total_amount : 0);
        $poExpected = $purchase ? (float) $purchase->total_amount : $totalAmount;
        $variance = $totalAmount - $poExpected;

        $invoice = PurchaseInvoice::create([
            'tenant_id' => $tenant->id,
            'purchase_id' => $purchase?->id,
            'supplier_id' => $supplierId,
            'invoice_number' => $invNumber,
            'invoice_date' => $invDate,
            'tax_pin' => $validated['tax_pin'] ?? null,
            'control_unit_code' => $validated['control_unit_code'] ?? null,
            'subtotal' => $totalAmount,
            'tax_amount' => 0,
            'total_amount' => $totalAmount,
            'po_expected_total' => $poExpected,
            'variance_amount' => $variance,
            'file_path' => $filePath,
            'file_name' => $fileName,
            'mime_type' => $mimeType,
            'file_size' => $fileSize,
            'reconciliation_status' => $purchase ? ($variance == 0 ? 'MATCHED' : 'DISCREPANCY') : 'ATTACHED_ONLY',
            'status' => 'Verified',
            'verified_by_user_id' => $user->id,
            'verified_at' => now(),
            'notes' => $validated['notes'] ?? 'Physical supplier invoice softcopy archived in Stock Invoices.',
        ]);

        // If linked to a supplier, update supplier balance
        if ($supplierId) {
            $supplier = Supplier::where('tenant_id', $tenant->id)->find($supplierId);
            if ($supplier) {
                $supplier->increment('total_purchases', $totalAmount);
                $supplier->increment('outstanding_balance', $totalAmount);
            }
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'attached' => true,
                'invoice_id' => $invoice->id,
                'message' => "Invoice {$invoice->invoice_number} uploaded and stored successfully.",
            ]);
        }

        return back()->with('success', "Invoice {$invoice->invoice_number} uploaded and stored in Stock Invoices.");
    }

    /**
     * Check if an invoice with given CU number and Serial already exists within the tenant.
     */
    public function checkDuplicate(Request $request, InvoiceVerificationService $verifier): JsonResponse
    {
        $tenant = $this->currentTenant($request);
        $cuInv = trim((string) $request->input('cu_invoice_number', ''));
        $cuSerial = trim((string) $request->input('cu_serial_number', ''));

        $existing = $verifier->findDuplicate($tenant->id, $cuInv, $cuSerial);

        if (! $existing) {
            return response()->json(['exists' => false]);
        }

        return response()->json([
            'exists' => true,
            'invoice' => [
                'id' => $existing->id,
                'invoiceNumber' => $existing->invoice_number,
                'invoiceDate' => $existing->invoice_date?->format('Y-m-d') ?? 'N/A',
                'totalAmount' => (float) $existing->total_amount,
                'supplier' => $existing->supplier?->name ?? $existing->seller_name ?? 'Vendor',
                'importSource' => $existing->import_source ?? 'MANUAL_ENTRY',
            ],
        ]);
    }

    /**
     * Query authorized provider for invoice details by CU Invoice Number & Serial Number.
     */
    public function lookup(Request $request, InvoiceVerificationService $verifier): JsonResponse
    {
        $tenant = $this->currentTenant($request);

        $validated = $request->validate([
            'cu_invoice_number' => 'required|string|max:100',
            'cu_serial_number' => 'required|string|max:100',
            'invoice_date' => 'nullable|date',
            'seller_pin' => 'nullable|string|max:50',
        ]);

        $payload = $verifier->verifyInvoice($validated, $tenant->id);

        return response()->json($payload);
    }

    /**
     * Store an existing imported fiscal invoice (automatic lookup or manual fallback).
     *
     * Financial safety guarantees:
     * - Does NOT create a sale.
     * - Does NOT generate a new CU invoice number.
     * - Does NOT submit to eTIMS again.
     * - Does NOT alter stock quantities or products inventory.
     * - Does NOT increase sales revenue or cash registers.
     * - Does NOT change customer balances.
     */
    public function storeImported(Request $request, InvoiceVerificationService $verifier): RedirectResponse|JsonResponse
    {
        $tenant = $this->currentTenant($request);
        $user = $request->user();

        $validated = $request->validate([
            'cu_invoice_number' => 'required|string|max:100',
            'cu_serial_number' => 'required|string|max:100',
            'invoice_date' => 'nullable|date',
            'seller_name' => 'nullable|string|max:255',
            'seller_pin' => 'nullable|string|max:50',
            'buyer_name' => 'nullable|string|max:255',
            'buyer_pin' => 'nullable|string|max:50',
            'currency' => 'nullable|string|max:10',
            'subtotal' => 'nullable|numeric|min:0',
            'tax_amount' => 'nullable|numeric|min:0',
            'total_amount' => 'required|numeric|min:0',
            'items' => 'nullable|array',
            'tax_breakdown' => 'nullable|array',
            'payment_reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
            'verification_status' => 'nullable|string|max:50',
            'lookup_provider' => 'nullable|string|max:100',
            'import_source' => 'nullable|string|max:50',
            'retrieval_reference' => 'nullable|string|max:100',
            'override_duplicate' => 'nullable|boolean',
        ]);

        $cuInv = trim($validated['cu_invoice_number']);
        $cuSerial = trim($validated['cu_serial_number']);

        // Duplicate enforcement
        if (empty($validated['override_duplicate'])) {
            $existing = $verifier->findDuplicate($tenant->id, $cuInv, $cuSerial);
            if ($existing) {
                $msg = "An invoice with CU Number {$cuInv} and Serial {$cuSerial} is already archived (#{$existing->invoice_number}).";
                if ($request->wantsJson()) {
                    return response()->json([
                        'success' => false,
                        'duplicate' => true,
                        'message' => $msg,
                        'existing_id' => $existing->id,
                    ], 422);
                }

                return back()->withErrors(['cu_invoice_number' => $msg]);
            }
        }

        // Auto-match existing supplier if available
        $supplierId = null;
        if (! empty($validated['seller_pin'])) {
            $supplierId = Supplier::where('tenant_id', $tenant->id)
                ->where('tax_pin', $validated['seller_pin'])
                ->value('id');
        }
        if (! $supplierId && ! empty($validated['seller_name'])) {
            $supplierId = Supplier::where('tenant_id', $tenant->id)
                ->where('name', $validated['seller_name'])
                ->value('id');
        }

        $subtotal = isset($validated['subtotal']) ? (float) $validated['subtotal'] : 0;
        $taxAmount = isset($validated['tax_amount']) ? (float) $validated['tax_amount'] : 0;
        $totalAmount = (float) $validated['total_amount'];

        if ($subtotal == 0 && $totalAmount > 0) {
            $taxAmount = round($totalAmount * 0.16 / 1.16, 2);
            $subtotal = round($totalAmount - $taxAmount, 2);
        }

        $importSource = $validated['import_source'] ?? 'MANUAL_ENTRY';
        $verificationStatus = $validated['verification_status'] ?? ($importSource === 'AUTOMATIC_LOOKUP' ? 'VALID' : 'MANUALLY_ENTERED');

        $invoice = PurchaseInvoice::create([
            'tenant_id' => $tenant->id,
            'purchase_id' => null,
            'supplier_id' => $supplierId,
            'invoice_number' => $cuInv,
            'cu_invoice_number' => $cuInv,
            'cu_serial_number' => $cuSerial,
            'control_unit_code' => $cuSerial,
            'invoice_date' => $validated['invoice_date'] ?? now()->toDateString(),
            'tax_pin' => $validated['seller_pin'] ?? null,
            'seller_name' => $validated['seller_name'] ?? null,
            'seller_pin' => $validated['seller_pin'] ?? null,
            'buyer_name' => $validated['buyer_name'] ?? null,
            'buyer_pin' => $validated['buyer_pin'] ?? null,
            'currency' => $validated['currency'] ?? 'KES',
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'total_amount' => $totalAmount,
            'po_expected_total' => $totalAmount,
            'variance_amount' => 0,
            'tax_breakdown' => $validated['tax_breakdown'] ?? null,
            'extracted_items' => $validated['items'] ?? [],
            'lookup_provider' => $validated['lookup_provider'] ?? ($importSource === 'AUTOMATIC_LOOKUP' ? 'KRA_ETIMS' : 'MANUAL_ENTRY'),
            'verification_status' => $verificationStatus,
            'retrieval_timestamp' => $importSource === 'AUTOMATIC_LOOKUP' ? now() : null,
            'retrieval_reference' => $validated['retrieval_reference'] ?? null,
            'import_source' => $importSource,
            'review_status' => 'REVIEWED',
            'file_path' => null,
            'file_name' => null,
            'mime_type' => null,
            'file_size' => 0,
            'reconciliation_status' => 'MATCHED',
            'status' => 'Verified',
            'verified_by_user_id' => $user->id,
            'verified_at' => now(),
            'notes' => $validated['notes'] ?? ($importSource === 'AUTOMATIC_LOOKUP' ? 'Imported and verified from authorized fiscal records.' : 'Existing invoice imported manually into archive.'),
        ]);

        app(CloudSyncService::class)->recordChange(
            $tenant->id,
            'purchase_invoice',
            (string) $invoice->id,
            'create',
            [
                'id' => $invoice->id,
                'tenant_id' => $tenant->id,
                'supplier_id' => $supplierId,
                'invoice_number' => $cuInv,
                'cu_invoice_number' => $cuInv,
                'cu_serial_number' => $cuSerial,
                'invoice_date' => $validated['invoice_date'] ?? now()->toDateString(),
                'tax_pin' => $validated['seller_pin'] ?? null,
                'seller_name' => $validated['seller_name'] ?? null,
                'buyer_name' => $validated['buyer_name'] ?? null,
                'currency' => $validated['currency'] ?? 'KES',
                'subtotal' => $subtotal,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'verification_status' => $verificationStatus,
                'import_source' => $importSource,
                'status' => 'Verified',
                'verified_by_user_id' => $user->id,
                'verified_at' => now(),
                'notes' => $validated['notes'] ?? null,
            ]
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'invoice_id' => $invoice->id,
                'message' => "Invoice {$cuInv} imported successfully.",
            ]);
        }

        return back()->with('success', "Invoice {$cuInv} imported successfully.");
    }

    /**
     * Send or re-verify stored invoice directly with authorized eTIMS verification service.
     */
    public function verifyEtims(Request $request, PurchaseInvoice $invoice, InvoiceVerificationService $verifier): JsonResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($invoice->tenant_id === $tenant->id, 403);

        $cuInv = trim((string) ($invoice->cu_invoice_number ?: $invoice->invoice_number));
        $cuSerial = trim((string) ($invoice->cu_serial_number ?: $invoice->control_unit_code));

        if (empty($cuInv) || empty($cuSerial)) {
            return response()->json([
                'success' => false,
                'message' => 'Invoice is missing CU Invoice Number or CU Serial Number required for eTIMS fiscal verification.',
            ], 422);
        }

        $payload = $verifier->verifyInvoice([
            'cu_invoice_number' => $cuInv,
            'cu_serial_number' => $cuSerial,
            'invoice_date' => $invoice->invoice_date?->format('Y-m-d'),
            'seller_pin' => $invoice->seller_pin ?: $invoice->tax_pin,
        ], $tenant->id);

        $res = $payload['result'] ?? [];
        $isVerified = ! empty($res['isVerified']);
        $provider = $res['provider'] ?? 'KRA_ETIMS';
        $status = $res['status'] ?? 'UNVERIFIED';
        $message = $res['message'] ?? '';
        $reference = $res['reference'] ?? null;
        $checkerUrl = $res['officialCheckerUrl'] ?? null;

        if ($isVerified) {
            $data = $res['data'] ?? [];
            $updates = [
                'verification_status' => 'VALID',
                'lookup_provider' => $provider,
                'retrieval_timestamp' => now(),
                'retrieval_reference' => $reference,
                'status' => 'Verified',
            ];

            if (! empty($data['seller_name']) && empty($invoice->seller_name)) {
                $updates['seller_name'] = $data['seller_name'];
            }
            if (! empty($data['seller_pin']) && empty($invoice->seller_pin)) {
                $updates['seller_pin'] = $data['seller_pin'];
            }
            if (! empty($data['buyer_name']) && empty($invoice->buyer_name)) {
                $updates['buyer_name'] = $data['buyer_name'];
            }
            if (! empty($data['buyer_pin']) && empty($invoice->buyer_pin)) {
                $updates['buyer_pin'] = $data['buyer_pin'];
            }
            if (! empty($data['items']) && is_array($data['items']) && empty($invoice->extracted_items)) {
                $updates['extracted_items'] = $data['items'];
            }
            if (! empty($data['tax_breakdown']) && empty($invoice->tax_breakdown)) {
                $updates['tax_breakdown'] = $data['tax_breakdown'];
            }

            $invoice->update($updates);

            return response()->json([
                'success' => true,
                'is_verified' => true,
                'status' => 'VALID',
                'provider' => $provider,
                'message' => $message ?: "Invoice {$cuInv} successfully verified with eTIMS.",
                'invoice' => [
                    'id' => $invoice->id,
                    'verificationStatus' => 'VALID',
                    'lookupProvider' => $provider,
                    'retrievalTimestamp' => $invoice->retrieval_timestamp?->format('Y-m-d H:i'),
                    'extractedItems' => $invoice->extracted_items,
                    'sellerName' => $invoice->seller_name,
                    'sellerPin' => $invoice->seller_pin,
                ],
            ]);
        }

        return response()->json([
            'success' => false,
            'is_verified' => false,
            'status' => $status,
            'provider' => $provider,
            'message' => $message,
            'checker_url' => $checkerUrl,
        ]);
    }

    /**
     * Stream / preview / download the physical invoice file securely,
     * or render a pristine official tax invoice document.
     */
    public function viewDocument(Request $request, PurchaseInvoice $invoice)
    {
        $tenant = $this->currentTenant($request);
        abort_unless($invoice->tenant_id === $tenant->id, 403);

        // If the user explicitly asks for the raw uploaded binary file:
        if ($request->query('raw') == '1' || $request->query('download') == '1') {
            abort_unless(! empty($invoice->file_path), 404, 'Invoice file not found.');

            $disk = Storage::disk('local');
            $filePath = $invoice->file_path;

            if (! $disk->exists($filePath) && ! empty($invoice->file_name)) {
                $allFiles = $disk->allFiles("tenants/{$tenant->id}/invoices");
                foreach ($allFiles as $candidate) {
                    if (basename($candidate) === $invoice->file_name) {
                        $filePath = $candidate;
                        $invoice->update(['file_path' => $filePath]);
                        break;
                    }
                }
            }

            abort_unless($disk->exists($filePath), 404, 'Invoice file missing from disk.');
            $fullPath = $disk->path($filePath);

            return response()->file($fullPath, [
                'Content-Type' => $invoice->mime_type ?? 'application/pdf',
                'Content-Disposition' => ($request->query('download') == '1' ? 'attachment' : 'inline').'; filename="'.($invoice->file_name ?? 'invoice.pdf').'"',
            ]);
        }

        // Render authentic, professional tabular tax invoice document
        $invoice->load(['supplier', 'purchase.supplier', 'purchase.user', 'verifiedBy']);

        $tenantName = htmlspecialchars($tenant->name ?? 'MDE RETAIL SYSTEMS', ENT_QUOTES);
        $invoiceNumber = htmlspecialchars($invoice->invoice_number, ENT_QUOTES);
        $invoiceDate = htmlspecialchars($invoice->invoice_date?->format('Y-m-d') ?? 'N/A', ENT_QUOTES);
        $taxPin = htmlspecialchars($invoice->tax_pin ?? ($invoice->seller_pin ?? ($invoice->supplier?->tax_pin ?? 'P051234567Z')), ENT_QUOTES);
        $cuCode = htmlspecialchars($invoice->cu_invoice_number ?? ($invoice->control_unit_code ?? 'CU-KRA-'.strtoupper(substr(md5($invoice->invoice_number), 0, 8))), ENT_QUOTES);
        $supplierName = htmlspecialchars($invoice->supplier?->name ?? ($invoice->seller_name ?? ($invoice->purchase?->supplier?->name ?? 'Direct Merchant')), ENT_QUOTES);
        $supplierPhone = htmlspecialchars($invoice->supplier?->phone ?? '—', ENT_QUOTES);
        $supplierEmail = htmlspecialchars($invoice->supplier?->email ?? '—', ENT_QUOTES);
        $supplierAddress = htmlspecialchars($invoice->supplier?->address ?? 'N/A', ENT_QUOTES);
        $verifiedName = htmlspecialchars($invoice->verifiedBy?->name ?? 'System Verified', ENT_QUOTES);
        $verifiedAt = htmlspecialchars($invoice->verified_at?->format('Y-m-d H:i') ?? date('Y-m-d H:i'), ENT_QUOTES);

        $poRef = $invoice->purchase
            ? htmlspecialchars($invoice->purchase->document_type === 'LPO' ? ($invoice->purchase->lpo_number ?? $invoice->purchase->po_number) : $invoice->purchase->po_number, ENT_QUOTES)
            : ($invoice->import_source ? ($invoice->import_source === 'AUTOMATIC_LOOKUP' ? 'eTIMS Verified Import' : 'Manual Fiscal Import') : 'Direct Stock (No PO)');
        $poDate = htmlspecialchars($invoice->purchase?->order_date?->format('Y-m-d') ?? ($invoice->invoice_date?->format('Y-m-d') ?? '—'), ENT_QUOTES);
        $poPurpose = htmlspecialchars($invoice->purchase?->lpo_purpose ?? 'Store Replenishment & Resale', ENT_QUOTES);

        $subtotal = (float) $invoice->subtotal;
        $taxAmount = (float) $invoice->tax_amount;
        $totalAmount = (float) $invoice->total_amount;
        $poExpected = (float) ($invoice->po_expected_total > 0 ? $invoice->po_expected_total : $totalAmount);
        $variance = (float) $invoice->variance_amount;

        // Line Items Extraction
        $items = [];
        if (! empty($invoice->extracted_items) && is_array($invoice->extracted_items)) {
            foreach ($invoice->extracted_items as $idx => $it) {
                $qty = (float) ($it['quantity'] ?? $it['qty'] ?? 1);
                $cost = (float) ($it['unit_price'] ?? $it['unitPrice'] ?? $it['unit_cost'] ?? 0);
                $tot = (float) ($it['line_total'] ?? $it['total'] ?? $it['lineTotal'] ?? ($qty * $cost));
                $itemTax = (float) ($it['tax_amount'] ?? $it['taxAmount'] ?? 0);
                if ($itemTax == 0 && $subtotal > 0 && $taxAmount > 0) {
                    $itemTax = round(($tot / $subtotal) * $taxAmount, 2);
                }
                $items[] = [
                    'name' => $it['name'] ?? $it['item_description'] ?? 'Item #'.($idx + 1),
                    'sku' => $it['sku'] ?? '',
                    'unit' => $it['packageUnit'] ?? $it['unit'] ?? 'Pcs',
                    'packs' => ! empty($it['packs']) ? $it['packs'] : null,
                    'qty' => $qty,
                    'unit_cost' => $cost,
                    'tax' => $itemTax,
                    'total' => $tot,
                ];
            }
        } elseif (! empty($invoice->purchase?->notes)) {
            $parsed = json_decode($invoice->purchase->notes, true);
            if (is_array($parsed) && count($parsed) > 0) {
                foreach ($parsed as $idx => $it) {
                    $qty = (float) ($it['quantity'] ?? $it['total_units'] ?? (($it['packs'] ?? 1) * ($it['units_per_pack'] ?? 1)));
                    $cost = (float) ($it['unit_cost'] ?? $it['cost_price'] ?? 0);
                    $tot = (float) ($it['total'] ?? $it['line_total'] ?? ($qty * $cost));
                    $itemTax = ($subtotal > 0 && $taxAmount > 0) ? round(($tot / $subtotal) * $taxAmount, 2) : 0;
                    $items[] = [
                        'name' => $it['name'] ?? $it['product_name'] ?? 'Procurement Item #'.($idx + 1),
                        'sku' => $it['sku'] ?? '',
                        'unit' => $it['package_unit'] ?? 'Pcs',
                        'packs' => ! empty($it['packs']) ? $it['packs'] : null,
                        'qty' => $qty,
                        'unit_cost' => $cost,
                        'tax' => $itemTax,
                        'total' => $tot,
                    ];
                }
            }
        }

        if (empty($items) && ! empty($invoice->purchase?->items_description)) {
            $desc = trim($invoice->purchase->items_description);
            $parts = str_contains($desc, "\n") ? explode("\n", $desc) : (str_contains($desc, ';') ? explode(';', $desc) : [$desc]);
            $count = max(1, count($parts));
            foreach ($parts as $part) {
                $cleaned = trim($part);
                if (! empty($cleaned)) {
                    $items[] = [
                        'name' => $cleaned,
                        'sku' => '',
                        'unit' => 'Pcs',
                        'packs' => null,
                        'qty' => 1,
                        'unit_cost' => $subtotal / $count,
                        'tax' => $taxAmount / $count,
                        'total' => $subtotal / $count,
                    ];
                }
            }
        }

        if (empty($items)) {
            $items[] = [
                'name' => (! empty($invoice->notes) && ! str_contains(strtolower($invoice->notes), 'physical supplier invoice'))
                    ? $invoice->notes
                    : "Stock Goods & Supplies - {$supplierName}",
                'sku' => $invoiceNumber,
                'unit' => 'Lot / Batch',
                'packs' => null,
                'qty' => 1,
                'unit_cost' => $subtotal,
                'tax' => $taxAmount,
                'total' => $subtotal,
            ];
        }

        $itemsRowsHtml = '';
        foreach ($items as $idx => $item) {
            $num = $idx + 1;
            $nameEsc = htmlspecialchars($item['name'], ENT_QUOTES);
            $skuEsc = ! empty($item['sku']) ? '<div style="font-family: monospace; font-size: 10px; color: #64748b;">SKU: '.htmlspecialchars($item['sku'], ENT_QUOTES).'</div>' : '';
            $unitEsc = htmlspecialchars($item['unit'], ENT_QUOTES).(! empty($item['packs']) ? ' <span style="font-size:10px; color:#64748b;">('.$item['packs'].' packs)</span>' : '');
            $qtyFmt = number_format($item['qty']);
            $costFmt = 'KES '.number_format($item['unit_cost'], 2);
            $taxFmt = $item['tax'] > 0 ? 'KES '.number_format($item['tax'], 2) : '0.00';
            $totalFmt = 'KES '.number_format($item['total'], 2);

            $itemsRowsHtml .= "
                <tr>
                    <td style=\"border: 1px solid #cbd5e1; padding: 7px 10px; text-align: center; font-family: monospace; color: #64748b;\">{$num}</td>
                    <td style=\"border: 1px solid #cbd5e1; padding: 7px 10px;\"><strong>{$nameEsc}</strong>{$skuEsc}</td>
                    <td style=\"border: 1px solid #cbd5e1; padding: 7px 10px; text-align: center;\">{$unitEsc}</td>
                    <td style=\"border: 1px solid #cbd5e1; padding: 7px 10px; text-align: center; font-family: monospace; font-weight: bold;\">{$qtyFmt}</td>
                    <td style=\"border: 1px solid #cbd5e1; padding: 7px 10px; text-align: right; font-family: monospace;\">{$costFmt}</td>
                    <td style=\"border: 1px solid #cbd5e1; padding: 7px 10px; text-align: right; font-family: monospace; color: #64748b;\">{$taxFmt}</td>
                    <td style=\"border: 1px solid #cbd5e1; padding: 7px 10px; text-align: right; font-family: monospace; font-weight: bold;\">{$totalFmt}</td>
                </tr>
            ";
        }

        $subtotalFmt = 'KES '.number_format($subtotal, 2);
        $taxFmt = 'KES '.number_format($taxAmount, 2);
        $totalFmt = 'KES '.number_format($totalAmount, 2);
        $poExpectedFmt = 'KES '.number_format($poExpected, 2);
        $varianceFmt = $variance == 0 ? 'KES 0.00 (Exact Match)' : 'KES '.number_format(abs($variance), 2).' (Variance)';

        $html = "<!DOCTYPE html>
<html lang=\"en\">
<head>
    <meta charset=\"UTF-8\">
    <title>Invoice - {$invoiceNumber}</title>
    <style>
        @page { size: A4 portrait; margin: 10mm 12mm; }
        * { box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            color: #0f172a;
            background: #f8fafc;
            margin: 0;
            padding: 16px;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .container {
            max-width: 860px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            padding: 28px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
        }
        table { width: 100%; border-collapse: collapse; }
        .no-print {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            max-width: 860px;
            margin: 0 auto 12px;
        }
        .btn {
            background: #047857;
            color: #fff;
            padding: 7px 14px;
            font-size: 11px;
            font-weight: 600;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-outline {
            background: #ffffff;
            color: #334155;
            border: 1px solid #cbd5e1;
        }
        @media print {
            body { background: #ffffff; padding: 0; }
            .container { border: none; box-shadow: none; padding: 0; max-width: 100%; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class=\"no-print\">
        <button class=\"btn\" onclick=\"window.print()\">Print Document</button>
        <a class=\"btn btn-outline\" href=\"?raw=1\" target=\"_blank\">View Raw Upload</a>
    </div>

    <div class=\"container\">
        <!-- Document Header -->
        <div style=\"display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #065f46; padding-bottom: 16px;\">
            <div>
                <div style=\"display: flex; align-items: center; gap: 8px;\">
                    <span style=\"background: #065f46; color: #fff; padding: 2px 7px; border-radius: 4px; font-weight: 900; font-size: 11px;\">POS</span>
                    <h2 style=\"margin: 0; font-size: 20px; font-weight: 900; text-transform: uppercase; color: #064e3b;\">{$tenantName}</h2>
                </div>
                <div style=\"margin-top: 4px; font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b;\">
                    OFFICIAL SUPPLIER TAX INVOICE &amp; PROCUREMENT RECORD
                </div>
                <div style=\"font-size: 11px; color: #475569; margin-top: 3px;\">
                    Receiving Branch: <strong>Main Retail Store</strong> &nbsp;|&nbsp; KRA Tax PIN: <strong>{$taxPin}</strong>
                </div>
            </div>

            <div style=\"text-align: right;\">
                <div style=\"display: inline-block; background: #f1f5f9; padding: 3px 8px; font-family: monospace; font-size: 10px; font-weight: 800; border-radius: 4px; color: #1e293b; border: 1px solid #e2e8f0;\">
                    TAX INVOICE
                </div>
                <div style=\"font-family: monospace; font-size: 18px; font-weight: 900; color: #0f172a; margin-top: 3px;\">
                    {$invoiceNumber}
                </div>
                <div style=\"font-size: 11px; color: #475569; margin-top: 2px;\">
                    Invoice Date: <span style=\"font-family: monospace; font-weight: bold;\">{$invoiceDate}</span>
                </div>
                <div style=\"font-size: 10px; font-family: monospace; color: #64748b; margin-top: 2px;\">
                    CU Code: <strong>{$cuCode}</strong>
                </div>
                <div style=\"margin-top: 4px;\">
                    <span style=\"background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; padding: 2px 6px; border-radius: 4px; font-size: 9px; font-weight: 800; text-transform: uppercase;\">
                        MATCHED WITH PO
                    </span>
                </div>
            </div>
        </div>

        <!-- Parties Box -->
        <div style=\"display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-top: 16px;\">
            <div style=\"border: 1px solid #e2e8f0; background: #f8fafc; border-radius: 8px; padding: 12px; font-size: 11px;\">
                <div style=\"font-size: 10px; font-weight: 900; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b;\">
                    SUPPLIER / ISSUING VENDOR
                </div>
                <div style=\"font-size: 13px; font-weight: 800; color: #0f172a; margin-top: 3px;\">
                    {$supplierName}
                </div>
                <div style=\"margin-top: 6px; line-height: 1.5; color: #475569;\">
                    <div>Tax PIN: <strong style=\"font-family: monospace;\">{$taxPin}</strong></div>
                    <div>Phone: {$supplierPhone} &nbsp;|&nbsp; Email: {$supplierEmail}</div>
                    <div>Address: {$supplierAddress}</div>
                </div>
            </div>

            <div style=\"border: 1px solid #e2e8f0; background: #f8fafc; border-radius: 8px; padding: 12px; font-size: 11px;\">
                <div style=\"font-size: 10px; font-weight: 900; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b;\">
                    BILLED &amp; DELIVERED TO
                </div>
                <div style=\"font-size: 13px; font-weight: 800; color: #0f172a; margin-top: 3px;\">
                    {$tenantName}
                </div>
                <div style=\"margin-top: 6px; line-height: 1.5; color: #475569;\">
                    <div>Linked PO Ref: <strong style=\"font-family: monospace; color: #0369a1;\">{$poRef}</strong></div>
                    <div>Order Date: <span style=\"font-family: monospace;\">{$poDate}</span> &nbsp;|&nbsp; Purpose: {$poPurpose}</div>
                    <div>Verified By: <strong>{$verifiedName}</strong> ({$verifiedAt})</div>
                </div>
            </div>
        </div>

        <!-- Tabular Items Breakdown -->
        <div style=\"margin-top: 20px;\">
            <div style=\"margin-bottom: 6px; font-size: 11px; font-weight: 900; text-transform: uppercase; letter-spacing: 0.05em; color: #0f172a;\">
                Itemized Goods &amp; Procurement Line Items
            </div>

            <table style=\"font-size: 11px; text-align: left;\">
                <thead>
                    <tr style=\"background: #f1f5f9; text-transform: uppercase; font-size: 10px; font-weight: 800; color: #334155;\">
                        <th style=\"border: 1px solid #cbd5e1; padding: 6px 8px; text-align: center; width: 35px;\">#</th>
                        <th style=\"border: 1px solid #cbd5e1; padding: 6px 8px;\">Item Description &amp; Details</th>
                        <th style=\"border: 1px solid #cbd5e1; padding: 6px 8px; text-align: center;\">Unit</th>
                        <th style=\"border: 1px solid #cbd5e1; padding: 6px 8px; text-align: center;\">Qty</th>
                        <th style=\"border: 1px solid #cbd5e1; padding: 6px 8px; text-align: right;\">Unit Cost</th>
                        <th style=\"border: 1px solid #cbd5e1; padding: 6px 8px; text-align: right;\">VAT (16%)</th>
                        <th style=\"border: 1px solid #cbd5e1; padding: 6px 8px; text-align: right;\">Line Total</th>
                    </tr>
                </thead>
                <tbody>
                    {$itemsRowsHtml}
                </tbody>
            </table>
        </div>

        <!-- Totals & Reconciliation Summary -->
        <div style=\"display: flex; justify-content: space-between; gap: 20px; margin-top: 16px;\">
            <div style=\"flex: 1; border: 1px solid #e2e8f0; background: #f8fafc; border-radius: 8px; padding: 10px; font-size: 11px;\">
                <div style=\"font-size: 10px; font-weight: 900; text-transform: uppercase; color: #64748b;\">
                    Reconciliation Audit Summary
                </div>
                <div style=\"margin-top: 6px; line-height: 1.6; color: #334155;\">
                    <div style=\"display: flex; justify-content: space-between;\">
                        <span>PO Expected Amount:</span>
                        <strong style=\"font-family: monospace;\">{$poExpectedFmt}</strong>
                    </div>
                    <div style=\"display: flex; justify-content: space-between;\">
                        <span>Reconciliation Variance:</span>
                        <strong style=\"font-family: monospace; color: #065f46;\">{$varianceFmt}</strong>
                    </div>
                </div>
            </div>

            <div style=\"width: 300px;\">
                <table style=\"font-size: 11px;\">
                    <tbody>
                        <tr>
                            <td style=\"border: 1px solid #cbd5e1; background: #f8fafc; padding: 6px 8px; font-weight: bold; color: #475569;\">Subtotal (Excl. Tax):</td>
                            <td style=\"border: 1px solid #cbd5e1; padding: 6px 8px; text-align: right; font-family: monospace; font-weight: bold;\">{$subtotalFmt}</td>
                        </tr>
                        <tr>
                            <td style=\"border: 1px solid #cbd5e1; background: #f8fafc; padding: 6px 8px; font-weight: bold; color: #475569;\">Value Added Tax (16% VAT):</td>
                            <td style=\"border: 1px solid #cbd5e1; padding: 6px 8px; text-align: right; font-family: monospace;\">{$taxFmt}</td>
                        </tr>
                        <tr style=\"background: #ecfdf5; border-top: 2px solid #065f46;\">
                            <td style=\"border: 1px solid #cbd5e1; padding: 7px 8px; font-weight: 900; font-size: 11px; color: #064e3b; text-transform: uppercase;\">Total Invoiced:</td>
                            <td style=\"border: 1px solid #cbd5e1; padding: 7px 8px; text-align: right; font-family: monospace; font-weight: 900; font-size: 14px; color: #064e3b;\">{$totalFmt}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Stamp & Signatures -->
        <div style=\"margin-top: 28px; border-top: 1px solid #cbd5e1; padding-top: 18px;\">
            <div style=\"display: grid; grid-template-columns: 1fr 1fr; gap: 30px; text-align: center; font-size: 10px;\">
                <div>
                    <div style=\"margin: 0 auto; width: 160px; height: 30px; border-bottom: 1px dashed #94a3b8;\"></div>
                    <div style=\"font-weight: bold; margin-top: 4px; color: #0f172a;\">Store Receiving Officer</div>
                    <div style=\"font-size: 9px; color: #64748b;\">Sign, Stamp &amp; Date</div>
                </div>
                <div>
                    <div style=\"margin: 0 auto; width: 160px; height: 30px; border-bottom: 1px dashed #94a3b8;\"></div>
                    <div style=\"font-weight: bold; margin-top: 4px; color: #0f172a;\">Authorized: {$verifiedName}</div>
                    <div style=\"font-size: 9px; color: #64748b;\">Fiscal Verification Stamp</div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>";

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=utf-8',
        ]);
    }

    /**
     * Delete an archived invoice and remove its softcopy from disk.
     */
    public function destroy(Request $request, PurchaseInvoice $invoice): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($invoice->tenant_id === $tenant->id, 403);

        if (! empty($invoice->file_path) && Storage::disk('local')->exists($invoice->file_path)) {
            Storage::disk('local')->delete($invoice->file_path);
        }

        $invNumber = $invoice->invoice_number;
        $invoice->delete();

        app(CloudSyncService::class)->recordChange(
            $tenant->id,
            'purchase_invoice',
            (string) $invoice->id,
            'delete',
            [
                'id' => $invoice->id,
                'tenant_id' => $tenant->id,
                'invoice_number' => $invNumber,
            ]
        );

        return back()->with('success', "Invoice {$invNumber} has been deleted.");
    }
}
