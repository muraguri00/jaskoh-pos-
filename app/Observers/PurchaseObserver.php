<?php

namespace App\Observers;

use App\Models\Purchase;
use App\Services\CloudSyncService;

class PurchaseObserver
{
    public function created(Purchase $purchase): void
    {
        if (! $purchase->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $purchase->tenant_id,
            'purchase',
            (string) $purchase->id,
            'create',
            [
                'id' => $purchase->id,
                'tenant_id' => $purchase->tenant_id,
                'user_id' => $purchase->user_id,
                'supplier_id' => $purchase->supplier_id,
                'branch_id' => $purchase->branch_id,
                'document_type' => $purchase->document_type,
                'po_number' => $purchase->po_number,
                'lpo_number' => $purchase->lpo_number,
                'order_date' => $purchase->order_date,
                'expected_date' => $purchase->expected_date,
                'items_description' => $purchase->items_description,
                'total_amount' => (float) $purchase->total_amount,
                'paid_amount' => (float) $purchase->paid_amount,
                'payment_status' => $purchase->payment_status,
                'status' => $purchase->status,
                'notes' => $purchase->notes,
                'created_at' => $purchase->created_at?->toIso8601String(),
            ]
        );
    }

    public function updated(Purchase $purchase): void
    {
        if (! $purchase->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $purchase->tenant_id,
            'purchase',
            (string) $purchase->id,
            'update',
            [
                'id' => $purchase->id,
                'tenant_id' => $purchase->tenant_id,
                'status' => $purchase->status,
                'payment_status' => $purchase->payment_status,
                'total_amount' => (float) $purchase->total_amount,
                'paid_amount' => (float) $purchase->paid_amount,
            ]
        );
    }

    public function deleted(Purchase $purchase): void
    {
        if (! $purchase->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $purchase->tenant_id,
            'purchase',
            (string) $purchase->id,
            'delete',
            [
                'id' => $purchase->id,
                'tenant_id' => $purchase->tenant_id,
            ]
        );
    }
}

