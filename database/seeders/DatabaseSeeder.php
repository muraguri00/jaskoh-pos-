<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     * Runs the tenant and business data seeders.
     * Safe to run multiple times (all seeders are idempotent).
     */
    public function run(): void
    {
        $this->call([
            TenantSeeder::class,
            BusinessDataSeeder::class,
        ]);
    }
}
