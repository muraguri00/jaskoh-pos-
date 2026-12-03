<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Branch;
use App\Models\ClockSession;
use App\Models\Tenant;
use App\Models\User;
use App\Services\DemoDatabaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Show the login page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     * Tenant users → /dashboard; platform admin accounts cannot use tenant login.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $user = Auth::user();

        // Super Admin credentials must only be used on the secret Super Admin gateway
        if ($user->isSuperAdmin()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'This account cannot sign in through the tenant login page.',
            ]);
        }

        // ── Demo / subscription expiry gate ──────────────────────────────────
        // Load the tenant and check whether their account has lapsed.
        $tenant = Tenant::find($user->tenant_id);
        if ($tenant) {
            $isStatusExpired = in_array($tenant->status, ['Expired', 'Suspended', 'Inactive']);
            $isBillingLapsed = $tenant->next_billing_date && $tenant->next_billing_date->isPast();

            if ($isStatusExpired || $isBillingLapsed) {
                // Log the user back out — they must not be allowed in.
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                throw ValidationException::withMessages([
                    'account_expired' => 'Your demo account has expired.',
                ]);
            }
        }

        $demoAccess = null;
        if ($tenant?->is_demo && str_starts_with($user->email, 'demo-')) {
            $demoAccess = Cache::get('demo-access:'.$tenant->slug.':'.hash('sha256', $user->email));
            if (
                ! is_array($demoAccess)
                || ! is_string($demoAccess['expires_at'] ?? null)
                || now()->greaterThanOrEqualTo($demoAccess['expires_at'])
            ) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                throw ValidationException::withMessages([
                    'account_expired' => 'Your demo account has expired. Verify your email again to request a new demo.',
                ]);
            }
        }
        // ─────────────────────────────────────────────────────────────────────

        $request->session()->regenerate();

        if ($tenant) {
            $request->session()->put('active_tenant_id', $tenant->id);
            $request->session()->put('active_tenant_slug', $tenant->slug);
            app()->instance('currentTenant', $tenant);
            $request->attributes->set('tenant', $tenant);

            if ($tenant->is_demo) {
                $days = (int) ($demoAccess['days'] ?? 7);
                $request->session()->put('demo_session', [
                    'is_demo' => true,
                    'days' => $days,
                    'expires_at' => $demoAccess['expires_at'] ?? now()->addDays($days)->toIso8601String(),
                    'tenant_slug' => $tenant->slug,
                    'tenant_name' => "[DEMO] {$tenant->name}",
                    'role' => $user->role,
                    'persona' => $user->role,
                ]);
            }
        }

        if ($tenant && ! $user->isSuperAdmin()) {
            $this->recordClockIn($user, $tenant);
        }

        // Cashiers open POS terminal by default
        if ($user->role === 'Cashier') {
            return redirect()->intended(route('pos', absolute: false));
        }

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Authenticate directly into one of the two supported demo business accounts.
     */
    public function demoLogin(Request $request): RedirectResponse
    {
        $verifiedAt = $request->session()->get('demo_email_verified_at');
        $verifiedEmail = $request->session()->get('demo_verified_email');
        $demoAccess = $request->session()->get('demo_access');
        if (
            ! is_int($verifiedAt)
            || ! is_string($verifiedEmail)
            || $verifiedEmail === ''
            || ! is_array($demoAccess)
            || $verifiedAt > now()->timestamp
            || now()->timestamp - $verifiedAt > 1800
        ) {
            abort(403, 'Verify your email from the welcome page before accessing a demo.');
        }

        // A demo launch must always replace any existing platform-admin session.
        // This is especially important when the visitor is currently signed in
        // to the Super Admin console in the same browser.
        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->put([
                'demo_email_verified_at' => $verifiedAt,
                'demo_verified_email' => $verifiedEmail,
                'demo_access' => $demoAccess,
            ]);
        }

        $rawTenant = $request->input('tenant') ?: $request->query('tenant');
        if (is_array($rawTenant)) {
            $rawTenant = $rawTenant['slug'] ?? 'nairobi-fresh-mart';
        }
        $tenantSlug = is_string($rawTenant) && trim($rawTenant) !== '' ? strtolower(trim($rawTenant)) : 'nairobi-fresh-mart';

        $rawRole = $request->input('role') ?: $request->query('role');
        if (is_array($rawRole)) {
            $rawRole = $rawRole['id'] ?? 'Cashier';
        }
        $role = is_string($rawRole) && trim($rawRole) !== '' ? trim($rawRole) : 'Cashier';

        // Data mode: 'mock' (pre-seeded sample data) or 'own' (clean slate, 0 mock records)
        $rawMode = $request->input('data_mode') ?: $request->query('data_mode', 'mock');
        $dataMode = in_array($rawMode, ['mock', 'own', 'no_mock', 'clean']) ? $rawMode : 'mock';
        $isCleanMode = in_array($dataMode, ['own', 'no_mock', 'clean']);

        // STRICT SECURITY GATE: If a real commercial tenant slug is requested, reject immediately
        $requestedTenant = Tenant::where('slug', $tenantSlug)->first();
        if ($requestedTenant && ! $requestedTenant->is_demo) {
            abort(403, 'Unauthorized access. Live production merchant accounts cannot be accessed via demo login.');
        }

        // Resolve isolated tenant slug based on business type and data mode
        if (str_contains($tenantSlug, 'metro') || str_contains($tenantSlug, 'wholesale')) {
            $effectiveSlug = $isCleanMode ? 'metro-wholesale-clean' : 'metro-wholesale-retail';
        } elseif (str_contains($tenantSlug, 'nairobi') || str_contains($tenantSlug, 'fresh') || $tenantSlug === '') {
            $effectiveSlug = $isCleanMode ? 'nairobi-fresh-clean' : 'nairobi-fresh-mart';
        } else {
            // Any other requested slug that is not a recognized demo
            abort(403, 'Unauthorized access. Only official demo sandboxes can be accessed via demo login.');
        }

        $days = (int) ($request->input('days') ?: $request->query('days', 7));
        if ($days < 1) {
            $days = 7;
        }
        $sessionDataMode = $isCleanMode ? 'own' : 'mock';
        if (
            ! is_array($demoAccess)
            || ($demoAccess['tenant_slug'] ?? null) !== $effectiveSlug
            || ($demoAccess['role'] ?? null) !== $role
            || ($demoAccess['data_mode'] ?? null) !== $sessionDataMode
            || (int) ($demoAccess['days'] ?? 0) !== $days
            || ! is_string($demoAccess['login_email'] ?? null)
            || ! is_string($demoAccess['expires_at'] ?? null)
            || now()->greaterThanOrEqualTo($demoAccess['expires_at'])
        ) {
            abort(403, 'Your demo access details have expired or changed. Please verify your email again.');
        }

        $tenant = Tenant::where('slug', $effectiveSlug)->first();
        if (! $tenant) {
            // Auto-create MySQL tenant record for demo routing/lookup.
            // Actual user/business data lives in the isolated SQLite database.
            $isMetro = str_contains($effectiveSlug, 'metro');
            $demoName = ucfirst(str_replace(['-', '_'], ' ', $effectiveSlug));
            $tenant = Tenant::create([
                'name' => $demoName,
                'slug' => $effectiveSlug,
                'email' => "demo@{$effectiveSlug}.example.invalid",
                'business_type' => $isMetro ? 'Wholesale' : 'Supermarket',
                'kra_pin' => 'DEMO-' . strtoupper($effectiveSlug),
                'plan' => $isMetro ? 'Pro' : 'Enterprise',
                'status' => 'Active',
                'is_demo' => true,
                'enabled_modules' => $isMetro
                    ? ['pos', 'sales', 'products', 'inventory', 'purchases', 'customers', 'suppliers', 'expenses', 'reports', 'users', 'settings']
                    : ['pos', 'sales', 'products', 'inventory', 'purchases', 'customers', 'suppliers', 'expenses', 'reports', 'users', 'settings', 'branches'],
                'storage_quota_mb' => $isMetro ? 5120 : 10240,
                'monthly_revenue' => 0,
                'next_billing_date' => now()->addMonth(),
                'device_policy' => 'single_device',
                'network_policy' => 'wifi_required',
                'settings' => [
                    'timezone' => 'Africa/Nairobi',
                    'currency' => 'KES',
                    'language' => 'en',
                    'receipt_footer' => 'Thank you for shopping at '.$demoName.'!',
                ],
            ]);
        }

        if (! $tenant->is_demo) {
            abort(403, 'Unauthorized access. Live production merchant accounts cannot be accessed via demo login.');
        }

        // ── Switch to the demo SQLite BEFORE looking up users ────────────────
        // This is critical: user IDs in the SQLite file differ from MySQL.
        // Auth::login() stores the user ID in the session; on subsequent requests
        // the middleware switches back to this same SQLite, so the ID must match.
        DemoDatabaseService::switchTo($tenant);
        app()->instance('currentTenant', $tenant);
        $request->attributes->set('tenant', $tenant);
        // ─────────────────────────────────────────────────────────────────────

        // Resolve the per-verified-email account so credentials and selected role match.
        $user = User::where('tenant_id', $tenant->id)
            ->where('email', $demoAccess['login_email'])
            ->first();
        if (! $user || $user->role !== $role) {
            abort(403, 'The verified demo account is no longer available. Please request a new demo.');
        }

        $expiresAt = Carbon::parse($demoAccess['expires_at']);

        Auth::login($user, true);
        $request->session()->regenerate();

        // Ensure current active tenant slug is bound for domainless local environments
        $request->session()->put('active_tenant_id', $tenant->id);
        $request->session()->put('active_tenant_slug', $tenant->slug);

        $request->session()->put('demo_session', [
            'is_demo' => true,
            'days' => $days,
            'expires_at' => $expiresAt->toIso8601String(),
            'tenant_slug' => $tenant->slug,
            'tenant_name' => "[DEMO] {$tenant->name}",
            'data_mode' => $sessionDataMode,
            'role' => $user->role,
            'persona' => $user->role,
        ]);

        if ($tenant && ! $user->isSuperAdmin()) {
            $this->recordClockIn($user, $tenant);
        }

        // Redirect directly to POS register for Cashier role, or dashboard for others
        if ($user->role === 'Cashier' || strtolower($role) === 'cashier') {
            return redirect()->route('pos', ['tenant' => $tenant->slug]);
        }

        return redirect()->route('dashboard', ['tenant' => $tenant->slug]);
    }

    /**
     * Destroy an authenticated session.
     * Tenant users and staff are redirected to their tenant's login page.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user?->tenant
            ?? (app()->bound('currentTenant') ? app('currentTenant') : null);

        if (! $tenant && $request->hasSession() && $request->session()->has('active_tenant_slug')) {
            $tenant = Tenant::where('slug', $request->session()->get('active_tenant_slug'))->first();
        }

        $redirectUrl = '/';
        if ($tenant && ! $tenant->is_demo) {
            $redirectUrl = $tenant->getSubdomainUrl('/login');
        }

        if ($user && $tenant && ! $user->isSuperAdmin()) {
            $this->recordClockOut($user, $tenant);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($tenant && ! $tenant->is_demo) {
            $request->session()->put('active_tenant_slug', $tenant->slug);
            $request->session()->put('active_tenant_id', $tenant->id);
        }

        return redirect()->away($redirectUrl);
    }

    /**
     * Automatically record clock-in time upon login.
     */
    protected function recordClockIn(User $user, Tenant $tenant): void
    {
        $existing = ClockSession::where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->where('status', 'Active')
            ->first();

        if (! $existing) {
            ClockSession::create([
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'branch_id' => Branch::where('tenant_id', $tenant->id)->value('id'),
                'clocked_in_at' => now(),
                'status' => 'Active',
            ]);
        }

        $settings = $tenant->settings ?? [];
        if (! empty($settings['duty_roster'])) {
            $updated = false;
            foreach ($settings['duty_roster'] as &$entry) {
                if ((string) ($entry['staffId'] ?? '') === (string) $user->id) {
                    $entry['status'] = 'Clocked In';
                    $entry['clockedInAt'] = now()->format('h:i A');
                    $updated = true;
                }
            }
            if ($updated) {
                $tenant->update(['settings' => $settings]);
            }
        }
    }

    /**
     * Automatically record clock-out time upon logout.
     */
    protected function recordClockOut(User $user, Tenant $tenant): void
    {
        $active = ClockSession::where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->where('status', 'Active')
            ->latest()
            ->first();

        if ($active) {
            $active->update([
                'clocked_out_at' => now(),
                'status' => 'Completed',
            ]);
        }

        $settings = $tenant->settings ?? [];
        if (! empty($settings['duty_roster'])) {
            $updated = false;
            foreach ($settings['duty_roster'] as &$entry) {
                if ((string) ($entry['staffId'] ?? '') === (string) $user->id && ($entry['status'] ?? '') === 'Clocked In') {
                    $entry['status'] = 'Completed';
                    $entry['clockedOutAt'] = now()->format('h:i A');
                    $updated = true;
                }
            }
            if ($updated) {
                $tenant->update(['settings' => $settings]);
            }
        }
    }
}
