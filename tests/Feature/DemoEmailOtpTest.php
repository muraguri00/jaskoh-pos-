<?php

namespace Tests\Feature;

use App\Mail\DemoEmailOtp;
use App\Mail\DemoAccessCredentials;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DemoEmailOtpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->artisan('db:seed', ['--class' => 'TenantSeeder']);
    }

    public function test_getting_the_otp_endpoint_redirects_to_the_welcome_page(): void
    {
        $this->get('/demo/email-otp')
            ->assertRedirect('/')
            ->assertSessionHas('status', 'Request your email verification code from the welcome page.');
    }

    public function test_it_sends_and_verifies_a_demo_email_otp(): void
    {
        Mail::fake();

        $this->post('/demo/email-otp', ['email' => 'Demo@Example.com'])
            ->assertRedirect('/');

        $otp = null;
        Mail::assertSent(DemoEmailOtp::class, function (DemoEmailOtp $mail) use (&$otp): bool {
            $otp = $mail->otp;

            return true;
        });

        $this->assertMatchesRegularExpression('/^\d{6}$/', $otp);

        $this->post('/demo/email-otp/verify', $this->verificationData($otp))
            ->assertRedirect('/')
            ->assertSessionHas('demoCredentials.role', 'Owner');

        $this->assertSame('demo@example.com', session('demo_verified_email'));
        $this->assertIsInt(session('demo_email_verified_at'));
        $this->assertArrayNotHasKey('password', session('demo_access'));
        $this->assertSame(7, session('demo_access.days'));
        $credentials = null;
        Mail::assertSent(DemoAccessCredentials::class, function (DemoAccessCredentials $mail): bool {
            return $mail->hasTo('demo@example.com') && $mail->role === 'Owner';
        });
        Mail::assertSent(DemoAccessCredentials::class, function (DemoAccessCredentials $mail) use (&$credentials): bool {
            $credentials = $mail;

            return true;
        });
        $loginUser = User::where('email', $credentials->loginEmail)->firstOrFail();
        $this->assertTrue(Hash::check($credentials->password, $loginUser->password));
        $this->assertSame($credentials->loginEmail, session('demo_access.login_email'));
        $this->assertNotNull(Cache::get('demo-access:nairobi-fresh-mart:'.hash('sha256', $credentials->loginEmail)));

        $this->post('/login?tenant=nairobi-fresh-mart', [
            'email' => $credentials->loginEmail,
            'password' => $credentials->password,
        ])->assertRedirect('/dashboard');

        $this->assertSame(7, session('demo_session.days'));
        $this->assertSame(session('demo_access.expires_at'), session('demo_session.expires_at'));
        $this->get('/dashboard')->assertOk();
    }

    public function test_verified_access_launches_the_selected_role_with_the_server_expiry(): void
    {
        Mail::fake();

        $this->post('/demo/email-otp', ['email' => 'manager@example.com']);
        $otp = null;
        Mail::assertSent(DemoEmailOtp::class, function (DemoEmailOtp $mail) use (&$otp): bool {
            $otp = $mail->otp;

            return true;
        });

        $verification = array_merge($this->verificationData($otp), [
            'email' => 'manager@example.com',
            'role' => 'Manager',
            'days' => 3,
        ]);
        $this->post('/demo/email-otp/verify', $verification)->assertRedirect('/');

        $credentials = null;
        Mail::assertSent(DemoAccessCredentials::class, function (DemoAccessCredentials $mail) use (&$credentials): bool {
            $credentials = $mail;

            return true;
        });

        $this->post('/demo-login', [
            'tenant' => 'nairobi-fresh-mart',
            'role' => 'Manager',
            'data_mode' => 'mock',
            'days' => 3,
        ])->assertRedirect('/dashboard?tenant=nairobi-fresh-mart');

        $this->assertAuthenticatedAs(User::where('email', $credentials->loginEmail)->firstOrFail());
        $this->assertSame('Manager', session('demo_session.role'));
        $this->assertSame(3, session('demo_session.days'));
        $this->assertSame(session('demo_access.expires_at'), session('demo_session.expires_at'));
        $this->get('/dashboard?tenant=nairobi-fresh-mart')->assertOk();
    }

    public function test_email_otp_verification_provisions_a_missing_metro_demo_tenant(): void
    {
        Mail::fake();
        Tenant::where('slug', 'metro-wholesale-retail')->delete();

        $this->post('/demo/email-otp', ['email' => 'metro@example.com']);
        $otp = null;
        Mail::assertSent(DemoEmailOtp::class, function (DemoEmailOtp $mail) use (&$otp): bool {
            $otp = $mail->otp;

            return true;
        });

        $this->post('/demo/email-otp/verify', array_merge(
            $this->verificationData($otp),
            [
                'email' => 'metro@example.com',
                'tenant' => 'metro-wholesale-retail',
                'data_mode' => 'mock',
            ],
        ))->assertRedirect('/');

        $tenant = Tenant::where('slug', 'metro-wholesale-retail')->firstOrFail();
        $this->assertTrue($tenant->is_demo);
        $this->assertSame('Wholesale', $tenant->business_type);
        $this->assertSame($tenant->slug, session('demo_access.tenant_slug'));

        Mail::assertSent(DemoAccessCredentials::class, function (DemoAccessCredentials $mail): bool {
            return str_contains($mail->accessUrl, 'tenant=metro-wholesale-retail');
        });
    }

    public function test_it_rejects_an_incorrect_otp(): void
    {
        Mail::fake();

        $this->post('/demo/email-otp', ['email' => 'demo@example.com']);

        $this->post('/demo/email-otp/verify', $this->verificationData('000000'))
            ->assertSessionHasErrors('otp');

        $this->assertNull(session('demo_email_verified_at'));
    }

    public function test_it_rejects_an_expired_otp(): void
    {
        Mail::fake();
        $sentAt = now();

        $this->post('/demo/email-otp', ['email' => 'demo@example.com']);

        $otp = null;
        Mail::assertSent(DemoEmailOtp::class, function (DemoEmailOtp $mail) use (&$otp): bool {
            $otp = $mail->otp;

            return true;
        });

        Carbon::setTestNow($sentAt->copy()->addMinutes(10));

        $this->post('/demo/email-otp/verify', $this->verificationData($otp))
            ->assertSessionHasErrors('otp');

        Carbon::setTestNow();
        $this->assertNull(session('demo_email_verified_at'));
    }

    public function test_it_locks_out_after_five_incorrect_attempts(): void
    {
        Mail::fake();
        $this->post('/demo/email-otp', ['email' => 'demo@example.com']);

        $otp = null;
        Mail::assertSent(DemoEmailOtp::class, function (DemoEmailOtp $mail) use (&$otp): bool {
            $otp = $mail->otp;

            return true;
        });

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/demo/email-otp/verify', $this->verificationData('000000'))
                ->assertSessionHasErrors('otp');
        }

        $this->post('/demo/email-otp/verify', $this->verificationData($otp))
            ->assertSessionHasErrors('otp');

        $this->assertNull(session('demo_email_verified_at'));
    }

    public function test_it_does_not_mark_email_verified_when_sending_fails(): void
    {
        Mail::shouldReceive('to')->once()->with('demo@example.com')->andThrow(new \RuntimeException('SMTP unavailable'));

        $this->post('/demo/email-otp', ['email' => 'demo@example.com'])
            ->assertSessionHasErrors('email');

        $this->assertNull(session('demo_email_verified_at'));
    }

    private function verificationData(string $otp): array
    {
        return [
            'email' => 'demo@example.com',
            'otp' => $otp,
            'tenant' => 'nairobi-fresh-mart',
            'role' => 'Owner',
            'data_mode' => 'mock',
            'days' => 7,
        ];
    }
}
