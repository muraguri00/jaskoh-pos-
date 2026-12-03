<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDO;
use ReflectionClass;
use Throwable;

class DemoDatabaseService
{
    /**
     * Get the directory where demo SQLite databases are stored.
     */
    public static function getDemoDirectory(): string
    {
        return database_path('demo');
    }

    /**
     * Get the path to the master demo template database.
     */
    public static function getTemplatePath(): string
    {
        return database_path('demo/_template.sqlite');
    }

    /**
     * Get the path to a specific tenant's demo database.
     */
    public static function getTenantDatabasePath(string $slug): string
    {
        // Sanitize the slug so it cannot escape the demo directory via path traversal.
        $safeSlug = preg_replace('/[^a-z0-9_-]/i', '', $slug);

        return database_path("demo/{$safeSlug}.sqlite");
    }

    /**
     * When the resolved tenant is a demo, wire the 'demo' connection to the
     * tenant's isolated SQLite database and make it the default connection.
     *
     * Sessions, Cache, and Queue use explicit MySQL connection configurations
     * and remain unaffected.
     */
    public static function switchTo(Tenant $tenant): void
    {
        if (app()->environment('testing')) {
            return;
        }

        if (! $tenant->is_demo) {
            return;
        }

        $demoDir = self::getDemoDirectory();
        $dbPath = self::getTenantDatabasePath($tenant->slug);
        $template = self::getTemplatePath();
        $isNewDatabase = ! file_exists($dbPath) || filesize($dbPath) === 0;

        if (! is_dir($demoDir)) {
            mkdir($demoDir, 0755, true);
        }

        if ($isNewDatabase) {
            if (file_exists($template) && filesize($template) > 0) {
                copy($template, $dbPath);
            }
        }

        if (file_exists($dbPath) && filesize($dbPath) > 0) {
            self::adaptDatabaseForTenant($dbPath, $tenant, $isNewDatabase);
        }

        Config::set('database.connections.demo.database', $dbPath);
        DB::purge('demo');
        DB::setDefaultConnection('demo');

        // Clear the auth guard's cached user so the next $request->user()
        // re-fetches from the demo SQLite connection instead of MySQL.
        $guard = Auth::guard('web');
        $reflection = new ReflectionClass($guard);
        $property = $reflection->getProperty('user');
        $property->setAccessible(true);
        $property->setValue($guard, null);
    }

    /**
     * Adapts a demo SQLite database for its central tenant record:
     * - Matches tenant ID, name, slug, email, and business type
     * - Remaps foreign key references across all business tables
     * - Updates user emails to match the tenant slug
     * - If the tenant is a clean sandbox (*-clean), empties mock business data
     */
    public static function adaptDatabaseForTenant(string $dbPath, Tenant $tenant, bool $purgeCleanData = true): void
    {
        try {
            $pdo = new PDO('sqlite:'.$dbPath);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            // Existing demo files may have been created when central tenant IDs differed.
            $findTenant = $pdo->prepare('SELECT id FROM tenants WHERE slug = ? LIMIT 1');
            $findTenant->execute([$tenant->slug]);
            $sourceTenantId = $findTenant->fetchColumn();

            if ($sourceTenantId === false) {
                $sourceTenantId = $pdo->query('SELECT id FROM tenants ORDER BY id LIMIT 1')->fetchColumn();
            }

            if ($sourceTenantId === false) {
                throw new \RuntimeException("Demo database for {$tenant->slug} has no tenant record to adapt.");
            }

            $sourceTenantId = (int) $sourceTenantId;

            // 1. Update the tenant record
            $stmt = $pdo->prepare('UPDATE tenants SET id = ?, slug = ?, name = ?, email = ?, business_type = ?, plan = ? WHERE id = ?');
            $stmt->execute([
                $tenant->id,
                $tenant->slug,
                $tenant->name,
                $tenant->email ?? "demo@{$tenant->slug}.mdepos.co.ke",
                $tenant->business_type ?? 'Supermarket',
                $tenant->plan ?? 'Enterprise',
                $sourceTenantId,
            ]);

            // 2. Remap tenant_id foreign keys to the current central tenant ID
            $tables = [
                'branches',
                'products',
                'product_categories',
                'customers',
                'suppliers',
                'purchases',
                'expenses',
                'sales',
                'users',
            ];

            foreach ($tables as $table) {
                $stmtTable = $pdo->prepare("UPDATE {$table} SET tenant_id = ? WHERE tenant_id = ?");
                $stmtTable->execute([$tenant->id, $sourceTenantId]);
            }

            // 3. Update staff user emails to match tenant slug
            $stmtEmail = $pdo->prepare("UPDATE users SET email = REPLACE(email, '@demo-store.mdepos.co.ke', '@' || ? || '.mdepos.co.ke')");
            $stmtEmail->execute([$tenant->slug]);

            // 4. If this is a clean sandbox (e.g. *-clean), purge mock transactional records
            if ($purgeCleanData && str_ends_with($tenant->slug, '-clean')) {
                $cleanTables = ['sales', 'sale_items', 'purchases', 'expenses', 'products', 'customers', 'suppliers'];
                foreach ($cleanTables as $table) {
                    $pdo->exec("DELETE FROM {$table}");
                }
            }
        } catch (Throwable $e) {
            Log::error("Failed to adapt demo SQLite database for {$tenant->slug}: ".$e->getMessage());
            throw $e;
        }
    }

    /**
     * Reset a demo tenant's database back to the fresh master template.
     */
    public static function resetTenant(Tenant $tenant): bool
    {
        $dbPath = self::getTenantDatabasePath($tenant->slug);
        $template = self::getTemplatePath();

        if (! file_exists($template)) {
            return false;
        }

        if (file_exists($dbPath)) {
            unlink($dbPath);
        }

        copy($template, $dbPath);
        self::adaptDatabaseForTenant($dbPath, $tenant);

        return true;
    }

    /**
     * Delete temporary demo SQLite databases that haven't been modified in $hoursOld hours,
     * while preserving the master template and persistent seed databases.
     */
    public static function cleanupStaleDatabases(int $hoursOld = 48): int
    {
        $demoDir = self::getDemoDirectory();
        if (! is_dir($demoDir)) {
            return 0;
        }

        $persistent = [
            '_template.sqlite',
            'nairobi-fresh-mart.sqlite',
            'nairobi-fresh-clean.sqlite',
            'metro-wholesale-retail.sqlite',
            'metro-wholesale-clean.sqlite',
        ];

        $cutoff = time() - ($hoursOld * 3600);
        $deleted = 0;

        $files = glob($demoDir.DIRECTORY_SEPARATOR.'*.sqlite');
        foreach ($files as $file) {
            $base = basename($file);
            if (in_array($base, $persistent)) {
                continue;
            }

            if (filemtime($file) < $cutoff) {
                @unlink($file);
                $deleted++;
            }
        }

        return $deleted;
    }
}
