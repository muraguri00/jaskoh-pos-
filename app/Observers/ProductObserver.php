<?php

namespace App\Observers;

use App\Models\Product;
use App\Services\CloudSyncService;

class ProductObserver
{
    public function created(Product $product): void
    {
        if (! $product->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $product->tenant_id,
            'product',
            (string) $product->id,
            'create',
            [
                'id' => $product->id,
                'tenant_id' => $product->tenant_id,
                'name' => $product->name,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'category' => $product->category,
                'cost_price' => (float) $product->cost_price,
                'selling_price' => (float) $product->selling_price,
                'stock_quantity' => (int) $product->stock_quantity,
                'reorder_level' => (int) $product->reorder_level,
                'unit' => $product->unit,
                'branch_id' => $product->branch_id,
                'status' => $product->status,
                'created_at' => $product->created_at?->toIso8601String(),
            ]
        );
    }

    public function updated(Product $product): void
    {
        if (! $product->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $product->tenant_id,
            'product',
            (string) $product->id,
            'update',
            [
                'id' => $product->id,
                'tenant_id' => $product->tenant_id,
                'name' => $product->name,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'category' => $product->category,
                'cost_price' => (float) $product->cost_price,
                'selling_price' => (float) $product->selling_price,
                'stock_quantity' => (int) $product->stock_quantity,
                'reorder_level' => (int) $product->reorder_level,
                'unit' => $product->unit,
                'branch_id' => $product->branch_id,
                'status' => $product->status,
            ]
        );
    }

    public function deleted(Product $product): void
    {
        if (! $product->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $product->tenant_id,
            'product',
            (string) $product->id,
            'delete',
            [
                'id' => $product->id,
                'tenant_id' => $product->tenant_id,
                'name' => $product->name,
            ]
        );
    }
}

