<?php

namespace App\Providers;

use App\Observers\BranchObserver;
use App\Observers\CustomerObserver;
use App\Observers\ExpenseObserver;
use App\Observers\PurchaseInvoiceObserver;
use App\Observers\PurchaseObserver;
use App\Observers\ProductCategoryObserver;
use App\Observers\ProductObserver;
use App\Observers\SaleObserver;
use App\Observers\SaleReturnObserver;
use App\Observers\SupplierObserver;
use App\Observers\UserObserver;
use App\Services\CloudSyncService;
use App\Services\InvoiceVerification\EtimsInvoiceVerificationProvider;
use App\Services\InvoiceVerification\InvoiceVerificationProvider;
use App\Services\InvoiceVerification\InvoiceVerificationService;
use App\Services\InvoiceVerification\MockInvoiceVerificationProvider;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Purchase;
use App\Models\PurchaseInvoice;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(InvoiceVerificationProvider::class, function ($app) {
            if ($app->environment('testing')) {
                return new MockInvoiceVerificationProvider;
            }

            return new EtimsInvoiceVerificationProvider;
        });

        $this->app->bind(InvoiceVerificationService::class, function ($app) {
            return new InvoiceVerificationService(
                $app->make(InvoiceVerificationProvider::class)
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Sale::observe(SaleObserver::class);
        Purchase::observe(PurchaseObserver::class);
        Expense::observe(ExpenseObserver::class);
        Customer::observe(CustomerObserver::class);
        Supplier::observe(SupplierObserver::class);
        Product::observe(ProductObserver::class);
        ProductCategory::observe(ProductCategoryObserver::class);
        SaleReturn::observe(SaleReturnObserver::class);
        Branch::observe(BranchObserver::class);
        User::observe(UserObserver::class);
        PurchaseInvoice::observe(PurchaseInvoiceObserver::class);
    }
}
