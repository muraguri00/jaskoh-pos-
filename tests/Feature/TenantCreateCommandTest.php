<?php

namespace Tests\Feature;

use App\Mail\TenantAccountCredentials;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TenantCreateCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_provisions_a_tenant_and_owner_from_terminal_options(): void
    {
        Mail::fake();
        $this->createPlatformAdmin();

        $this->artisan('tenant:create', [
            'name' => 'Example Wholesale',
            '--email' => 'contact@example.com',
            '--owner-name' => 'Jordan Owner',
            '--owner-email' => 'jordan@example.com',
            '--owner-password' => 'Secure-Owner-Password-123',
            '--phone' => '+254700000000',
            '--address' => 'Nairobi',
            '--business-type' => 'Wholesale',
            '--plan' => 'Basic',
            '--enable-mpesa-till' => true,
            '--branch-count' => 1,
            '--currency' => 'KES',
            '--country' => 'Kenya',
            '--billing-cycle' => 'Monthly',
        ])
            ->expectsQuestion('Platform administrator email', 'platform-admin@example.com')
            ->expectsQuestion('Platform administrator password', 'Platform-admin-password-123')
            ->expectsConfirmation('Enable Cash?', 'yes')
            ->expectsConfirmation('Enable M-Pesa Till?', 'yes')
            ->expectsQuestion('M-Pesa Till number (digits only)', '123456')
            ->expectsConfirmation('Enable M-Pesa Paybill?', 'no')
            ->expectsConfirmation('Enable Card / PDQ?', 'no')
            ->expectsConfirmation('Enable Bank / Pesalink?', 'no')
            ->expectsConfirmation('Enable Customer Credit?', 'no')
            ->expectsConfirmation('Customize the enabled modules?', 'no')
            ->expectsConfirmation('Create this tenant and email the Owner login details?', 'yes')
            ->assertExitCode(0);

        $tenant = Tenant::where('email', 'contact@example.com')->firstOrFail();
        $owner = User::where('email', 'jordan@example.com')->firstOrFail();

        $this->assertSame('Example Wholesale', $tenant->name);
        $this->assertSame('Nairobi', $tenant->address);
        $this->assertSame('Wholesale', $tenant->business_type);
        $this->assertSame('Basic', $tenant->plan);
        $this->assertSame($tenant->id, $owner->tenant_id);
        $this->assertSame('Jordan Owner', $owner->name);
        $this->assertTrue(Hash::check('Secure-Owner-Password-123', $owner->password));
        $this->assertContains('purchases', $tenant->enabled_modules);
        $this->assertTrue(collect($tenant->settings['payment_methods'])->contains(
            fn (array $method) => $method['code'] === 'cash' && $method['enabled']
        ));
        $this->assertTrue(collect($tenant->settings['payment_methods'])->contains(
            fn (array $method) => $method['code'] === 'mpesa_till'
                && $method['enabled']
                && $method['details']['till_number'] === '123456'
        ));
        Mail::assertSent(TenantAccountCredentials::class, function (TenantAccountCredentials $mail) use ($tenant): bool {
            $content = $mail->content()->htmlString;

            return $mail->hasTo('jordan@example.com')
                && $mail->businessName === $tenant->name
                && $mail->ownerName === 'Jordan Owner'
                && $mail->loginEmail === 'jordan@example.com'
                && $mail->password === 'Secure-Owner-Password-123'
                && $mail->loginUrl === url('/login?tenant='.$tenant->slug)
                && str_contains($content, 'Example Wholesale login page')
                && str_contains($content, 'Secure-Owner-Password-123')
                && str_contains($content, $mail->loginUrl);
        });
    }

    public function test_non_interactive_tenant_creation_is_rejected_before_provisioning(): void
    {
        $this->artisan('tenant:create', ['--no-interaction' => true])
            ->expectsOutputToContain('requires an interactive terminal')
            ->assertExitCode(1);

        $this->assertSame(0, Tenant::count());
    }

    public function test_invalid_platform_credentials_block_tenant_creation(): void
    {
        Mail::fake();

        $this->artisan('tenant:create', [
            'name' => 'Invalid Till Store',
            '--email' => 'contact@invalid-till.example',
            '--owner-name' => 'Owner',
            '--owner-email' => 'owner@invalid-till.example',
            '--owner-password' => 'Secure-Owner-Password-123',
        ])
            ->expectsQuestion('Platform administrator email', 'not-an-admin@example.com')
            ->expectsQuestion('Platform administrator password', 'wrong-password')
            ->expectsOutputToContain('credentials are invalid')
            ->assertExitCode(1);

        $this->assertSame(0, Tenant::where('email', 'contact@invalid-till.example')->count());
        Mail::assertNothingSent();
    }

    public function test_it_guides_the_user_through_new_tenant_setup(): void
    {
        Mail::fake();
        $this->createPlatformAdmin();

        $this->artisan('tenant:create')
            ->expectsQuestion('Platform administrator email', 'platform-admin@example.com')
            ->expectsQuestion('Platform administrator password', 'Platform-admin-password-123')
            ->expectsQuestion('Business/store name', 'Guided Market')
            ->expectsQuestion('Business contact email', 'contact@guided.example')
            ->expectsQuestion('Owner full name', 'Alex Owner')
            ->expectsQuestion('Owner login email', 'alex@guided.example')
            ->expectsQuestion('Business phone (optional)', '+254700000000')
            ->expectsQuestion('Business address (optional)', 'Nairobi')
            ->expectsChoice('Subscription plan', 'Pro', ['Basic', 'Pro', 'Enterprise'])
            ->expectsChoice('Business type', 'Wholesale', [
                'Supermarket', 'Wholesale', 'Hardware', 'Electronics', 'Clothing & Apparel',
                'Clothing', 'Pharmacy', 'Restaurant', 'General Trade', 'Bakery', 'Petrol Station',
            ])
            ->expectsQuestion('Number of branches', '1')
            ->expectsChoice('Currency', 'KES', ['KES', 'USD', 'UGX', 'TZS'])
            ->expectsQuestion('Country', 'Kenya')
            ->expectsChoice('Billing cycle', 'Monthly', ['Weekly', 'Monthly', 'Quarterly', 'Semi-Annual', 'Annual'])
            ->expectsConfirmation('Enable Cash?', 'yes')
            ->expectsConfirmation('Enable M-Pesa Till?', 'yes')
            ->expectsQuestion('M-Pesa Till number (digits only)', 'yes')
            ->expectsQuestion('M-Pesa Till number (digits only)', '654321')
            ->expectsConfirmation('Enable M-Pesa Paybill?', 'no')
            ->expectsConfirmation('Enable Card / PDQ?', 'no')
            ->expectsConfirmation('Enable Bank / Pesalink?', 'no')
            ->expectsConfirmation('Enable Customer Credit?', 'yes')
            ->expectsConfirmation('Customize the enabled modules?', 'no')
            ->expectsConfirmation('Create this tenant and email the Owner login details?', 'yes')
            ->expectsOutputToContain('Review tenant details before saving:')
            ->expectsOutputToContain('Tenant provisioned successfully')
            ->expectsOutputToContain('Owner Name:  Alex Owner')
            ->assertExitCode(0);

        $tenant = Tenant::where('email', 'contact@guided.example')->firstOrFail();
        $owner = User::where('email', 'alex@guided.example')->firstOrFail();

        $this->assertSame('Alex Owner', $owner->name);
        $this->assertSame('Nairobi', $tenant->address);
        $this->assertSame('Wholesale', $tenant->business_type);
        $this->assertTrue(collect($tenant->settings['payment_methods'])->contains(
            fn (array $method) => $method['code'] === 'mpesa_till'
                && $method['enabled']
                && $method['details']['till_number'] === '654321'
        ));
        $this->assertTrue(collect($tenant->settings['payment_methods'])->contains(
            fn (array $method) => $method['code'] === 'credit' && $method['enabled']
        ));
        $this->assertNotEmpty($owner->password);
        Mail::assertSent(TenantAccountCredentials::class, fn (TenantAccountCredentials $mail): bool => $mail->hasTo('alex@guided.example')
            && $mail->loginUrl === url('/login?tenant='.$tenant->slug));
    }

    private function createPlatformAdmin(): User
    {
        return User::factory()->create([
            'name' => 'Platform Admin',
            'email' => 'platform-admin@example.com',
            'password' => Hash::make('Platform-admin-password-123'),
            'tenant_id' => null,
            'is_super_admin' => true,
            'status' => 'Active',
        ]);
    }
}
