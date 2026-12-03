<?php

namespace App\Http\Controllers;

use App\Models\MpesaPaymentIntent;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * MpesaController – Safaricom Daraja API Integration
 *
 * Supports both Sandbox (test) and Production environments.
 * Supports per-tenant Daraja credentials & Till / Paybill numbers,
 * with graceful fallback to system-level .env configuration.
 */
class MpesaController extends Controller
{
    protected string $baseUrl;

    protected string $consumerKey;

    protected string $consumerSecret;

    protected string $shortcode;

    protected string $passkey;

    protected string $callbackUrl;

    protected string $accountReference;

    protected string $transactionType;

    public function __construct()
    {
        $env = config('mpesa.env', 'sandbox');

        $this->baseUrl = $env === 'production'
            ? 'https://api.safaricom.co.ke'
            : 'https://sandbox.safaricom.co.ke';

        $this->consumerKey = config('mpesa.consumer_key', '');
        $this->consumerSecret = config('mpesa.consumer_secret', '');
        $this->shortcode = config('mpesa.shortcode', '174379');
        $this->passkey = config('mpesa.passkey', '');
        $this->callbackUrl = config('mpesa.callback_url', url('/mpesa/callback'));
        $this->accountReference = config('mpesa.account_reference', 'MDE POS');
        $this->transactionType = config('mpesa.transaction_type', 'CustomerBuyGoodsOnline');
    }

    /**
     * Resolves tenant-specific Daraja credentials and Till/Paybill numbers,
     * falling back to default application .env configuration.
     */
    protected function resolveDarajaConfig(?Tenant $tenant = null, ?string $paymentMethodCode = null): array
    {
        $settings = $tenant?->settings ?? [];
        $pmList = $settings['payment_methods'] ?? [];

        $consumerKey = $settings['mpesa_consumer_key'] ?? $settings['daraja_consumer_key'] ?? $this->consumerKey;
        $consumerSecret = $settings['mpesa_consumer_secret'] ?? $settings['daraja_consumer_secret'] ?? $this->consumerSecret;
        $passkey = $settings['mpesa_passkey'] ?? $settings['daraja_passkey'] ?? $this->passkey;

        $shortcode = null;
        $txType = null;

        foreach ($pmList as $pm) {
            $methodCode = (string) ($pm['code'] ?? $pm['id'] ?? '');
            if (
                ($pm['type'] ?? '') === 'Mobile Money'
                && ($pm['enabled'] ?? true)
                && ($paymentMethodCode === null || $methodCode === $paymentMethodCode)
            ) {
                if (! empty($pm['details']['till_number'])) {
                    $shortcode = (string) $pm['details']['till_number'];
                    $txType = 'CustomerBuyGoodsOnline';
                    break;
                } elseif (! empty($pm['details']['business_number'])) {
                    $shortcode = (string) $pm['details']['business_number'];
                    $txType = 'CustomerPayBillOnline';
                    break;
                }
            }
        }

        $tenantShortcodeConfigured = $shortcode
            ?: ($settings['mpesa_till_number'] ?? $settings['mpesa_shortcode'] ?? null);

        if (! $shortcode) {
            $shortcode = (string) ($tenantShortcodeConfigured ?? $this->shortcode);
            $txType = $settings['mpesa_transaction_type'] ?? $this->transactionType;
        }

        $env = $settings['mpesa_env'] ?? config('mpesa.env', 'sandbox');
        $baseUrl = $env === 'production'
            ? 'https://api.safaricom.co.ke'
            : 'https://sandbox.safaricom.co.ke';

        return [
            'baseUrl' => $baseUrl,
            'consumerKey' => $consumerKey,
            'consumerSecret' => $consumerSecret,
            'shortcode' => $shortcode,
            'passkey' => $passkey,
            'callbackUrl' => $this->callbackUrl,
            'accountReference' => $tenant?->name ?? $this->accountReference,
            'transactionType' => $txType ?? $this->transactionType,
            'tenantShortcodeConfigured' => ! empty($tenantShortcodeConfigured),
        ];
    }

    protected function resolveC2bMethodConfig(Tenant $tenant, string $paymentMethodCode): ?array
    {
        $paymentMethods = $tenant->settings['payment_methods'] ?? [];
        if (! is_array($paymentMethods)) {
            return null;
        }

        foreach ($paymentMethods as $method) {
            $configuredCode = (string) ($method['code'] ?? $method['id'] ?? '');
            if (
                $configuredCode !== $paymentMethodCode
                || ($method['type'] ?? null) !== 'Mobile Money'
                || ! ($method['enabled'] ?? false)
            ) {
                continue;
            }

            $tillNumber = $method['details']['till_number'] ?? null;
            $paybillNumber = $method['details']['business_number'] ?? null;
            $number = $tillNumber ?: $paybillNumber;
            if (empty($number)) {
                return null;
            }

            $config = $this->resolveDarajaConfig($tenant);
            $config['shortcode'] = (string) $number;
            $config['channel'] = $tillNumber ? 'till' : 'paybill';
            $config['paymentMethodCode'] = $configuredCode;
            $config['transactionType'] = $tillNumber ? 'CustomerBuyGoodsOnline' : 'CustomerPayBillOnline';
            $config['tenantShortcodeConfigured'] = true;

            return $config;
        }

        return null;
    }

    // ─── OAuth Token ───────────────────────────────────────────────────────────

    protected function getAccessToken(?array $cfg = null): ?string
    {
        $key = $cfg['consumerKey'] ?? $this->consumerKey;
        $secret = $cfg['consumerSecret'] ?? $this->consumerSecret;
        $url = $cfg['baseUrl'] ?? $this->baseUrl;

        if (empty($key) || empty($secret)) {
            return null;
        }

        $cacheKey = 'mpesa_access_token_'.md5($key.$secret);

        return Cache::remember($cacheKey, now()->addMinutes(55), function () use ($key, $secret, $url) {
            try {
                $response = Http::withBasicAuth($key, $secret)
                    ->timeout(15)
                    ->get("{$url}/oauth/v1/generate", ['grant_type' => 'client_credentials']);

                if ($response->successful()) {
                    return $response->json('access_token');
                }

                Log::error('M-Pesa OAuth failed', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
            } catch (\Throwable $e) {
                Log::error('M-Pesa OAuth exception', ['message' => $e->getMessage()]);
            }

            return null;
        });
    }

    // ─── STK Push ──────────────────────────────────────────────────────────────

    /**
     * POST /mpesa/stk-push
     * Body (JSON): { phone, amount, ref? }
     */
    public function stkPush(Request $request): JsonResponse
    {
        $request->validate([
            'phone' => 'required|string|min:9|max:15',
            'amount' => 'required|numeric|min:1',
            'ref' => 'nullable|string|max:20',
            'payment_method_code' => 'nullable|string|max:64',
        ]);

        $phone = $this->normalizePhone($request->input('phone'));
        $amount = (int) ceil($request->input('amount'));
        $ref = $request->input('ref', 'POS-'.now()->format('Ymd-His'));

        $tenant = $this->currentTenant($request);
        $cfg = $this->resolveDarajaConfig($tenant, $request->input('payment_method_code'));

        if ($tenant && ! $tenant->isDemo() && ! $cfg['tenantShortcodeConfigured']) {
            return response()->json([
                'success' => false,
                'message' => 'Configure your business M-Pesa Till or Paybill number before sending an STK payment request.',
            ], 422);
        }

        if (empty($cfg['consumerKey']) || empty($cfg['consumerSecret'])) {
            return response()->json([
                'success' => false,
                'message' => 'Daraja Consumer Key or Consumer Secret is not configured. Please set them in Settings or .env.',
            ], 422);
        }

        $token = $this->getAccessToken($cfg);

        if (! $token) {
            return response()->json([
                'success' => false,
                'message' => 'Could not authenticate with Safaricom Daraja. Please check that your Consumer Key & Secret are valid.',
            ], 503);
        }

        $timestamp = now()->format('YmdHis');
        $password = base64_encode($cfg['shortcode'].$cfg['passkey'].$timestamp);

        try {
            $response = Http::withToken($token)
                ->timeout(30)
                ->post("{$cfg['baseUrl']}/mpesa/stkpush/v1/processrequest", [
                    'BusinessShortCode' => $cfg['shortcode'],
                    'Password' => $password,
                    'Timestamp' => $timestamp,
                    'TransactionType' => $cfg['transactionType'],
                    'Amount' => $amount,
                    'PartyA' => $phone,
                    'PartyB' => $cfg['shortcode'],
                    'PhoneNumber' => $phone,
                    'CallBackURL' => $cfg['callbackUrl'],
                    'AccountReference' => substr($ref, 0, 12),
                    'TransactionDesc' => substr($cfg['accountReference'].' Sale', 0, 20),
                ]);

            $data = $response->json();

            Log::info('M-Pesa STK Push sent', compact('phone', 'amount', 'ref') + ['response' => $data]);

            if ($response->successful() && ($data['ResponseCode'] ?? '') === '0') {
                $checkoutId = $data['CheckoutRequestID'] ?? null;
                if ($checkoutId) {
                    Cache::put("mpesa_cfg_{$checkoutId}", $cfg, now()->addMinutes(15));
                }

                return response()->json([
                    'success' => true,
                    'message' => 'STK Push sent. Awaiting customer PIN.',
                    'checkout_request_id' => $checkoutId,
                    'merchant_request_id' => $data['MerchantRequestID'] ?? null,
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => $data['errorMessage'] ?? ($data['ResponseDescription'] ?? 'Daraja returned an error.'),
                'daraja_code' => $data['ResponseCode'] ?? $data['errorCode'] ?? null,
            ], 422);

        } catch (\Throwable $e) {
            Log::error('M-Pesa STK Push exception', ['message' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => $e->getMessage()], 503);
        }
    }

    // ─── STK Query ─────────────────────────────────────────────────────────────

    /**
     * POST /mpesa/stk-query
     * Body: { checkout_request_id }
     */
    public function stkQuery(Request $request): JsonResponse
    {
        $request->validate(['checkout_request_id' => 'required|string']);

        $checkoutId = $request->input('checkout_request_id');

        // Check if Safaricom callback arrived and cached confirmation
        $cached = Cache::get("mpesa_stk_{$checkoutId}");
        if ($cached && ! empty($cached['confirmed'])) {
            return response()->json([
                'success' => true,
                'confirmed' => true,
                'code' => $cached['code'] ?? null,
                'amount' => $cached['amount'] ?? null,
                'phone' => $cached['phone'] ?? null,
                'result_code' => 0,
                'description' => 'The service request is processed successfully.',
            ]);
        }

        if ($cached && isset($cached['confirmed']) && ! $cached['confirmed']) {
            return response()->json([
                'success' => true,
                'confirmed' => false,
                'result_code' => $cached['result_code'] ?? 1,
                'description' => $cached['description'] ?? 'Transaction was not completed.',
            ]);
        }

        return $this->queryStkOnDaraja($request, $checkoutId, $cached);
    }

    /**
     * Create a uniquely referenced payment for a configured Till or PayBill
     * method and ensure Safaricom knows
     * where to send C2B validation and confirmation callbacks.
     */
    public function createC2bIntent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
            'payment_method_code' => 'required|string|max:64',
        ]);

        $tenant = $this->currentTenant($request);
        $user = $request->user();
        if (
            ! $tenant
            || ! $user
            || $tenant->isDemo()
            || $user->isSuperAdmin()
            || (int) $user->tenant_id !== (int) $tenant->id
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Automatic M-Pesa confirmation is available only for live tenant accounts.',
            ], 422);
        }

        $config = $this->resolveC2bMethodConfig($tenant, $validated['payment_method_code']);
        if (! $config) {
            return response()->json([
                'success' => false,
                'message' => 'Select an enabled M-Pesa Till or PayBill payment method with a configured business number.',
            ], 422);
        }

        if (empty($config['consumerKey']) || empty($config['consumerSecret'])) {
            return response()->json([
                'success' => false,
                'message' => 'Configure Daraja Consumer Key and Consumer Secret before accepting automatic M-Pesa confirmations.',
            ], 422);
        }

        $callbackBaseUrl = rtrim((string) config('mpesa.c2b_callback_base_url'), '/');
        $callbackHost = parse_url($callbackBaseUrl, PHP_URL_HOST);
        if (
            parse_url($callbackBaseUrl, PHP_URL_SCHEME) !== 'https'
            || ! $callbackHost
            || in_array(strtolower($callbackHost), ['localhost', '127.0.0.1', '::1'], true)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Set MPESA_C2B_CALLBACK_BASE_URL to this application’s public HTTPS address before using automatic M-Pesa confirmation.',
            ], 422);
        }

        $signature = $this->c2bCallbackSignature();
        $callbackPath = '/mpesa/c2b/'.$signature;
        $validationUrl = $callbackBaseUrl.$callbackPath.'/validation';
        $confirmationUrl = $callbackBaseUrl.$callbackPath.'/confirmation';
        $registrationCacheKey = 'mpesa_c2b_registered_'.md5(
            $config['shortcode'].'|'.$config['baseUrl'].'|'.md5($config['consumerKey']).'|'.$validationUrl.'|'.$confirmationUrl
        );

        if (! Cache::get($registrationCacheKey)) {
            $token = $this->getAccessToken($config);
            if (! $token) {
                return response()->json([
                    'success' => false,
                    'message' => 'Could not authenticate with Safaricom Daraja. Check the tenant’s Consumer Key and Consumer Secret.',
                ], 503);
            }

            try {
                $response = Http::withToken($token)
                    ->timeout(20)
                    ->post("{$config['baseUrl']}/mpesa/c2b/v1/registerurl", [
                        'ShortCode' => $config['shortcode'],
                        'ResponseType' => 'Completed',
                        'ConfirmationURL' => $confirmationUrl,
                        'ValidationURL' => $validationUrl,
                    ]);

                $registration = $response->json();
                if (! $response->successful() || (string) ($registration['ResponseCode'] ?? '') !== '0') {
                    Log::error('M-Pesa C2B URL registration failed', [
                        'tenant_id' => $tenant->id,
                        'status' => $response->status(),
                        'response' => $registration,
                    ]);

                    return response()->json([
                        'success' => false,
                        'message' => $registration['errorMessage'] ?? $registration['ResponseDescription'] ?? 'Safaricom could not register the C2B callback URLs.',
                    ], 422);
                }

                Cache::put($registrationCacheKey, true, now()->addDays(6));
            } catch (\Throwable $e) {
                Log::error('M-Pesa C2B URL registration exception', [
                    'tenant_id' => $tenant->id,
                    'message' => $e->getMessage(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Could not register C2B callback URLs with Safaricom. Please try again.',
                ], 503);
            }
        }

        do {
            $reference = Str::upper(Str::random(10));
        } while (MpesaPaymentIntent::where('reference', $reference)->exists());

        $intent = MpesaPaymentIntent::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'reference' => $reference,
            'payment_method_code' => $config['paymentMethodCode'],
            'channel' => $config['channel'],
            'shortcode' => $config['shortcode'],
            'amount' => (int) ceil((float) $request->input('amount')),
            'status' => 'Pending',
            'expires_at' => now()->addMinutes(5),
        ]);

        return response()->json([
            'success' => true,
            'intent_id' => $intent->id,
            'reference' => $intent->reference,
            'channel' => $intent->channel,
            'amount' => (float) $intent->amount,
            'shortcode' => $config['shortcode'],
            'expires_at' => $intent->expires_at->toIso8601String(),
        ]);
    }

    public function c2bIntentStatus(Request $request, int $intent): JsonResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($tenant && ! $tenant->isDemo(), 404);

        $intent = MpesaPaymentIntent::where('tenant_id', $tenant->id)
            ->where('user_id', $request->user()->id)
            ->whereKey($intent)
            ->firstOrFail();

        if ($intent->status === 'Pending' && $intent->expires_at->isPast()) {
            $intent->update(['status' => 'Expired']);
        }

        return response()->json([
            'success' => true,
            'status' => strtolower($intent->fresh()->status),
            'intent_id' => $intent->id,
            'code' => $intent->transaction_id,
            'amount' => (float) $intent->amount,
            'phone' => $intent->payer_phone,
            'payer_name' => $intent->payer_name,
        ]);
    }

    public function cancelC2bIntent(Request $request, int $intent): JsonResponse
    {
        $tenant = $this->currentTenant($request);
        abort_unless($tenant && ! $tenant->isDemo(), 404);

        $paymentIntent = MpesaPaymentIntent::where('tenant_id', $tenant->id)
            ->where('user_id', $request->user()->id)
            ->whereKey($intent)
            ->firstOrFail();

        DB::transaction(function () use ($paymentIntent) {
            $lockedIntent = MpesaPaymentIntent::whereKey($paymentIntent->id)->lockForUpdate()->firstOrFail();
            if ($lockedIntent->status === 'Pending') {
                $lockedIntent->update(['status' => 'Cancelled']);
            }
        });

        $paymentIntent->refresh();

        return response()->json([
            'success' => true,
            'status' => strtolower($paymentIntent->status),
            'code' => $paymentIntent->transaction_id,
            'amount' => (float) $paymentIntent->amount,
            'phone' => $paymentIntent->payer_phone,
            'payer_name' => $paymentIntent->payer_name,
            'intent_id' => $paymentIntent->id,
        ]);
    }

    public function c2bValidation(Request $request, string $signature): JsonResponse
    {
        if (! hash_equals($this->c2bCallbackSignature(), $signature)) {
            Log::warning('Rejected M-Pesa C2B validation callback with invalid callback signature');

            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Rejected']);
        }

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }

    public function c2bConfirmation(Request $request, string $signature): JsonResponse
    {
        if (! hash_equals($this->c2bCallbackSignature(), $signature)) {
            Log::warning('Rejected M-Pesa C2B confirmation callback with invalid callback signature');

            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Rejected']);
        }

        $payload = $request->all();
        $transactionId = trim((string) ($payload['TransID'] ?? ''));
        $reference = Str::upper(trim((string) ($payload['BillRefNumber'] ?? '')));
        $businessNumber = trim((string) ($payload['BusinessShortCode'] ?? ''));
        $amount = $payload['TransAmount'] ?? null;

        if (
            $transactionId === ''
            || $reference === ''
            || ! is_numeric($amount)
            || $businessNumber === ''
        ) {
            Log::warning('M-Pesa C2B confirmation is missing required transaction details', [
                'transaction_id' => $transactionId ?: null,
            ]);

            return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
        }

        try {
            DB::transaction(function () use ($payload, $transactionId, $reference, $amount, $businessNumber) {
                $intent = MpesaPaymentIntent::where('reference', $reference)
                    ->where('shortcode', $businessNumber)
                    ->lockForUpdate()
                    ->first();
                $tenant = $intent ? Tenant::find($intent->tenant_id) : null;
                $configuredMethod = $intent
                    && $tenant
                    ? $this->resolveC2bMethodConfig($tenant, $intent->payment_method_code)
                    : null;

                if (
                    ! $intent
                    || ! $tenant
                    || $intent->status !== 'Pending'
                    || $intent->expires_at->isPast()
                    || ! $configuredMethod
                    || ! hash_equals((string) $configuredMethod['shortcode'], $intent->shortcode)
                    || ! hash_equals($intent->shortcode, $businessNumber)
                    || ! $this->matchesC2bChannel((string) ($payload['TransType'] ?? ''), $intent->channel)
                    || number_format((float) $intent->amount, 2, '.', '') !== number_format((float) $amount, 2, '.', '')
                ) {
                    Log::warning('M-Pesa C2B transaction did not match a pending POS payment', [
                        'tenant_id' => $tenant?->id,
                        'transaction_id' => $transactionId,
                        'reference' => $reference,
                    ]);

                    return;
                }

                if (MpesaPaymentIntent::where('transaction_id', $transactionId)->exists()) {
                    Log::warning('Duplicate M-Pesa C2B transaction rejected', [
                        'tenant_id' => $tenant->id,
                        'transaction_id' => $transactionId,
                    ]);

                    return;
                }

                $payerName = collect([
                    $payload['FirstName'] ?? null,
                    $payload['MiddleName'] ?? null,
                    $payload['LastName'] ?? null,
                ])->filter(fn ($part) => is_string($part) && trim($part) !== '')
                    ->implode(' ');

                $intent->update([
                    'status' => 'Confirmed',
                    'transaction_id' => $transactionId,
                    'payer_phone' => isset($payload['MSISDN']) ? (string) $payload['MSISDN'] : null,
                    'payer_name' => $payerName !== '' ? Str::limit($payerName, 100, '') : null,
                ]);
            });
        } catch (\Throwable $e) {
            Log::error('M-Pesa C2B confirmation processing failed', [
                'transaction_id' => $transactionId,
                'reference' => $reference,
                'message' => $e->getMessage(),
            ]);

            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Processing failed'], 503);
        }

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }

    protected function matchesC2bChannel(string $transactionType, string $channel): bool
    {
        $normalizedType = Str::lower(preg_replace('/[^a-z]/i', '', $transactionType));

        if ($normalizedType === '') {
            return false;
        }

        return $channel === 'till'
            ? str_contains($normalizedType, 'buygoods')
            : str_contains($normalizedType, 'paybill');
    }

    protected function c2bCallbackSignature(): string
    {
        $secret = config('mpesa.callback_secret');

        if (empty($secret)) {
            throw new \RuntimeException('MPESA_CALLBACK_SECRET is not configured. Set it in .env.');
        }

        return hash_hmac('sha256', 'mpesa-c2b-callback', $secret);
    }

    protected function queryStkOnDaraja(Request $request, string $checkoutId, ?array $cached): JsonResponse
    {
        $cfg = Cache::get("mpesa_cfg_{$checkoutId}") ?? $this->resolveDarajaConfig($this->currentTenant($request));
        $token = $this->getAccessToken($cfg);
        if (! $token) {
            return response()->json(['success' => false, 'message' => 'Auth failed.'], 503);
        }

        $timestamp = now()->format('YmdHis');
        $password = base64_encode($cfg['shortcode'].$cfg['passkey'].$timestamp);

        try {
            $response = Http::withToken($token)
                ->timeout(20)
                ->post("{$cfg['baseUrl']}/mpesa/stkpushquery/v1/query", [
                    'BusinessShortCode' => $cfg['shortcode'],
                    'Password' => $password,
                    'Timestamp' => $timestamp,
                    'CheckoutRequestID' => $checkoutId,
                ]);

            $data = $response->json();
            $resultCode = $data['ResultCode'] ?? null;
            $confirmed = ($resultCode === 0 || $resultCode === '0');

            Log::info('M-Pesa STK Query', $data);

            return response()->json([
                'success' => true,
                'confirmed' => $confirmed,
                'code' => $cached['code'] ?? null,
                'result_code' => $resultCode,
                'description' => $data['ResultDesc'] ?? null,
            ]);

        } catch (\Throwable $e) {
            Log::error('M-Pesa STK Query exception', ['message' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => $e->getMessage()], 503);
        }
    }

    // ─── Callback ──────────────────────────────────────────────────────────────

    /**
     * POST /mpesa/callback  (CSRF-exempt – see Http/Middleware/VerifyCsrfToken.php)
     * Safaricom POSTs the result here after the customer enters their PIN.
     */
    public function callback(Request $request): JsonResponse
    {
        $payload = $request->all();
        Log::info('M-Pesa Callback received', $payload);

        try {
            $body = $payload['Body']['stkCallback'] ?? [];
            $resultCode = $body['ResultCode'] ?? null;
            $checkoutId = $body['CheckoutRequestID'] ?? null;
            $items = $body['CallbackMetadata']['Item'] ?? [];

            $meta = [];
            foreach ($items as $item) {
                $meta[$item['Name']] = $item['Value'] ?? null;
            }

            if ($resultCode === 0) {
                Cache::put("mpesa_stk_{$checkoutId}", [
                    'confirmed' => true,
                    'code' => $meta['MpesaReceiptNumber'] ?? null,
                    'amount' => $meta['Amount'] ?? null,
                    'phone' => $meta['PhoneNumber'] ?? null,
                ], now()->addMinutes(15));

                Log::info('M-Pesa payment confirmed', [
                    'checkout_id' => $checkoutId,
                    'receipt' => $meta['MpesaReceiptNumber'] ?? 'N/A',
                    'amount' => $meta['Amount'] ?? 0,
                    'phone' => $meta['PhoneNumber'] ?? 'N/A',
                ]);
            } else {
                Cache::put("mpesa_stk_{$checkoutId}", [
                    'confirmed' => false,
                    'result_code' => $resultCode,
                    'description' => $body['ResultDesc'] ?? 'Transaction was not completed.',
                ], now()->addMinutes(15));

                Log::warning('M-Pesa payment failed/cancelled', [
                    'checkout_id' => $checkoutId,
                    'result_code' => $resultCode,
                    'description' => $body['ResultDesc'] ?? '',
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('M-Pesa Callback parse error', ['message' => $e->getMessage()]);
        }

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }

    // ─── Helpers ───────────────────────────────────────────────────────────────

    protected function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/\D/', '', $phone);

        if (str_starts_with($phone, '0')) {
            $phone = '254'.substr($phone, 1);
        } elseif (strlen($phone) === 9 && (str_starts_with($phone, '7') || str_starts_with($phone, '1'))) {
            $phone = '254'.$phone;
        }

        return $phone;
    }
}
