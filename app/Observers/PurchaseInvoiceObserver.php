<?php

namespace App\Observers;

use App\Models\PurchaseInvoice;
use App\Services\CloudSyncService;

class PurchaseInvoiceObserver
{
    public function created(PurchaseInvoice $invoice): void
    {
        if (! $invoice->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $invoice->tenant_id,
            'purchase_invoice',
            (string) $invoice->id,
            'create',
            [
                'id' => $invoice->id,
                'tenant_id' => $invoice->tenant_id,
                'supplier_id' => $invoice->supplier_id,
                'invoice_number' => $invoice->invoice_number,
                'cu_invoice_number' => $invoice->cu_invoice_number,
                'cu_serial_number' => $invoice->cu_serial_number,
                'invoice_date' => $invoice->invoice_date,
                'tax_pin' => $invoice->tax_pin,
                'seller_name' => $invoice->seller_name,
                'buyer_name' => $invoice->buyer_name,
                'currency' => $invoice->currency,
                'subtotal' => (float) $invoice->subtotal,
                'tax_amount' => (float) $invoice->tax_amount,
                'total_amount' => (float) $invoice->total_amount,
                'verification_status' => $invoice->verification_status,
                'import_source' => $invoice->import_source,
                'status' => $invoice->status,
                'verified_by_user_id' => $invoice->verified_by_user_id,
                'verified_at' => $invoice->verified_at?->toIso8601String(),
                'notes' => $invoice->notes,
                'created_at' => $invoice->created_at?->toIso8601String(),
            ]
        );
    }

    public function updated(PurchaseInvoice $invoice): void
    {
        if (! $invoice->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $invoice->tenant_id,
            'purchase_invoice',
            (string) $invoice->id,
            'update',
            [
                'id' => $invoice->id,
                'tenant_id' => $invoice->tenant_id,
                'verification_status' => $invoice->verification_status,
                'status' => $invoice->status,
                'total_amount' => (float) $invoice->total_amount,
            ]
        );
    }

    public function deleted(PurchaseInvoice $invoice): void
    {
        if (! $invoice->tenant_id) {
            return;
        }
        app(CloudSyncService::class)->recordChange(
            $invoice->tenant_id,
            'purchase_invoice',
            (string) $invoice->id,
            'delete',
            [
                'id' => $invoice->id,
                'tenant_id' => $invoice->tenant_id,
                'invoice_number' => $invoice->invoice_number,
            ]
        );
    }
}

