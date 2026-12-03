<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\InvoiceVerification\InvoiceVerificationProvider;
use App\Services\InvoiceVerification\MockInvoiceVerificationProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceVerificationImportTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Tenant $otherTenant;

    private User $user;

    private Supplier $supplier;

    private Branch $branch;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'name' => 'Alpha Supermarket',
            'slug' => 'alpha-market',
            'email' => 'alpha@example.com',
            'business_type' => 'Retail',
            'status' => 'Active',
        ]);

        $this->otherTenant = Tenant::create([
            'name' => 'Beta Electronics',
            'slug' => 'beta-store',
            'email' => 'beta@example.com',
            'business_type' => 'Retail',
            'status' => 'Active',
        ]);

        $this->user = User::factory()->create([
            'tenant_id' => $this->tenant->id,
            'role' => 'Manager',
        ]);

        $this->supplier = Supplier::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Nairobi Beverages Ltd',
            'tax_pin' => 'P051234567Z',
            'status' => 'Active',
        ]);

        $this->branch = Branch::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Main Branch',
            'status' => 'Active',
        ]);

        $this->product = Product::create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'name' => 'Highland Mineral Water 500ml',
            'sku' => 'HMW-500',
            'cost_price' => 25.00,
            'selling_price' => 40.00,
            'stock_quantity' => 150,
            'status' => 'Active',
        ]);
    }

    /**
     * Test 1: Successful lookup with documented provider response
     */
    public function test_successful_lookup_with_mock_provider(): void
    {
        $mockProvider = new MockInvoiceVerificationProvider('valid');
        $this->app->instance(InvoiceVerificationProvider::class, $mockProvider);

        $response = $this->actingAs($this->user)
            ->postJson(route('inventory.invoices.lookup'), [
                'cu_invoice_number' => '01100000000000000123',
                'cu_serial_number' => 'KRAMW0123456789',
                'invoice_date' => '2026-10-24',
                'seller_pin' => 'P051234567Z',
            ]);

        $response->assertOk();
        $response->assertJson([
            'result' => [
                'status' => 'VALID',
                'isVerified' => true,
                'provider' => 'Mock KRA Verification Service',
                'data' => [
                    'cu_invoice_number' => '01100000000000000123',
                    'cu_serial_number' => 'KRAMW0123456789',
                ],
            ],
            'duplicate' => null,
        ]);
    }

    /**
     * Test 2: Validation fails when CU identifiers are missing
     */
    public function test_validation_fails_when_identifiers_missing(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson(route('inventory.invoices.lookup'), [
                'cu_invoice_number' => '',
                'cu_serial_number' => '',
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['cu_invoice_number', 'cu_serial_number']);
    }

    /**
     * Test 3: Unsupported lookup provides clear status and official KRA invoice checker fallback
     */
    public function test_unsupported_lookup_provides_official_checker_url(): void
    {
        $mockProvider = new MockInvoiceVerificationProvider('unsupported');
        $this->app->instance(InvoiceVerificationProvider::class, $mockProvider);

        $response = $this->actingAs($this->user)
            ->postJson(route('inventory.invoices.lookup'), [
                'cu_invoice_number' => '01100000000000000999',
                'cu_serial_number' => 'KRAMW9999999999',
            ]);

        $response->assertOk();
        $response->assertJson([
            'result' => [
                'status' => 'UNSUPPORTED',
                'isVerified' => false,
                'requiresManualFallback' => true,
            ],
        ]);
        $this->assertStringContainsString('itax.kra.go.ke', $response->json('result.officialCheckerUrl'));
    }

    /**
     * Test 4: Provider timeout or outage handles error gracefully
     */
    public function test_provider_outage_handles_gracefully(): void
    {
        $mockProvider = new MockInvoiceVerificationProvider('unavailable');
        $this->app->instance(InvoiceVerificationProvider::class, $mockProvider);

        $response = $this->actingAs($this->user)
            ->postJson(route('inventory.invoices.lookup'), [
                'cu_invoice_number' => '01100000000000000888',
                'cu_serial_number' => 'KRAMW8888888888',
            ]);

        $response->assertOk();
        $response->assertJson([
            'result' => [
                'status' => 'UNAVAILABLE',
                'isVerified' => false,
                'requiresManualFallback' => true,
            ],
        ]);
    }

    /**
     * Test 5: Manual fallback and saving imported invoice
     */
    public function test_manual_fallback_saving_imported_invoice(): void
    {
        $initialStock = $this->product->fresh()->stock_quantity;
        $initialSalesCount = Sale::where('tenant_id', $this->tenant->id)->count();

        $payload = [
            'cu_invoice_number' => '0110999888777',
            'cu_serial_number' => 'ETR999888',
            'invoice_date' => '2026-10-25',
            'seller_name' => 'Highland Producers Ltd',
            'seller_pin' => 'P059998887Z',
            'buyer_name' => 'Alpha Supermarket',
            'buyer_pin' => 'P051112223A',
            'currency' => 'KES',
            'subtotal' => 10000.00,
            'tax_amount' => 1600.00,
            'total_amount' => 11600.00,
            'items' => [
                [
                    'name' => 'Highland Fresh Milk 500ml',
                    'quantity' => 200,
                    'unit_price' => 50,
                    'discount' => 0,
                    'tax_rate' => 16,
                    'tax_amount' => 1600,
                    'line_total' => 11600,
                ],
            ],
            'payment_reference' => 'MPESA-QZX789',
            'notes' => 'Received from morning delivery van',
            'verification_status' => 'MANUALLY_ENTERED',
            'lookup_provider' => 'MANUAL_ENTRY',
            'import_source' => 'MANUAL_ENTRY',
        ];

        $response = $this->actingAs($this->user)
            ->postJson(route('inventory.invoices.import'), $payload);

        $response->assertOk();
        $response->assertJson(['success' => true]);

        // Verify archived PurchaseInvoice record
        $this->assertDatabaseHas('purchase_invoices', [
            'tenant_id' => $this->tenant->id,
            'cu_invoice_number' => '0110999888777',
            'cu_serial_number' => 'ETR999888',
            'seller_name' => 'Highland Producers Ltd',
            'total_amount' => 11600.00,
            'import_source' => 'MANUAL_ENTRY',
            'verification_status' => 'MANUALLY_ENTERED',
            'file_path' => null, // No file required
        ]);

        // Financial safety assertions:
        // 1. Stock quantity must remain unchanged
        $this->assertEquals($initialStock, $this->product->fresh()->stock_quantity);
        // 2. Sales count must not change
        $this->assertEquals($initialSalesCount, Sale::where('tenant_id', $this->tenant->id)->count());
    }

    /**
     * Test 6: Duplicate detection warns user before saving and prevents accidental overwrite
     */
    public function test_duplicate_detection_warns_and_prevents_duplicate(): void
    {
        // Pre-create an invoice in the tenant
        PurchaseInvoice::create([
            'tenant_id' => $this->tenant->id,
            'invoice_number' => 'CU-ORIG-001',
            'cu_invoice_number' => '0110123456789',
            'cu_serial_number' => 'ETR012345',
            'control_unit_code' => 'ETR012345',
            'invoice_date' => '2026-10-20',
            'subtotal' => 5000.00,
            'tax_amount' => 800.00,
            'total_amount' => 5800.00,
            'po_expected_total' => 5800.00,
            'variance_amount' => 0,
            'status' => 'Verified',
            'reconciliation_status' => 'MATCHED',
        ]);

        // Attempt to import the same CU invoice without override
        $response = $this->actingAs($this->user)
            ->postJson(route('inventory.invoices.import'), [
                'cu_invoice_number' => '0110123456789',
                'cu_serial_number' => 'ETR012345',
                'total_amount' => 5800.00,
            ]);

        $response->assertStatus(422);
        $response->assertJson([
            'success' => false,
            'duplicate' => true,
        ]);

        // With override_duplicate = true, user confirms
        $overrideResponse = $this->actingAs($this->user)
            ->postJson(route('inventory.invoices.import'), [
                'cu_invoice_number' => '0110123456789',
                'cu_serial_number' => 'ETR012345',
                'total_amount' => 5800.00,
                'override_duplicate' => true,
            ]);

        $overrideResponse->assertOk();
    }

    /**
     * Test 7: Tenant isolation strictly enforced
     */
    public function test_tenant_isolation_strictly_enforced(): void
    {
        // Create an invoice belonging to Beta Electronics
        PurchaseInvoice::create([
            'tenant_id' => $this->otherTenant->id,
            'invoice_number' => 'BETA-INV-100',
            'cu_invoice_number' => 'BETA-CU-999',
            'cu_serial_number' => 'BETA-SERIAL-999',
            'total_amount' => 25000.00,
            'po_expected_total' => 25000.00,
            'variance_amount' => 0,
            'status' => 'Verified',
            'reconciliation_status' => 'MATCHED',
        ]);

        // User from Alpha Supermarket checks duplicate for BETA-CU-999 -> must NOT see Beta's invoice as duplicate
        $dupCheckResponse = $this->actingAs($this->user)
            ->postJson(route('inventory.invoices.check-duplicate'), [
                'cu_invoice_number' => 'BETA-CU-999',
                'cu_serial_number' => 'BETA-SERIAL-999',
            ]);

        $dupCheckResponse->assertOk();
        $dupCheckResponse->assertJson(['exists' => false]);
    }

    /**
     * Test 8: User can verify/send stored invoice directly to eTIMS
     */
    public function test_user_can_verify_existing_invoice_with_etims(): void
    {
        $mockProvider = new MockInvoiceVerificationProvider('valid');
        $this->app->instance(InvoiceVerificationProvider::class, $mockProvider);

        $invoice = PurchaseInvoice::create([
            'tenant_id' => $this->tenant->id,
            'invoice_number' => 'CU-INV-VERIFY-001',
            'cu_invoice_number' => 'CU-INV-VERIFY-001',
            'cu_serial_number' => 'KRAMW004999',
            'total_amount' => 14500.00,
            'subtotal' => 12500.00,
            'tax_amount' => 2000.00,
            'po_expected_total' => 14500.00,
            'variance_amount' => 0,
            'verification_status' => 'UNVERIFIED',
            'status' => 'Verified',
            'reconciliation_status' => 'MATCHED',
        ]);

        $response = $this->actingAs($this->user)
            ->postJson(route('inventory.invoices.verify-etims', $invoice->id));

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'is_verified' => true,
            'status' => 'VALID',
        ]);

        $this->assertDatabaseHas('purchase_invoices', [
            'id' => $invoice->id,
            'verification_status' => 'VALID',
        ]);
    }
}
