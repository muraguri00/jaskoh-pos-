<?php

use App\Http\Controllers\BranchController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DemoEmailOtpController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\InventoryInvoiceController;
use App\Http\Controllers\MpesaController;
use App\Http\Controllers\ProductCategoryController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PublicPortalController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SaleReturnController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SidebarNotificationsController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UserController;
use App\Models\Tenant;
use App\Services\CloudSyncService;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// ─── Public Central Portal Routes ─────────────────────────────────────────────

Route::middleware([])->group(function () {
    Route::get('/', function (Request $request) {
        $currentTenantBinding = 'currentTenant';

        // If request is on a tenant subdomain or has an active tenant, route straight to dashboard (if authenticated) or dedicated login
        if (app()->bound($currentTenantBinding)) {
            $tenant = app($currentTenantBinding);
            if ($request->user()) {
                return redirect()->route('dashboard');
            }

            return redirect()->to($tenant->getSubdomainUrl('/login'));
        }

        $tenants = Tenant::where('status', '!=', 'Suspended')
            ->select(['id', 'name', 'slug', 'business_type', 'plan', 'status', 'email', 'phone', 'address'])
            ->orderBy('name')
            ->get();

        return Inertia::render('Welcome', [
            'tenants' => $tenants,
            'baseDomain' => config('app.domain', 'localhost'),
        ]);
    })->name('home');

    Route::get('/welcome', function (Request $request) {
        $currentTenantBinding = 'currentTenant';

        if (app()->bound($currentTenantBinding)) {
            $tenant = app($currentTenantBinding);
            if ($request->user()) {
                return redirect()->route('dashboard');
            }

            return redirect()->to($tenant->getSubdomainUrl('/login'));
        }

        return redirect('/');
    })->name('welcome');

    // Early Access Waitlist & Public Setup Inquiries
    Route::get('/demo/email-otp', function () {
        return redirect('/')->with('status', 'Request your email verification code from the welcome page.');
    })->name('demo.email-otp.page');
    Route::post('/demo/email-otp', [DemoEmailOtpController::class, 'send'])
        ->middleware('throttle:5,1')
        ->name('demo.email-otp.send');
    Route::post('/demo/email-otp/verify', [DemoEmailOtpController::class, 'verify'])
        ->middleware('throttle:10,1')
        ->name('demo.email-otp.verify');
    Route::post('/waitlist', [PublicPortalController::class, 'storeWaitlist'])->name('waitlist.store');
    Route::post('/admin-inquiry', [PublicPortalController::class, 'storeAdminInquiry'])->name('admin-inquiry.store');
});

// ─── Tenant Application Routes ────────────────────────────────────────────────
// Applies Subdomain Tenant Resolver Middleware & Tenant User Protection

Route::middleware(['auth', 'verified', 'tenant_user'])
    ->group(function () {
        Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('sidebar-notifications', [SidebarNotificationsController::class, 'index'])->name('sidebar.notifications');

        // POS
        Route::middleware('module:pos')->group(function () {
            Route::get('pos', [SaleController::class, 'pos'])->name('pos');
            Route::post('pos/sale', [SaleController::class, 'store'])->name('pos.sale');
        });

        // Sales & Orders
        Route::middleware('module:sales')->group(function () {
            Route::get('sales', [SaleController::class, 'index'])->name('sales');
            Route::get('sales/returns', [SaleReturnController::class, 'index'])->name('sales.returns');
            Route::get('sales/returns/lookup', [SaleReturnController::class, 'lookupReceipt'])->name('sales.returns.lookup');
            Route::post('sales/returns', [SaleReturnController::class, 'store'])->name('sales.returns.store');
        });

        // Products Catalog
        Route::middleware('module:products')->group(function () {
            Route::get('products/barcode-lookup', [ProductController::class, 'barcodeLookup'])->name('products.barcode-lookup');
            Route::get('products/categories', [ProductCategoryController::class, 'index'])->name('products.categories');
            Route::post('products/categories', [ProductCategoryController::class, 'store'])->name('products.categories.store');
            Route::post('products/categories/import-orphaned', [ProductCategoryController::class, 'importOrphaned'])->name('products.categories.import-orphaned');
            Route::patch('products/categories/{productCategory}', [ProductCategoryController::class, 'update'])->name('products.categories.update');
            Route::delete('products/categories/{productCategory}', [ProductCategoryController::class, 'destroy'])->name('products.categories.destroy');

            Route::get('products', [ProductController::class, 'index'])->name('products');
            Route::post('products', [ProductController::class, 'store'])->name('products.store');
            Route::post('products/import', [ProductController::class, 'import'])->name('products.import');
            Route::patch('products/{product}', [ProductController::class, 'update'])->name('products.update');
            Route::delete('products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
        });

        // Inventory Management & Stock Invoices
        Route::middleware('module:inventory')->group(function () {
            Route::get('inventory', [ProductController::class, 'inventory'])->name('inventory');
            Route::post('inventory/samwest-prices', [ProductController::class, 'samwestPrices'])->name('inventory.samwest-prices');
            Route::post('inventory/adjust', [ProductController::class, 'adjustStock'])->name('inventory.adjust');
            Route::post('inventory/transfer', [ProductController::class, 'transferStock'])->name('inventory.transfer');

            // Supplier Invoices & Softcopies (Storage + Order Analysis)
            Route::get('inventory/invoices', [InventoryInvoiceController::class, 'index'])->name('inventory.invoices');
            Route::post('inventory/invoices/upload', [InventoryInvoiceController::class, 'upload'])->name('inventory.invoices.upload');
            Route::post('inventory/invoices/lookup', [InventoryInvoiceController::class, 'lookup'])->name('inventory.invoices.lookup');
            Route::post('inventory/invoices/check-duplicate', [InventoryInvoiceController::class, 'checkDuplicate'])->name('inventory.invoices.check-duplicate');
            Route::post('inventory/invoices/import', [InventoryInvoiceController::class, 'storeImported'])->name('inventory.invoices.import');
            Route::post('inventory/invoices/{invoice}/verify-etims', [InventoryInvoiceController::class, 'verifyEtims'])->name('inventory.invoices.verify-etims');
            Route::get('inventory/invoices/{invoice}/document', [InventoryInvoiceController::class, 'viewDocument'])->name('inventory.invoices.document');
            Route::delete('inventory/invoices/{invoice}', [InventoryInvoiceController::class, 'destroy'])->name('inventory.invoices.destroy');
        });

        // Branch Outlets
        Route::middleware('module:branches')->group(function () {
            Route::get('branches', [BranchController::class, 'index'])->name('branches');
            Route::post('branches', [BranchController::class, 'store'])->name('branches.store');
            Route::patch('branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
            Route::delete('branches/{branch}', [BranchController::class, 'destroy'])->name('branches.destroy');
        });

        // Staff / Users
        Route::middleware('module:users')->group(function () {
            Route::get('users', [UserController::class, 'index'])->name('users');
            Route::post('users', [UserController::class, 'store'])->name('users.store');
            Route::post('users/import', [UserController::class, 'import'])->name('users.import');
            Route::get('users/role-permissions', fn () => redirect()->route('users'));
            Route::match(['patch', 'post'], 'users/role-permissions', [UserController::class, 'updateRolePermissions'])->name('users.role-permissions');
            Route::post('users/duty-roster', [UserController::class, 'updateDutyRoster'])->name('users.duty-roster');
            Route::patch('users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::patch('users/{user}/suspend', [UserController::class, 'suspend'])->name('users.suspend');
            Route::patch('users/{user}/archive', [UserController::class, 'archive'])->name('users.archive');
            Route::match(['patch', 'post'], 'users/{user}/permissions', [UserController::class, 'updatePermissions'])->name('users.permissions');
            Route::delete('users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        });

        // Expenses & Petty Cash
        Route::middleware('module:expenses')->group(function () {
            Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses');
            Route::post('expenses', [ExpenseController::class, 'store'])->name('expenses.store');
            Route::patch('expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
            Route::delete('expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
        });

        // Purchases & Supplier Orders
        Route::middleware('module:purchases')->group(function () {
            Route::get('purchases', [PurchaseController::class, 'index'])->name('purchases');
            Route::post('purchases', [PurchaseController::class, 'store'])->name('purchases.store');
            Route::patch('purchases/{purchase}/receive', [PurchaseController::class, 'receiveStock'])->name('purchases.receive');
            Route::post('purchases/{purchase}/invoice/upload', [PurchaseController::class, 'uploadInvoice'])->name('purchases.invoice.upload');
            Route::post('purchases/{purchase}/invoice/reconcile', [PurchaseController::class, 'reconcileInvoice'])->name('purchases.invoice.reconcile');
            Route::get('purchases/{purchase}/invoice/document', [PurchaseController::class, 'viewInvoiceDocument'])->name('purchases.invoice.document');
            Route::delete('purchases/{purchase}', [PurchaseController::class, 'destroy'])->name('purchases.destroy');
        });

        // Suppliers
        Route::middleware('module:suppliers,purchases')->group(function () {
            Route::get('suppliers', [SupplierController::class, 'index'])->name('suppliers');
            Route::post('suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
            Route::patch('suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
            Route::post('suppliers/{supplier}/payment', [SupplierController::class, 'recordPayment'])->name('suppliers.payment');
            Route::delete('suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');
        });

        // Customers
        Route::middleware('module:customers')->group(function () {
            Route::get('customers', [CustomerController::class, 'index'])->name('customers');
            Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
            Route::patch('customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
            Route::post('customers/{customer}/payment', [CustomerController::class, 'recordPayment'])->name('customers.payment');
            Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
        });

        // Reports & Analytics
        Route::middleware('module:reports')->group(function () {
            Route::get('reports', [ReportController::class, 'index'])->name('reports');
        });

        // Store & System Settings
        Route::middleware('module:settings')->group(function () {
            Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
            Route::patch('settings', [SettingsController::class, 'update'])->name('settings.update');
            Route::post('settings/logo', [SettingsController::class, 'uploadLogo'])->name('settings.logo');
            Route::get('settings/setup/complete', fn () => redirect()->route('settings.index'));
            Route::post('settings/setup/complete', [SettingsController::class, 'completeInitialSetup'])->name('settings.setup.complete');
            Route::match(['patch', 'post'], 'settings/role-permissions', [SettingsController::class, 'updateRolePermissions'])->name('settings.role-permissions');
        });
    });

require __DIR__.'/settings.php';

// Auth routes with subdomain tenant resolution
Route::middleware([])->group(function () {
    require __DIR__.'/auth.php';
});

// ─── M-Pesa Daraja API Routes ─────────────────────────────────────────────────
//
// /mpesa/callback  → public, CSRF-exempt (Safaricom posts here)
// /mpesa/stk-push  → auth-protected, sends STK prompt to customer phone
// /mpesa/stk-query → auth-protected, polls for payment confirmation

// Callback must be CSRF-exempt – use withoutMiddleware to exclude it
Route::post('/mpesa/callback', [MpesaController::class, 'callback'])
    ->name('mpesa.callback')
    ->withoutMiddleware(['web', VerifyCsrfToken::class]);

Route::post('/mpesa/c2b/{signature}/validation', [MpesaController::class, 'c2bValidation'])
    ->name('mpesa.c2b.validation')
    ->withoutMiddleware(['web', VerifyCsrfToken::class]);
Route::post('/mpesa/c2b/{signature}/confirmation', [MpesaController::class, 'c2bConfirmation'])
    ->name('mpesa.c2b.confirmation')
    ->withoutMiddleware(['web', VerifyCsrfToken::class]);

Route::middleware(['auth'])->group(function () {
    Route::post('/mpesa/stk-push', [MpesaController::class, 'stkPush'])->name('mpesa.stk-push');
    Route::post('/mpesa/stk-query', [MpesaController::class, 'stkQuery'])->name('mpesa.stk-query');
    Route::post('/mpesa/c2b-intents', [MpesaController::class, 'createC2bIntent'])->name('mpesa.c2b-intents.store');
    Route::get('/mpesa/c2b-intents/{intent}', [MpesaController::class, 'c2bIntentStatus'])->name('mpesa.c2b-intents.show');
    Route::post('/mpesa/c2b-intents/{intent}/cancel', [MpesaController::class, 'cancelC2bIntent'])->name('mpesa.c2b-intents.cancel');
});

// ─── Cloud Sync API (Local MySQL <-> Supabase) ───────────────────────────────
Route::middleware(['auth'])->prefix('api/sync')->name('sync.')->group(function () {
    Route::get('/status', function () {
        $tenant = app()->bound('currentTenant') ? app('currentTenant') : request()->user()?->tenant;

        return response()->json(app(CloudSyncService::class)->getSyncStatus($tenant?->id));
    })->name('status');

    Route::post('/trigger', function () {
        $tenant = app()->bound('currentTenant') ? app('currentTenant') : request()->user()?->tenant;
        $res = app(CloudSyncService::class)->pushPendingToCloud($tenant?->id);

        return response()->json($res);
    })->name('trigger');
});
