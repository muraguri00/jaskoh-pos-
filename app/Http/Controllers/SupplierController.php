<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Services\CloudSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    public function index(Request $request): Response
    {
        $tenant = $this->currentTenant($request);
        $tenantId = $tenant?->id;

        $suppliers = Supplier::where('tenant_id', $tenantId)
            ->withCount(['purchases', 'invoices'])
            ->latest()
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'contactPerson' => $s->contact_person ?? 'N/A',
                'phone' => $s->phone ?? 'N/A',
                'email' => $s->email ?? '',
                'address' => $s->address ?? '',
                'website' => $s->website ?? '',
                'taxPin' => $s->tax_pin ?? '',
                'creditTerms' => $s->credit_terms ?? '',
                'totalPurchases' => (float) $s->total_purchases,
                'outstandingBalance' => (float) $s->outstanding_balance,
                'status' => $s->status,
                'notes' => $s->notes,
                'purchasesCount' => $s->purchases_count,
                'invoicesCount' => $s->invoices_count,
            ]);

        $totalSuppliers = $suppliers->count();
        $activeSuppliers = $suppliers->where('status', 'Active')->count();
        $totalPayables = $suppliers->sum('outstandingBalance');
        $totalProcurement = $suppliers->sum('totalPurchases');
        $suppliersWithDebt = $suppliers->where('outstandingBalance', '>', 0)->count();
        $topSupplier = $suppliers->sortByDesc('totalPurchases')->first();

        $supplierDetails = Supplier::where('tenant_id', $tenantId)
            ->with([
                'purchases' => fn ($q) => $q->with('branch:id,name')->latest('id')->select([
                    'id', 'supplier_id', 'po_number', 'lpo_number', 'document_type',
                    'branch_id', 'total_amount', 'paid_amount', 'status', 'payment_status', 'order_date', 'items_description',
                ]),
                'invoices' => fn ($q) => $q->latest()->take(10)->select([
                    'id', 'supplier_id', 'invoice_number', 'invoice_date',
                    'total_amount', 'status', 'reconciliation_status', 'file_path', 'created_at',
                ]),
            ])
            ->get()
            ->keyBy('id')
            ->map(fn ($s) => [
                'purchases' => $s->purchases->map(fn ($p) => [
                    'id' => $p->id,
                    'refNumber' => $p->document_type === 'LPO' ? ($p->lpo_number ?? $p->po_number) : $p->po_number,
                    'docType' => $p->document_type ?? 'PO',
                    'location' => $p->branch?->name ?? 'Main Store / HQ',
                    'amount' => (float) $p->total_amount,
                    'balanceDue' => max(0, (float) $p->total_amount - (float) $p->paid_amount),
                    'status' => $p->status,
                    'payStatus' => $p->payment_status,
                    'date' => $p->order_date,
                    'description' => $p->items_description,
                ])->values(),
                'invoices' => $s->invoices->map(fn ($inv) => [
                    'id' => $inv->id,
                    'invoiceNumber' => $inv->invoice_number,
                    'date' => $inv->invoice_date,
                    'amount' => (float) $inv->total_amount,
                    'status' => $inv->reconciliation_status,
                    'hasDoc' => ! empty($inv->file_path),
                ])->values(),
            ]);

        return Inertia::render('suppliers/Index', [
            'suppliers' => $suppliers,
            'supplierDetails' => $supplierDetails,
            'stats' => [
                'totalSuppliers' => $totalSuppliers,
                'activeSuppliers' => $activeSuppliers,
                'totalPayables' => $totalPayables,
                'totalProcurement' => $totalProcurement,
                'suppliersWithDebt' => $suppliersWithDebt,
                'topSupplierName' => $topSupplier ? $topSupplier['name'] : 'N/A',
                'topSupplierSpend' => $topSupplier ? $topSupplier['totalPurchases'] : 0,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->currentTenant($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'credit_terms' => 'nullable|string|max:100',
            'tax_pin' => 'nullable|string|max:50',
            'website' => 'nullable|url|max:255',
        ]);

        Supplier::create([
            ...$validated,
            'tenant_id' => $tenant->id,
            'total_purchases' => 0,
            'outstanding_balance' => 0,
            'status' => 'Active',
        ]);

        app(CloudSyncService::class)->recordChange(
            $tenant->id,
            'supplier',
            (string) $supplier->id,
            'create',
            [
                'id' => $supplier->id,
                'tenant_id' => $tenant->id,
                'name' => $validated['name'],
                'contact_person' => $validated['contact_person'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'address' => $validated['address'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'credit_terms' => $validated['credit_terms'] ?? null,
                'tax_pin' => $validated['tax_pin'] ?? null,
                'website' => $validated['website'] ?? null,
                'total_purchases' => 0,
                'outstanding_balance' => 0.0,
                'status' => 'Active',
            ]
        );

        return back()->with('success', 'Supplier created successfully.');
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($supplier->tenant_id === $tenant->id, 403);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:255',
            'status' => 'required|string|in:Active,Inactive,Suspended',
            'notes' => 'nullable|string',
            'credit_terms' => 'nullable|string|max:100',
            'tax_pin' => 'nullable|string|max:50',
            'website' => 'nullable|url|max:255',
        ]);

        $supplier->update($validated);

        app(CloudSyncService::class)->recordChange(
            $tenant->id,
            'supplier',
            (string) $supplier->id,
            'update',
            [
                'id' => $supplier->id,
                'tenant_id' => $tenant->id,
                'name' => $validated['name'],
                'contact_person' => $validated['contact_person'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'address' => $validated['address'] ?? null,
                'status' => $validated['status'],
                'notes' => $validated['notes'] ?? null,
                'credit_terms' => $validated['credit_terms'] ?? null,
                'tax_pin' => $validated['tax_pin'] ?? null,
                'website' => $validated['website'] ?? null,
            ]
        );

        return back()->with('success', 'Supplier updated successfully.');
    }

    public function recordPayment(Request $request, Supplier $supplier): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($supplier->tenant_id === $tenant->id, 403);

        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
        ]);

        $newBalance = max(0, (float) $supplier->outstanding_balance - (float) $validated['amount']);
        $supplier->update(['outstanding_balance' => $newBalance]);

        return back()->with('success', 'Supplier payment recorded successfully.');
    }

    public function destroy(Request $request, Supplier $supplier): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($supplier->tenant_id === $tenant->id, 403);

        $supplier->delete();

        app(CloudSyncService::class)->recordChange(
            $tenant->id,
            'supplier',
            (string) $supplier->id,
            'delete',
            [
                'id' => $supplier->id,
                'tenant_id' => $tenant->id,
            ]
        );

        return back()->with('success', 'Supplier removed.');
    }
}
