<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Services\CloudSyncService;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        // Only business owners or users with settings view permission can view store-level settings
        if ($user && $user->role !== 'Owner' && ! $user->canAccessModule('settings', 'view')) {
            return redirect()->route('profile.edit');
        }

        $tenant = $this->currentTenant($request);
        $logoPath = $tenant->settings['logo_path'] ?? null;
        $isDemo = $tenant->isDemo() || (bool) $request->session()->get('demo_session.is_demo');

        return Inertia::render('settings/SettingsIndex', [
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'kra_pin' => $tenant->kra_pin ?? '',
                'email' => $tenant->email,
                'phone' => $tenant->phone ?? '',
                'address' => $tenant->address ?? '',
                'currency' => $tenant->currency ?? 'KES',
                'business_type' => $tenant->business_type ?? 'Supermarket',
                'plan' => $tenant->plan,
                'settings' => $tenant->settings ?? [],
                'logo_url' => $logoPath ? Storage::disk('public')->url($logoPath) : null,
            ],
            'initialSetupRequired' => ! $isDemo && $user && ! $user->initial_setup_completed_at,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $tenant = $this->currentTenant($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'kra_pin' => 'nullable|string|max:50',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:255',
            'business_type' => 'required|string|max:100',
            'settings' => 'nullable|array',
            'settings.payment_methods' => ['nullable', 'array'],
            'settings.payment_methods.*' => ['nullable', 'array'],
            'settings.pos_cashier_modes' => ['sometimes', 'array', 'min:1'],
            'settings.pos_cashier_modes.*' => ['required', 'string', 'in:scanner,manual'],
            'settings.slogan' => ['nullable', 'string', 'max:255'],
            'settings.website' => ['nullable', 'string', 'max:255'],
        ]);

        $tenant->update([
            'name' => $validated['name'],
            'kra_pin' => $validated['kra_pin'] ?? null,
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'address' => $validated['address'] ?? null,
            'business_type' => $validated['business_type'],
            'settings' => array_merge($tenant->settings ?? [], $validated['settings'] ?? []),
        ]);

        app(CloudSyncService::class)->recordChange(
            $tenant->id,
            'tenant_settings',
            (string) $tenant->id,
            'update',
            [
                'id' => $tenant->id,
                'tenant_id' => $tenant->id,
                'name' => $validated['name'],
                'kra_pin' => $validated['kra_pin'] ?? null,
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'address' => $validated['address'] ?? null,
                'business_type' => $validated['business_type'],
                'settings' => $tenant->settings,
            ]
        );

        return back()->with('success', 'Store settings updated successfully.');
    }

    public function uploadLogo(Request $request): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($tenant && $request->user()?->tenant_id === $tenant->id, 403);
        abort_if($tenant->isDemo() || $request->session()->get('demo_session.is_demo'), 403);

        $validated = $request->validate([
            'logo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $settings = $tenant->settings ?? [];
        $oldLogoPath = $settings['logo_path'] ?? null;
        $logoPath = $validated['logo']->storePublicly("tenant-logos/{$tenant->id}", 'public');
        $settings['logo_path'] = $logoPath;
        $tenant->update(['settings' => $settings]);

        if ($oldLogoPath && $oldLogoPath !== $logoPath) {
            Storage::disk('public')->delete($oldLogoPath);
        }

        return back()->with('success', 'Store logo uploaded successfully.');
    }

    public function completeInitialSetup(Request $request): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        $user = $request->user();
        abort_unless($tenant && $user && $user->tenant_id === $tenant->id, 403);
        abort_if($tenant->isDemo() || $request->session()->get('demo_session.is_demo'), 403);

        $user->forceFill(['initial_setup_completed_at' => now()])->save();

        return back()->with('success', 'Initial setup completed.');
    }

    /**
     * Persist role-level permission matrix overrides for the tenant.
     * Stored in tenants.settings->role_permissions as JSON.
     * Merges the submitted role's matrix into the existing stored overrides.
     */
    public function updateRolePermissions(Request $request): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        $user = $request->user();
        abort_unless($tenant && $user && (int) $user->tenant_id === (int) $tenant->id, 403);
        abort_unless($user->role === 'Owner', 403, 'Only the store Owner can modify role permissions.');

        $validated = $request->validate([
            'role' => 'required|string',
            'permissions' => 'required|array',
        ]);
        abort_if($validated['role'] === 'Owner', 403, 'Cannot modify permissions for the Owner role.');

        $settings = $tenant->settings ?? [];
        $rolePermissions = $settings['role_permissions'] ?? [];
        $rolePermissions[$validated['role']] = $validated['permissions'];
        $settings['role_permissions'] = $rolePermissions;

        $tenant->update(['settings' => $settings]);

        return back()->with('success', "Permissions for \"{$validated['role']}\" role saved.");
    }
}
