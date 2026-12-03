<?php

namespace App\Observers;

use App\Models\User;
use App\Services\CloudSyncService;

class UserObserver
{
    public function created(User $user): void
    {
        if (! $user->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $user->tenant_id,
            'user',
            (string) $user->id,
            'create',
            [
                'id' => $user->id,
                'tenant_id' => $user->tenant_id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'phone' => $user->phone,
                'status' => $user->status,
                'is_super_admin' => (bool) $user->is_super_admin,
                'created_at' => $user->created_at?->toIso8601String(),
            ]
        );
    }

    public function updated(User $user): void
    {
        if (! $user->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $user->tenant_id,
            'user',
            (string) $user->id,
            'update',
            [
                'id' => $user->id,
                'tenant_id' => $user->tenant_id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'phone' => $user->phone,
                'status' => $user->status,
            ]
        );
    }

    public function deleted(User $user): void
    {
        if (! $user->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $user->tenant_id,
            'user',
            (string) $user->id,
            'delete',
            [
                'id' => $user->id,
                'tenant_id' => $user->tenant_id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
            ]
        );
    }
}

