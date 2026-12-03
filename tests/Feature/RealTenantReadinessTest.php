<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RealTenantReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_real_tenants_start_without_seeded_product_categories(): void
    {
        $result = app(TenantProvisioningService::class)->provision([
            'name' => 'Fresh Real Merchant',
            'email' => 'fresh-real-merchant@example.test',
            'business_type' => 'Supermarket',
            'plan' => 'Pro',
            'billing_cycle' => 'Monthly',
        ]);

        $this->assertFalse((bool) $result['tenant']->is_demo);
        $this->assertSame(0, ProductCategory::where('tenant_id', $result['tenant']->id)->count());
    }

    public function test_provisioning_does_not_enable_or_assign_sample_mpesa_accounts(): void
    {
        $methods = app(TenantProvisioningService::class)->resolvePaymentMethods([], 'Real Store');

        $till = collect($methods)->firstWhere('code', 'mpesa_till');
        $paybill = collect($methods)->firstWhere('code', 'mpesa_paybill');

        $this->assertFalse($till['enabled']);
        $this->assertSame('', $till['details']['till_number']);
        $this->assertFalse($paybill['enabled']);
        $this->assertSame('', $paybill['details']['business_number']);
        $this->assertSame('', $paybill['details']['account_number']);
    }

    public function test_live_stk_push_requires_a_tenant_payment_number(): void
    {
        $tenant = Tenant::factory()->create([
            'is_demo' => false,
            'settings' => [],
        ]);
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
        ]);

        $this->actingAs($user)
            ->postJson('/mpesa/stk-push', [
                'phone' => '0712345678',
                'amount' => 100,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Configure your business M-Pesa Till or Paybill number before sending an STK payment request.');
    }

    public function test_sale_rejects_a_product_assigned_to_a_different_branch(): void
    {
        $tenant = Tenant::factory()->create([
            'enabled_modules' => ['pos', 'sales', 'products'],
        ]);
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
        ]);
        $mainBranch = $this->createBranch($tenant, 'HQ-01');
        $otherBranch = $this->createBranch($tenant, 'BR-02');
        $product = Product::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $mainBranch->id,
            'name' => 'Branch Stock Product',
            'sku' => 'BRANCH-ITEM',
            'cost_price' => 5,
            'selling_price' => 10,
            'stock_quantity' => 5,
            'status' => 'Active',
        ]);

        $this->actingAs($user)
            ->post('/pos/sale', $this->salePayload($product, $otherBranch))
            ->assertSessionHasErrors('items.0.product_id');

        $this->assertSame(5, $product->fresh()->stock_quantity);
        $this->assertSame(0, Sale::where('tenant_id', $tenant->id)->count());
    }

    public function test_sale_rejects_branch_and_product_ids_from_another_tenant(): void
    {
        $tenant = Tenant::factory()->create([
            'enabled_modules' => ['pos', 'sales', 'products'],
        ]);
        $otherTenant = Tenant::factory()->create();
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
        ]);
        $otherBranch = $this->createBranch($otherTenant, 'HQ-01');
        $otherProduct = Product::create([
            'tenant_id' => $otherTenant->id,
            'branch_id' => $otherBranch->id,
            'name' => 'Foreign Product',
            'sku' => 'FOREIGN-PRODUCT',
            'cost_price' => 5,
            'selling_price' => 10,
            'stock_quantity' => 5,
            'status' => 'Active',
        ]);

        $this->actingAs($user)
            ->post('/pos/sale', $this->salePayload($otherProduct, $otherBranch))
            ->assertSessionHasErrors(['branch_id', 'items.0.product_id']);

        $this->assertSame(5, $otherProduct->fresh()->stock_quantity);
        $this->assertSame(0, Sale::where('tenant_id', $tenant->id)->count());
    }

    public function test_live_sale_rejects_a_demo_simulation_reference(): void
    {
        $tenant = Tenant::factory()->create([
            'enabled_modules' => ['pos', 'sales', 'products'],
        ]);
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
        ]);
        $branch = $this->createBranch($tenant, 'HQ-01');
        $product = Product::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'name' => 'Simulated Payment Product',
            'sku' => 'SIMULATED-PAYMENT',
            'cost_price' => 5,
            'selling_price' => 10,
            'stock_quantity' => 5,
            'status' => 'Active',
        ]);
        $payload = $this->salePayload($product, $branch);
        $payload['payment_method'] = 'M-Pesa Buy Goods';
        $payload['mpesa_code'] = 'DEMO-QK12345678';

        $this->actingAs($user)
            ->post('/pos/sale', $payload)
            ->assertSessionHasErrors('mpesa_code');

        $this->assertSame(5, $product->fresh()->stock_quantity);
        $this->assertSame(0, Sale::where('tenant_id', $tenant->id)->count());
    }

    public function test_sale_is_saved_to_the_selected_tenant_branch_and_decrements_its_stock(): void
    {
        $tenant = Tenant::factory()->create([
            'enabled_modules' => ['pos', 'sales', 'products'],
        ]);
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
        ]);
        $branch = $this->createBranch($tenant, 'HQ-01');
        $product = Product::create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'name' => 'In-Branch Product',
            'sku' => 'IN-BRANCH',
            'cost_price' => 5,
            'selling_price' => 10,
            'stock_quantity' => 5,
            'status' => 'Active',
        ]);

        $this->actingAs($user)
            ->post('/pos/sale', $this->salePayload($product, $branch))
            ->assertSessionHasNoErrors();

        $sale = Sale::where('tenant_id', $tenant->id)->sole();
        $this->assertSame($branch->id, $sale->branch_id);
        $this->assertSame(3, $product->fresh()->stock_quantity);
    }

    private function createBranch(Tenant $tenant, string $code): Branch
    {
        return Branch::create([
            'tenant_id' => $tenant->id,
            'name' => $code === 'HQ-01' ? 'Main Store' : 'Second Store',
            'code' => $code,
            'type' => $code === 'HQ-01' ? 'Main HQ' : 'Sub-Branch',
            'location' => 'Test location',
            'status' => 'Active',
            'is_main' => $code === 'HQ-01',
        ]);
    }

    private function salePayload(Product $product, Branch $branch): array
    {
        return [
            'branch_id' => $branch->id,
            'items' => [[
                'product_id' => $product->id,
                'product_name' => $product->name,
                'quantity' => 2,
                'unit_price' => 10,
                'cost_price' => 5,
            ]],
            'subtotal' => 20,
            'tax_amount' => 0,
            'discount_amount' => 0,
            'total' => 20,
            'payment_method' => 'Cash',
        ];
    }
}
