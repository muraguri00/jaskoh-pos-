<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantLoginResolutionTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_query_accepts_tenant_business_name_with_spaces(): void
    {
        $tenant = Tenant::factory()->create([
            'name' => 'Benasr enterprices',
            'slug' => 'benasr-enterprices',
        ]);

        $this->get('/login?tenant='.urlencode('Benasr enterprices'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('tenant.slug', $tenant->slug)
                ->where('tenant.name', $tenant->name));
    }

    public function test_login_query_accepts_tenant_slug_with_spaces_or_uppercase(): void
    {
        $tenant = Tenant::factory()->create([
            'name' => 'Local Market',
            'slug' => 'local-market',
        ]);

        $this->get('/login?tenant='.urlencode('LOCAL MARKET'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('tenant.slug', $tenant->slug));
    }
}
