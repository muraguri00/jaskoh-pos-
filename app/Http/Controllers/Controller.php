<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Illuminate\Http\Request;

abstract class Controller
{
    protected function currentTenant(Request $request): ?Tenant
    {
        $user = $request->user();
        if ($user && $user->tenant_id && ! $user->isSuperAdmin()) {
            return $user->tenant;
        }

        return app()->bound('currentTenant') ? app('currentTenant') : $user?->tenant;
    }
}
