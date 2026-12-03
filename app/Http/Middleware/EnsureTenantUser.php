<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantUser
{
    /**
     * Ensure the authenticated user belongs to a tenant.
     * Super admins accessing tenant routes are redirected to their console.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        if ($user->isSuperAdmin()) {
            abort(404);
        }

        // If user has no tenant assigned yet, only allow in testing/local by creating an isolated sandbox
        if (! $user->tenant_id || ! $user->tenant) {
            if (app()->environment('testing', 'local')) {
                $defaultTenant = Tenant::where('is_demo', true)->first()
                    ?? Tenant::firstOrCreate(
                        ['slug' => 'sandbox-trial'],
                        [
                            'name' => 'Sandbox Trial Store',
                            'business_type' => 'General Trade',
                            'plan' => 'Basic',
                            'status' => 'Active',
                            'is_demo' => true,
                        ]
                    );

                $user->update([
                    'tenant_id' => $defaultTenant->id,
                    'role' => $user->role ?: 'Owner',
                ]);
                $user->load('tenant');
            } else {
                Auth::guard('web')->logout();

                return redirect()->route('login')->withErrors([
                    'email' => 'Your account is not assigned to an active business workspace. Please contact support or your system administrator.',
                ]);
            }
        }

        if ($user->tenant && $user->tenant->isSuspended()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Your tenant account has been suspended. Please contact support.',
            ]);
        }

        // Cross-subdomain security check: ensure user belongs to active subdomain tenant
        if (app()->bound('currentTenant')) {
            $activeTenant = app('currentTenant');
            if ((int) $user->tenant_id !== (int) $activeTenant->id) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors([
                    'email' => "Your account is not registered under {$activeTenant->name}.",
                ]);
            }
        }

        return $next($request);
    }
}
