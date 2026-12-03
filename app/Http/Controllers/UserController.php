<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\ClockSession;
use App\Models\User;
use App\Services\CloudSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $tenant = $this->currentTenant($request);
        $tenantId = $tenant?->id;

        $branches = Branch::where('tenant_id', $tenantId)->get(['id', 'name', 'code', 'location']);

        $users = User::where('tenant_id', $tenantId)
            ->get()
            ->map(function ($u) {
                $salesCount = $u->sales()->count();
                $salesTotal = (float) $u->sales()->sum('total');
                $salesProfit = (float) $u->sales()->sum('profit');
                $avgTicket = $salesCount > 0 ? round($salesTotal / $salesCount, 2) : 0;

                $recentSales = $u->sales()->latest()->take(30)->get()->map(fn ($s) => [
                    'id' => $s->id,
                    'receipt_number' => $s->receipt_number,
                    'total' => (float) $s->total,
                    'profit' => (float) $s->profit,
                    'payment_method' => $s->payment_method,
                    'payment_status' => $s->payment_status,
                    'customer_name' => $s->customer_name ?: 'Walk-in Customer',
                    'created_at' => $s->created_at?->format('d M Y, H:i'),
                    'sale_date' => $s->created_at?->toDateString(),
                    'shift_name' => $s->created_at && $s->created_at->isToday()
                        ? 'Today ('.$s->created_at->format('d M').') - Current Shift'
                        : ($s->created_at ? $s->created_at->format('d M Y').' - Shift Archive' : 'Previous Shift'),
                ]);

                $clockSessions = $u->clockSessions()->with('branch')->latest()->take(8)->get()->map(fn ($cs) => [
                    'id' => $cs->id,
                    'branch_name' => $cs->branch?->name ?? 'Main Branch',
                    'clocked_in_at' => $cs->clocked_in_at?->format('d M Y, H:i'),
                    'clocked_out_at' => $cs->clocked_out_at ? $cs->clocked_out_at->format('d M Y, H:i') : null,
                    'duration' => $cs->clocked_out_at && $cs->clocked_in_at
                        ? round($cs->clocked_in_at->diffInMinutes($cs->clocked_out_at) / 60, 1).' hrs'
                        : 'Active Shift',
                    'status' => $cs->status,
                ]);

                $sessions = DB::table('sessions')
                    ->where('user_id', $u->id)
                    ->orderBy('last_activity', 'desc')
                    ->take(5)
                    ->get()
                    ->map(fn ($s) => [
                        'id' => $s->id,
                        'ip_address' => $s->ip_address ?? '127.0.0.1',
                        'user_agent' => $s->user_agent,
                        'last_active' => date('d M Y, H:i', $s->last_activity),
                    ]);

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => $u->role,
                    'phone' => $u->phone,
                    'avatar' => $u->avatar_url,
                    'status' => $u->status ?? 'Active',
                    'created_at' => $u->created_at?->toDateString(),
                    'created_at_formatted' => $u->created_at?->format('d M Y'),
                    'sales_count' => $salesCount,
                    'sales_total' => $salesTotal,
                    'sales_profit' => $salesProfit,
                    'avg_ticket' => $avgTicket,
                    'recent_sales' => $recentSales,
                    'clock_sessions' => $clockSessions,
                    'sessions' => $sessions,
                ];
            });

        return Inertia::render('users/Index', [
            'users' => $users,
            'branches' => $branches,
            'dutyRoster' => $tenant?->settings['duty_roster'] ?? null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->currentTenant($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'role' => 'required|string',
            'phone' => 'nullable|string|max:50',
            'password' => 'required|string|min:8',
        ]);

        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'phone' => $validated['phone'] ?? null,
            'tenant_id' => $tenant->id,
            'status' => 'Active',
            'is_super_admin' => false,
            'email_verified_at' => now(),
        ]);

        app(CloudSyncService::class)->recordChange(
            $tenant->id,
            'user',
            (string) $user->id,
            'create',
            [
                'id' => $user->id,
                'tenant_id' => $tenant->id,
                'name' => $validated['name'],
                'email' => $validated['email'],
                'role' => $validated['role'],
                'phone' => $validated['phone'] ?? null,
                'status' => 'Active',
                'is_super_admin' => false,
            ]
        );

        return back()->with('success', "Staff member \"{$validated['name']}\" added.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($user->tenant_id === $tenant->id, 403);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|email|unique:users,email,'.$user->id,
            'role' => 'sometimes|string',
            'phone' => 'nullable|string|max:50',
            'status' => 'sometimes|string|in:Active,Suspended,Archived',
            'password' => 'nullable|string|min:8',
        ]);

        if (! empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        $user->update($validated);

        app(CloudSyncService::class)->recordChange(
            $tenant->id,
            'user',
            (string) $user->id,
            'update',
            [
                'id' => $user->id,
                'tenant_id' => $tenant->id,
                'name' => $validated['name'] ?? $user->name,
                'email' => $validated['email'] ?? $user->email,
                'role' => $validated['role'] ?? $user->role,
                'phone' => $validated['phone'] ?? $user->phone,
                'status' => $validated['status'] ?? $user->status,
            ]
        );

        return back()->with('success', "User \"{$user->name}\" updated successfully.");
    }

    /**
     * Toggle a user's status between Active ↔ Suspended.
     */
    public function suspend(Request $request, User $user): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($user->tenant_id === $tenant->id, 403);

        if ($user->role === 'Owner') {
            return back()->withErrors(['error' => 'Cannot suspend the business owner account.']);
        }

        $user->status = ($user->status === 'Suspended') ? 'Active' : 'Suspended';
        $user->save();

        $action = $user->status === 'Suspended' ? 'suspended' : 'reactivated';

        return back()->with('success', "User \"{$user->name}\" {$action}.");
    }

    /**
     * Soft-archive a user (marks as Archived without hard deletion).
     */
    public function archive(Request $request, User $user): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($user->tenant_id === $tenant->id, 403);

        if ($user->role === 'Owner') {
            return back()->withErrors(['error' => 'Cannot archive the business owner account.']);
        }

        $user->update(['status' => 'Archived']);

        return back()->with('success', "User \"{$user->name}\" archived.");
    }

    /**
     * Hard delete a user (permanent, only for non-Owner accounts).
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($user->tenant_id === $tenant->id, 403);

        if ($user->role === 'Owner') {
            return back()->withErrors(['error' => 'Cannot delete business owner account.']);
        }

        $user->delete();

        app(CloudSyncService::class)->recordChange(
            $tenant->id,
            'user',
            (string) $user->id,
            'delete',
            [
                'id' => $user->id,
                'tenant_id' => $tenant->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
            ]
        );

        return back()->with('success', 'User removed.');
    }

    /**
     * Save a custom permission matrix for a specific user.
     * When stored, this overrides the role-default matrix for this user only.
     */
    public function updatePermissions(Request $request, User $user): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($user->tenant_id === $tenant?->id, 403);
        abort_unless($request->user()->role === 'Owner', 403, 'Only the store Owner can modify user permissions.');

        // Owner role permissions cannot be restricted
        abort_if($user->role === 'Owner', 403, 'Cannot restrict permissions for the Owner account.');

        $validated = $request->validate([
            'permissions' => 'required|array',
        ]);

        $user->update(['permissions' => $validated['permissions']]);

        return back()->with('success', "Permissions updated for \"{$user->name}\".");
    }

    /**
     * Persist role-level permission matrix overrides for the tenant.
     * Stored in tenants.settings->role_permissions as JSON.
     * Merges the submitted role's matrix into the existing stored overrides.
     */
    public function updateRolePermissions(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $tenant = $this->currentTenant($request);
        abort_unless($tenant, 403);
        abort_unless($request->user()->role === 'Owner', 403, 'Only the store Owner can modify role permissions.');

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

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Permissions for \"{$validated['role']}\" role saved successfully.",
            ]);
        }

        return redirect()->route('users')->with('success', "Permissions for \"{$validated['role']}\" role saved successfully.");
    }

    /**
     * Universal bulk import for staff members (from Excel, Word, PDF, or delimited text).
     */
    public function import(Request $request): RedirectResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($tenant, 403);

        $validated = $request->validate([
            'staff' => 'required|array|min:1',
            'staff.*.name' => 'required|string|max:255',
            'staff.*.email' => 'required|email|max:255',
            'staff.*.role' => 'nullable|string|max:100',
            'staff.*.phone' => 'nullable|string|max:50',
            'staff.*.branch' => 'nullable|string|max:255',
            'staff.*.status' => 'nullable|string|max:50',
            'update_existing' => 'nullable|boolean',
        ]);

        $importedCount = 0;
        $updatedCount = 0;
        $updateExisting = $validated['update_existing'] ?? true;

        DB::transaction(function () use ($tenant, $validated, $updateExisting, &$importedCount, &$updatedCount) {
            foreach ($validated['staff'] as $item) {
                $email = strtolower(trim($item['email']));
                $name = trim($item['name']);
                if (empty($email) || empty($name)) {
                    continue;
                }

                $roleRaw = ! empty($item['role']) ? trim($item['role']) : 'Cashier';
                $roleNormalized = strtolower($roleRaw);
                if (str_contains($roleNormalized, 'owner') || str_contains($roleNormalized, 'admin') || str_contains($roleNormalized, 'proprietor')) {
                    $role = 'Owner';
                } elseif (str_contains($roleNormalized, 'inv') || str_contains($roleNormalized, 'stock') || str_contains($roleNormalized, 'warehouse')) {
                    $role = 'Inventory Manager';
                } elseif (str_contains($roleNormalized, 'account') || str_contains($roleNormalized, 'finance') || str_contains($roleNormalized, 'bookkeep')) {
                    $role = 'Accountant';
                } elseif (str_contains($roleNormalized, 'manag') || str_contains($roleNormalized, 'supervis') || str_contains($roleNormalized, 'lead')) {
                    $role = 'Manager';
                } else {
                    $role = 'Cashier';
                }

                $phone = ! empty($item['phone']) ? trim($item['phone']) : null;
                $statusRaw = ! empty($item['status']) ? strtolower(trim($item['status'])) : 'active';
                $status = in_array($statusRaw, ['inactive', 'suspended', 'blocked', 'disabled']) ? 'Suspended' : 'Active';

                $existing = User::where('tenant_id', $tenant->id)->where('email', $email)->first();

                if ($existing) {
                    if ($updateExisting) {
                        $existing->name = $name;
                        if ($existing->role !== 'Owner' || $role === 'Owner') {
                            $existing->role = $role;
                        }
                        if ($phone) {
                            $existing->phone = $phone;
                        }
                        $existing->status = $status;
                        $existing->save();
                        $updatedCount++;
                    }
                } else {
                    User::create([
                        'name' => $name,
                        'email' => $email,
                        'password' => Hash::make('Password@2026!'),
                        'role' => $role,
                        'phone' => $phone,
                        'tenant_id' => $tenant->id,
                        'status' => $status,
                        'is_super_admin' => false,
                        'email_verified_at' => now(),
                    ]);
                    $importedCount++;
                }
            }
        });

        $msg = "Successfully imported {$importedCount} new staff members".($updatedCount > 0 ? " and updated {$updatedCount} existing staff accounts." : '.');

        return back()->with('success', $msg);
    }

    /**
     * Persist or update the duty roster shifts for the tenant.
     */
    public function updateDutyRoster(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $tenant = $this->currentTenant($request);
        abort_unless($tenant, 403);

        $validated = $request->validate([
            'roster' => 'required|array',
            'clockInUserId' => 'nullable|integer',
            'clockOutUserId' => 'nullable|integer',
        ]);

        $settings = $tenant->settings ?? [];
        $settings['duty_roster'] = $validated['roster'];
        $tenant->update(['settings' => $settings]);

        // If clockInUserId is passed, record or activate a ClockSession
        if (! empty($validated['clockInUserId'])) {
            $user = User::where('tenant_id', $tenant->id)->find($validated['clockInUserId']);
            if ($user) {
                $existingActive = ClockSession::where('tenant_id', $tenant->id)
                    ->where('user_id', $user->id)
                    ->where('status', 'Active')
                    ->first();

                if (! $existingActive) {
                    ClockSession::create([
                        'tenant_id' => $tenant->id,
                        'user_id' => $user->id,
                        'branch_id' => Branch::where('tenant_id', $tenant->id)->value('id'),
                        'clocked_in_at' => now(),
                        'status' => 'Active',
                    ]);
                }
            }
        }

        // If clockOutUserId is passed, mark active session completed
        if (! empty($validated['clockOutUserId'])) {
            $active = ClockSession::where('tenant_id', $tenant->id)
                ->where('user_id', $validated['clockOutUserId'])
                ->where('status', 'Active')
                ->latest()
                ->first();

            if ($active) {
                $active->update([
                    'clocked_out_at' => now(),
                    'status' => 'Completed',
                ]);
            }
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Duty roster updated successfully.',
                'roster' => $settings['duty_roster'],
            ]);
        }

        return back()->with('success', 'Duty roster updated successfully.');
    }
}
