<?php

namespace Database\Seeders;

use App\Models\Tenant;
use Illuminate\Database\Seeder;

class DemoTenantSeeder extends Seeder
{
    public function run(): void
    {
        $tenants = [
            [
                'name' => 'Nairobi Fresh Mart',
                'slug' => 'nairobi-fresh-mart',
                'kra_pin' => 'P051234567A',
                'plan' => 'Enterprise',
                'status' => 'Active',
                'is_demo' => true,
                'enabled_modules' => ['pos', 'sales', 'products', 'inventory', 'purchases', 'customers', 'suppliers', 'expenses', 'reports', 'users', 'settings', 'branches'],
                'storage_quota_mb' => 50000,
                'monthly_revenue' => 150000,
                'next_billing_date' => now()->addMonth(),
                'device_policy' => 'single_device',
                'network_policy' => 'wifi_required',
                'settings' => [
                    'timezone' => 'Africa/Nairobi',
                    'currency' => 'KES',
                    'language' => 'en',
                    'receipt_footer' => 'Thank you for shopping at Nairobi Fresh Mart!',
                ],
            ],
            [
                'name' => 'Nairobi Fresh Mart (Clean)',
                'slug' => 'nairobi-fresh-clean',
                'kra_pin' => 'P051234567B',
                'plan' => 'Enterprise',
                'status' => 'Active',
                'is_demo' => true,
                'enabled_modules' => ['pos', 'sales', 'products', 'inventory', 'purchases', 'customers', 'suppliers', 'expenses', 'reports', 'users', 'settings', 'branches'],
                'storage_quota_mb' => 50000,
                'monthly_revenue' => 0,
                'next_billing_date' => now()->addMonth(),
                'device_policy' => 'single_device',
                'network_policy' => 'wifi_required',
                'settings' => [
                    'timezone' => 'Africa/Nairobi',
                    'currency' => 'KES',
                    'language' => 'en',
                    'receipt_footer' => 'Thank you for shopping at Nairobi Fresh Mart!',
                ],
            ],
            [
                'name' => 'Metro Wholesale Retail',
                'slug' => 'metro-wholesale-retail',
                'kra_pin' => 'P051234568A',
                'plan' => 'Pro',
                'status' => 'Active',
                'is_demo' => true,
                'enabled_modules' => ['pos', 'sales', 'products', 'inventory', 'purchases', 'customers', 'suppliers', 'expenses', 'reports', 'users', 'settings'],
                'storage_quota_mb' => 5000,
                'monthly_revenue' => 200000,
                'next_billing_date' => now()->addMonth(),
                'device_policy' => 'single_device',
                'network_policy' => 'wifi_required',
                'settings' => [
                    'timezone' => 'Africa/Nairobi',
                    'currency' => 'KES',
                    'language' => 'en',
                    'receipt_footer' => 'Thank you for shopping at Metro Wholesale!',
                ],
            ],
            [
                'name' => 'Metro Wholesale (Clean)',
                'slug' => 'metro-wholesale-clean',
                'kra_pin' => 'P051234568B',
                'plan' => 'Pro',
                'status' => 'Active',
                'is_demo' => true,
                'enabled_modules' => ['pos', 'sales', 'products', 'inventory', 'purchases', 'customers', 'suppliers', 'expenses', 'reports', 'users', 'settings'],
                'storage_quota_mb' => 5000,
                'monthly_revenue' => 0,
                'next_billing_date' => now()->addMonth(),
                'device_policy' => 'single_device',
                'network_policy' => 'wifi_required',
                'settings' => [
                    'timezone' => 'Africa/Nairobi',
                    'currency' => 'KES',
                    'language' => 'en',
                    'receipt_footer' => 'Thank you for shopping at Metro Wholesale!',
                ],
            ],
        ];

        foreach ($tenants as $data) {
            Tenant::updateOrCreate(
                ['slug' => $data['slug']],
                $data
            );
        }

        $this->command->info('Demo tenants seeded: ' . count($tenants) . ' accounts');
        $this->command->info('Total demo tenants in MySQL: ' . Tenant::where('is_demo', true)->count());
    }
}
