<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InventoryInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $user;

    private Supplier $supplier;

    private Branch $branch;

    private Product $product;

    private Purchase $purchase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->tenant = Tenant::create([
            'name' => 'Mega Supermarket',
            'slug' => 'mega-supermarket',
            'email' => 'mega@example.com',
            'business_type' => 'Retail',
            'status' => 'Active',
        ]);

        $this->user = User::factory()->create([
            'tenant_id' => $this->tenant->id,
            'role' => 'Manager',
        ]);

        $this->supplier = Supplier::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Kenya Dairies Ltd',
            'status' => 'Active',
        ]);

        $this->branch = Branch::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'HQ Store',
            'status' => 'Active',
        ]);

        $this->product = Product::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'name' => 'UHT Milk 500ml',
            'sku' => 'UHT-001',
            'cost_price' => 50.00,
            'selling_price' => 65.00,
            'stock_quantity' => 20,
            'status' => 'Active',
        ]);

        $this->purchase = Purchase::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->user->id,
            'supplier_id' => $this->supplier->id,
            'branch_id' => $this->branch->id,
            'po_number' => 'PO-1001',
            'order_date' => now()->toDateString(),
            'items_description' => 'UHT Milk 500ml (100 units)',
            'total_amount' => 5000.00,
            'status' => 'Pending',
        ]);
    }

    public function test_user_can_access_inventory_invoices_page(): void
    {
        $response = $this->actingAs($this->user)
            ->withSession(['current_tenant_id' => $this->tenant->id])
            ->get('/inventory/invoices');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('inventory/Invoices')
            ->has('invoices')
            ->has('purchases')
            ->has('suppliers')
            ->has('stats')
        );
    }

    public function test_user_can_upload_and_store_invoice_under_inventory(): void
    {
        $file = UploadedFile::fake()->create('tax_invoice.pdf', 500, 'application/pdf');

        $response = $this->actingAs($this->user)
            ->withSession(['current_tenant_id' => $this->tenant->id])
            ->postJson('/inventory/invoices/upload', [
                'purchase_id' => $this->purchase->id,
                'invoice_file' => $file,
                'attach_only' => true,
                'invoice_number' => 'INV-KDL-99',
            ]);

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'attached' => true,
        ]);

        $this->assertDatabaseHas('purchase_invoices', [
            'tenant_id' => $this->tenant->id,
            'purchase_id' => $this->purchase->id,
            'invoice_number' => 'INV-KDL-99',
            'reconciliation_status' => 'MATCHED',
        ]);
    }

    public function test_user_can_delete_archived_invoice(): void
    {
        $filePath = "tenants/{$this->tenant->id}/invoices/sample.pdf";
        Storage::disk('local')->put($filePath, 'pdf-content');

        $invoice = PurchaseInvoice::create([
            'tenant_id' => $this->tenant->id,
            'purchase_id' => $this->purchase->id,
            'invoice_number' => 'INV-DEL-01',
            'total_amount' => 5000.00,
            'file_path' => $filePath,
            'file_name' => 'sample.pdf',
            'mime_type' => 'application/pdf',
            'status' => 'Verified',
        ]);

        $response = $this->actingAs($this->user)
            ->withSession(['current_tenant_id' => $this->tenant->id])
            ->delete("/inventory/invoices/{$invoice->id}");

        $response->assertRedirect();
        $this->assertDatabaseMissing('purchase_invoices', ['id' => $invoice->id]);
        Storage::disk('local')->assertMissing($filePath);
    }
}
