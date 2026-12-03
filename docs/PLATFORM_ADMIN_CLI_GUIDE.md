# Platform Administration from the Terminal

A step-by-step guide to the `platform:admin` command. The web Super Admin console has been removed; these tasks are performed from the project terminal.

## Before you start

1. Open PowerShell in the project folder (the folder containing `artisan`).
2. Make sure `.env` points to the database you intend to manage.
3. Check that the database is available and migrations have been run:

   ```powershell
   php artisan migrate:status
   ```

4. Ensure an active platform administrator account exists. Every `platform:admin` and `tenant:create` run requires that account's email and password. Password input is hidden and never echoed. Five failed sign-in attempts trigger a 15-minute CLI lockout.

   On a new database with no platform administrator accounts, create the first one:

   ```powershell
   php artisan platform:admin platform-user:create
   ```

   This initial bootstrap action is the only unauthenticated administrative operation and is available only while no platform administrator exists. It requires a real interactive terminal. Once created, all administrative actions require authentication.

5. After authentication, see which platform administrator accounts and tenants are in that database:

   ```powershell
   php artisan platform:admin platform-users
   php artisan platform:admin tenants
   ```

   If the results are unexpected, stop and check the database settings in `.env` before making changes.

## Step 1: Open the menu

Run:

```powershell
php artisan platform:admin
```

Choose a task from the numbered menu, then answer the prompts. The menu repeats after each successful task. Choose **Exit** to leave.

You can also run actions directly. In the examples below, replace `<tenant-slug>` with the slug shown by the tenant list, such as `metro-wholesale-clean`.

## Step 2: Review platform and tenant information

Show an overview:

```powershell
php artisan platform:admin dashboard
```

List tenants:

```powershell
php artisan platform:admin tenants
```

The list displays each tenant’s name, URL, business type, email, creation date, subscription plan and billing cycle, branch count, and status. Show the same details for one tenant:

```powershell
php artisan platform:admin show <tenant-slug>
```

Passwords are not displayed; they are stored as hashes and can only be reset. Use the tenant-user password reset action if needed.

## Step 3: Create a tenant

Use the tenant provisioning command, not the menu’s **Create tenant** item. That menu item only prints usage help. Start the guided wizard by running the command without arguments:

```powershell
php artisan tenant:create
```

The command first asks for an active platform administrator email and hidden password. After successful authentication, the wizard asks for the business and Owner details, type of business, plan, payment methods, and enabled modules. It provisions the tenant and an initial Owner, then emails the Owner the business-specific login link and credentials. It also prints the credentials once in the terminal as a fallback; keep that terminal output private. Tenant provisioning requires an interactive terminal so operator credentials can be entered securely. For the full list of tenant options:

```powershell
php artisan tenant:create --help
```

Avoid putting a real password in `--owner-password=...`: command arguments can be retained in shell history or visible to other local processes. Let the command generate the password, and handle its output carefully.

New or reset platform administrator passwords must be at least 16 characters and include uppercase and lowercase letters, a number, and a symbol. Use a unique password that is not shared with another service. These controls protect the CLI gate; access to the project machine, its `.env`, or database credentials must also be restricted to trusted operators.

## Step 4: Change tenant settings

The following actions prompt for the specific setting to change:

```powershell
php artisan platform:admin edit <tenant-slug>
php artisan platform:admin modules <tenant-slug>
php artisan platform:admin billing <tenant-slug>
php artisan platform:admin payments <tenant-slug>
php artisan platform:admin policies <tenant-slug>
```

- **Edit** changes one validated profile field at a time.
- **Modules** toggles the module name you enter. Review the current enabled list first and enter a valid module identifier.
- **Billing** changes the plan, billing cycle, next billing date, or storage quota.
- **Payments** lets you toggle a configured payment method or edit one of its existing details. It does not add a new payment method.
- **Policies** changes an existing device or network policy value.

## Step 5: Suspend or reactivate a tenant

Suspend access without deleting tenant data:

```powershell
php artisan platform:admin suspend <tenant-slug>
```

Reactivate the tenant:

```powershell
php artisan platform:admin activate <tenant-slug>
```

Confirm the target slug carefully before running either action.

## Step 6: Manage tenant users

List users and note the correct user ID:

```powershell
php artisan platform:admin users <tenant-slug>
```

Create a user using the prompts:

```powershell
php artisan platform:admin user:create <tenant-slug>
```

Update a user or reset their password:

```powershell
php artisan platform:admin user:update <tenant-slug> --user=<user-id>
php artisan platform:admin user:password <tenant-slug> --user=<user-id>
```

Password entry is hidden. The reset command does not print the new password, so enter a password you can securely provide to the user.

Delete a user only after verifying the tenant and user ID:

```powershell
php artisan platform:admin user:delete <tenant-slug> --user=<user-id>
```

The command asks for confirmation and prevents deleting the tenant’s last Owner.

## Step 7: Manage platform administrator accounts

List accounts:

```powershell
php artisan platform:admin platform-users
```

Create an account through hidden password input and an explicit confirmation:

```powershell
php artisan platform:admin platform-user:create
```

At each password prompt, type the password and press **Enter** even though the characters are not displayed. You will be asked to enter it a second time; if the entries differ, the account is not created.

Reset an account password or change its status:

```powershell
php artisan platform:admin platform-user:password admin@example.com
php artisan platform:admin platform-user:status admin@example.com
```

These accounts are for terminal administration. They cannot sign in to a Super Admin web page because that web console and its routes are removed.

## Step 8: Delete a tenant only as a last resort

Tenant deletion permanently removes the tenant and its associated data. It is not the same as suspending access.

Before deletion:

1. Verify the database in `.env`.
2. List tenants and inspect the exact tenant using its slug.
3. Create and verify a database backup using your organization’s established backup procedure.
4. Make sure deletion is intended and approved.

Then run:

```powershell
php artisan platform:admin delete <tenant-slug>
```

The command requires you to type the exact slug. If you cannot verify a restorable backup, do not delete the tenant.

## What not to do

- **Do not assume the account is a web login.** Platform administrator accounts are managed through the terminal only.
- **Do not run commands before checking `.env`.** Artisan commands operate on the configured database, which may be local, shared, or production.
- **Do not guess a tenant slug, module identifier, or user ID.** List and inspect the records first.
- **Do not use `delete` to temporarily block access.** Use `suspend`; deletion is permanent.
- **Do not delete the last Owner.** The command blocks that operation; add or promote another Owner first using the supported application workflow.
- **Do not paste passwords into commands, chat, source files, screenshots, or shared logs.** Use hidden prompts where offered.
- **Do not expect a password reset to reveal the password.** The platform-user reset command intentionally hides input and output.
- **Do not expect the removed pages’ browser-only backup or global gateway settings to exist as CLI features.** This command does not create database backups or manage a persistent platform-wide gateway.
- **Do not use `--no-interaction` for tasks that need answers or confirmation.** Use the prompts in an interactive terminal.

## Quick reference

| Task | Command |
|---|---|
| Open the interactive menu | `php artisan platform:admin` |
| Show command help | `php artisan platform:admin --help` |
| Show platform overview | `php artisan platform:admin dashboard` |
| List tenants | `php artisan platform:admin tenants` |
| Create a tenant | `php artisan tenant:create "Business name" --email=owner@example.com` |
| Inspect tenant | `php artisan platform:admin show <tenant-slug>` |
| List tenant users | `php artisan platform:admin users <tenant-slug>` |
| List platform accounts | `php artisan platform:admin platform-users` |
| See tenant creation options | `php artisan tenant:create --help` |
