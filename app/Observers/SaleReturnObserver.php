<?php

namespace App\Observers;

use App\Models\SaleReturn;
use App\Services\CloudSyncService;

class SaleReturnObserver
{
    public function created(SaleReturn $return): void
    {
        if (! $return->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $return->tenant_id,
            'sale_return',
            (string) $return->id,
            'create',
            [
                'id' => $return->id,
                'tenant_id' => $return->tenant_id,
                'sale_id' => $return->sale_id,
                'sale_item_id' => $return->sale_item_id,
                'product_id' => $return->product_id,
                'user_id' => $return->user_id,
                'return_number' => $return->return_number,
                'customer_name' => $return->customer_name,
                'product_name' => $return->product_name,
                'quantity' => (int) $return->quantity,
                'unit_price' => (float) $return->unit_price,
                'refund_amount' => (float) $return->refund_amount,
                'refund_method' => $return->refund_method,
                'reason' => $return->reason,
                'restock' => (bool) $return->restock,
                'status' => $return->status,
                'notes' => $return->notes,
                'created_at' => $return->created_at?->toIso8601String(),
            ]
        );
    }

    public function updated(SaleReturn $return): void
    {
        if (! $return->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $return->tenant_id,
            'sale_return',
            (string) $return->id,
            'update',
            [
                'id' => $return->id,
                'tenant_id' => $return->tenant_id,
                'status' => $return->status,
                'refund_amount' => (float) $return->refund_amount,
            ]
        );
    }

    public function deleted(SaleReturn $return): void
    {
        if (! $return->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $return->tenant_id,
            'sale_return',
            (string) $return->id,
            'delete',
            [
                'id' => $return->id,
                'tenant_id' => $return->tenant_id,
            ]
        );
    }
}

