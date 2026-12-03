# MDE-POS

MDE-POS is a point-of-sale application built with Laravel, Inertia.js, and Vue.
The framework and frontend packages are installed from the checked-in Composer
and npm lock files; you do not need to install Laravel or Vue globally.

## Stack and requirements

- PHP 8.2 or newer
- Composer 2.x
- Node.js 20 LTS or newer, with npm
- MySQL with the PHP `pdo_mysql` extension
- Git
- PHP extensions: `curl`, `fileinfo`, `intl`, `mbstring`, `openssl`,
  `pdo_mysql`, and `zip`

The current lock files resolve Laravel 12.67.0, Vue 3.5.13, and Vite 6.1.1.
Composer and npm use `composer.lock` and `package-lock.json` to install the
locked dependency versions. The application is configured to use MySQL by
default; PostgreSQL extensions are only needed if you configure a direct
PostgreSQL/Supabase connection.

On Windows/XAMPP, check that the PHP command-line version is 8.2 or newer and
that it loads the same PHP configuration where the extensions above are enabled:

```powershell
php -v
php --ini
composer --version
node --version
npm --version
```

## Local installation (Windows)

1. Install Git, Composer 2, Node.js 20 LTS or newer, and XAMPP (or another
   MySQL server with PHP 8.2+). Start the MySQL service.
2. Create a MySQL database named `mde_pos` using `utf8mb4` (for example, in
   phpMyAdmin).
3. Clone the repository and change into its directory:

   ```powershell
   git clone <repository-url> C:\xampp\htdocs\mde-pos
   cd C:\xampp\htdocs\mde-pos
   ```

4. Install the PHP and JavaScript dependencies:

   ```powershell
   composer install
   npm ci
   ```

5. Create the local environment file:

   ```powershell
   Copy-Item .env.example .env
   ```

   Edit `.env` and set `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and
   `DB_PASSWORD` to match your local MySQL setup. The example file defaults to
   database `mde_pos`, user `root`, and an empty password. Keep `.env` local;
   never commit database credentials or application keys.

6. Generate the application key and create the database tables:

   ```powershell
   php artisan key:generate
   php artisan migrate
   ```

7. Start Laravel, the queue worker, and the Vite development server:

   ```powershell
   composer run dev
   ```

   Open `http://127.0.0.1:8000`. Keep the command running while using the
   development app; press Ctrl+C to stop the services.

To build frontend assets without the development server, run:

```powershell
npm run build
```

## Additional documentation

- [Local XAMPP and Supabase setup](docs/LOCAL_XAMPP_SUPABASE_SYNC_GUIDE.md)
- [Tenant creation guide](docs/TENANT_CREATE_CLI_GUIDE.md)
