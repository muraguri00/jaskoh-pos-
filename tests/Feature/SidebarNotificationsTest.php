<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\PurchaseInvoice;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_tenant_sidebar_counts_are_actionable_and_tenant_scoped(): void
    {
        $tenant = Tenant::factory()->create([
            'status' => 'Active',
            'enabled_modules' => ['sales', 'products', 'inventory', 'purchases', 'customers', 'expenses', 'users', 'branches'],
        ]);
        $otherTenant = Tenant::factory()->create(['status' => 'Active']);
        $owner = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
            'email_verified_at' => now(),
        ]);

        Product::create([
            'tenant_id' => $tenant->id,
            'name' => 'Low Stock Item',
            'stock_quantity' => 1,
            'reorder_level' => 5,
            'status' => 'Active',
        ]);
        ProductCategory::create([
            'tenant_id' => $tenant->id,
            'name' => 'New Category',
        ]);
        Expense::create([
            'tenant_id' => $tenant->id,
            'title' => 'Daily expense',
            'category' => 'Operations',
            'amount' => 75,
            'date' => today(),
        ]);
        Product::create([
            'tenant_id' => $otherTenant->id,
            'name' => 'Other Tenant Low Stock Item',
            'stock_quantity' => 0,
            'reorder_level' => 10,
            'status' => 'Active',
        ]);
        PurchaseInvoice::create([
            'tenant_id' => $tenant->id,
            'invoice_number' => 'INV-TO-REVIEW',
            'file_path' => 'stored',
            'reconciliation_status' => 'PENDING_REVIEW',
        ]);
        Purchase::create([
            'tenant_id' => $tenant->id,
            'po_number' => 'PO-PENDING',
            'order_date' => today(),
            'status' => 'Pending',
        ]);
        Supplier::create([
            'tenant_id' => $tenant->id,
            'name' => 'Outstanding Supplier',
            'outstanding_balance' => 1250,
        ]);
        Customer::create([
            'tenant_id' => $tenant->id,
            'name' => 'Credit Customer',
            'current_balance' => 500,
        ]);
        Sale::create([
            'tenant_id' => $tenant->id,
            'receipt_number' => 'PENDING-SALE',
            'total' => 500,
            'payment_method' => 'Credit',
            'payment_status' => 'Pending',
        ]);
        SaleReturn::create([
            'tenant_id' => $tenant->id,
            'return_number' => 'RET-PENDING',
            'receipt_number' => 'RECEIPT-001',
            'product_name' => 'Returned Product',
            'status' => 'Pending',
        ]);
        User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Cashier',
            'status' => 'Suspended',
            'email_verified_at' => now(),
        ]);
        Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Suspended Outlet',
            'code' => 'SUSP-01',
            'type' => 'Sub-Branch',
            'location' => 'Test',
            'status' => 'Suspended',
        ]);

        $this->actingAs($owner)
            ->getJson('/sidebar-notifications')
            ->assertOk()
            ->assertJsonPath('counts.pending_sales', 1)
            ->assertJsonPath('counts.pending_returns', 1)
            ->assertJsonPath('counts.low_stock', 1)
            ->assertJsonPath('counts.invoices_to_review', 1)
            ->assertJsonPath('counts.pending_purchases', 1)
            ->assertJsonPath('counts.suppliers_with_balance', 1)
            ->assertJsonPath('counts.customers_with_balance', 1)
            ->assertJsonPath('counts.suspended_users', 1)
            ->assertJsonPath('counts.inactive_branches', 1)
            ->assertJsonPath('counts.sales_today', 1)
            ->assertJsonPath('counts.products_added_today', 1)
            ->assertJsonPath('counts.categories_added_today', 1)
            ->assertJsonPath('counts.expenses_today', 1)
            ->assertJsonPath('counts.dashboard_activity', 5);
    }

    public function test_demo_tenants_receive_no_sidebar_notification_counts(): void
    {
        $tenant = Tenant::factory()->create([
            'status' => 'Active',
            'is_demo' => true,
            'enabled_modules' => ['sales', 'inventory'],
        ]);
        $owner = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($owner)
            ->getJson('/sidebar-notifications')
            ->assertOk()
            ->assertExactJson(['counts' => []]);
    }

    public function test_notification_counts_respect_enabled_modules_and_user_permissions(): void
    {
        $tenant = Tenant::factory()->create([
            'status' => 'Active',
            'enabled_modules' => ['sales', 'inventory'],
        ]);
        $cashier = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Cashier',
            'email_verified_at' => now(),
        ]);
        Product::create([
            'tenant_id' => $tenant->id,
            'name' => 'Low Stock Item',
            'stock_quantity' => 0,
            'reorder_level' => 5,
            'status' => 'Active',
        ]);
        Sale::create([
            'tenant_id' => $tenant->id,
            'receipt_number' => 'PENDING-SALE',
            'total' => 500,
            'payment_method' => 'Credit',
            'payment_status' => 'Pending',
        ]);

        $this->actingAs($cashier)
            ->getJson('/sidebar-notifications')
            ->assertOk()
            ->assertJsonPath('counts.pending_sales', 1)
            ->assertJsonMissingPath('counts.low_stock')
            ->assertJsonMissingPath('counts.categories_added_today')
            ->assertJsonMissingPath('counts.pending_purchases');
    }
}
