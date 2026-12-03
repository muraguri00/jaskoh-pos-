<?php

namespace App\Observers;

use App\Models\Sale;
use App\Services\CloudSyncService;

class SaleObserver
{
    public function created(Sale $sale): void
    {
        if (! $sale->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $sale->tenant_id,
            'sale',
            (string) $sale->id,
            'create',
            [
                'id' => $sale->id,
                'tenant_id' => $sale->tenant_id,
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
                'items' => $sale->items,
                'created_at' => $sale->created_at?->toIso8601String(),
            ]
        );
    }

    public function updated(Sale $sale): void
    {
        if (! $sale->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $sale->tenant_id,
            'sale',
            (string) $sale->id,
            'update',
            [
                'id' => $sale->id,
                'tenant_id' => $sale->tenant_id,
                'branch_id' => $sale->branch_id,
                'total' => (float) $sale->total,
                'payment_status' => $sale->payment_status,
                'status' => $sale->status,
            ]
        );
    }

    public function deleted(Sale $sale): void
    {
        if (! $sale->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $sale->tenant_id,
            'sale',
            (string) $sale->id,
            'delete',
            [
                'id' => $sale->id,
                'tenant_id' => $sale->tenant_id,
            ]
        );
    }
}

