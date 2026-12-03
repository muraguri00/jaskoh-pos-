<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-16 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_report_totals_and_breakdowns_are_scoped_to_the_selected_branch_and_period(): void
    {
        $tenant = Tenant::factory()->create([
            'enabled_modules' => ['reports'],
            'currency' => 'KES',
        ]);
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
        ]);
        $branch = $this->createBranch($tenant, 'HQ-01');
        $otherBranch = $this->createBranch($tenant, 'BR-02');
        $otherTenantBranch = $this->createBranch($otherTenant, 'HQ-01');
        $product = Product::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'name' => 'Tea',
            'sku' => 'REPORT-TEA',
            'category' => 'Beverages',
            'cost_price' => 60,
            'selling_price' => 100,
            'stock_quantity' => 10,
            'status' => 'Active',
        ]);

        $sale = $this->createSale($tenant, $user, $branch, 'Completed', 100, 40, now());
        $saleItem = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 10,
            'unit_price' => 10,
            'cost_price' => 6,
            'total' => 100,
        ]);
        SaleReturn::create([
            'tenant_id' => $tenant->id,
            'sale_id' => $sale->id,
            'sale_item_id' => $saleItem->id,
            'product_id' => $product->id,
            'user_id' => $user->id,
            'return_number' => 'RET-REPORT-001',
            'receipt_number' => $sale->receipt_number,
            'product_name' => $product->name,
            'quantity' => 1,
            'unit_price' => 10,
            'refund_amount' => 10,
            'refund_method' => 'Cash',
            'restock' => true,
            'status' => 'Completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createSale($tenant, $user, $branch, 'Refunded', 200, 80, now());
        $this->createSale($tenant, $user, $otherBranch, 'Completed', 300, 120, now());
        $this->createSale($otherTenant, $user, $otherTenantBranch, 'Completed', 900, 360, now());

        Expense::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $user->id,
            'title' => 'Utilities',
            'category' => 'Utilities',
            'amount' => 15,
            'date' => now()->toDateString(),
        ]);
        Expense::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $otherBranch->id,
            'user_id' => $user->id,
            'title' => 'Other branch utilities',
            'category' => 'Utilities',
            'amount' => 25,
            'date' => now()->toDateString(),
        ]);

        $this->actingAs($user)
            ->get(route('reports', ['range' => 'today', 'branch_id' => $branch->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('reports/Index')
                ->where('currentRange', 'today')
                ->where('currentBranchId', (string) $branch->id)
                ->where('pnl.grossSales', 100)
                ->where('pnl.refunds', 10)
                ->where('pnl.revenue', 90)
                ->where('pnl.cogs', 54)
                ->where('pnl.grossProfit', 36)
                ->where('pnl.operatingExpenses', 15)
                ->where('pnl.netProfit', 21)
                ->has('categoryBreakdown', 1)
                ->where('categoryBreakdown.0.name', 'Beverages')
                ->where('categoryBreakdown.0.sales', 100)
                ->has('cashierPerformance', 1)
                ->where('cashierPerformance.0.tickets', 1)
                ->where('cashierPerformance.0.volume', 100)
                ->has('salesTrend', 1)
                ->where('salesTrend.0.date', '2026-10-16')
                ->where('salesTrend.0.sales', 100)
                ->where('salesTrend.0.transactions', 1)
                ->has('branches', 2));
    }

    public function test_seven_day_report_includes_six_days_before_today_and_excludes_older_sales(): void
    {
        $tenant = Tenant::factory()->create([
            'enabled_modules' => ['reports'],
        ]);
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
        ]);
        $branch = $this->createBranch($tenant, 'HQ-01');

        $this->createSale($tenant, $user, $branch, 'Completed', 50, 20, now()->subDays(6));
        $this->createSale($tenant, $user, $branch, 'Completed', 75, 30, now()->subDays(7));

        $this->actingAs($user)
            ->get(route('reports', ['range' => 'week']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('currentRange', 'week')
                ->where('pnl.revenue', 50)
                ->has('salesTrend', 7)
                ->where('salesTrend.0.sales', 50)
                ->where('salesTrend.1.sales', 0)
                ->where('salesTrend.6.sales', 0));
    }

    public function test_report_rejects_a_branch_from_another_tenant(): void
    {
        $tenant = Tenant::factory()->create([
            'enabled_modules' => ['reports'],
        ]);
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
        ]);
        $foreignBranch = $this->createBranch($otherTenant, 'HQ-01');

        $this->actingAs($user)
            ->get(route('reports', ['range' => 'month', 'branch_id' => $foreignBranch->id]))
            ->assertSessionHasErrors('branch_id');
    }

    private function createBranch(Tenant $tenant, string $code): Branch
    {
        return Branch::create([
            'tenant_id' => $tenant->id,
            'name' => $code,
            'code' => $code,
            'type' => $code === 'HQ-01' ? 'Main HQ' : 'Sub-Branch',
            'location' => 'Test location',
            'status' => 'Active',
            'is_main' => $code === 'HQ-01',
        ]);
    }

    private function createSale(
        Tenant $tenant,
        User $user,
        Branch $branch,
        string $status,
        float $total,
        float $profit,
        Carbon $createdAt
    ): Sale {
        $sale = Sale::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'user_id' => $user->id,
            'receipt_number' => 'REPORT-'.strtoupper(bin2hex(random_bytes(5))),
            'subtotal' => $total,
            'total' => $total,
            'profit' => $profit,
            'payment_method' => 'Cash',
            'payment_status' => $status,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        DB::table('sales')->where('id', $sale->id)->update([
            'created_at' => $createdAt->toDateTimeString(),
            'updated_at' => $createdAt->toDateTimeString(),
        ]);

        return $sale;
    }
}
