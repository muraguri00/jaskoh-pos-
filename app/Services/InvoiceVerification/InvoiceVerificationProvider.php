<?php

namespace App\Services\InvoiceVerification;

interface InvoiceVerificationProvider
{
    /**
     * Attempt verification/lookup of an existing fiscal invoice.
     *
     * @param  array{
     *     cu_invoice_number: string,
     *     cu_serial_number: string,
     *     invoice_date?: string|null,
     *     seller_pin?: string|null
     * }  $params
     */
    public function verify(array $params, int $tenantId): InvoiceVerificationResult;

    /**
     * Get user-friendly name of the provider.
     */
    public function getProviderName(): string;

    /**
     * Returns true if provider supports automated historical invoice retrieval.
     */
    public function supportsDirectLookup(): bool;

    /**
     * Returns official web portal URL where a user can manually verify invoices.
     */
    public function getOfficialCheckerUrl(array $params = []): string;
}
