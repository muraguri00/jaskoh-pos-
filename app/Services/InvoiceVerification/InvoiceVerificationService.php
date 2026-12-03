<?php

namespace App\Services\InvoiceVerification;

use App\Models\PurchaseInvoice;

class InvoiceVerificationService
{
    protected InvoiceVerificationProvider $provider;

    public function __construct(?InvoiceVerificationProvider $provider = null)
    {
        $this->provider = $provider ?? new EtimsInvoiceVerificationProvider;
    }

    public function setProvider(InvoiceVerificationProvider $provider): self
    {
        $this->provider = $provider;

        return $this;
    }

    public function getProvider(): InvoiceVerificationProvider
    {
        return $this->provider;
    }

    /**
     * Look up an invoice by CU identifiers with duplicate checking.
     */
    public function verifyInvoice(array $params, int $tenantId): array
    {
        $cuInv = trim($params['cu_invoice_number'] ?? '');
        $cuSerial = trim($params['cu_serial_number'] ?? '');

        // 1. Tenant-isolated duplicate detection
        $existing = $this->findDuplicate($tenantId, $cuInv, $cuSerial);
        $duplicateInfo = null;

        if ($existing) {
            $duplicateInfo = [
                'exists' => true,
                'id' => $existing->id,
                'invoiceNumber' => $existing->invoice_number,
                'cuInvoiceNumber' => $existing->cu_invoice_number ?? $existing->invoice_number,
                'cuSerialNumber' => $existing->cu_serial_number ?? $existing->control_unit_code,
                'invoiceDate' => $existing->invoice_date?->format('Y-m-d') ?? 'N/A',
                'totalAmount' => (float) $existing->total_amount,
                'supplierName' => $existing->supplier?->name ?? $existing->seller_name ?? 'Local Merchant',
                'createdAt' => $existing->created_at?->format('Y-m-d H:i'),
                'importSource' => $existing->import_source ?? 'MANUAL_ENTRY',
            ];
        }

        // 2. Perform verification with active provider
        $result = $this->provider->verify($params, $tenantId);

        return [
            'result' => $result->toArray(),
            'duplicate' => $duplicateInfo,
        ];
    }

    /**
     * Check if an invoice with given CU number and Serial exists within the tenant.
     */
    public function findDuplicate(int $tenantId, string $cuInv, string $cuSerial): ?PurchaseInvoice
    {
        if (empty($cuInv)) {
            return null;
        }

        return PurchaseInvoice::where('tenant_id', $tenantId)
            ->where(function ($query) use ($cuInv, $cuSerial) {
                $query->where(function ($q) use ($cuInv, $cuSerial) {
                    $q->where('cu_invoice_number', $cuInv);
                    if (! empty($cuSerial)) {
                        $q->where('cu_serial_number', $cuSerial);
                    }
                })->orWhere(function ($q) use ($cuInv, $cuSerial) {
                    $q->where('invoice_number', $cuInv);
                    if (! empty($cuSerial)) {
                        $q->where('control_unit_code', $cuSerial);
                    }
                });
            })
            ->first();
    }
}
