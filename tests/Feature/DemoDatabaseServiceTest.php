<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Services\DemoDatabaseService;
use PDO;
use Tests\TestCase;

class DemoDatabaseServiceTest extends TestCase
{
    public function test_it_remaps_existing_demo_database_to_the_current_central_tenant_id(): void
    {
        $databasePath = tempnam(sys_get_temp_dir(), 'demo-tenant-');
        $this->assertNotFalse($databasePath);

        try {
            $pdo = new PDO('sqlite:'.$databasePath);
            $pdo->exec('CREATE TABLE tenants (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, email TEXT, business_type TEXT, plan TEXT)');
            $pdo->exec('INSERT INTO tenants VALUES (2, "nairobi-fresh-clean", "Old Demo Name", "demo@example.invalid", "Supermarket", "Enterprise")');

            foreach (['branches', 'products', 'product_categories', 'customers', 'suppliers', 'purchases', 'expenses', 'sales', 'sale_items', 'users'] as $table) {
                $emailColumn = $table === 'users' ? ', email TEXT' : '';
                $pdo->exec("CREATE TABLE {$table} (id INTEGER PRIMARY KEY, tenant_id INTEGER{$emailColumn})");
                $emailValue = $table === 'users' ? ", 'owner@demo-store.mdepos.co.ke'" : '';
                $pdo->exec("INSERT INTO {$table} (tenant_id".($table === 'users' ? ', email' : '').") VALUES (2{$emailValue})");
            }

            $tenant = new Tenant([
                'slug' => 'nairobi-fresh-clean',
                'name' => 'Nairobi Fresh Mart (Clean)',
                'email' => 'clean@example.invalid',
                'business_type' => 'Supermarket',
                'plan' => 'Enterprise',
                'is_demo' => true,
            ]);
            $tenant->setAttribute('id', 4);

            DemoDatabaseService::adaptDatabaseForTenant($databasePath, $tenant, false);

            $this->assertSame(4, (int) $pdo->query('SELECT id FROM tenants')->fetchColumn());
            $this->assertSame(4, (int) $pdo->query('SELECT tenant_id FROM users')->fetchColumn());
            $this->assertSame('nairobi-fresh-clean', $pdo->query('SELECT slug FROM tenants')->fetchColumn());
            $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn());
        } finally {
            $pdo = null;
            if (is_string($databasePath) && file_exists($databasePath)) {
                unlink($databasePath);
            }
        }
    }
}
