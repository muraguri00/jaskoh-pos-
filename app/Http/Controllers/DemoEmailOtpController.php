<?php

namespace App\Http\Controllers;

use App\Mail\DemoAccessCredentials;
use App\Mail\DemoEmailOtp;
use App\Models\Tenant;
use App\Models\User;
use App\Services\DemoDatabaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DemoEmailOtpController extends Controller
{
    private const OTP_SESSION_KEY = 'demo_email_otp';

    private const OTP_TTL_MINUTES = 10;

    private const RESEND_COOLDOWN_SECONDS = 60;

    private const MAX_ATTEMPTS = 5;

    public function send(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);
        $email = strtolower(trim($validated['email']));

        $otpData = $request->session()->get(self::OTP_SESSION_KEY, []);
        $sentAt = $otpData['sent_at'] ?? null;
        if (is_int($sentAt) && now()->timestamp - $sentAt < self::RESEND_COOLDOWN_SECONDS) {
            throw ValidationException::withMessages([
                'email' => 'Please wait before requesting another verification code.',
            ]);
        }

        $otp = (string) random_int(100000, 999999);

        try {
            Mail::to($email)->send(new DemoEmailOtp($otp));
        } catch (\Throwable $exception) {
            Log::error('Failed to send demo email OTP.', [
                'exception' => $exception->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'email' => 'We could not send your verification code. Please try again later.',
            ]);
        }

        $request->session()->put(self::OTP_SESSION_KEY, [
            'email' => $email,
            'hash' => hash_hmac('sha256', $otp, (string) config('app.key')),
            'expires_at' => now()->addMinutes(self::OTP_TTL_MINUTES)->timestamp,
            'sent_at' => now()->timestamp,
            'attempts' => 0,
        ]);
        $request->session()->forget(['demo_email_verified_at', 'demo_verified_email', 'demo_access']);

        return back();
    }

    public function verify(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'otp' => ['required', 'digits:6'],
            'tenant' => ['required', 'string', 'in:nairobi-fresh-mart,nairobi-fresh-clean,metro-wholesale-retail,metro-wholesale-clean'],
            'role' => ['required', 'string', 'in:Owner,Manager,Cashier,Inventory Manager'],
            'data_mode' => ['required', 'string', 'in:mock,own'],
            'days' => ['required', 'integer', 'min:1', 'max:90'],
        ]);
        $email = strtolower(trim($validated['email']));
        $otpData = $request->session()->get(self::OTP_SESSION_KEY);

        if (! is_array($otpData) || ($otpData['email'] ?? null) !== $email) {
            throw ValidationException::withMessages([
                'otp' => 'Request a verification code for this email before continuing.',
            ]);
        }

        if (! is_int($otpData['expires_at'] ?? null) || now()->timestamp >= $otpData['expires_at']) {
            $request->session()->forget(self::OTP_SESSION_KEY);

            throw ValidationException::withMessages([
                'otp' => 'Your verification code has expired. Request a new code to continue.',
            ]);
        }

        if (($otpData['attempts'] ?? 0) >= self::MAX_ATTEMPTS) {
            $request->session()->forget(self::OTP_SESSION_KEY);

            throw ValidationException::withMessages([
                'otp' => 'Too many incorrect attempts. Request a new verification code.',
            ]);
        }

        $expectedHash = hash_hmac('sha256', $validated['otp'], (string) config('app.key'));
        $storedHash = $otpData['hash'] ?? null;
        if (! is_string($storedHash) || ! hash_equals($storedHash, $expectedHash)) {
            $otpData['attempts']++;
            $request->session()->put(self::OTP_SESSION_KEY, $otpData);

            throw ValidationException::withMessages([
                'otp' => 'That verification code is incorrect.',
            ]);
        }

        DB::setDefaultConnection(config('database.default'));
        $tenant = Tenant::where('slug', $validated['tenant'])
            ->where('is_demo', true)
            ->first();

        if (! $tenant && str_starts_with($validated['tenant'], 'metro-wholesale-')) {
            $isClean = $validated['tenant'] === 'metro-wholesale-clean';
            $tenant = Tenant::firstOrCreate(
                ['slug' => $validated['tenant']],
                [
                    'name' => $isClean ? 'Metro Wholesale (Clean Sandbox)' : 'Metro Wholesale & Retail Distributors',
                    'email' => "demo@{$validated['tenant']}.example.invalid",
                    'business_type' => 'Wholesale',
                    'kra_pin' => 'DEMO-'.strtoupper($validated['tenant']),
                    'plan' => 'Pro',
                    'status' => 'Active',
                    'is_demo' => true,
                    'enabled_modules' => ['pos', 'sales', 'products', 'inventory', 'purchases', 'customers', 'suppliers', 'expenses', 'reports', 'users', 'settings'],
                    'storage_quota_mb' => 5120,
                    'monthly_revenue' => 0,
                    'next_billing_date' => now()->addMonth(),
                    'device_policy' => 'single_device',
                    'network_policy' => 'wifi_required',
                    'settings' => [
                        'timezone' => 'Africa/Nairobi',
                        'currency' => 'KES',
                        'language' => 'en',
                        'receipt_footer' => 'Thank you for shopping at Metro Wholesale!',
                    ],
                ],
            );
        }

        if (! $tenant) {
            throw ValidationException::withMessages([
                'email' => 'The selected demo account is unavailable. Please choose another demo.',
            ]);
        }
        if (! $tenant->is_demo) {
            throw ValidationException::withMessages([
                'email' => 'The selected demo account is unavailable. Please choose another demo.',
            ]);
        }
        if (($validated['data_mode'] === 'own') !== str_ends_with($tenant->slug, '-clean')) {
            throw ValidationException::withMessages([
                'email' => 'The selected demo data mode is invalid. Please choose the demo again.',
            ]);
        }

        DemoDatabaseService::switchTo($tenant);

        $loginEmail = 'demo-'.substr(hash('sha256', $email.'|'.$validated['role']), 0, 16).'@'.$tenant->slug.'.mdepos.co.ke';
        $password = Str::password(16);
        $user = User::firstOrNew(['email' => $loginEmail]);
        $user->fill([
            'name' => "Demo {$validated['role']}",
            'tenant_id' => $tenant->id,
            'role' => $validated['role'],
            'is_super_admin' => false,
            'status' => 'Active',
            'email_verified_at' => now(),
            'password' => $password,
        ]);
        $user->save();
        $expiresAt = now()->addDays((int) $validated['days']);
        $accessUrl = url('/login?tenant='.urlencode($tenant->slug));

        try {
            Mail::to($email)->send(new DemoAccessCredentials(
                businessName: $tenant->name,
                loginEmail: $loginEmail,
                password: $password,
                accessUrl: $accessUrl,
                role: $user->role,
                expiresAt: $expiresAt->toDayDateTimeString(),
            ));
        } catch (\Throwable $exception) {
            Log::error('Failed to send demo access credentials.', [
                'exception' => $exception->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'email' => 'Your email was verified, but we could not send the demo credentials. Please try again.',
            ]);
        }

        Cache::put(
            'demo-access:'.$tenant->slug.':'.hash('sha256', $loginEmail),
            [
                'days' => (int) $validated['days'],
                'expires_at' => $expiresAt->toIso8601String(),
            ],
            $expiresAt,
        );

        $request->session()->forget(self::OTP_SESSION_KEY);
        $credentials = [
            'business_name' => $tenant->name,
            'login_email' => $loginEmail,
            'password' => $password,
            'access_url' => $accessUrl,
            'role' => $user->role,
            'days' => (int) $validated['days'],
            'expires_at' => $expiresAt->toIso8601String(),
            'tenant_slug' => $tenant->slug,
            'data_mode' => $validated['data_mode'],
        ];
        $demoAccess = $credentials;
        unset($demoAccess['password']);
        $request->session()->put([
            'demo_email_verified_at' => now()->timestamp,
            'demo_verified_email' => $email,
            'demo_access' => $demoAccess,
        ]);

        return back()->with('demoCredentials', $credentials);
    }
}
