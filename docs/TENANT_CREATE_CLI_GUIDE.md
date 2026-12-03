# MDE-POS — Tenant Creation via CLI (`tenant:create`)

> **Version:** 1.0.1
> **Stack:** Laravel 12 · Inertia.js · Vue 3
> **Command:** `php artisan tenant:create`
> **Purpose:** Provision a new real (non-demo) tenant account with a step-by-step terminal wizard or command-line options — no admin panel pages required.

---

## Table of Contents

1. [Overview](#1-overview)
2. [Prerequisites](#2-prerequisites)
3. [Command Signature](#3-command-signature)
4. [All Options Reference](#4-all-options-reference)
5. [Usage Examples](#5-usage-examples)
6. [How It Works](#6-how-it-works)
7. [Output Credentials](#7-output-credentials)
8. [Slug Uniqueness](#8-slug-uniqueness)
9. [Payment Methods Configuration](#9-payment-methods-configuration)
10. [Accessing the New Tenant Account](#10-accessing-the-new-tenant-account)
11. [Post-Provisioning Checklist](#11-post-provisioning-checklist)
12. [CLI vs Demo](#12-cli-vs-demo)
13. [Troubleshooting](#13-troubleshooting)

---

## 1. Overview

The `tenant:create` Artisan command provisions a fully initialized real tenant account directly from the terminal. It wraps `TenantProvisioningService::provision()` in a single database transaction, creating:

| Resource | Created? | Details |
|----------|----------|---------|
| `tenants` row | Yes | `is_demo = false`, status `Active` |
| Owner `User` | Yes | Role `Owner`, email verified |
| Default `Branch` | Yes | "Main HQ" branch, `is_main = true` |
| Enabled modules | Yes | Based on business type + plan |
| Payment methods | Yes | Cash always enabled; others opt-in |
| Product categories | **No** | Real tenants start with an empty catalog |

This is designed for local development, scripting, CI/CD, or any workflow where you need to provision tenant accounts.

---

## 2. Prerequisites

Before running the command:

1. **Database migrations must be run:**
   ```bash
   php artisan migrate
   ```

2. **Configure the central MySQL database** in `.env`. Real tenant accounts are stored in the central MySQL database, and the app must use that same database to find them at login:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=mde_pos
   DB_USERNAME=root
   DB_PASSWORD=your_password
   ```
   Run `php artisan migrate` against this database before provisioning. Demo tenants remain isolated in SQLite and are not created by `tenant:create`.

3. **The `tenant:create` command is auto-discovered** by Laravel — no manual registration needed in `routes/console.php`.

4. **Optional: Add tenant subdomains to `/etc/hosts`** (Windows: `C:\Windows\System32\drivers\etc\hosts`) if you want to access via subdomain:
   ```
   127.0.0.1 my-store.localhost
   ```

---

## 3. Command Signature

### Interactive wizard (recommended)

From an interactive terminal in the project folder, run:

```powershell
php artisan tenant:create
```

Before asking tenant setup questions, the command requests an active platform administrator's email and password. Password input is hidden. Tenant creation requires an interactive terminal; do not put the platform admin password in command arguments.

The wizard asks for the business name and contact details, Owner name and login email, plan, business type, branch count, location/currency, billing cycle, payment methods, and whether to customize enabled modules. Payment details are prompted only for methods you enable. Default modules are suggested for the selected business type and plan; the wizard can keep those defaults or accept a comma-separated module list.

Before saving, the wizard displays a summary of the business, Owner, modules, and payment configuration and asks for confirmation. Review it carefully: the tenant contact email is not necessarily the same as the Owner login email. Till and Paybill business numbers must contain digits only; invalid payment details are rejected before the tenant is created. If you enabled a payment method by mistake or see an unexpected value in the summary, answer **No** and restart the wizard with the correct details.

After provisioning, the Owner receives an email at the Owner login email address with the business name, login link, email, and generated password. The login link opens the normal login page with the new business selected. The command also prints the login URL and credentials once in the terminal as a delivery fallback; keep that output private. If SMTP delivery fails, the command reports that explicitly and leaves the credentials in the terminal output so you can deliver them securely. If the command reports a validation problem, it exits without creating the tenant; correct the input and run it again.

### Command-line options

```bash
php artisan tenant:create {name} --email=owner@example.com [options]
```

The options can supply tenant details, but platform-admin authentication remains interactive and is always required. The command prompts for the operator's email and hidden password before processing tenant details. `--no-interaction` is not supported for provisioning.

| Argument | Description | Example |
|----------|-------------|---------|
| `name` | Business/store name (prompted by the interactive wizard if omitted) | `"Nairobi Fresh Mart"` |

---

## 4. All Options Reference

| Option | Shorthand | Default | Description | Example |
|--------|-----------|---------|-------------|---------|
| `--slug` | | Auto from name | URL slug for subdomain access | `--slug=nairobi-fresh` |
| `--email` | | **Required** | Contact email for the tenant | `--email=owner@store.co.ke` |
| `--owner-email` | | Same as `--email` | Owner login email address | `--owner-email=admin@store.co.ke` |
| `--owner-password` | | Auto-generated | Owner login password | `--owner-password=SecurePass123!` |
| `--phone` | | null | Contact phone number | `--phone=+254700000000` |
| `--kra-pin` | | null | KRA PIN (tax identifier) | `--kra-pin=P051234567A` |
| `--plan` | `Pro` | Subscription plan | `Basic`, `Pro`, or `Enterprise` | `--plan=Enterprise` |
| `--business-type` | `Supermarket` | Business vertical | See valid types below | `--business-type=Pharmacy` |
| `--branch-count` | `1` | Number of physical branches | Integer ≥ 1 | `--branch-count=3` |
| `--currency` | `KES` | Default currency code | ISO currency | `--currency=USD` |
| `--country` | `Kenya` | Default country | Country name | `--country=Kenya` |
| `--billing-cycle` | `Monthly` | Subscription billing cycle | `Monthly` or `Yearly` | `--billing-cycle=Yearly` |
| `--enable-cash` | | Enabled by default | Enable Cash payment | `--enable-cash` |
| `--enable-mpesa-till` | | Disabled | Enable M-Pesa Buy Goods Till | `--enable-mpesa-till` |
| `--enable-mpesa-paybill` | | Disabled | Enable M-Pesa Paybill | `--enable-mpesa-paybill` |
| `--enable-card` | | Disabled | Enable Card PDQ terminal | `--enable-card` |
| `--enable-bank` | | Disabled | Enable Bank Wire / Pesalink | `--enable-bank` |
| `--enable-credit` | | Disabled | Enable Customer Credit Account | `--enable-credit` |
| `--mpesa-till-number` | | null | M-Pesa Till number | `--mpesa-till-number=123456` |
| `--mpesa-paybill-number` | | null | M-Pesa Paybill business number | `--mpesa-paybill-number=987654` |
| `--mpesa-paybill-account` | | null | M-Pesa Paybill account number | `--mpesa-paybill-account=STORE001` |
| `--card-terminal-id` | | `EQ-PDQ-8901` | Card terminal identifier | `--card-terminal-id=PDQ-001` |
| `--card-bank-name` | | `Equity Bank` | Card acquiring bank | `--card-bank-name=KCB Bank` |
| `--bank-name` | | `KCB Bank` | Bank name for wire transfers | `--bank-name=Barclays` |
| `--bank-account-name` | | Store name | Bank account holder name | `--bank-account-name=My Store Ltd` |
| `--bank-account-number` | | null | Bank account number | `--bank-account-number=1234567890` |

### Valid Business Types

`Supermarket`, `Wholesale`, `Hardware`, `Electronics`, `Clothing`, `Pharmacy`, `Restaurant`, `General Trade`, `Bakery`, `Petrol Station`

### Valid Plans

| Plan | Storage Quota | Features |
|------|--------------|----------|
| `Basic` | 1 GB | Core POS modules |
| `Pro` | 5 GB | All core modules + branches if multi-branch |
| `Enterprise` | 50 GB | All modules + branches always enabled |

---

## 5. Usage Examples

### 5.1 Minimal (all defaults)

```bash
php artisan tenant:create "My Corner Store" --email=owner@corner.co.ke
```

Output:
```
Tenant provisioned successfully
===========================
Tenant ID:   1
Name:        My Corner Store
Slug:        my-corner-store
Subdomain:   http://my-corner-store.localhost:8000/login
Owner Email: owner@corner.co.ke
Owner Pass:  Owner@4829!
```

### 5.2 Full configuration (Pro plan, multi-branch, M-Pesa + Card)

```bash
php artisan tenant:create "Metro Wholesale" \
  --slug=metro-wholesale \
  --email=ops@metro.co.ke \
  --owner-email=admin@metro.co.ke \
  --owner-password=MetroSecure2026! \
  --phone=+254712345678 \
  --kra-pin=P051987654B \
  --plan=Pro \
  --business-type=Wholesale \
  --branch-count=3 \
  --currency=KES \
  --country=Kenya \
  --billing-cycle=Monthly \
  --enable-cash \
  --enable-mpesa-till --mpesa-till-number=123456 \
  --enable-mpesa-paybill --mpesa-paybill-number=987654 \
  --enable-card \
  --card-terminal-id=PDQ-METRO-01 \
  --card-bank-name=KCB Bank \
  --enable-bank \
  --bank-name=Barclays Bank \
  --bank-account-name=Metro Wholesale Ltd \
  --bank-account-number=0123456789 \
  --enable-credit
```

### 5.3 Basic plan, single branch, cash only

```bash
php artisan tenant:create "Village Pharmacy" \
  --slug=village-pharmacy \
  --email=pharmacist@village.co.ke \
  --plan=Basic \
  --business-type=Pharmacy \
  --branch-count=1 \
  --enable-cash
```

### 5.4 Enterprise plan with all payment methods

```bash
php artisan tenant:create "SuperMart Express" \
  --slug=supermart-express \
  --email=ceo@supermart.co.ke \
  --plan=Enterprise \
  --business-type=Supermarket \
  --branch-count=5 \
  --enable-cash \
  --enable-mpesa-till --mpesa-till-number=555555 \
  --enable-mpesa-paybill --mpesa-paybill-number=666666 \
  --enable-card \
  --enable-bank \
  --enable-credit
```

---

## 6. How It Works

The command executes `TenantProvisioningService::provision()` inside a **single atomic database transaction**. If any step fails, all changes are rolled back.

### Step-by-step provisioning pipeline:

```
┌─────────────────────────────────────────────────────────┐
│  Step 1: Validate inputs                                │
│     - Email required, plan valid, business type valid   │
│     - Branch count ≥ 1                                  │
└─────────────────────────────────────────────────────────┘
                          ↓
┌─────────────────────────────────────────────────────────┐
│  Step 2: Resolve enabled modules                        │
│     - Based on business_type + plan + branch_count      │
│     - Branches module added if branch_count > 1         │
│     - Or if plan === Enterprise                         │
└─────────────────────────────────────────────────────────┘
                          ↓
┌─────────────────────────────────────────────────────────┐
│  Step 3: Generate unique slug                           │
│     - From business name via Str::slug()                │
│     - Appends -1, -2, etc. on collision                 │
└─────────────────────────────────────────────────────────┘
                          ↓
┌─────────────────────────────────────────────────────────┐
│  Step 4: Calculate storage quota                        │
│     - Basic → 1 GB  | Pro → 5 GB | Enterprise → 50 GB  │
└─────────────────────────────────────────────────────────┘
                          ↓
┌─────────────────────────────────────────────────────────┐
│  Step 5: Build device & network security policies       │
│     - Device binding, POS hardware count, session rules │
│     - VPN blocking, WiFi SSID, cellular policy          │
└─────────────────────────────────────────────────────────┘
                          ↓
┌─────────────────────────────────────────────────────────┐
│  Step 6: Resolve payment methods                        │
│     - Cash always enabled                               │
│     - M-Pesa Till/Paybill, Card, Bank, Credit opt-in    │
└─────────────────────────────────────────────────────────┘
                          ↓
┌─────────────────────────────────────────────────────────┐
│  Step 7: Create Tenant record (is_demo = false)         │
│  Step 8: Create Owner User (role = Owner)               │
│  Step 9: Create Main HQ Branch (is_main = true)         │
└─────────────────────────────────────────────────────────┘
                          ↓
┌─────────────────────────────────────────────────────────┐
│  Step 10: Return credentials (owner email + password)   │
└─────────────────────────────────────────────────────────┘
```

### Important: Real tenants start empty

Unlike demo tenants (which are pre-seeded with mock products, sales, customers, and suppliers), **real tenant accounts start with an empty catalog**. The Owner must add:
- Product categories
- Products
- Customers
- Suppliers

No starter categories are seeded for real accounts (see `TenantProvisioningService.php:135-140`).

---

## 7. Output Credentials

On success, the command prints:

```
Tenant provisioned successfully
===========================
Tenant ID:   2
Name:        Nairobi Test Store
Slug:        nairobi-test-store-1
Subdomain:   http://nairobi-test-store-1.localhost:8000/login
Owner Email: owner2@nairobitest.co.ke
Owner Pass:  Owner@6525!

Save the owner password above — it cannot be recovered.
```

| Field | Description |
|-------|-------------|
| Tenant ID | Primary key in `tenants` table |
| Name | Business display name |
| Slug | URL-safe identifier (auto-suffixed on collision) |
| Subdomain | Full login URL for the tenant |
| Owner Email | Owner's login email |
| Owner Pass | Auto-generated or supplied password |

> **Warning:** The owner password is displayed only once. If lost, it must be reset via password reset flow or directly in the database.

---

## 8. Slug Uniqueness

Slugs are auto-generated from the business name using Laravel's `Str::slug()`. If a slug already exists:

| Attempt | Base Name | Resulting Slug |
|---------|-----------|----------------|
| 1st | "Nairobi Test Store" | `nairobi-test-store` |
| 2nd | "Nairobi Test Store" | `nairobi-test-store-1` |
| 3rd | "Nairobi Test Store" | `nairobi-test-store-2` |

You can override the auto-generated slug with `--slug`:
```bash
php artisan tenant:create "Nairobi Test Store" --slug=nts-2026
```

---

## 9. Payment Methods Configuration

All real tenants start with **Cash enabled by default**. Other payment methods are opt-in:

| Method | CLI Flag | Required Additional Option |
|--------|----------|---------------------------|
| Cash | `--enable-cash` | None (always available) |
| M-Pesa Till | `--enable-mpesa-till` | `--mpesa-till-number` |
| M-Pesa Paybill | `--enable-mpesa-paybill` | `--mpesa-paybill-number` |
| Card PDQ | `--enable-card` | `--card-terminal-id`, `--card-bank-name` |
| Bank/Pesalink | `--enable-bank` | `--bank-name`, `--bank-account-name`, `--bank-account-number` |
| Customer Credit | `--enable-credit` | None |

**Note:** M-Pesa Till/Paybill require the corresponding phone number to be non-empty. Card requires a terminal ID. Bank requires account details.

---

## 10. Accessing the New Tenant Account

### Option A: Subdomain URL (production pattern)

Each tenant gets a subdomain login URL:
```
http://nairobi-test-store.localhost:8000/login
```

To use subdomains locally, add to your hosts file:

**Windows** (`C:\Windows\System32\drivers\etc\hosts`):
```
127.0.0.1 nairobi-test-store.localhost
```

**macOS/Linux** (`/etc/hosts`):
```
127.0.0.1 nairobi-test-store.localhost
```

Then visit: `http://nairobi-test-store.localhost:8000/login`

### Option B: Central welcome page

1. Visit `http://127.0.0.1:8000/`
2. Select the tenant from the list
3. Click login

### Option C: Direct login with tenant param

```
http://127.0.0.1:8000/login?tenant=nairobi-test-store
```

---

## 11. Post-Provisioning Checklist

After creating a tenant, the Owner should:

- [ ] Log in at the tenant's subdomain URL
- [ ] Change the auto-generated password (Settings → Password)
- [ ] Add product categories (Inventory → Categories)
- [ ] Add products (Inventory → Products)
- [ ] Add customers (Customers → Index)
- [ ] Add suppliers (Suppliers → Index)
- [ ] Configure additional payment methods (Settings → Payment Methods) if needed
- [ ] Add staff users (Users → Index)
- [ ] Set up branches (if multi-branch, Settings → Branches)
- [ ] Configure device binding and network policies (Security Policies)

---

## 12. CLI vs Demo

| Aspect | `tenant:create` CLI | Demo Login (`/demo-login`) |
|--------|--------------------|---------------------------|
| Interface | Terminal only | Web UI |
| Database | MySQL / SQLite | Per-tenant SQLite file |
| Data | Empty catalog | Pre-seeded mock data |
| Expiry | Permanent (`next_billing_date`) | 7-day session |
| Password | Auto-generated or custom | None (role-based) |
| Use case | Tenant provisioning, scripting, CI/CD | Demo / sandbox testing |
| `is_demo` | `false` | `true` |

---

## 13. Troubleshooting

### Problem: "Invalid business type."

**Cause:** The `--business-type` value doesn't match a valid type.

**Fix:** Use one of: `Supermarket`, `Wholesale`, `Hardware`, `Electronics`, `Clothing`, `Pharmacy`, `Restaurant`, `General Trade`, `Bakery`, `Petrol Station`.

### Problem: "The --email option is required."

**Cause:** `--email` was not provided.

**Fix:** Add `--email=owner@domain.co.ke`.

### Problem: Slug collision / auto-suffixed slug

**Cause:** Another tenant already uses the base slug.

**Fix:** Either accept the auto-suffixed slug (e.g., `my-store-1`) or specify `--slug=custom-slug`.

### Problem: Database connection refused (MySQL)

**Cause:** MySQL service is not running or `.env` points to wrong host.

**Fix:** Either start MySQL, or switch to SQLite:
```env
DB_CONNECTION=sqlite
```

Then run `php artisan migrate` before creating tenants.

### Problem: Cannot access subdomain login

**Cause:** Subdomain DNS not resolving locally.

**Fix:** Add `127.0.0.1 {slug}.localhost` to your hosts file, or use the central welcome page at `http://127.0.0.1:8000/`.

---

## 14. Key File Reference

| File | Role |
|------|------|
| `app/Console/Commands/TenantCreate.php` | The `tenant:create` command implementation |
| `app/Services/TenantProvisioningService.php` | Core provisioning logic (called by the command) |
| `app/Models/Tenant.php` | Tenant model with `is_demo`, `plan`, `enabled_modules` |
| `app/Models/User.php` | User model with `tenant_id`, `role`, `is_super_admin` |
| `app/Models/Branch.php` | Branch model linked to tenant |
| `config/database.php` | Database connection configuration |
| `routes/console.php` | Console command registration (auto-discovers commands) |
| `bootstrap/app.php` | Laravel application bootstrap |

---

*End of documentation. Generated for MDE-POS v1.0.1.*
