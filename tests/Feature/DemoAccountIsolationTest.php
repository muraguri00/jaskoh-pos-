<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Http\Middleware\IdentifyTenantFromSubdomain;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Tests\TestCase;

class DemoAccountIsolationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->artisan('db:seed', ['--class' => 'TenantSeeder']);
        $this->artisan('db:seed', ['--class' => 'BusinessDataSeeder']);
    }

    public function test_mock_and_clean_demo_tenants_are_isolated()
    {
        $mockTenant = Tenant::where('slug', 'nairobi-fresh-mart')->first();
        $cleanTenant = Tenant::where('slug', 'nairobi-fresh-clean')->first();

        $this->assertNotNull($mockTenant);
        $this->assertNotNull($cleanTenant);
        $this->assertTrue((bool) $mockTenant->is_demo);
        $this->assertTrue((bool) $cleanTenant->is_demo);

        $mockProductsCount = Product::where('tenant_id', $mockTenant->id)->count();
        $cleanProductsCount = Product::where('tenant_id', $cleanTenant->id)->count();

        $this->assertGreaterThan(0, $mockProductsCount, 'Mock tenant should have seeded products');
        $this->assertEquals(0, $cleanProductsCount, 'Clean tenant must have 0 products');
    }

    public function test_demo_login_with_clean_data_mode_routes_to_clean_tenant()
    {
        $response = $this->postVerifiedDemoLogin([
            'tenant' => 'nairobi-fresh-mart',
            'data_mode' => 'own',
            'role' => 'Cashier',
            'days' => 7,
        ]);

        $response->assertRedirect('/pos?tenant=nairobi-fresh-clean');
        $response->assertSessionHas('demo_session');

        $session = session('demo_session');
        $this->assertEquals('nairobi-fresh-clean', $session['tenant_slug']);
        $this->assertEquals('own', $session['data_mode']);
        $this->assertTrue($session['is_demo']);
    }

    public function test_demo_login_with_mock_data_mode_routes_to_mock_tenant()
    {
        $response = $this->postVerifiedDemoLogin([
            'tenant' => 'nairobi-fresh-mart',
            'data_mode' => 'mock',
            'role' => 'Manager',
            'days' => 7,
        ]);

        $response->assertRedirect('/dashboard?tenant=nairobi-fresh-mart');
        $response->assertSessionHas('demo_session');

        $session = session('demo_session');
        $this->assertEquals('nairobi-fresh-mart', $session['tenant_slug']);
        $this->assertEquals('mock', $session['data_mode']);
        $this->assertTrue($session['is_demo']);
    }

    public function test_real_merchant_accounts_cannot_be_accessed_via_demo_login()
    {
        $realMerchant = Tenant::create([
            'name' => 'Acme Commercial Supermarket',
            'slug' => 'acme-commercial-supermarket',
            'email' => 'finance@acmecommercial.co.ke',
            'is_demo' => false,
            'status' => 'Active',
        ]);

        $response = $this->postVerifiedDemoLogin([
            'tenant' => 'acme-commercial-supermarket',
            'role' => 'Cashier',
        ]);

        $realMerchant->delete();

        // Must reject with 403 Forbidden
        $response->assertStatus(403);
    }

    public function test_demo_logout_clears_tenant_slug_and_does_not_persist_demo_session(): void
    {
        $this->postVerifiedDemoLogin([
            'tenant' => 'nairobi-fresh-mart',
            'data_mode' => 'mock',
            'role' => 'Cashier',
        ]);

        $logoutResponse = $this->post('/logout');
        $logoutResponse->assertRedirect('/');

        $this->assertNull(session('active_tenant_slug'));
        $this->assertNull(session('demo_session'));
    }

    public function test_unauthenticated_visitor_on_central_domain_can_access_welcome_page(): void
    {
        $response = $this->withSession(['active_tenant_slug' => 'nairobi-fresh-mart'])
            ->get('/');

        $response->assertOk();
        $this->assertNull(session('active_tenant_slug'));
    }

    public function test_demo_login_requires_a_recently_verified_email(): void
    {
        $this->post('/demo-login', [
            'tenant' => 'nairobi-fresh-mart',
            'role' => 'Cashier',
        ])->assertForbidden();
    }

    public function test_getting_demo_login_redirects_without_running_authentication(): void
    {
        $this->get('/demo-login')
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull(session('demo_session'));
    }

    public function test_demo_login_page_resolves_demo_tenant_on_a_single_tenant_local_setup(): void
    {
        config([
            'tenant.mode' => 'single',
            'tenant.locked_id' => null,
            'tenant.locked_slug' => 'nairobi-fresh-mart',
        ]);

        $this->get('/login?tenant=metro-wholesale-retail')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('tenant.slug', 'metro-wholesale-retail'));
    }

    public function test_login_page_without_tenant_query_is_rendered_under_single_tenant_mode(): void
    {
        config([
            'tenant.mode' => 'single',
            'tenant.locked_id' => null,
            'tenant.locked_slug' => 'nairobi-fresh-mart',
        ]);

        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('tenant.slug', 'nairobi-fresh-mart'));
    }

    public function test_active_tenant_session_is_validated_against_the_authenticated_user(): void
    {
        $user = User::where('tenant_id', Tenant::where('slug', 'nairobi-fresh-mart')->value('id'))
            ->firstOrFail();

        $this->actingAs($user)
            ->withSession([
                'active_tenant_slug' => 'metro-wholesale-retail',
                'active_tenant_id' => Tenant::where('slug', 'metro-wholesale-retail')->value('id'),
            ])
            ->get('/dashboard')
            ->assertRedirect('/login?tenant=metro-wholesale-retail');

        $this->assertGuest();
    }

    public function test_demo_login_bypasses_the_single_tenant_lock_until_the_demo_is_selected(): void
    {
        config([
            'tenant.mode' => 'single',
            'tenant.locked_id' => null,
            'tenant.locked_slug' => 'metro-wholesale-retail',
        ]);

        $this->postVerifiedDemoLogin([
            'tenant' => 'nairobi-fresh-mart',
            'data_mode' => 'mock',
            'role' => 'Manager',
        ])->assertRedirect('/dashboard?tenant=nairobi-fresh-mart');
    }

    public function test_demo_login_middleware_does_not_switch_tenant_before_controller_resolution(): void
    {
        config([
            'tenant.mode' => 'multi',
            'app.domain' => 'localhost',
        ]);
        app()->forgetInstance('currentTenant');

        $request = Request::create('/demo-login', 'POST', [
            'tenant' => 'nairobi-fresh-mart',
        ]);
        $nextWasCalled = false;

        app(IdentifyTenantFromSubdomain::class)->handle($request, function () use (&$nextWasCalled) {
            $nextWasCalled = true;

            return response('ok');
        });

        $this->assertTrue($nextWasCalled);
        $this->assertFalse(app()->bound('currentTenant'));
        app()->forgetInstance('currentTenant');
    }

    public function test_tenant_resolution_runs_after_session_start_and_before_authentication(): void
    {
        $priority = app(\Illuminate\Contracts\Http\Kernel::class)->getMiddlewarePriority();
        $startSessionIndex = array_search(StartSession::class, $priority, true);
        $tenantResolverIndex = array_search(IdentifyTenantFromSubdomain::class, $priority, true);
        $authenticationIndex = array_search(AuthenticatesRequests::class, $priority, true);

        $this->assertNotFalse($startSessionIndex);
        $this->assertNotFalse($tenantResolverIndex);
        $this->assertNotFalse($authenticationIndex);
        $this->assertLessThan($tenantResolverIndex, $startSessionIndex);
        $this->assertLessThan($authenticationIndex, $tenantResolverIndex);

        $route = app('router')->getRoutes()->getByName('dashboard');
        $routeMiddleware = app('router')->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware());

        $this->assertLessThan(
            array_search(Authenticate::class, $routeMiddleware, true),
            array_search(IdentifyTenantFromSubdomain::class, $routeMiddleware, true),
        );
    }

    public function test_demo_login_rejects_configuration_different_from_the_verified_email_request(): void
    {
        $this->withSession([
            'demo_email_verified_at' => now()->timestamp,
            'demo_verified_email' => 'demo@example.com',
            'demo_access' => [
                'tenant_slug' => 'nairobi-fresh-mart',
                'role' => 'Manager',
                'data_mode' => 'mock',
                'days' => 7,
                'expires_at' => now()->addDays(7)->toIso8601String(),
            ],
        ])->post('/demo-login', [
            'tenant' => 'nairobi-fresh-mart',
            'data_mode' => 'mock',
            'role' => 'Cashier',
            'days' => 7,
        ])->assertForbidden();
    }

    public function test_demo_login_replaces_existing_authentication_without_losing_verified_access(): void
    {
        $existingUser = User::where('tenant_id', Tenant::where('slug', 'nairobi-fresh-mart')->value('id'))
            ->firstOrFail();
        $demoRoleUser = User::updateOrCreate(
            ['email' => 'manager@nairobi-fresh-mart.mdepos.co.ke'],
            [
                'name' => 'Demo Manager',
                'tenant_id' => Tenant::where('slug', 'nairobi-fresh-mart')->value('id'),
                'role' => 'Manager',
                'password' => 'password',
                'status' => 'Active',
            ]
        );
        $days = 7;

        $this->actingAs($existingUser)
            ->withSession([
                'demo_email_verified_at' => now()->timestamp,
                'demo_verified_email' => 'demo@example.com',
                'demo_access' => [
                    'tenant_slug' => 'nairobi-fresh-mart',
                    'role' => 'Manager',
                    'data_mode' => 'mock',
                    'days' => $days,
                    'login_email' => $demoRoleUser->email,
                    'expires_at' => now()->addDays($days)->toIso8601String(),
                ],
            ])
            ->post('/demo-login', [
                'tenant' => 'nairobi-fresh-mart',
                'role' => 'Manager',
                'data_mode' => 'mock',
                'days' => $days,
            ])
            ->assertRedirect('/dashboard?tenant=nairobi-fresh-mart');

        $this->assertAuthenticatedAs($demoRoleUser);
        $this->assertSame('demo@example.com', session('demo_verified_email'));
        $this->assertSame('Manager', session('demo_session.role'));
    }

    public function test_demo_tenant_url_uses_current_host_and_tenant_query_instead_of_subdomain(): void
    {
        $tenant = Tenant::where('slug', 'nairobi-fresh-mart')->firstOrFail();

        $this->get('/')->assertOk();

        $this->assertSame(
            'http://localhost:8000/login?tenant=nairobi-fresh-mart',
            $tenant->getSubdomainUrl('/login')
        );
    }

    private function postVerifiedDemoLogin(array $data)
    {
        $requestedSlug = $data['tenant'] ?? 'nairobi-fresh-mart';
        $dataMode = $data['data_mode'] ?? 'mock';
        $isMetro = str_contains($requestedSlug, 'metro') || str_contains($requestedSlug, 'wholesale');
        $effectiveSlug = $isMetro
            ? ($dataMode === 'own' ? 'metro-wholesale-clean' : 'metro-wholesale-retail')
            : ($dataMode === 'own' ? 'nairobi-fresh-clean' : 'nairobi-fresh-mart');
        $days = $data['days'] ?? 7;
        $role = $data['role'] ?? 'Cashier';
        $roleEmailPrefix = match ($role) {
            'Owner' => 'owner',
            'Manager' => 'manager',
            'Cashier' => 'cashier',
            'Inventory Manager' => 'inventory',
            default => strtolower(str_replace(' ', '', $role)),
        };
        $tenant = Tenant::where('slug', $effectiveSlug)->first();
        if ($tenant) {
            User::updateOrCreate(
                ['email' => $roleEmailPrefix.'@'.$effectiveSlug.'.mdepos.co.ke'],
                [
                    'name' => "Demo {$role}",
                    'tenant_id' => $tenant->id,
                    'role' => $role,
                    'password' => 'password',
                    'status' => 'Active',
                ]
            );
        }

        return $this->withSession([
            'demo_email_verified_at' => now()->timestamp,
            'demo_verified_email' => 'demo@example.com',
            'demo_access' => [
                'tenant_slug' => $effectiveSlug,
                'role' => $role,
                'data_mode' => $dataMode,
                'days' => $days,
                'login_email' => $roleEmailPrefix.'@'.$effectiveSlug.'.mdepos.co.ke',
                'expires_at' => now()->addDays($days)->toIso8601String(),
            ],
        ])->post('/demo-login', $data);
    }
}
