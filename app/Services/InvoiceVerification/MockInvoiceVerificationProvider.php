<?php

namespace App\Services\InvoiceVerification;

class MockInvoiceVerificationProvider implements InvoiceVerificationProvider
{
    protected string $scenario = 'valid';

    public function __construct(string $scenario = 'valid')
    {
        $this->scenario = strtolower($scenario);
    }

    public function setScenario(string $scenario): self
    {
        $this->scenario = strtolower($scenario);

        return $this;
    }

    public function getProviderName(): string
    {
        return 'Mock KRA Verification Service';
    }

    public function supportsDirectLookup(): bool
    {
        return $this->scenario !== 'unsupported';
    }

    public function getOfficialCheckerUrl(array $params = []): string
    {
        return 'https://itax.kra.go.ke/KRA-Portal/invoiceChecker.htm';
    }

    public function verify(array $params, int $tenantId): InvoiceVerificationResult
    {
        $cuInv = trim($params['cu_invoice_number'] ?? '');
        $cuSerial = trim($params['cu_serial_number'] ?? '');

        if (empty($cuInv) || empty($cuSerial)) {
            return InvoiceVerificationResult::invalid(
                message: 'CU Invoice Number and CU Serial Number are required.',
                provider: $this->getProviderName(),
                officialCheckerUrl: $this->getOfficialCheckerUrl($params)
            );
        }

        // Test scenario handling
        if ($this->scenario === 'unsupported' || str_contains($cuInv, 'UNSUPPORTED')) {
            return InvoiceVerificationResult::unsupported(
                message: 'Direct API invoice retrieval is not supported by the configured provider. Please verify via official KRA portal and enter details manually.',
                provider: $this->getProviderName(),
                officialCheckerUrl: $this->getOfficialCheckerUrl($params)
            );
        }

        if ($this->scenario === 'invalid' || str_contains($cuInv, 'INVALID')) {
            return InvoiceVerificationResult::invalid(
                message: "Invoice {$cuInv} was not recognized on the fiscal verification database.",
                provider: $this->getProviderName(),
                officialCheckerUrl: $this->getOfficialCheckerUrl($params)
            );
        }

        if ($this->scenario === 'unavailable' || str_contains($cuInv, 'TIMEOUT')) {
            return InvoiceVerificationResult::unavailable(
                message: 'Verification gateway timed out after 8000ms. Please complete entry manually.',
                provider: $this->getProviderName(),
                officialCheckerUrl: $this->getOfficialCheckerUrl($params)
            );
        }

        if ($this->scenario === 'partial' || str_contains($cuInv, 'PARTIAL')) {
            return InvoiceVerificationResult::inconclusive(
                message: 'Invoice found but line items were omitted by the provider. Please enter line items manually.',
                partialData: [
                    'cu_invoice_number' => $cuInv,
                    'cu_serial_number' => $cuSerial,
                    'seller_name' => 'Safari Wholesale Suppliers Ltd',
                    'seller_pin' => 'P051987654M',
                    'buyer_name' => 'Main Retail Shop',
                    'buyer_pin' => 'P051122334K',
                    'invoice_date' => $params['invoice_date'] ?? now()->toDateString(),
                    'currency' => 'KES',
                    'subtotal' => 10000.00,
                    'tax_amount' => 1600.00,
                    'total_amount' => 11600.00,
                    'tax_breakdown' => [
                        'standard_16' => 1600.00,
                        'zero_rated' => 0.0,
                        'exempt' => 0.0,
                    ],
                    'items' => [], // Empty items - triggers manual line items entry
                ],
                provider: $this->getProviderName(),
                officialCheckerUrl: $this->getOfficialCheckerUrl($params)
            );
        }

        // Default: Full valid response
        return InvoiceVerificationResult::valid(
            data: [
                'cu_invoice_number' => $cuInv,
                'cu_serial_number' => $cuSerial,
                'seller_name' => 'Safari Wholesale Suppliers Ltd',
                'seller_pin' => 'P051987654M',
                'buyer_name' => 'Main Retail Shop',
                'buyer_pin' => 'P051122334K',
                'invoice_date' => $params['invoice_date'] ?? now()->toDateString(),
                'currency' => 'KES',
                'subtotal' => 12500.00,
                'tax_amount' => 2000.00,
                'total_amount' => 14500.00,
                'tax_breakdown' => [
                    'standard_16' => 2000.00,
                    'zero_rated' => 0.0,
                    'exempt' => 0.0,
                ],
                'items' => [
                    [
                        'index' => 1,
                        'name' => 'Basmati Rice 25kg Bag',
                        'quantity' => 2,
                        'unit_price' => 3200.00,
                        'discount' => 0,
                        'taxable_amount' => 6400.00,
                        'tax_rate' => 16.0,
                        'tax_amount' => 1024.00,
                        'line_total' => 7424.00,
                    ],
                    [
                        'index' => 2,
                        'name' => 'Pure Cooking Oil 20L Jerrycan',
                        'quantity' => 1,
                        'unit_price' => 6100.00,
                        'discount' => 0,
                        'taxable_amount' => 6100.00,
                        'tax_rate' => 16.0,
                        'tax_amount' => 976.00,
                        'line_total' => 7076.00,
                    ],
                ],
                'payment_reference' => 'EFT-MPESA-884920',
                'notes' => 'Authorized tax invoice retrieved from KRA eTIMS archive.',
            ],
            message: 'Invoice verified successfully against fiscal records.',
            provider: $this->getProviderName(),
            reference: "KRA-VERIFY-{$cuInv}",
            rawResponse: ['status' => 'APPROVED', 'code' => '00']
        );
    }
}
