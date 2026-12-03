<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get('/dashboard');
        $response->assertRedirect('/login');
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $tenant = Tenant::factory()->create(['status' => 'Active']);
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'email_verified_at' => now(),
        ]);
        $this->actingAs($user);

        $response = $this->get('/dashboard');
        $response->assertStatus(200);
    }

    public function test_dashboard_sales_trend_uses_real_daily_sales_and_keeps_zero_value_days()
    {
        $tenant = Tenant::factory()->create(['status' => 'Active']);
        $otherTenant = Tenant::factory()->create(['status' => 'Active']);
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
            'email_verified_at' => now(),
        ]);
        $twoDaysAgo = now()->subDays(2);

        $this->createSale($tenant->id, 'TREND-TENANT-SALE', 1250, $twoDaysAgo);
        $this->createSale($otherTenant->id, 'TREND-OTHER-TENANT-SALE', 9000, $twoDaysAgo);

        $this->actingAs($user)
            ->get('/dashboard?chart_date='.now()->toDateString().'&chart_days=7')
            ->assertInertia(fn ($page) => $page
                ->has('salesTrend', 7)
                ->where('salesTrend.4.date', $twoDaysAgo->toDateString())
                ->where('salesTrend.4.sales', 1250)
                ->where('salesTrend.4.transactions', 1)
                ->where('salesTrend.3.sales', 0)
                ->where('chartDays', 7)
            );
    }

    public function test_dashboard_sales_trend_can_load_data_older_than_the_default_window()
    {
        $tenant = Tenant::factory()->create(['status' => 'Active']);
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
            'email_verified_at' => now(),
        ]);
        $historicalDate = now()->subDays(60);

        $this->createSale($tenant->id, 'TREND-HISTORICAL-SALE', 425, $historicalDate);

        $this->actingAs($user)
            ->get('/dashboard?chart_date='.$historicalDate->toDateString().'&chart_days=7')
            ->assertInertia(fn ($page) => $page
                ->has('salesTrend', 7)
                ->where('salesTrend.6.date', $historicalDate->toDateString())
                ->where('salesTrend.6.sales', 425)
                ->where('salesTrend.6.transactions', 1)
            );
    }

    public function test_dashboard_includes_inventory_summary_from_product_stock()
    {
        $tenant = Tenant::factory()->create(['status' => 'Active']);
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Inventory Manager',
            'email_verified_at' => now(),
        ]);

        Product::create([
            'tenant_id' => $tenant->id,
            'name' => 'Available Product',
            'stock_quantity' => 12,
            'reorder_level' => 5,
            'status' => 'Active',
        ]);
        Product::create([
            'tenant_id' => $tenant->id,
            'name' => 'Low Stock Product',
            'stock_quantity' => 2,
            'reorder_level' => 5,
            'status' => 'Active',
        ]);
        Product::create([
            'tenant_id' => $tenant->id,
            'name' => 'Inactive Product',
            'stock_quantity' => 1,
            'reorder_level' => 5,
            'status' => 'Inactive',
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertInertia(fn ($page) => $page
                ->where('inventorySummary.product_count', 3)
                ->where('inventorySummary.active_products', 2)
                ->where('inventorySummary.low_stock_products', 1)
                ->where('inventorySummary.units_on_hand', 15)
            );
    }

    public function test_dashboard_does_not_share_branch_data_when_tenant_branch_module_is_disabled(): void
    {
        $tenant = Tenant::factory()->create([
            'status' => 'Active',
            'enabled_modules' => ['pos', 'sales', 'products', 'inventory', 'reports'],
        ]);
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
            'email_verified_at' => now(),
        ]);
        Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Hidden Branch',
            'code' => 'HIDDEN-01',
            'type' => 'Main HQ',
            'location' => 'Test location',
            'status' => 'Active',
            'is_main' => true,
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('branches', []));
    }

    public function test_cashier_dashboard_does_not_share_branch_names_when_branch_module_is_disabled(): void
    {
        $tenant = Tenant::factory()->create([
            'status' => 'Active',
            'enabled_modules' => ['pos', 'sales', 'products', 'inventory', 'reports'],
        ]);
        $cashier = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Cashier',
            'email_verified_at' => now(),
        ]);
        $branch = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Hidden Cashier Branch',
            'code' => 'CASHIER-HIDDEN',
            'type' => 'Main HQ',
            'location' => 'Test location',
            'status' => 'Active',
            'is_main' => true,
        ]);
        $sale = $this->createSale($tenant->id, 'CASHIER-BRANCH-SALE', 1250, now(), $cashier->id);
        $sale->forceFill(['branch_id' => $branch->id])->save();

        $this->actingAs($cashier)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('branches', [])
                ->where('recentSales.0.branch', null));
    }

    public function test_owner_dashboard_staff_sales_can_be_viewed_for_a_past_day()
    {
        $tenant = Tenant::factory()->create(['status' => 'Active']);
        $otherTenant = Tenant::factory()->create(['status' => 'Active']);
        $owner = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
            'email_verified_at' => now(),
        ]);
        $staff = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Cashier',
            'email_verified_at' => now(),
        ]);
        $otherTenantStaff = User::factory()->create([
            'tenant_id' => $otherTenant->id,
            'role' => 'Cashier',
            'email_verified_at' => now(),
        ]);
        $pastDate = now()->subDays(2);

        $this->createSale($tenant->id, 'STAFF-PAST-SALE', 1800, $pastDate, $staff->id);
        $this->createSale($tenant->id, 'STAFF-TODAY-SALE', 700, now(), $staff->id);
        $this->createSale($otherTenant->id, 'STAFF-OTHER-TENANT-SALE', 6000, $pastDate, $otherTenantStaff->id);

        $this->actingAs($owner)
            ->get('/dashboard?staff_sales_date='.$pastDate->toDateString())
            ->assertInertia(fn ($page) => $page
                ->where('staffSalesDate', $pastDate->toDateString())
                ->has('staffRoster', 1)
                ->where('staffRoster.0.id', $staff->id)
                ->where('staffRoster.0.sales_selected_day', 1800)
                ->where('staffRoster.0.transactions_selected_day', 1)
            );
    }

    private function createSale(int $tenantId, string $receiptNumber, float $total, Carbon $createdAt, ?int $userId = null): Sale
    {
        $sale = Sale::create([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'receipt_number' => $receiptNumber,
            'total' => $total,
            'profit' => $total / 2,
            'payment_method' => 'Cash',
            'payment_status' => 'Completed',
        ]);

        $sale->forceFill(['created_at' => $createdAt])->save();

        return $sale;
    }
}
