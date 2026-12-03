<?php

namespace App\Services\InvoiceVerification;

class InvoiceVerificationResult
{
    public const STATUS_VALID = 'VALID';

    public const STATUS_INVALID = 'INVALID';

    public const STATUS_INCONCLUSIVE = 'INCONCLUSIVE';

    public const STATUS_UNAVAILABLE = 'UNAVAILABLE';

    public const STATUS_UNSUPPORTED = 'UNSUPPORTED';

    public function __construct(
        public readonly string $status,
        public readonly string $message,
        public readonly array $data = [],
        public readonly bool $isVerified = false,
        public readonly bool $requiresManualFallback = true,
        public readonly ?string $provider = null,
        public readonly ?string $reference = null,
        public readonly ?string $officialCheckerUrl = null,
        public readonly ?array $rawResponse = null,
    ) {}

    public static function valid(
        array $data,
        string $message = 'Invoice details successfully retrieved from authorized verification provider.',
        ?string $provider = null,
        ?string $reference = null,
        ?array $rawResponse = null
    ): self {
        return new self(
            status: self::STATUS_VALID,
            message: $message,
            data: $data,
            isVerified: true,
            requiresManualFallback: false,
            provider: $provider,
            reference: $reference,
            rawResponse: $rawResponse
        );
    }

    public static function invalid(
        string $message = 'The specified CU Invoice Number or Serial Number was rejected or not recognized by the provider.',
        ?string $provider = null,
        ?string $officialCheckerUrl = null,
        ?array $rawResponse = null
    ): self {
        return new self(
            status: self::STATUS_INVALID,
            message: $message,
            data: [],
            isVerified: false,
            requiresManualFallback: true,
            provider: $provider,
            officialCheckerUrl: $officialCheckerUrl,
            rawResponse: $rawResponse
        );
    }

    public static function inconclusive(
        string $message = 'Provider returned partial details. Please review and complete remaining fields manually.',
        array $partialData = [],
        ?string $provider = null,
        ?string $officialCheckerUrl = null,
        ?array $rawResponse = null
    ): self {
        return new self(
            status: self::STATUS_INCONCLUSIVE,
            message: $message,
            data: $partialData,
            isVerified: false,
            requiresManualFallback: true,
            provider: $provider,
            officialCheckerUrl: $officialCheckerUrl,
            rawResponse: $rawResponse
        );
    }

    public static function unavailable(
        string $message = 'Verification service is temporarily unreachable or timed out. Please enter details manually.',
        ?string $provider = null,
        ?string $officialCheckerUrl = null,
        ?array $rawResponse = null
    ): self {
        return new self(
            status: self::STATUS_UNAVAILABLE,
            message: $message,
            data: [],
            isVerified: false,
            requiresManualFallback: true,
            provider: $provider,
            officialCheckerUrl: $officialCheckerUrl,
            rawResponse: $rawResponse
        );
    }

    public static function unsupported(
        string $message = 'Automated public lookup is unsupported by the current provider configuration. Please verify via official KRA portal and enter details manually.',
        ?string $provider = null,
        ?string $officialCheckerUrl = 'https://itax.kra.go.ke/KRA-Portal/invoiceChecker.htm'
    ): self {
        return new self(
            status: self::STATUS_UNSUPPORTED,
            message: $message,
            data: [],
            isVerified: false,
            requiresManualFallback: true,
            provider: $provider ?? 'KRA_ETIMS',
            officialCheckerUrl: $officialCheckerUrl
        );
    }

    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'message' => $this->message,
            'data' => $this->data,
            'isVerified' => $this->isVerified,
            'requiresManualFallback' => $this->requiresManualFallback,
            'provider' => $this->provider,
            'reference' => $this->reference,
            'officialCheckerUrl' => $this->officialCheckerUrl,
        ];
    }
}
