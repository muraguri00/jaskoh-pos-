<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\User;
use App\Services\CloudSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SaleReturnController extends Controller
{
    public function index(Request $request): Response
    {
        $tenant = $this->currentTenant($request);
        $tenantId = $tenant?->id;
        $user = $request->user();

        $returns = SaleReturn::where('tenant_id', $tenantId)
            ->with(['sale', 'product', 'user'])
            ->latest()
            ->get()
            ->map(fn ($r) => [
                'id' => $r->return_number,
                'dbId' => $r->id,
                'receiptNumber' => $r->receipt_number,
                'date' => $r->created_at->format('Y-m-d H:i'),
                'customer' => $r->customer_name ?: 'Walk-in Customer',
                'product' => $r->product_name,
                'qty' => $r->quantity,
                'unitPrice' => (float) $r->unit_price,
                'refundAmount' => (float) $r->refund_amount,
                'refundMethod' => $r->refund_method,
                'reason' => $r->reason,
                'restock' => (bool) $r->restock,
                'status' => $r->status,
                'userId' => $r->user_id,
                'cashier' => $r->user?->name ?? 'Staff',
                'isMine' => $r->user_id === $user?->id,
                'notes' => $r->notes,
            ]);

        $recentSales = Sale::where('tenant_id', $tenantId)
            ->with('user:id,name')
            ->latest()
            ->limit(60)
            ->get(['id', 'user_id', 'receipt_number', 'total', 'customer_name', 'payment_method', 'created_at'])
            ->map(fn ($s) => [
                'id' => $s->id,
                'receiptNumber' => $s->receipt_number,
                'total' => (float) $s->total,
                'customer' => $s->customer_name ?: 'Walk-in Customer',
                'paymentMethod' => $s->payment_method,
                'userId' => $s->user_id,
                'cashier' => $s->user?->name ?? 'Staff',
                'isMine' => $s->user_id === $user?->id,
                'date' => $s->created_at->format('Y-m-d H:i'),
            ]);

        $staffUsers = User::where('tenant_id', $tenantId)
            ->select('id', 'name', 'role')
            ->orderBy('name')
            ->get();

        return Inertia::render('sales/Returns', [
            'returns' => $returns,
            'recentSales' => $recentSales,
            'staffUsers' => $staffUsers,
            'currentUser' => [
                'id' => $user?->id,
                'name' => $user?->name,
                'role' => $user?->role,
            ],
        ]);
    }

    public function lookupReceipt(Request $request): JsonResponse
    {
        $tenant = $this->currentTenant($request);
        $tenantId = $tenant?->id;
        $rawQuery = trim((string) $request->query('receipt', ''));

        // Clean barcode noise (e.g. *REC-261012-0001* from Code 39 scanners)
        $clean = strtoupper(trim($rawQuery, "* \t\n\r\0\x0B"));

        if (empty($clean)) {
            return response()->json([
                'found' => false,
                'message' => 'Please provide a receipt number to scan or search.',
            ], 422);
        }

        $sale = Sale::where('tenant_id', $tenantId)
            ->where(function ($q) use ($clean) {
                $q->where('receipt_number', $clean)
                    ->orWhere('receipt_number', 'LIKE', "%{$clean}%");
            })
            ->with(['branch', 'user', 'items.product'])
            ->latest()
            ->first();

        if (! $sale) {
            return response()->json([
                'found' => false,
                'message' => "Receipt #{$clean} could not be found in your store records.",
            ], 404);
        }

        // Calculate already returned quantities for each item on this sale
        $pastReturns = SaleReturn::where('tenant_id', $tenantId)
            ->where('sale_id', $sale->id)
            ->get()
            ->groupBy('sale_item_id');

        $items = $sale->items->map(function ($item) use ($pastReturns) {
            $alreadyReturned = (int) ($pastReturns->get($item->id)?->sum('quantity') ?? 0);
            $remaining = max(0, $item->quantity - $alreadyReturned);

            return [
                'sale_item_id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product_name,
                'original_quantity' => $item->quantity,
                'returned_quantity' => $alreadyReturned,
                'remaining_quantity' => $remaining,
                'unit_price' => (float) $item->unit_price,
                'can_return' => $remaining > 0,
            ];
        });

        return response()->json([
            'found' => true,
            'sale' => [
                'id' => $sale->id,
                'receipt_number' => $sale->receipt_number,
                'date' => $sale->created_at->format('Y-m-d H:i'),
                'customer_name' => $sale->customer_name ?: 'Walk-in Customer',
                'customer_phone' => $sale->customer_phone,
                'cashier' => $sale->user?->name ?? 'Staff',
                'branch' => $sale->branch?->name ?? 'Main Store',
                'payment_method' => $sale->payment_method,
                'total' => (float) $sale->total,
                'items' => $items,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        $user = $request->user();

        $validated = $request->validate([
            'receipt_number' => 'required|string',
            'sale_id' => 'nullable|exists:sales,id',
            'customer_name' => 'nullable|string|max:100',
            'refund_method' => 'required|string|in:Cash,M-Pesa,Store Credit,Original Method',
            'notes' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.sale_item_id' => 'nullable|exists:sale_items,id',
            'items.*.product_id' => 'nullable|exists:products,id',
            'items.*.product_name' => 'required|string',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.refund_amount' => 'required|numeric|min:0',
            'items.*.reason' => 'required|string',
            'items.*.restock' => 'boolean',
        ]);

        $sale = null;
        $receiptNumber = strtoupper(trim($validated['receipt_number']));

        if (! empty($validated['sale_id'])) {
            $sale = Sale::where('tenant_id', $tenant->id)
                ->whereKey($validated['sale_id'])
                ->first();
        } else {
            $sale = Sale::where('tenant_id', $tenant->id)
                ->where('receipt_number', $receiptNumber)
                ->first();
        }

        if (! $sale) {
            throw ValidationException::withMessages([
                'receipt_number' => 'The sale receipt could not be found for this tenant.',
            ]);
        }

        if (! empty($validated['sale_id']) && ! empty($receiptNumber) && strtoupper(trim($sale->receipt_number)) !== $receiptNumber) {
            throw ValidationException::withMessages([
                'receipt_number' => 'The selected sale does not match the submitted receipt number.',
            ]);
        }

        foreach ($validated['items'] as $index => $item) {
            $saleItem = null;
            $productId = $item['product_id'] ?? null;

            if (! empty($item['sale_item_id'])) {
                $saleItem = $sale->items()->whereKey($item['sale_item_id'])->first();
            }

            if (! $saleItem && $productId) {
                $saleItem = $sale->items()->where('product_id', $productId)->first();
            }

            if (! $saleItem) {
                throw ValidationException::withMessages([
                    "items.$index.product_id" => 'This product is not part of the selected receipt.',
                ]);
            }

            $alreadyReturned = (int) SaleReturn::where('tenant_id', $tenant->id)
                ->where('sale_id', $sale->id)
                ->where('sale_item_id', $saleItem->id)
                ->sum('quantity');

            $remaining = max(0, (int) $saleItem->quantity - $alreadyReturned);
            if ((int) $item['quantity'] > $remaining) {
                throw ValidationException::withMessages([
                    "items.$index.quantity" => "Only {$remaining} unit(s) remain available to return for {$saleItem->product_name}.",
                ]);
            }
        }

        DB::transaction(function () use ($tenant, $user, $validated, $sale, $receiptNumber) {
            $dailyCount = SaleReturn::where('tenant_id', $tenant->id)->whereDate('created_at', today())->count() + 1;
            $returnNumber = 'RET-'.date('ymd').'-'.str_pad((string) $dailyCount, 4, '0', STR_PAD_LEFT).'-'.strtoupper(Str::random(3));

            foreach ($validated['items'] as $item) {
                $saleReturn = SaleReturn::create([
                    'tenant_id' => $tenant->id,
                    'sale_id' => $sale->id,
                    'sale_item_id' => $item['sale_item_id'] ?? null,
                    'product_id' => $item['product_id'] ?? null,
                    'user_id' => $user?->id,
                    'return_number' => $returnNumber,
                    'receipt_number' => $receiptNumber,
                    'customer_name' => $validated['customer_name'] ?? null,
                    'product_name' => $item['product_name'],
                    'quantity' => (int) $item['quantity'],
                    'unit_price' => (float) $item['unit_price'],
                    'refund_amount' => (float) $item['refund_amount'],
                    'refund_method' => $validated['refund_method'],
                    'reason' => $item['reason'],
                    'restock' => (bool) ($item['restock'] ?? true),
                    'status' => 'Completed',
                    'notes' => $validated['notes'] ?? null,
                ]);

                app(CloudSyncService::class)->recordChange(
                    $tenant->id,
                    'sale_return',
                    (string) $saleReturn->id,
                    'create',
                    [
                        'id' => $saleReturn->id,
                        'tenant_id' => $tenant->id,
                        'sale_id' => $sale->id,
                        'sale_item_id' => $item['sale_item_id'] ?? null,
                        'product_id' => $item['product_id'] ?? null,
                        'user_id' => $user?->id,
                        'return_number' => $returnNumber,
                        'receipt_number' => $receiptNumber,
                        'customer_name' => $validated['customer_name'] ?? null,
                        'product_name' => $item['product_name'],
                        'quantity' => (int) $item['quantity'],
                        'unit_price' => (float) $item['unit_price'],
                        'refund_amount' => (float) $item['refund_amount'],
                        'refund_method' => $validated['refund_method'],
                        'reason' => $item['reason'],
                        'restock' => (bool) ($item['restock'] ?? true),
                        'status' => 'Completed',
                        'notes' => $validated['notes'] ?? null,
                        'created_at' => now()->toIso8601String(),
                    ]
                );

                // If restock is enabled and product is mapped, return items back into inventory
                if (! empty($item['restock']) && ! empty($item['product_id'])) {
                    Product::where('tenant_id', $tenant->id)
                        ->where('id', $item['product_id'])
                        ->increment('stock_quantity', (int) $item['quantity']);
                }
            }
        });

        return back()->with('success', 'Return and refund processed successfully. Inventory restocked.');
    }
}
