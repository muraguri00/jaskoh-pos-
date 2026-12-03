<?php

namespace App\Observers;

use App\Models\ProductCategory;
use App\Services\CloudSyncService;

class ProductCategoryObserver
{
    public function created(ProductCategory $category): void
    {
        if (! $category->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $category->tenant_id,
            'product_category',
            (string) $category->id,
            'create',
            [
                'id' => $category->id,
                'tenant_id' => $category->tenant_id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'color' => $category->color,
                'icon' => $category->icon,
                'default_unit' => $category->default_unit,
                'default_tax_rate' => (float) $category->default_tax_rate,
                'is_active' => (bool) $category->is_active,
                'sort_order' => (int) $category->sort_order,
                'created_at' => $category->created_at?->toIso8601String(),
            ]
        );
    }

    public function updated(ProductCategory $category): void
    {
        if (! $category->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $category->tenant_id,
            'product_category',
            (string) $category->id,
            'update',
            [
                'id' => $category->id,
                'tenant_id' => $category->tenant_id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'color' => $category->color,
                'icon' => $category->icon,
                'default_unit' => $category->default_unit,
                'default_tax_rate' => (float) $category->default_tax_rate,
                'is_active' => (bool) $category->is_active,
                'sort_order' => (int) $category->sort_order,
            ]
        );
    }

    public function deleted(ProductCategory $category): void
    {
        if (! $category->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $category->tenant_id,
            'product_category',
            (string) $category->id,
            'delete',
            [
                'id' => $category->id,
                'tenant_id' => $category->tenant_id,
                'name' => $category->name,
            ]
        );
    }
}

