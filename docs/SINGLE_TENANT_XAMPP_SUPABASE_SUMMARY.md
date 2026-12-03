# Single-Tenant XAMPP and Supabase Setup

This project can run locally on one store computer using XAMPP and MySQL, with selected queued changes sent to Supabase. The local app remains usable when offline; Supabase is not a live MySQL replica.

## 1. Prepare the local app

1. Install XAMPP, PHP 8.2+, Composer, and the project on the store computer.
2. Create the local MySQL database in phpMyAdmin.
3. Configure the local database values in the project root `.env`.
4. From the project folder, run:

   ```powershell
   composer install
   php artisan key:generate
   php artisan migrate
   ```

5. Confirm the local database contains the intended tenant:

   ```sql
   SELECT id, name, slug FROM tenants;
   ```

   Keep the tenant ID consistent with the cloud tenant. `tenant:bind` locks the app to a tenant already in the local database; it does not download the tenant record from Supabase.

## 2. Lock the computer to one tenant

Run this from the project folder, replacing the example slug:

```powershell
php artisan tenant:bind your-tenant-slug
```

The command sets `TENANT_MODE=single`, `LOCKED_TENANT_ID`, and `LOCKED_TENANT_SLUG` in `.env`, then clears cached configuration.

To review tenant details through the platform-admin CLI:

```powershell
php artisan platform:admin tenants
php artisan platform:admin show your-tenant-slug
```

The views show the tenant name, URL, business type, email, creation date, subscription plan and billing cycle, branch count, and status. Passwords are stored as hashes and cannot be displayed.

## 3. Configure Supabase

1. Create the required tables by running the contents of [`SUPABASE_SYNC_SCHEMA.sql`](./SUPABASE_SYNC_SCHEMA.sql) in the Supabase SQL Editor.
2. In the root `.env`, configure:

   ```env
   CLOUD_SYNC_ENABLED=true
   SUPABASE_URL=https://your-project-ref.supabase.co
   SUPABASE_KEY=your-server-side-service-role-key
   ```

3. Keep the server-side key private. Do not use the frontend publishable key for this server-side sync or commit the secret to Git.
4. Clear cached configuration after changing `.env`:

   ```powershell
   php artisan config:clear
   ```

## 4. Test syncing one tenant

Use the tenant ID from the local `tenants` table:

```powershell
php artisan sync:cloud --tenant=12
```

Replace `12` with the tenant's actual ID. Each run processes up to 50 queued records. Check the command output for pending, synced, and failed counts; repeat successful batches until no records are pending.

Verify cloud rows in the Supabase SQL Editor, for example:

```sql
SELECT COUNT(*) FROM public.sales WHERE tenant_id = 12;
SELECT COUNT(*) FROM public.products WHERE tenant_id = 12;
```

## Important limitations

- Sync sends records that are already in the local `sync_outbox`; it does not automatically copy every existing MySQL row. A full initial backfill requires a separate import/backfill process.
- The sync service covers selected business changes, not every local table. Sale items are included in each sale's `items` JSON field; the current app does not enqueue separate stock-adjustment records.
- `php artisan sync:cloud --tenant=12 --pull` pulls product catalog updates for that tenant; it does not pull all cloud data.
- If sync reports `HTTP 401 Invalid API key`, check that `SUPABASE_URL` and the server-side key belong to the same Supabase project. Fix the key before retrying.
- A password is never sent as plaintext or displayed by the platform-admin task.
