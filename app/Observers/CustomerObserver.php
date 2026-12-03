<?php

namespace App\Observers;

use App\Models\Customer;
use App\Services\CloudSyncService;

class CustomerObserver
{
    public function created(Customer $customer): void
    {
        if (! $customer->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $customer->tenant_id,
            'customer',
            (string) $customer->id,
            'create',
            [
                'id' => $customer->id,
                'tenant_id' => $customer->tenant_id,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'group' => $customer->group,
                'credit_limit' => (float) $customer->credit_limit,
                'current_balance' => (float) $customer->current_balance,
                'status' => $customer->status,
                'notes' => $customer->notes,
                'created_at' => $customer->created_at?->toIso8601String(),
            ]
        );
    }

    public function updated(Customer $customer): void
    {
        if (! $customer->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $customer->tenant_id,
            'customer',
            (string) $customer->id,
            'update',
            [
                'id' => $customer->id,
                'tenant_id' => $customer->tenant_id,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'group' => $customer->group,
                'credit_limit' => (float) $customer->credit_limit,
                'current_balance' => (float) $customer->current_balance,
                'status' => $customer->status,
                'notes' => $customer->notes,
            ]
        );
    }

    public function deleted(Customer $customer): void
    {
        if (! $customer->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $customer->tenant_id,
            'customer',
            (string) $customer->id,
            'delete',
            [
                'id' => $customer->id,
                'tenant_id' => $customer->tenant_id,
            ]
        );
    }
}

