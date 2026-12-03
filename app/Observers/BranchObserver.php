<?php

namespace App\Observers;

use App\Models\Branch;
use App\Services\CloudSyncService;

class BranchObserver
{
    public function created(Branch $branch): void
    {
        if (! $branch->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $branch->tenant_id,
            'branch',
            (string) $branch->id,
            'create',
            [
                'id' => $branch->id,
                'tenant_id' => $branch->tenant_id,
                'name' => $branch->name,
                'code' => $branch->code,
                'type' => $branch->type,
                'location' => $branch->location,
                'phone' => $branch->phone,
                'manager' => $branch->manager,
                'operating_hours' => $branch->operating_hours,
                'wifi_ssid' => $branch->wifi_ssid,
                'is_main' => (bool) $branch->is_main,
                'status' => $branch->status,
                'created_at' => $branch->created_at?->toIso8601String(),
            ]
        );
    }

    public function updated(Branch $branch): void
    {
        if (! $branch->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $branch->tenant_id,
            'branch',
            (string) $branch->id,
            'update',
            [
                'id' => $branch->id,
                'tenant_id' => $branch->tenant_id,
                'name' => $branch->name,
                'code' => $branch->code,
                'type' => $branch->type,
                'location' => $branch->location,
                'phone' => $branch->phone,
                'manager' => $branch->manager,
                'operating_hours' => $branch->operating_hours,
                'wifi_ssid' => $branch->wifi_ssid,
                'status' => $branch->status,
                'is_main' => (bool) $branch->is_main,
            ]
        );
    }

    public function deleted(Branch $branch): void
    {
        if (! $branch->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $branch->tenant_id,
            'branch',
            (string) $branch->id,
            'delete',
            [
                'id' => $branch->id,
                'tenant_id' => $branch->tenant_id,
                'name' => $branch->name,
            ]
        );
    }
}

