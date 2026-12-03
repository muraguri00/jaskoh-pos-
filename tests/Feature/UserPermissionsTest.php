<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_update_role_permissions(): void
    {
        $tenant = Tenant::factory()->create([
            'enabled_modules' => ['pos', 'sales', 'users', 'products'],
        ]);

        $owner = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
        ]);

        $response = $this->actingAs($owner)
            ->patch(route('users.role-permissions'), [
                'role' => 'Cashier',
                'permissions' => [
                    'pos' => ['view' => true, 'create' => true, 'edit' => false, 'delete' => false],
                    'sales' => ['view' => false, 'create' => false, 'edit' => false, 'delete' => false],
                ],
            ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $tenant->refresh();
        $this->assertEquals(false, $tenant->settings['role_permissions']['Cashier']['sales']['view']);
    }

    public function test_non_owner_cannot_update_role_permissions(): void
    {
        $tenant = Tenant::factory()->create([
            'enabled_modules' => ['pos', 'sales', 'users'],
        ]);

        $cashier = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Cashier',
        ]);

        // Cashier has no access to users module -> redirected to dashboard
        $response = $this->actingAs($cashier)
            ->patch(route('users.role-permissions'), [
                'role' => 'Cashier',
                'permissions' => [
                    'sales' => ['view' => false, 'create' => false, 'edit' => false, 'delete' => false],
                ],
            ]);

        $response->assertRedirect(route('dashboard'));

        // Admin has access to users module, but is not Owner -> 403 Forbidden
        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Administrator',
        ]);

        $adminResponse = $this->actingAs($admin)
            ->patch(route('users.role-permissions'), [
                'role' => 'Cashier',
                'permissions' => [
                    'sales' => ['view' => false, 'create' => false, 'edit' => false, 'delete' => false],
                ],
            ]);

        $adminResponse->assertForbidden();
    }

    public function test_non_owner_with_settings_access_cannot_update_role_permissions_from_settings(): void
    {
        $tenant = Tenant::factory()->create([
            'enabled_modules' => ['settings'],
        ]);
        $admin = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Administrator',
        ]);

        $this->actingAs($admin)
            ->patch(route('settings.role-permissions'), [
                'role' => 'Cashier',
                'permissions' => [
                    'settings' => ['view' => true, 'create' => true, 'edit' => true, 'delete' => true],
                ],
            ])
            ->assertForbidden();

        $this->assertArrayNotHasKey('role_permissions', $tenant->fresh()->settings ?? []);
    }

    public function test_settings_role_permissions_cannot_modify_owner_role(): void
    {
        $tenant = Tenant::factory()->create([
            'enabled_modules' => ['settings'],
        ]);
        $owner = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
        ]);

        $this->actingAs($owner)
            ->patch(route('settings.role-permissions'), [
                'role' => 'Owner',
                'permissions' => [
                    'settings' => ['view' => false, 'create' => false, 'edit' => false, 'delete' => false],
                ],
            ])
            ->assertForbidden();

        $this->assertArrayNotHasKey('role_permissions', $tenant->fresh()->settings ?? []);
    }

    public function test_revoked_module_is_blocked_by_middleware(): void
    {
        $tenant = Tenant::factory()->create([
            'enabled_modules' => ['pos', 'sales', 'users', 'reports'],
            'settings' => [
                'role_permissions' => [
                    'Cashier' => [
                        'sales' => ['view' => false, 'create' => false, 'edit' => false, 'delete' => false],
                    ],
                ],
            ],
        ]);

        $cashier = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Cashier',
        ]);

        // Attempt to visit sales page which requires module:sales
        $response = $this->actingAs($cashier)
            ->get(route('sales'));

        // Should be redirected to dashboard because view permission is revoked
        $response->assertRedirect(route('dashboard'));
        $response->assertSessionHas('error');
    }

    public function test_get_role_permissions_redirects_to_users(): void
    {
        $tenant = Tenant::factory()->create([
            'enabled_modules' => ['pos', 'sales', 'users'],
        ]);

        $owner = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
        ]);

        $response = $this->actingAs($owner)
            ->get('/users/role-permissions');

        $response->assertRedirect(route('users'));
    }

    public function test_owner_can_update_duty_roster_and_clock_in_staff(): void
    {
        $tenant = Tenant::factory()->create([
            'enabled_modules' => ['pos', 'sales', 'users'],
        ]);

        $owner = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
        ]);

        $cashier = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Cashier',
        ]);

        $rosterData = [
            [
                'id' => 'SH-01',
                'staffId' => (string) $cashier->id,
                'staffName' => $cashier->name,
                'role' => 'Cashier',
                'branch' => 'Main HQ',
                'shiftDate' => '2026-10-12 (Today)',
                'shiftType' => 'Morning',
                'shiftHours' => '06:30 AM - 02:30 PM',
                'station' => 'POS Register #01 (Front)',
                'status' => 'Clocked In',
            ],
        ];

        $response = $this->actingAs($owner)
            ->post(route('users.duty-roster'), [
                'roster' => $rosterData,
                'clockInUserId' => $cashier->id,
            ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $tenant->refresh();
        $this->assertCount(1, $tenant->settings['duty_roster']);
        $this->assertEquals('POS Register #01 (Front)', $tenant->settings['duty_roster'][0]['station']);

        $this->assertDatabaseHas('clock_sessions', [
            'tenant_id' => $tenant->id,
            'user_id' => $cashier->id,
            'status' => 'Active',
        ]);
    }
}
