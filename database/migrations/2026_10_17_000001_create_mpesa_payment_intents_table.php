<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mpesa_payment_intents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sale_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('reference', 12)->unique();
            $table->string('payment_method_code', 64);
            $table->string('channel', 16);
            $table->string('shortcode', 20);
            $table->decimal('amount', 12, 2);
            $table->string('status', 20)->default('Pending');
            $table->string('transaction_id', 32)->nullable()->unique();
            $table->string('payer_phone', 20)->nullable();
            $table->string('payer_name', 100)->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mpesa_payment_intents');
    }
};
