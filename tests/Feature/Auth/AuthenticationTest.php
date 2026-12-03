<?php

namespace Tests\Feature\Auth;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered()
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen()
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_user_cannot_login_from_another_tenants_login_page(): void
    {
        $loginTenant = Tenant::factory()->create([
            'slug' => 'login-tenant',
        ]);
        $userTenant = Tenant::factory()->create();
        $user = User::factory()->create([
            'tenant_id' => $userTenant->id,
        ]);

        $response = $this->from('/login?tenant=login-tenant')->post('/login?tenant=login-tenant', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('clock_sessions', [
            'tenant_id' => $loginTenant->id,
            'user_id' => $user->id,
        ]);
    }

    public function test_user_can_login_from_their_own_tenants_login_page(): void
    {
        $tenant = Tenant::factory()->create([
            'slug' => 'own-login-tenant',
        ]);
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
        ]);

        $response = $this->post('/login?tenant=own-login-tenant', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password()
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_tenant_staff_user_redirected_to_tenant_login_on_logout()
    {
        $tenant = Tenant::factory()->create([
            'slug' => 'nairobi-store',
        ]);

        $cashier = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Cashier',
        ]);

        $response = $this->actingAs($cashier)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect($tenant->getSubdomainUrl('/login'));
    }

    public function test_user_login_automatically_records_clock_in_and_logout_records_clock_out(): void
    {
        $tenant = Tenant::factory()->create([
            'status' => 'Active',
            'slug' => 'test-tenant',
        ]);

        $cashier = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Cashier',
            'password' => bcrypt('password'),
        ]);

        $response = $this->post('/login', [
            'email' => $cashier->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($cashier);
        $this->assertDatabaseHas('clock_sessions', [
            'tenant_id' => $tenant->id,
            'user_id' => $cashier->id,
            'status' => 'Active',
        ]);

        $logoutResponse = $this->post('/logout');
        $this->assertGuest();

        $this->assertDatabaseHas('clock_sessions', [
            'tenant_id' => $tenant->id,
            'user_id' => $cashier->id,
            'status' => 'Completed',
        ]);
    }
}
