<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\MpesaPaymentIntent;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\CloudSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SaleController extends Controller
{
    public function index(Request $request): Response
    {
        $tenant = $this->currentTenant($request);
        $tenantId = $tenant?->id;
        $user = $request->user();
        $isCashier = $user && $user->role === 'Cashier';

        // Cashiers see only their own sales; all other roles see the full store log.
        $query = Sale::where('tenant_id', $tenantId);
        if ($isCashier) {
            $query->where('user_id', $user->id);
        }

        $sales = $query
            ->with(['branch', 'user', 'items.product'])
            ->latest()
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'receipt_number' => $s->receipt_number,
                'subtotal' => (float) $s->subtotal,
                'tax_amount' => (float) $s->tax_amount,
                'discount_amount' => (float) $s->discount_amount,
                'total' => (float) $s->total,
                'profit' => (float) $s->profit,
                'payment_method' => $s->payment_method,
                'payment_status' => $s->payment_status,
                'mpesa_code' => $s->mpesa_code,
                'mpesa_payer_name' => $s->mpesa_payer_name,
                'customer_name' => $s->customer_name,
                'customer_phone' => $s->customer_phone,
                'cashier' => $s->user?->name ?? 'Staff',
                'cashier_avatar' => $s->user?->avatar_url,
                'branch' => $s->branch?->name ?? 'Main Store',
                'created_at' => $s->created_at->format('Y-m-d H:i'),
                'items_count' => $s->items->count(),
                'items' => $s->items->map(fn ($item) => [
                    'id' => $item->id,
                    'product_name' => $item->product_name,
                    'quantity' => $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'total' => (float) $item->total,
                ]),
            ]);

        return Inertia::render('sales/Index', [
            'sales' => $sales,
            'isCashier' => $isCashier,
        ]);
    }

    public function pos(Request $request): Response
    {
        $tenant = $this->currentTenant($request);
        $tenantId = $tenant?->id;

        $products = Product::where('tenant_id', $tenantId)
            ->where('status', 'Active')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'branch_id' => $p->branch_id,
                'name' => $p->name,
                'sku' => $p->sku,
                'barcode' => $p->barcode,
                'category' => $p->category ?? 'General',
                'costPrice' => (float) $p->cost_price,
                'sellingPrice' => (float) $p->selling_price,
                'price' => (float) $p->selling_price,
                'stock' => (int) $p->stock_quantity,
                'unit' => $p->unit,
            ]);

        $branches = Branch::where('tenant_id', $tenantId)
            ->where('status', 'Active')
            ->get(['id', 'name', 'code', 'status']);

        return Inertia::render('pos/Index', [
            'products' => $products,
            'branches' => $branches,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        $user = $request->user();

        $validated = $request->validate([
            'branch_id' => [
                'nullable',
                Rule::exists('branches', 'id')
                    ->where('tenant_id', $tenant->id)
                    ->where('status', 'Active'),
            ],
            'items' => 'required|array|min:1',
            'items.*.product_id' => [
                'nullable',
                Rule::exists('products', 'id')
                    ->where('tenant_id', $tenant->id)
                    ->where('status', 'Active'),
            ],
            'items.*.product_name' => 'required|string',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.cost_price' => 'nullable|numeric|min:0',
            'subtotal' => 'required|numeric|min:0',
            'tax_amount' => 'nullable|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
            'total' => 'required|numeric|min:0',
            'payment_method' => 'required|string',
            'mpesa_code' => 'nullable|string|max:20',
            'mpesa_payer_name' => 'nullable|string|max:100',
            'mpesa_intent_id' => 'nullable|integer',
            'mpesa_payment_method_code' => 'nullable|string|max:64',
            'customer_name' => 'nullable|string',
            'customer_phone' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        $paymentMethod = strtolower($validated['payment_method']);
        $isMpesaPayment = str_contains($paymentMethod, 'mpesa')
            || str_contains($paymentMethod, 'm-pesa')
            || str_contains($paymentMethod, 'till')
            || str_contains($paymentMethod, 'paybill');

        if (! $tenant->isDemo() && $isMpesaPayment && empty($validated['mpesa_code'])) {
            throw ValidationException::withMessages([
                'mpesa_code' => 'Enter a Safaricom receipt reference before completing an M-Pesa sale.',
            ]);
        }

        if (! $tenant->isDemo() && str_starts_with(strtoupper($validated['mpesa_code'] ?? ''), 'DEMO-')) {
            throw ValidationException::withMessages([
                'mpesa_code' => 'Simulated M-Pesa references cannot be used for a live tenant sale.',
            ]);
        }

        DB::transaction(function () use ($tenant, $user, $validated, $isMpesaPayment) {
            $mpesaIntent = null;
            if (! empty($validated['mpesa_intent_id'])) {
                $mpesaIntent = MpesaPaymentIntent::where('tenant_id', $tenant->id)
                    ->where('user_id', $user->id)
                    ->whereKey($validated['mpesa_intent_id'])
                    ->lockForUpdate()
                    ->first();

                if (
                    ! $mpesaIntent
                    || $mpesaIntent->status !== 'Confirmed'
                    || $mpesaIntent->sale_id !== null
                    || ! $isMpesaPayment
                    || ! hash_equals($mpesaIntent->payment_method_code, (string) ($validated['mpesa_payment_method_code'] ?? ''))
                    || ! hash_equals((string) $mpesaIntent->transaction_id, (string) ($validated['mpesa_code'] ?? ''))
                    || number_format((float) $mpesaIntent->amount, 2, '.', '') !== number_format(ceil((float) $validated['total']), 2, '.', '')
                ) {
                    throw ValidationException::withMessages([
                        'mpesa_code' => 'This M-Pesa payment is not confirmed for this checkout. Verify the payment and try again.',
                    ]);
                }
            }

            $totalCost = 0;
            $reservedQuantities = [];
            foreach ($validated['items'] as $index => $item) {
                $cost = (float) ($item['cost_price'] ?? 0);
                $totalCost += ($cost * $item['quantity']);

                if (empty($item['product_id'])) {
                    continue;
                }

                $product = Product::where('tenant_id', $tenant->id)
                    ->whereKey($item['product_id'])
                    ->lockForUpdate()
                    ->first();

                if (! $product) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => 'The selected product is not available in this tenant.',
                    ]);
                }

                if ($product->branch_id !== null && (int) $product->branch_id !== (int) ($validated['branch_id'] ?? 0)) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => 'This product is not stocked at the selected branch.',
                    ]);
                }

                $reservedQuantities[$product->id] = ($reservedQuantities[$product->id] ?? 0) + (int) $item['quantity'];
                if ((int) $product->stock_quantity < $reservedQuantities[$product->id]) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => "Insufficient stock for {$product->name}.",
                    ]);
                }
            }

            $profit = max(0, (float) $validated['total'] - $totalCost);
            $dailyCount = Sale::where('tenant_id', $tenant->id)->whereDate('created_at', today())->count() + 1;
            $receiptNumber = 'REC-'.date('ymd').'-'.str_pad((string) $dailyCount, 4, '0', STR_PAD_LEFT).'-'.strtoupper(Str::random(3));

            // Resolve or auto-create a Customer record from the phone / name captured at checkout
            $customerId = null;
            $rawPhone = trim($validated['customer_phone'] ?? '');
            $rawName = trim($validated['customer_name'] ?? ($validated['mpesa_payer_name'] ?? ''));
            if ($rawPhone !== '') {
                $customer = Customer::firstOrCreate(
                    ['tenant_id' => $tenant->id, 'phone' => $rawPhone],
                    [
                        'name' => $rawName ?: 'Customer ('.substr($rawPhone, -4).')',
                        'group' => 'Retail',
                        'status' => 'Active',
                        'credit_limit' => 0,
                        'current_balance' => 0,
                    ]
                );
                // If record existed but name was blank, update with the captured name
                if ($rawName && $customer->name === 'Customer ('.substr($rawPhone, -4).')' && $customer->wasRecentlyCreated === false) {
                    $customer->update(['name' => $rawName]);
                }
                $customerId = $customer->id;
            }

            $sale = Sale::create([
                'tenant_id' => $tenant->id,
                'branch_id' => $validated['branch_id'] ?? null,
                'user_id' => $user->id,
                'customer_id' => $customerId,
                'receipt_number' => $receiptNumber,
                'subtotal' => $validated['subtotal'],
                'tax_amount' => $validated['tax_amount'] ?? 0,
                'discount_amount' => $validated['discount_amount'] ?? 0,
                'total' => $validated['total'],
                'profit' => $profit,
                'payment_method' => $validated['payment_method'],
                'payment_status' => 'Completed',
                'mpesa_code' => $validated['mpesa_code'] ?? null,
                'mpesa_payer_name' => $validated['mpesa_payer_name'] ?? null,
                'customer_name' => $validated['customer_name'] ?? null,
                'customer_phone' => $validated['customer_phone'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);

            if ($mpesaIntent) {
                $mpesaIntent->update([
                    'status' => 'Completed',
                    'sale_id' => $sale->id,
                ]);
            }

            foreach ($validated['items'] as $item) {
                $unitPrice = (float) $item['unit_price'];
                $qty = (int) $item['quantity'];
                $itemTotal = $unitPrice * $qty;
                $cost = (float) ($item['cost_price'] ?? 0);

                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $item['product_id'] ?? null,
                    'product_name' => $item['product_name'],
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'cost_price' => $cost,
                    'total' => $itemTotal,
                ]);

                // Decrement stock if product exists (scoped strictly to current tenant)
                if (! empty($item['product_id'])) {
                    Product::where('tenant_id', $tenant->id)
                        ->where('id', $item['product_id'])
                        ->decrement('stock_quantity', $qty);
                }
            }

            // Enqueue store-and-forward cloud sync outbox record (MySQL -> Supabase)
            app(CloudSyncService::class)->recordChange(
                $tenant->id,
                'sale',
                (string) $sale->id,
                'create',
                [
                    'id' => $sale->id,
                    'tenant_id' => $tenant->id,
                    'branch_id' => $sale->branch_id,
                    'user_id' => $sale->user_id,
                    'receipt_number' => $sale->receipt_number,
                    'subtotal' => (float) $sale->subtotal,
                    'tax_amount' => (float) $sale->tax_amount,
                    'discount_amount' => (float) $sale->discount_amount,
                    'total' => (float) $sale->total,
                    'profit' => (float) $sale->profit,
                    'payment_method' => $sale->payment_method,
                    'payment_status' => $sale->payment_status,
                    'mpesa_code' => $sale->mpesa_code,
                    'customer_name' => $sale->customer_name,
                    'items' => $validated['items'],
                    'created_at' => $sale->created_at?->toIso8601String(),
                ]
            );
        });

        return back()->with('success', 'Sale completed successfully.');
    }
}
