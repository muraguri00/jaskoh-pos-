<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('national_id', 50)->nullable()->after('phone');
            $table->string('address', 255)->nullable()->after('national_id');
            $table->string('city', 100)->nullable()->after('address');
            $table->text('bio')->nullable()->after('city');
            $table->string('emergency_contact_name', 255)->nullable()->after('bio');
            $table->string('emergency_contact_phone', 50)->nullable()->after('emergency_contact_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'national_id',
                'address',
                'city',
                'bio',
                'emergency_contact_name',
                'emergency_contact_phone',
            ]);
        });
    }
};
