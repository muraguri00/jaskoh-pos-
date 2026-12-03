<?php

namespace App\Observers;

use App\Models\Supplier;
use App\Services\CloudSyncService;

class SupplierObserver
{
    public function created(Supplier $supplier): void
    {
        if (! $supplier->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $supplier->tenant_id,
            'supplier',
            (string) $supplier->id,
            'create',
            [
                'id' => $supplier->id,
                'tenant_id' => $supplier->tenant_id,
                'name' => $supplier->name,
                'contact_person' => $supplier->contact_person,
                'phone' => $supplier->phone,
                'email' => $supplier->email,
                'address' => $supplier->address,
                'notes' => $supplier->notes,
                'credit_terms' => $supplier->credit_terms,
                'tax_pin' => $supplier->tax_pin,
                'website' => $supplier->website,
                'total_purchases' => (float) $supplier->total_purchases,
                'outstanding_balance' => (float) $supplier->outstanding_balance,
                'status' => $supplier->status,
                'created_at' => $supplier->created_at?->toIso8601String(),
            ]
        );
    }

    public function updated(Supplier $supplier): void
    {
        if (! $supplier->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $supplier->tenant_id,
            'supplier',
            (string) $supplier->id,
            'update',
            [
                'id' => $supplier->id,
                'tenant_id' => $supplier->tenant_id,
                'name' => $supplier->name,
                'contact_person' => $supplier->contact_person,
                'phone' => $supplier->phone,
                'email' => $supplier->email,
                'address' => $supplier->address,
                'notes' => $supplier->notes,
                'credit_terms' => $supplier->credit_terms,
                'tax_pin' => $supplier->tax_pin,
                'website' => $supplier->website,
                'outstanding_balance' => (float) $supplier->outstanding_balance,
                'status' => $supplier->status,
            ]
        );
    }

    public function deleted(Supplier $supplier): void
    {
        if (! $supplier->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $supplier->tenant_id,
            'supplier',
            (string) $supplier->id,
            'delete',
            [
                'id' => $supplier->id,
                'tenant_id' => $supplier->tenant_id,
            ]
        );
    }
}

