<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\BarcodeLookupService;
use App\Services\CloudSyncService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $tenant = $this->currentTenant($request);
        $tenantId = $tenant?->id;

        $products = Product::where('tenant_id', $tenantId)
            ->with('branch')
            ->latest()
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku ?? 'SKU-'.$p->id,
                'barcode' => $p->barcode,
                'category' => $p->category ?? 'General',
                'cost_price' => (float) $p->cost_price,
                'selling_price' => (float) $p->selling_price,
                'stock_quantity' => (int) $p->stock_quantity,
                'reorder_level' => (int) $p->reorder_level,
                'unit' => $p->unit,
                'status' => $p->status,
                'branch_id' => $p->branch_id,
                'branch_name' => $p->branch?->name ?? 'All Branches',
            ]);

        $branches = Branch::where('tenant_id', $tenantId)->get(['id', 'name']);

        $categories = ProductCategory::where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'color', 'default_unit', 'default_tax_rate']);

        return Inertia::render('products/Index', [
            'products' => $products,
            'branches' => $branches,
            'categories' => $categories,
            'initialCategory' => $request->query('category'),
        ]);
    }

    public function inventory(Request $request): Response
    {
        $tenant = $this->currentTenant($request);
        $tenantId = $tenant?->id;

        $products = Product::where('tenant_id', $tenantId)
            ->with('branch')
            ->latest()
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku ?? 'SKU-'.$p->id,
                'barcode' => $p->barcode,
                'category' => $p->category ?? 'General',
                'cost_price' => (float) $p->cost_price,
                'selling_price' => (float) $p->selling_price,
                'stock_quantity' => (int) $p->stock_quantity,
                'reorder_level' => (int) $p->reorder_level,
                'unit' => $p->unit,
                'status' => $p->status,
                'branch_id' => $p->branch_id,
                'branch_name' => $p->branch?->name ?? 'HQ Main Store',
            ]);

        $branches = Branch::where('tenant_id', $tenantId)->get(['id', 'name']);

        return Inertia::render('inventory/Index', [
            'products' => $products,
            'branches' => $branches,
        ]);
    }

    public function samwestPrices(Request $request): JsonResponse
    {
        $tenant = $this->currentTenant($request);
        $validated = $request->validate([
            'product_ids' => ['required', 'array', 'min:1', 'max:100'],
            'product_ids.*' => ['integer'],
        ]);

        $products = Product::where('tenant_id', $tenant?->id)
            ->whereIn('id', $validated['product_ids'])
            ->get(['id', 'name', 'sku', 'barcode']);

        if ($products->isEmpty()) {
            return response()->json(['message' => 'No selected products belong to this tenant.'], 422);
        }

        try {
            $cataloguePage = Http::withHeaders(['User-Agent' => 'Mozilla/5.0'])
                ->timeout(15)
                ->get('https://samwest.co.ke/catalogue');
        } catch (ConnectionException) {
            return response()->json(['message' => 'Sam West catalogue could not be reached. Please try again shortly.'], 502);
        }

        if (! $cataloguePage->successful()) {
            return response()->json(['message' => 'Sam West catalogue is unavailable right now.'], 502);
        }

        preg_match('/<script[^>]+id=["\']catalogue-config["\'][^>]*>(.*?)<\/script>/s', $cataloguePage->body(), $configMatch);
        $config = json_decode($configMatch[1] ?? '', true);

        if (! is_array($config) || empty($config['apiToken']) || empty($config['encNonce'])) {
            return response()->json(['message' => 'Sam West catalogue configuration could not be read.'], 502);
        }

        try {
            $catalogueResponse = Http::withHeaders(['User-Agent' => 'Mozilla/5.0'])
                ->timeout(15)
                ->get('https://samwest.co.ke/api/catalogue-public', [
                    '_t' => $config['apiToken'],
                    '_n' => $config['encNonce'],
                ]);
        } catch (ConnectionException) {
            return response()->json(['message' => 'Sam West product prices could not be reached. Please try again shortly.'], 502);
        }

        if (! $catalogueResponse->successful()) {
            return response()->json(['message' => 'Sam West product prices could not be loaded.'], 502);
        }

        $catalogue = $catalogueResponse->json();
        if (isset($catalogue['d'])) {
            $encrypted = base64_decode($catalogue['d'], true);
            $key = hex2bin((string) ($config['encKey'] ?? ''));
            $decrypted = '';
            if ($encrypted !== false && $key !== false && $key !== '') {
                for ($i = 0, $length = strlen($encrypted); $i < $length; $i++) {
                    $decrypted .= chr(ord($encrypted[$i]) ^ ord($key[$i % strlen($key)]));
                }
            }
            $catalogue = json_decode($decrypted, true);
        }

        $items = collect($catalogue['items'] ?? []);
        $normalise = static fn (?string $value): string => preg_replace('/[^a-z0-9]+/', '', strtolower(trim((string) $value))) ?? '';
        $tokens = static fn (?string $value): array => array_values(array_filter(
            preg_split('/[^a-z0-9]+/i', strtolower(trim((string) $value))) ?: [],
            static fn (string $token): bool => strlen($token) > 1,
        ));
        $results = $products->map(function (Product $product) use ($items, $normalise, $tokens) {
            $productName = $normalise($product->name);
            $productSku = $normalise($product->sku);
            $match = $items->first(function (array $item) use ($productName, $productSku, $normalise) {
                return ($productSku !== '' && $normalise($item['item_no'] ?? '') === $productSku)
                    || ($productName !== '' && $normalise($item['description'] ?? '') === $productName);
            });

            // Catalogue descriptions do not always use the same brand, pack-size,
            // or word order as a tenant's product name. Use the closest token
            // match when an exact SKU/name match is unavailable.
            if (! $match) {
                $productTokens = $tokens($product->name);
                $bestScore = 0;
                $items->each(function (array $item) use (&$match, &$bestScore, $productTokens, $tokens) {
                    $catalogueTokens = $tokens($item['description'] ?? '');
                    if (count($productTokens) < 2 || count($catalogueTokens) === 0) {
                        return;
                    }

                    $overlap = count(array_intersect($productTokens, $catalogueTokens));
                    $coverage = $overlap / count($productTokens);
                    $specificity = $overlap / count($catalogueTokens);
                    $score = ($coverage * 0.75) + ($specificity * 0.25);

                    if ($score >= 0.55 && $score > $bestScore) {
                        $bestScore = $score;
                        $match = $item;
                    }
                });
            }

            $packQuantity = $match ? max(1, (float) ($match['num_in_sale'] ?? 1)) : null;
            $cataloguePrice = $match ? (float) ($match['sm_price'] ?? 0) * $packQuantity : null;

            return [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'price' => $cataloguePrice,
                'price_basis' => $match
                    ? ($packQuantity > 1 ? 'Wholesale pack' : 'Retail/base unit')
                    : null,
                'price_unit' => $match['sale_uom'] ?? $match['uom'] ?? $match['base_uom'] ?? null,
                'base_unit' => $match['base_uom'] ?? null,
                'pack_quantity' => $packQuantity,
                'catalogue_name' => $match['description'] ?? null,
                'item_no' => $match['item_no'] ?? null,
                'catalogue_url' => 'https://samwest.co.ke/catalogue',
            ];
        })->values();

        return response()->json([
            'source' => 'Sam West Distributors catalogue',
            'fetched_at' => now()->toIso8601String(),
            'results' => $results,
        ]);
    }

    public function barcodeLookup(Request $request, BarcodeLookupService $lookupService): JsonResponse
    {
        $barcode = $request->query('barcode');
        if (! $barcode || strlen(trim($barcode)) < 3) {
            return response()->json(['found' => false, 'message' => 'Invalid barcode']);
        }

        $tenant = $this->currentTenant($request);
        $result = $lookupService->lookup(trim($barcode), $tenant?->id);

        return response()->json($result);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->currentTenant($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'sku' => 'nullable|string|max:100',
            'barcode' => 'nullable|string|max:100',
            'category' => 'nullable|string|max:100',
            'cost_price' => 'required|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
            'stock_quantity' => 'nullable|integer|min:0',
            'reorder_level' => 'nullable|integer|min:0',
            'unit' => 'nullable|string|max:50',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        Product::create([
            ...$validated,
            'tenant_id' => $tenant->id,
            'status' => 'Active',
        ]);

        app(CloudSyncService::class)->recordChange(
            $tenant->id,
            'product',
            (string) $product->id,
            'create',
            [
                'id' => $product->id,
                'tenant_id' => $tenant->id,
                'name' => $validated['name'],
                'sku' => $validated['sku'] ?? null,
                'barcode' => $validated['barcode'] ?? null,
                'category' => $validated['category'] ?? null,
                'cost_price' => (float) $validated['cost_price'],
                'selling_price' => (float) $validated['selling_price'],
                'stock_quantity' => (int) ($validated['stock_quantity'] ?? 0),
                'reorder_level' => (int) ($validated['reorder_level'] ?? 0),
                'unit' => $validated['unit'] ?? 'Piece',
                'branch_id' => $validated['branch_id'] ?? null,
                'status' => 'Active',
            ]
        );

        if (! empty($validated['barcode']) && ! empty($validated['name'])) {
            app(BarcodeLookupService::class)->remember($validated['barcode'], [
                'name' => $validated['name'],
                'category' => $validated['category'] ?? 'General',
                'source' => 'pos_catalog',
            ], $tenant->id);
        }

        return back()->with('success', "Product \"{$validated['name']}\" created.");
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($product->tenant_id === $tenant->id, 403);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'sku' => 'nullable|string|max:100',
            'barcode' => 'nullable|string|max:100',
            'category' => 'nullable|string|max:100',
            'cost_price' => 'sometimes|numeric|min:0',
            'selling_price' => 'sometimes|numeric|min:0',
            'stock_quantity' => 'sometimes|integer|min:0',
            'reorder_level' => 'sometimes|integer|min:0',
            'unit' => 'nullable|string|max:50',
            'status' => 'sometimes|string',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        $product->update($validated);

        app(CloudSyncService::class)->recordChange(
            $tenant->id,
            'product',
            (string) $product->id,
            'update',
            [
                'id' => $product->id,
                'tenant_id' => $tenant->id,
                'name' => $validated['name'] ?? $product->name,
                'sku' => $validated['sku'] ?? $product->sku,
                'barcode' => $validated['barcode'] ?? $product->barcode,
                'category' => $validated['category'] ?? $product->category,
                'cost_price' => $validated['cost_price'] !== null ? (float) $validated['cost_price'] : (float) $product->cost_price,
                'selling_price' => $validated['selling_price'] !== null ? (float) $validated['selling_price'] : (float) $product->selling_price,
                'stock_quantity' => $validated['stock_quantity'] !== null ? (int) $validated['stock_quantity'] : (int) $product->stock_quantity,
                'reorder_level' => $validated['reorder_level'] !== null ? (int) $validated['reorder_level'] : (int) $product->reorder_level,
                'unit' => $validated['unit'] ?? $product->unit,
                'branch_id' => $validated['branch_id'] ?? $product->branch_id,
                'status' => $validated['status'] ?? $product->status,
            ]
        );

        $barcodeToRemember = $validated['barcode'] ?? $product->barcode;
        $nameToRemember = $validated['name'] ?? $product->name;
        if (! empty($barcodeToRemember) && ! empty($nameToRemember)) {
            app(BarcodeLookupService::class)->remember($barcodeToRemember, [
                'name' => $nameToRemember,
                'category' => $validated['category'] ?? $product->category ?? 'General',
                'source' => 'pos_catalog',
            ], $tenant->id);
        }

        return back()->with('success', "Product \"{$product->name}\" updated.");
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($product->tenant_id === $tenant->id, 403);

        $name = $product->name;
        $product->delete();

        app(CloudSyncService::class)->recordChange(
            $tenant->id,
            'product',
            (string) $product->id,
            'delete',
            [
                'id' => $product->id,
                'tenant_id' => $tenant->id,
                'name' => $name,
            ]
        );

        return back()->with('success', "Product \"{$name}\" deleted.");
    }

    public function adjustStock(Request $request): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($tenant, 403);

        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'change' => 'required|integer',
            'reason' => 'required|string|max:255',
            'notes' => 'nullable|string|max:500',
        ]);

        $product = Product::where('tenant_id', $tenant->id)->findOrFail($validated['product_id']);
        $newStock = max(0, $product->stock_quantity + (int) $validated['change']);
        $product->update(['stock_quantity' => $newStock]);

        return back()->with('success', "Stock for \"{$product->name}\" updated to {$newStock} units ({$validated['reason']}).");
    }

    public function transferStock(Request $request): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($tenant, 403);

        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'from_branch' => 'nullable|string|max:255',
            'to_branch' => 'required|string|max:255',
            'quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string|max:500',
        ]);

        $product = Product::where('tenant_id', $tenant->id)->findOrFail($validated['product_id']);
        if ($product->stock_quantity < $validated['quantity']) {
            return back()->with('error', "Insufficient stock for transfer. Available: {$product->stock_quantity} units.");
        }

        DB::transaction(function () use ($tenant, $product, $validated) {
            $product->decrement('stock_quantity', $validated['quantity']);

            // Resolve destination branch under current tenant
            $destBranch = Branch::where('tenant_id', $tenant->id)
                ->where(function ($q) use ($validated) {
                    $q->where('id', $validated['to_branch'])
                        ->orWhere('name', $validated['to_branch']);
                })->first();

            if ($destBranch) {
                // Find or create matching product in destination branch
                $destProduct = Product::where('tenant_id', $tenant->id)
                    ->where('branch_id', $destBranch->id)
                    ->where(function ($q) use ($product) {
                        if (! empty($product->barcode)) {
                            $q->where('barcode', $product->barcode);
                        } elseif (! empty($product->sku)) {
                            $q->where('sku', $product->sku);
                        } else {
                            $q->where('name', $product->name);
                        }
                    })->first();

                if ($destProduct) {
                    $destProduct->increment('stock_quantity', $validated['quantity']);
                } else {
                    Product::create([
                        'tenant_id' => $tenant->id,
                        'branch_id' => $destBranch->id,
                        'name' => $product->name,
                        'sku' => $product->sku,
                        'barcode' => $product->barcode,
                        'category' => $product->category,
                        'cost_price' => $product->cost_price,
                        'selling_price' => $product->selling_price,
                        'stock_quantity' => $validated['quantity'],
                        'reorder_level' => $product->reorder_level,
                        'unit' => $product->unit,
                        'status' => 'Active',
                    ]);
                }
            }
        });

        return back()->with('success', "Dispatched {$validated['quantity']} units of \"{$product->name}\" to {$validated['to_branch']}.");
    }

    public function import(Request $request): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($tenant, 403);
        $tenantId = (int) ($request->user()?->tenant_id ?? $tenant->id);

        $validated = $request->validate([
            'products' => 'required|array|min:1',
            'products.*.name' => 'required|string|max:255',
            'products.*.sku' => 'nullable|string|max:100',
            'products.*.barcode' => 'nullable|string|max:100',
            'products.*.category' => 'nullable|string|max:100',
            'products.*.cost_price' => 'nullable|numeric|min:0',
            'products.*.selling_price' => 'required|numeric|min:0',
            'products.*.stock_quantity' => 'nullable|integer|min:0',
            'products.*.reorder_level' => 'nullable|integer|min:0',
            'products.*.unit' => 'nullable|string|max:50',
            'update_existing' => 'nullable|boolean',
        ]);

        $importedCount = 0;
        $updatedCount = 0;
        $updateExisting = $validated['update_existing'] ?? true;

        foreach ($validated['products'] as $item) {
            $name = trim($item['name']);
            if (empty($name)) {
                continue;
            }

            $sku = ! empty($item['sku']) ? trim((string) $item['sku']) : null;
            $barcode = ! empty($item['barcode']) ? trim((string) $item['barcode']) : null;

            // Search for existing product by SKU, Barcode, or case-insensitive Name within this tenant
            $existing = null;
            if ($sku) {
                $existing = Product::where('tenant_id', $tenantId)->where('sku', $sku)->first();
            }
            if (! $existing && $barcode) {
                $existing = Product::where('tenant_id', $tenantId)->where('barcode', $barcode)->first();
            }
            if (! $existing) {
                $existing = Product::where('tenant_id', $tenantId)->whereRaw('LOWER(name) = ?', [strtolower($name)])->first();
            }

            $costPrice = isset($item['cost_price']) && is_numeric($item['cost_price']) ? (float) $item['cost_price'] : 0;
            $sellingPrice = isset($item['selling_price']) && is_numeric($item['selling_price']) ? (float) $item['selling_price'] : 0;
            $stockQty = isset($item['stock_quantity']) && is_numeric($item['stock_quantity']) ? (int) $item['stock_quantity'] : 0;
            $reorderLevel = isset($item['reorder_level']) && is_numeric($item['reorder_level']) ? (int) $item['reorder_level'] : 5;
            $category = ! empty($item['category']) ? trim((string) $item['category']) : 'General';
            $unit = ! empty($item['unit']) ? trim((string) $item['unit']) : 'Piece';

            if ($existing) {
                if ($updateExisting) {
                    $existing->update([
                        'name' => $name,
                        'category' => $category,
                        'cost_price' => $costPrice > 0 ? $costPrice : $existing->cost_price,
                        'selling_price' => $sellingPrice > 0 ? $sellingPrice : $existing->selling_price,
                        'stock_quantity' => $stockQty > 0 ? $stockQty : $existing->stock_quantity,
                        'reorder_level' => $reorderLevel,
                        'unit' => $unit,
                        'barcode' => $barcode ?? $existing->barcode,
                        'sku' => $sku ?? $existing->sku,
                    ]);
                    $updatedCount++;
                }
            } else {
                if (! $sku) {
                    $prefix = strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $category ?: 'GEN'), 0, 3));
                    if (strlen($prefix) < 3) {
                        $prefix = 'PRD';
                    }
                    $count = Product::where('tenant_id', $tenantId)->count() + 1;
                    $sku = $prefix.'-'.str_pad((string) $count, 4, '0', STR_PAD_LEFT);
                }

                Product::create([
                    'tenant_id' => $tenantId,
                    'name' => $name,
                    'sku' => $sku,
                    'barcode' => $barcode,
                    'category' => $category,
                    'cost_price' => $costPrice,
                    'selling_price' => $sellingPrice,
                    'stock_quantity' => $stockQty,
                    'reorder_level' => $reorderLevel,
                    'unit' => $unit,
                    'status' => 'Active',
                ]);
                $importedCount++;
            }
        }

        $msg = "Imported {$importedCount} new products".($updatedCount > 0 ? " and updated {$updatedCount} existing products." : '.');

        return back()->with('success', $msg);
    }
}
