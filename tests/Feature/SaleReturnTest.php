<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaleReturnTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_access_returns_page(): void
    {
        $tenant = Tenant::factory()->create([
            'enabled_modules' => ['sales', 'pos'],
        ]);

        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Manager',
        ]);

        $response = $this->actingAs($user)->get(route('sales.returns'));
        $response->assertStatus(200);
    }

    public function test_user_can_lookup_receipt_by_barcode_or_number(): void
    {
        $tenant = Tenant::factory()->create([
            'enabled_modules' => ['sales'],
        ]);

        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Cashier',
        ]);

        $product = Product::create([
            'tenant_id' => $tenant->id,
            'name' => 'Safari Bread 400g',
            'sku' => 'SAF-BRD-400',
            'barcode' => '616110001001',
            'cost_price' => 55,
            'selling_price' => 65,
            'stock_quantity' => 20,
            'status' => 'Active',
        ]);

        $sale = Sale::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'receipt_number' => 'REC-20261012-0042',
            'subtotal' => 130,
            'total' => 130,
            'profit' => 20,
            'payment_method' => 'Cash',
            'payment_status' => 'Completed',
            'customer_name' => 'Jane Mwangi',
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 2,
            'unit_price' => 65,
            'cost_price' => 55,
            'total' => 130,
        ]);

        // Simulating barcode gun scan including surrounding Code 39 asterisks
        $response = $this->actingAs($user)->getJson(route('sales.returns.lookup', ['receipt' => '*REC-20261012-0042*']));

        $response->assertStatus(200);
        $response->assertJson([
            'found' => true,
            'sale' => [
                'receipt_number' => 'REC-20261012-0042',
                'customer_name' => 'Jane Mwangi',
                'payment_method' => 'Cash',
                'total' => 130,
            ],
        ]);
    }

    public function test_user_can_process_return_and_restock_product(): void
    {
        $tenant = Tenant::factory()->create([
            'enabled_modules' => ['sales', 'products'],
        ]);

        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Manager',
        ]);

        $product = Product::create([
            'tenant_id' => $tenant->id,
            'name' => 'Milk 500ml Packet',
            'sku' => 'MLK-PKT-500',
            'barcode' => '616110002002',
            'cost_price' => 50,
            'selling_price' => 60,
            'stock_quantity' => 10,
            'status' => 'Active',
        ]);

        $sale = Sale::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'receipt_number' => 'REC-20261012-9988',
            'subtotal' => 120,
            'total' => 120,
            'profit' => 15,
            'payment_method' => 'M-Pesa',
            'payment_status' => 'Completed',
        ]);

        $saleItem = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 2,
            'unit_price' => 60,
            'cost_price' => 50,
            'total' => 120,
        ]);

        $response = $this->actingAs($user)->post(route('sales.returns.store'), [
            'receipt_number' => 'REC-20261012-9988',
            'sale_id' => $sale->id,
            'customer_name' => 'Walk-in Customer',
            'refund_method' => 'M-Pesa',
            'notes' => 'Customer purchased wrong brand',
            'items' => [
                [
                    'sale_item_id' => $saleItem->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'quantity' => 1,
                    'unit_price' => 60,
                    'refund_amount' => 60,
                    'reason' => 'Customer Change of Mind',
                    'restock' => true,
                ],
            ],
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        // Check SaleReturn was recorded
        $this->assertDatabaseHas('sale_returns', [
            'tenant_id' => $tenant->id,
            'receipt_number' => 'REC-20261012-9988',
            'product_name' => 'Milk 500ml Packet',
            'quantity' => 1,
            'refund_amount' => 60,
            'refund_method' => 'M-Pesa',
            'restock' => true,
        ]);

        // Check product stock was incremented by 1 (10 -> 11)
        $product->refresh();
        $this->assertEquals(11, $product->stock_quantity);
    }

    public function test_user_cannot_return_more_units_than_were_sold(): void
    {
        $tenant = Tenant::factory()->create([
            'enabled_modules' => ['sales', 'products'],
        ]);

        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Manager',
        ]);

        $product = Product::create([
            'tenant_id' => $tenant->id,
            'name' => 'Yogurt 200ml',
            'sku' => 'YOG-200',
            'barcode' => '616110006006',
            'cost_price' => 35,
            'selling_price' => 45,
            'stock_quantity' => 10,
            'status' => 'Active',
        ]);

        $sale = Sale::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'receipt_number' => 'REC-20261012-2020',
            'subtotal' => 90,
            'total' => 90,
            'profit' => 20,
            'payment_method' => 'Cash',
            'payment_status' => 'Completed',
        ]);

        $saleItem = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 2,
            'unit_price' => 45,
            'cost_price' => 35,
            'total' => 90,
        ]);

        $response = $this->actingAs($user)->from(route('sales.returns'))->post(route('sales.returns.store'), [
            'receipt_number' => 'REC-20261012-2020',
            'sale_id' => $sale->id,
            'customer_name' => 'Jane Doe',
            'refund_method' => 'Cash',
            'notes' => 'Attempted over-return',
            'items' => [
                [
                    'sale_item_id' => $saleItem->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'quantity' => 3,
                    'unit_price' => 45,
                    'refund_amount' => 135,
                    'reason' => 'Customer Change of Mind',
                    'restock' => true,
                ],
            ],
        ]);

        $response->assertSessionHasErrors(['items.0.quantity']);
        $this->assertDatabaseMissing('sale_returns', [
            'receipt_number' => 'REC-20261012-2020',
            'product_name' => 'Yogurt 200ml',
        ]);
    }

    public function test_user_cannot_submit_mismatched_sale_and_receipt(): void
    {
        $tenant = Tenant::factory()->create([
            'enabled_modules' => ['sales', 'products'],
        ]);

        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Manager',
        ]);

        $product = Product::create([
            'tenant_id' => $tenant->id,
            'name' => 'Rice 5kg',
            'sku' => 'RICE-5KG',
            'barcode' => '616110007007',
            'cost_price' => 320,
            'selling_price' => 420,
            'stock_quantity' => 20,
            'status' => 'Active',
        ]);

        $sale = Sale::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'receipt_number' => 'REC-20261012-3030',
            'subtotal' => 420,
            'total' => 420,
            'profit' => 100,
            'payment_method' => 'M-Pesa',
            'payment_status' => 'Completed',
        ]);

        $saleItem = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 1,
            'unit_price' => 420,
            'cost_price' => 320,
            'total' => 420,
        ]);

        $response = $this->actingAs($user)->post(route('sales.returns.store'), [
            'receipt_number' => 'REC-20261012-9090',
            'sale_id' => $sale->id,
            'customer_name' => 'Jane Doe',
            'refund_method' => 'M-Pesa',
            'items' => [
                [
                    'sale_item_id' => $saleItem->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'quantity' => 1,
                    'unit_price' => 420,
                    'refund_amount' => 420,
                    'reason' => 'Customer Change of Mind',
                    'restock' => true,
                ],
            ],
        ]);

        $response->assertSessionHasErrors(['receipt_number']);
        $this->assertDatabaseMissing('sale_returns', [
            'receipt_number' => 'REC-20261012-9090',
            'product_name' => 'Rice 5kg',
        ]);
    }
}
