<?php

namespace Tests\Feature;

use App\Models\MpesaPaymentIntent;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MpesaC2BTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.domain' => 'localhost',
            'mpesa.c2b_callback_base_url' => 'https://pos.example.test',
            'mpesa.env' => 'sandbox',
        ]);

        Http::fake([
            '*/oauth/v1/generate*' => Http::response(['access_token' => 'test-token'], 200),
            '*/mpesa/c2b/v1/registerurl' => Http::response(['ResponseCode' => '0'], 200),
        ]);
    }

    public function test_paybill_checkout_creates_unique_intent_and_registers_callback_urls(): void
    {
        [$tenant, $user] = $this->createTenantUser();

        $response = $this->actingAs($user)->postJson('/mpesa/c2b-intents', [
            'amount' => 120.25,
            'payment_method_code' => 'mpesa_paybill',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('amount', 121);

        $intent = MpesaPaymentIntent::firstOrFail();
        $this->assertSame('Pending', $intent->status);
        $this->assertSame($tenant->id, $intent->tenant_id);
        $this->assertSame(10, strlen($intent->reference));

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/mpesa/c2b/v1/registerurl')
            && $request['ShortCode'] === '123456'
            && str_contains($request['ConfirmationURL'], '/mpesa/c2b/')
            && ! str_contains($request['ConfirmationURL'], $tenant->slug)
            && str_ends_with($request['ConfirmationURL'], '/confirmation'));
    }

    public function test_matching_c2b_confirmation_is_reported_to_the_cashier(): void
    {
        [$tenant, $user] = $this->createTenantUser();
        $intent = $this->createIntent($tenant, $user);

        $this->postC2bConfirmation([
            'TransID' => 'QW12345678',
            'TransAmount' => '250.00',
            'BusinessShortCode' => '123456',
            'BillRefNumber' => $intent->reference,
            'MSISDN' => '254712345678',
            'FirstName' => 'Jane',
            'LastName' => 'Doe',
        ])->assertOk()->assertJsonPath('ResultCode', 0);

        $this->actingAs($user)->getJson('/mpesa/c2b-intents/'.$intent->id)
            ->assertOk()
            ->assertJsonPath('status', 'confirmed')
            ->assertJsonPath('code', 'QW12345678')
            ->assertJsonPath('payer_name', 'Jane Doe');
    }

    public function test_wrong_amount_does_not_confirm_a_paybill_intent(): void
    {
        [$tenant, $user] = $this->createTenantUser();
        $intent = $this->createIntent($tenant, $user);

        $this->postC2bConfirmation([
            'TransID' => 'QW12345679',
            'TransAmount' => '249.00',
            'BusinessShortCode' => '123456',
            'BillRefNumber' => $intent->reference,
        ])->assertOk();

        $this->assertSame('Pending', $intent->fresh()->status);
    }

    public function test_wrong_transaction_type_does_not_confirm_a_paybill_intent(): void
    {
        [$tenant, $user] = $this->createTenantUser();
        $intent = $this->createIntent($tenant, $user);

        $this->postC2bConfirmation([
            'TransID' => 'QW12345683',
            'TransAmount' => '250.00',
            'BusinessShortCode' => '123456',
            'TransType' => 'Buy Goods',
            'BillRefNumber' => $intent->reference,
        ])->assertOk();

        $this->assertSame('Pending', $intent->fresh()->status);
    }

    public function test_configured_till_can_use_c2b_when_callback_returns_the_unique_reference(): void
    {
        [$tenant, $user] = $this->createTenantUser();
        $tenant->update([
            'settings' => [
                'mpesa_consumer_key' => 'consumer-key',
                'mpesa_consumer_secret' => 'consumer-secret',
                'payment_methods' => [[
                    'type' => 'Mobile Money',
                    'id' => 'pm_mpesa_till',
                    'code' => 'mpesa_till',
                    'name' => 'M-Pesa Till',
                    'enabled' => true,
                    'details' => ['till_number' => '523910'],
                ]],
            ],
        ]);

        $createResponse = $this->actingAs($user)->postJson('/mpesa/c2b-intents', [
            'amount' => 250,
            'payment_method_code' => 'mpesa_till',
        ])->assertOk()
            ->assertJsonPath('channel', 'till')
            ->assertJsonPath('shortcode', '523910');

        $intent = MpesaPaymentIntent::findOrFail($createResponse->json('intent_id'));
        $this->postC2bConfirmation([
            'TransID' => 'QW12345681',
            'TransAmount' => '250.00',
            'BusinessShortCode' => '523910',
            'TransType' => 'Buy Goods',
            'BillRefNumber' => $intent->reference,
        ])->assertOk();

        $this->assertSame('Confirmed', $intent->fresh()->status);
    }

    public function test_till_callback_without_matching_reference_is_not_auto_confirmed(): void
    {
        [$tenant, $user] = $this->createTenantUser();
        $tenant->update([
            'settings' => [
                'mpesa_consumer_key' => 'consumer-key',
                'mpesa_consumer_secret' => 'consumer-secret',
                'payment_methods' => [[
                    'type' => 'Mobile Money',
                    'id' => 'pm_mpesa_till',
                    'code' => 'mpesa_till',
                    'name' => 'M-Pesa Till',
                    'enabled' => true,
                    'details' => ['till_number' => '523910'],
                ]],
            ],
        ]);
        $intent = $this->createIntent($tenant, $user, [
            'payment_method_code' => 'mpesa_till',
            'channel' => 'till',
            'shortcode' => '523910',
        ]);

        $this->postC2bConfirmation([
            'TransID' => 'QW12345682',
            'TransAmount' => '250.00',
            'BusinessShortCode' => '523910',
            'TransType' => 'Buy Goods',
            'BillRefNumber' => '',
        ])->assertOk();

        $this->assertSame('Pending', $intent->fresh()->status);
    }

    public function test_only_the_cashier_who_started_an_intent_can_poll_it(): void
    {
        [$tenant, $user] = $this->createTenantUser();
        $intent = $this->createIntent($tenant, $user);
        $otherCashier = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Cashier',
        ]);

        $this->actingAs($otherCashier)->getJson('/mpesa/c2b-intents/'.$intent->id)
            ->assertNotFound();
    }

    public function test_shared_callback_resolves_the_tenant_from_the_unique_payment_reference(): void
    {
        [$tenantA] = $this->createTenantUser();
        [$tenantB, $userB] = $this->createTenantUser();
        $intentB = $this->createIntent($tenantB, $userB, ['reference' => 'TENANTB1234']);

        $this->postC2bConfirmation([
            'TransID' => 'QW12345684',
            'TransAmount' => '250.00',
            'BusinessShortCode' => '123456',
            'BillRefNumber' => $intentB->reference,
        ])->assertOk();

        $this->assertSame('Confirmed', $intentB->fresh()->status);
        $this->assertSame(0, MpesaPaymentIntent::where('tenant_id', $tenantA->id)->count());
    }

    public function test_cashier_can_cancel_only_their_pending_intent(): void
    {
        [$tenant, $user] = $this->createTenantUser();
        $intent = $this->createIntent($tenant, $user);

        $this->actingAs($user)->postJson('/mpesa/c2b-intents/'.$intent->id.'/cancel')
            ->assertOk()
            ->assertJsonPath('status', 'cancelled');

        $this->assertSame('Cancelled', $intent->fresh()->status);
    }

    public function test_confirmed_paybill_intent_can_create_only_one_sale(): void
    {
        [$tenant, $user] = $this->createTenantUser();
        $intent = $this->createIntent($tenant, $user, [
            'status' => 'Confirmed',
            'transaction_id' => 'QW12345680',
        ]);

        $salePayload = [
            'items' => [[
                'product_name' => 'Test item',
                'quantity' => 1,
                'unit_price' => 250,
                'cost_price' => 100,
            ]],
            'subtotal' => 250,
            'tax_amount' => 0,
            'discount_amount' => 0,
            'total' => 250,
            'payment_method' => 'M-Pesa PayBill',
            'mpesa_code' => 'QW12345680',
            'mpesa_intent_id' => $intent->id,
            'mpesa_payment_method_code' => 'mpesa_paybill',
        ];

        $this->actingAs($user)->post('/pos/sale', $salePayload)->assertRedirect();
        $this->assertSame('Completed', $intent->fresh()->status);
        $this->assertSame(1, Sale::where('tenant_id', $tenant->id)->count());

        $this->from('/pos')->post('/pos/sale', $salePayload)
            ->assertSessionHasErrors('mpesa_code');
        $this->assertSame(1, Sale::where('tenant_id', $tenant->id)->count());
    }

    private function createTenantUser(): array
    {
        $tenant = Tenant::factory()->create([
            'settings' => [
                'mpesa_consumer_key' => 'consumer-key',
                'mpesa_consumer_secret' => 'consumer-secret',
                'payment_methods' => [[
                    'id' => 'pm_mpesa_paybill',
                    'code' => 'mpesa_paybill',
                    'type' => 'Mobile Money',
                    'name' => 'M-Pesa PayBill',
                    'enabled' => true,
                    'details' => ['business_number' => '123456'],
                ]],
            ],
        ]);

        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'Owner',
            'is_super_admin' => false,
        ]);

        return [$tenant, $user];
    }

    private function createIntent(Tenant $tenant, User $user, array $overrides = []): MpesaPaymentIntent
    {
        return MpesaPaymentIntent::create(array_merge([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'reference' => 'POSREF1234',
            'payment_method_code' => 'mpesa_paybill',
            'channel' => 'paybill',
            'shortcode' => '123456',
            'amount' => 250,
            'status' => 'Pending',
            'expires_at' => now()->addMinutes(5),
        ], $overrides));
    }

    private function postC2bConfirmation(array $payload)
    {
        $signature = hash_hmac('sha256', 'mpesa-c2b-callback', config('mpesa.callback_secret'));
        $payload['TransType'] ??= 'Pay Bill';

        return $this->postJson('/mpesa/c2b/'.$signature.'/confirmation', $payload);
    }
}
