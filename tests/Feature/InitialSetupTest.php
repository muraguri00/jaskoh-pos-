<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InitialSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_tenant_users_are_prompted_individually_until_they_complete_setup(): void
    {
        $tenant = Tenant::factory()->create([
            'status' => 'Active',
            'enabled_modules' => ['settings'],
        ]);
        $firstUser = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
            'email_verified_at' => now(),
        ]);
        $secondUser = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Manager',
            'email_verified_at' => now(),
            'permissions' => ['settings' => ['view' => true]],
        ]);

        $this->actingAs($firstUser)
            ->get('/settings')
            ->assertInertia(fn (Assert $page) => $page->where('initialSetupRequired', true));

        $this->actingAs($firstUser)
            ->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->where('initialSetupRequired', true));

        $this->actingAs($firstUser)
            ->post('/settings/setup/complete')
            ->assertRedirect();

        $this->assertNotNull($firstUser->fresh()->initial_setup_completed_at);

        $this->actingAs($firstUser)
            ->get('/settings')
            ->assertInertia(fn (Assert $page) => $page->where('initialSetupRequired', false));

        $this->actingAs($firstUser)
            ->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->where('initialSetupRequired', false));

        $this->actingAs($secondUser)
            ->get('/settings')
            ->assertInertia(fn (Assert $page) => $page->where('initialSetupRequired', true));
    }

    public function test_getting_setup_completion_url_returns_to_settings_without_completing_setup(): void
    {
        $tenant = Tenant::factory()->create([
            'status' => 'Active',
            'enabled_modules' => ['settings'],
        ]);
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)
            ->get('/settings/setup/complete')
            ->assertRedirect('/settings');

        $this->assertNull($user->fresh()->initial_setup_completed_at);
    }

    public function test_demo_tenants_do_not_receive_the_first_time_setup_wizard(): void
    {
        $tenant = Tenant::factory()->create([
            'status' => 'Active',
            'is_demo' => true,
            'enabled_modules' => ['settings'],
        ]);
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)
            ->get('/settings')
            ->assertInertia(fn (Assert $page) => $page->where('initialSetupRequired', false));
    }

    public function test_store_logo_upload_is_saved_to_tenant_settings(): void
    {
        Storage::fake('public');
        $tenant = Tenant::factory()->create([
            'status' => 'Active',
            'enabled_modules' => ['settings'],
        ]);
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)
            ->post('/settings/logo', [
                'logo' => UploadedFile::fake()->createWithContent(
                    'store-logo.png',
                    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p0sAAAAASUVORK5CYII=')
                ),
            ])
            ->assertRedirect();

        $logoPath = $tenant->fresh()->settings['logo_path'];
        $this->assertStringStartsWith("tenant-logos/{$tenant->id}/", $logoPath);
        Storage::disk('public')->assertExists($logoPath);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->where('tenant.logo_url', Storage::disk('public')->url($logoPath)));
    }

    public function test_supermarket_pos_modes_are_saved_and_at_least_one_mode_is_required(): void
    {
        $tenant = Tenant::factory()->create([
            'status' => 'Active',
            'business_type' => 'Supermarket',
            'enabled_modules' => ['settings', 'pos'],
        ]);
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
            'email_verified_at' => now(),
        ]);

        $settings = [
            'name' => $tenant->name,
            'email' => $tenant->email,
            'business_type' => 'Supermarket',
            'settings' => ['pos_cashier_modes' => ['manual']],
        ];

        $this->actingAs($user)
            ->patch('/settings', $settings)
            ->assertRedirect();

        $this->assertSame(['manual'], $tenant->fresh()->settings['pos_cashier_modes']);

        $invalidSettings = $settings;
        $invalidSettings['settings']['pos_cashier_modes'] = [];

        $this->actingAs($user)
            ->patch('/settings', $invalidSettings)
            ->assertSessionHasErrors('settings.pos_cashier_modes');

        $this->actingAs($user)
            ->get('/pos')
            ->assertInertia(fn (Assert $page) => $page->where('tenant.settings.pos_cashier_modes', ['manual']));
    }

    public function test_payment_methods_can_be_updated_and_deleted_in_settings(): void
    {
        $tenant = Tenant::factory()->create([
            'status' => 'Active',
            'enabled_modules' => ['settings'],
            'settings' => [
                'payment_methods' => [
                    ['id' => 'pm-cash', 'name' => 'Cash', 'type' => 'Cash', 'enabled' => true],
                    ['id' => 'pm-mpesa', 'name' => 'M-Pesa', 'type' => 'Mobile Money', 'enabled' => true],
                    ['id' => 'pm-card', 'name' => 'Card', 'type' => 'Card', 'enabled' => true],
                ],
            ],
        ]);
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
            'email_verified_at' => now(),
        ]);

        // Delete pm-card: submit only Cash and M-Pesa
        $updatedMethods = [
            ['id' => 'pm-cash', 'name' => 'Cash', 'type' => 'Cash', 'enabled' => true],
            ['id' => 'pm-mpesa', 'name' => 'M-Pesa', 'type' => 'Mobile Money', 'enabled' => true],
        ];

        $this->actingAs($user)
            ->patch('/settings', [
                'name' => $tenant->name,
                'email' => $tenant->email,
                'business_type' => 'Supermarket',
                'settings' => ['payment_methods' => $updatedMethods],
            ])
            ->assertRedirect();

        $savedMethods = $tenant->fresh()->settings['payment_methods'];
        $this->assertCount(2, $savedMethods);
        $this->assertEquals(['pm-cash', 'pm-mpesa'], array_column($savedMethods, 'id'));
    }
}
