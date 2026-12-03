<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('credit_terms')->nullable()->after('notes'); // e.g. Net 30, COD, Consignment
            $table->string('tax_pin', 50)->nullable()->after('credit_terms');  // KRA PIN
            $table->string('website', 255)->nullable()->after('tax_pin');
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn(['credit_terms', 'tax_pin', 'website']);
        });
    }
};
