<?php

namespace App\Services\InvoiceVerification;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class EtimsInvoiceVerificationProvider implements InvoiceVerificationProvider
{
    protected ?string $endpoint;

    protected ?string $clientKey;

    protected ?string $clientSecret;

    protected int $timeoutSeconds;

    public function __construct()
    {
        $this->endpoint = config('services.etims.verification_url') ?: env('ETIMS_VERIFICATION_URL');
        $this->clientKey = config('services.etims.client_key') ?: env('ETIMS_CLIENT_KEY');
        $this->clientSecret = config('services.etims.client_secret') ?: env('ETIMS_CLIENT_SECRET');
        $this->timeoutSeconds = (int) (config('services.etims.timeout') ?: env('ETIMS_TIMEOUT', 8));
    }

    public function getProviderName(): string
    {
        return 'KRA eTIMS Fiscal Verification';
    }

    public function supportsDirectLookup(): bool
    {
        return ! empty($this->endpoint) && ! empty($this->clientKey);
    }

    public function getOfficialCheckerUrl(array $params = []): string
    {
        $base = 'https://itax.kra.go.ke/KRA-Portal/invoiceChecker.htm';
        if (! empty($params['cu_invoice_number'])) {
            $query = http_build_query([
                'invNumber' => $params['cu_invoice_number'],
                'serialNumber' => $params['cu_serial_number'] ?? '',
            ]);

            return "{$base}?{$query}";
        }

        return $base;
    }

    public function verify(array $params, int $tenantId): InvoiceVerificationResult
    {
        $cuInv = trim($params['cu_invoice_number'] ?? '');
        $cuSerial = trim($params['cu_serial_number'] ?? '');
        $invDate = ! empty($params['invoice_date']) ? trim($params['invoice_date']) : null;
        $sellerPin = ! empty($params['seller_pin']) ? strtoupper(trim($params['seller_pin'])) : null;

        if (empty($cuInv) || empty($cuSerial)) {
            return InvoiceVerificationResult::invalid(
                message: 'Both CU Invoice Number and CU Serial Number are strictly required for fiscal verification.',
                provider: $this->getProviderName(),
                officialCheckerUrl: $this->getOfficialCheckerUrl($params)
            );
        }

        // If direct automated lookup endpoint is not configured (e.g. standard POS without private certified KRA VSCU middleware):
        if (! $this->supportsDirectLookup()) {
            return InvoiceVerificationResult::unsupported(
                message: 'Automated direct lookup requires authorized KRA eTIMS VSCU credentials (ETIMS_VERIFICATION_URL & ETIMS_CLIENT_KEY). Please verify the invoice on the official KRA portal and complete the entry manually below.',
                provider: $this->getProviderName(),
                officialCheckerUrl: $this->getOfficialCheckerUrl($params)
            );
        }

        try {
            $payload = [
                'cu_invoice_number' => $cuInv,
                'cu_serial_number' => $cuSerial,
                'invoice_date' => $invDate,
                'seller_pin' => $sellerPin,
                'tenant_id' => $tenantId,
            ];

            $response = Http::timeout($this->timeoutSeconds)
                ->retry(2, 500, throw: false)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'X-Client-Key' => $this->clientKey,
                    'X-Client-Secret' => $this->clientSecret,
                ])
                ->post($this->endpoint, $payload);

            if ($response->status() === 404) {
                return InvoiceVerificationResult::invalid(
                    message: "Invoice {$cuInv} was not found on KRA eTIMS database for serial {$cuSerial}.",
                    provider: $this->getProviderName(),
                    officialCheckerUrl: $this->getOfficialCheckerUrl($params),
                    rawResponse: $response->json()
                );
            }

            if (! $response->successful()) {
                Log::warning('eTIMS verification gateway HTTP error', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                    'cu' => $cuInv,
                ]);

                return InvoiceVerificationResult::unavailable(
                    message: "Verification service returned HTTP {$response->status()}. Please complete invoice entry manually.",
                    provider: $this->getProviderName(),
                    officialCheckerUrl: $this->getOfficialCheckerUrl($params),
                    rawResponse: $response->json()
                );
            }

            $body = $response->json();
            if (! is_array($body) || empty($body['data'])) {
                return InvoiceVerificationResult::inconclusive(
                    message: 'Provider responded but returned an unrecognized format. Please review and input invoice data manually.',
                    partialData: [],
                    provider: $this->getProviderName(),
                    officialCheckerUrl: $this->getOfficialCheckerUrl($params),
                    rawResponse: $body
                );
            }

            $invData = $body['data'];
            $normalized = $this->normalizeResponseData($invData, $cuInv, $cuSerial);

            // Check if items or critical fields are missing
            if (empty($normalized['items']) || empty($normalized['total_amount'])) {
                return InvoiceVerificationResult::inconclusive(
                    message: 'Invoice found on eTIMS, but line item breakdown was not returned by provider. Please input remaining items manually.',
                    partialData: $normalized,
                    provider: $this->getProviderName(),
                    officialCheckerUrl: $this->getOfficialCheckerUrl($params),
                    rawResponse: $body
                );
            }

            return InvoiceVerificationResult::valid(
                data: $normalized,
                message: 'Verified successfully against authorized KRA eTIMS database.',
                provider: $this->getProviderName(),
                reference: $body['verification_code'] ?? $body['reference'] ?? "KRA-{$cuInv}",
                rawResponse: $body
            );
        } catch (Throwable $e) {
            Log::error('eTIMS verification provider exception', [
                'error' => $e->getMessage(),
                'cu' => $cuInv,
            ]);

            return InvoiceVerificationResult::unavailable(
                message: 'Connection to verification service timed out or failed. Please verify via official KRA portal and enter details manually.',
                provider: $this->getProviderName(),
                officialCheckerUrl: $this->getOfficialCheckerUrl($params)
            );
        }
    }

    protected function normalizeResponseData(array $raw, string $cuInv, string $cuSerial): array
    {
        $items = [];
        if (! empty($raw['items']) && is_array($raw['items'])) {
            foreach ($raw['items'] as $idx => $it) {
                $qty = (float) ($it['quantity'] ?? $it['qty'] ?? 1);
                $price = (float) ($it['unit_price'] ?? $it['price'] ?? 0);
                $disc = (float) ($it['discount'] ?? 0);
                $taxRate = (float) ($it['tax_rate'] ?? 16.0);
                $taxAmount = (float) ($it['tax_amount'] ?? round(($qty * $price - $disc) * ($taxRate / 100), 2));
                $total = (float) ($it['line_total'] ?? $it['total'] ?? round(($qty * $price - $disc) + $taxAmount, 2));

                $items[] = [
                    'index' => $idx + 1,
                    'name' => $it['item_description'] ?? $it['name'] ?? 'Item #'.($idx + 1),
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'discount' => $disc,
                    'taxable_amount' => round($qty * $price - $disc, 2),
                    'tax_rate' => $taxRate,
                    'tax_amount' => $taxAmount,
                    'line_total' => $total,
                ];
            }
        }

        $subtotal = (float) ($raw['subtotal'] ?? $raw['taxable_amount'] ?? 0);
        $taxAmount = (float) ($raw['tax_amount'] ?? $raw['vat'] ?? 0);
        $totalAmount = (float) ($raw['total_amount'] ?? $raw['total'] ?? ($subtotal + $taxAmount));

        return [
            'cu_invoice_number' => $raw['cu_invoice_number'] ?? $cuInv,
            'cu_serial_number' => $raw['cu_serial_number'] ?? $cuSerial,
            'seller_name' => $raw['seller_name'] ?? $raw['trader_name'] ?? null,
            'seller_pin' => $raw['seller_pin'] ?? $raw['seller_kra_pin'] ?? null,
            'buyer_name' => $raw['buyer_name'] ?? $raw['customer_name'] ?? null,
            'buyer_pin' => $raw['buyer_pin'] ?? $raw['customer_pin'] ?? null,
            'invoice_date' => $raw['invoice_date'] ?? $raw['date'] ?? now()->toDateString(),
            'currency' => $raw['currency'] ?? 'KES',
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'total_amount' => $totalAmount,
            'tax_breakdown' => $raw['tax_breakdown'] ?? [
                'standard_16' => $taxAmount,
                'zero_rated' => 0.0,
                'exempt' => 0.0,
            ],
            'items' => $items,
            'payment_reference' => $raw['payment_reference'] ?? null,
            'notes' => $raw['notes'] ?? null,
        ];
    }
}
