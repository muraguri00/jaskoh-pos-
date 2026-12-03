<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_invoices', function (Blueprint $table) {
            // Make file_path and mime_type nullable for existing invoices imported without document uploads
            $table->string('file_path')->nullable()->change();
            $table->string('mime_type')->nullable()->change();

            // Explicit Fiscal / CU Identifiers
            $table->string('cu_invoice_number')->nullable()->index();
            $table->string('cu_serial_number')->nullable()->index();

            // Trading Parties
            $table->string('seller_name')->nullable();
            $table->string('seller_pin')->nullable();
            $table->string('buyer_name')->nullable();
            $table->string('buyer_pin')->nullable();

            // Financial & Tax Breakdown
            $table->string('currency', 10)->default('KES');
            $table->json('tax_breakdown')->nullable();

            // Verification & Lookup Metadata
            $table->string('lookup_provider', 100)->nullable();
            $table->string('verification_status', 50)->default('UNVERIFIED'); // VALID, INVALID, INCONCLUSIVE, UNAVAILABLE, UNSUPPORTED, UNVERIFIED, MANUALLY_ENTERED
            $table->timestamp('retrieval_timestamp')->nullable();
            $table->string('retrieval_reference')->nullable();

            // Import Provenance & Review
            $table->string('import_source', 50)->default('MANUAL_ENTRY'); // AUTOMATIC_LOOKUP, MANUAL_ENTRY, FILE_UPLOAD
            $table->string('review_status', 50)->default('REVIEWED');

            // Composite Index for Tenant-isolated Duplicate Detection
            $table->index(['tenant_id', 'cu_invoice_number', 'cu_serial_number'], 'pi_tenant_cu_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->dropIndex('pi_tenant_cu_lookup_idx');
            $table->dropColumn([
                'cu_invoice_number',
                'cu_serial_number',
                'seller_name',
                'seller_pin',
                'buyer_name',
                'buyer_pin',
                'currency',
                'tax_breakdown',
                'lookup_provider',
                'verification_status',
                'retrieval_timestamp',
                'retrieval_reference',
                'import_source',
                'review_status',
            ]);
        });
    }
};
