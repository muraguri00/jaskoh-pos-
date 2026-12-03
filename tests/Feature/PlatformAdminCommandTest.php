<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class PlatformAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('platform-admin-cli-auth');
    }

    public function test_it_shows_the_platform_dashboard_from_the_terminal(): void
    {
        $this->createPlatformAdmin();
        Tenant::factory()->create(['status' => 'Active']);

        $this->artisan('platform:admin', ['action' => 'dashboard'])
            ->expectsQuestion('Platform administrator email', 'platform-admin@example.com')
            ->expectsQuestion('Platform administrator password', 'Platform-admin-password-123')
            ->expectsOutputToContain('Active tenants')
            ->assertExitCode(0);
    }

    public function test_tenant_list_displays_basic_information(): void
    {
        $this->createPlatformAdmin();
        config(['app.domain' => 'pos.example.test']);
        $tenant = Tenant::factory()->create([
            'name' => 'Corner Market',
            'slug' => 'corner-market',
            'email' => 'owner@corner-market.test',
            'business_type' => 'Grocery',
            'plan' => 'Enterprise',
            'billing_cycle' => 'Annual',
            'branch_count' => 3,
            'status' => 'Active',
        ]);

        $this->artisan('platform:admin', ['action' => 'tenants'])
            ->expectsQuestion('Platform administrator email', 'platform-admin@example.com')
            ->expectsQuestion('Platform administrator password', 'Platform-admin-password-123')
            ->expectsOutputToContain('Corner Market')
            ->expectsOutputToContain('corner-market.pos.example.test')
            ->expectsOutputToContain('owner@corner-market.test')
            ->expectsOutputToContain('Grocery')
            ->expectsOutputToContain('Date created: '.$tenant->created_at->format('Y-m-d'))
            ->expectsOutputToContain('Subscription: Enterprise (Annual)')
            ->expectsOutputToContain('Branches: 3')
            ->expectsOutputToContain('Status: Active')
            ->assertExitCode(0);
    }

    public function test_tenant_details_show_only_basic_information(): void
    {
        $this->createPlatformAdmin();
        $tenant = Tenant::factory()->create(['slug' => 'corner-market']);
        config(['app.domain' => 'pos.example.test']);

        $this->artisan('platform:admin', ['action' => 'show', 'target' => $tenant->slug])
            ->expectsQuestion('Platform administrator email', 'platform-admin@example.com')
            ->expectsQuestion('Platform administrator password', 'Platform-admin-password-123')
            ->expectsOutputToContain('corner-market.')
            ->expectsOutputToContain($tenant->name)
            ->expectsOutputToContain($tenant->business_type)
            ->expectsOutputToContain($tenant->email)
            ->expectsOutputToContain('Date created')
            ->expectsOutputToContain('Subscription')
            ->expectsOutputToContain('Branches')
            ->expectsOutputToContain('Status')
            ->assertExitCode(0);
    }

    public function test_it_can_suspend_a_tenant_by_slug(): void
    {
        $this->createPlatformAdmin();
        $tenant = Tenant::factory()->create(['status' => 'Active']);

        $this->artisan('platform:admin', ['action' => 'suspend', 'target' => $tenant->slug])
            ->expectsQuestion('Platform administrator email', 'platform-admin@example.com')
            ->expectsQuestion('Platform administrator password', 'Platform-admin-password-123')
            ->expectsOutputToContain("{$tenant->name} is now Suspended.")
            ->assertExitCode(0);

        $this->assertSame('Suspended', $tenant->fresh()->status);
    }

    public function test_tenant_user_actions_are_scoped_to_the_selected_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->create(['tenant_id' => $otherTenant->id]);
        $this->createPlatformAdmin();

        $this->artisan('platform:admin', [
            'action' => 'user:password',
            'target' => $tenant->slug,
            '--user' => $user->id,
        ])
            ->expectsQuestion('Platform administrator email', 'platform-admin@example.com')
            ->expectsQuestion('Platform administrator password', 'Platform-admin-password-123')
            ->expectsOutputToContain("does not belong to tenant [{$tenant->slug}]")
            ->assertExitCode(1);
    }

    public function test_invalid_credentials_do_not_allow_platform_actions(): void
    {
        Tenant::factory()->create(['status' => 'Active']);

        $this->artisan('platform:admin', ['action' => 'dashboard'])
            ->expectsQuestion('Platform administrator email', 'platform-admin@example.com')
            ->expectsQuestion('Platform administrator password', 'wrong-password')
            ->expectsOutputToContain('credentials are invalid')
            ->assertExitCode(1);
    }

    public function test_repeated_failed_sign_ins_are_throttled(): void
    {
        $this->createPlatformAdmin();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->artisan('platform:admin', ['action' => 'dashboard'])
                ->expectsQuestion('Platform administrator email', 'platform-admin@example.com')
                ->expectsQuestion('Platform administrator password', 'wrong-password')
                ->expectsOutputToContain('credentials are invalid')
                ->assertExitCode(1);
        }

        $this->artisan('platform:admin', ['action' => 'dashboard'])
            ->expectsOutputToContain('Too many failed sign-in attempts')
            ->assertExitCode(1);
    }

    public function test_non_interactive_platform_admin_bootstrap_is_rejected(): void
    {
        $this->artisan('platform:admin', [
            'action' => 'platform-user:create',
            '--no-interaction' => true,
        ])
            ->expectsOutputToContain('requires an interactive terminal')
            ->assertExitCode(1);

        $this->assertSame(0, User::where('is_super_admin', true)->count());
    }

    public function test_it_creates_a_platform_administrator_after_confirming_the_password(): void
    {
        $this->artisan('platform:admin', ['action' => 'platform-user:create'])
            ->expectsQuestion('Administrator name', 'New Platform Admin')
            ->expectsQuestion('Administrator email', 'new-platform-admin@example.com')
            ->expectsOutputToContain('uppercase and lowercase letters, a number, and a symbol')
            ->expectsQuestion('Password (minimum 16 characters)', 'Secure-password-123')
            ->expectsQuestion('Enter the same password again to confirm', 'Secure-password-123')
            ->expectsConfirmation('Grant this account platform administrator access?', 'yes')
            ->expectsOutputToContain('Platform administrator created.')
            ->assertExitCode(0);

        $user = User::where('email', 'new-platform-admin@example.com')->firstOrFail();
        $this->assertTrue($user->is_super_admin);
        $this->assertTrue(Hash::check('Secure-password-123', $user->password));
    }

    public function test_weak_platform_passwords_are_rejected_and_prompted_again(): void
    {
        $this->artisan('platform:admin', ['action' => 'platform-user:create'])
            ->expectsQuestion('Administrator name', 'New Platform Admin')
            ->expectsQuestion('Administrator email', 'retry-platform-admin@example.com')
            ->expectsQuestion('Password (minimum 16 characters)', 'short')
            ->expectsOutputToContain('at least 16 characters')
            ->expectsQuestion('Password (minimum 16 characters)', 'Longenoughpassword12345')
            ->expectsOutputToContain('symbol')
            ->expectsQuestion('Password (minimum 16 characters)', 'Long-enough-password-123')
            ->expectsQuestion('Enter the same password again to confirm', 'Long-enough-password-123')
            ->expectsConfirmation('Grant this account platform administrator access?', 'yes')
            ->assertExitCode(0);

        $this->assertDatabaseHas('users', [
            'email' => 'retry-platform-admin@example.com',
            'is_super_admin' => true,
        ]);
    }

    private function createPlatformAdmin(): User
    {
        return User::factory()->create([
            'name' => 'Platform Admin',
            'email' => 'platform-admin@example.com',
            'password' => Hash::make('Platform-admin-password-123'),
            'tenant_id' => null,
            'is_super_admin' => true,
            'status' => 'Active',
        ]);
    }
}
