<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\PurchaseInvoice;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SidebarNotificationsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $tenant = $this->currentTenant($request);

        abort_unless($user && $tenant && $user->tenant_id === $tenant->id, 403);

        if ($tenant->isDemo()) {
            return response()->json(['counts' => []]);
        }

        $canView = fn (string $module): bool => $tenant->hasModule($module)
            && $user->canAccessModule($module, 'view');

        $counts = [];

        if ($canView('sales')) {
            $counts['pending_sales'] = Sale::where('tenant_id', $tenant->id)
                ->where('payment_status', 'Pending')
                ->count();
        }

        if ($canView('sales')) {
            $counts['pending_returns'] = SaleReturn::where('tenant_id', $tenant->id)
                ->where('status', 'Pending')
                ->count();
        }

        if ($canView('inventory')) {
            $counts['low_stock'] = Product::where('tenant_id', $tenant->id)
                ->where('status', 'Active')
                ->whereRaw('stock_quantity <= reorder_level')
                ->count();

            $counts['invoices_to_review'] = PurchaseInvoice::where('tenant_id', $tenant->id)
                ->whereIn('reconciliation_status', ['PENDING_REVIEW', 'DISCREPANCY', 'ATTACHED_ONLY'])
                ->count();
        }

        if ($canView('purchases')) {
            $counts['pending_purchases'] = Purchase::where('tenant_id', $tenant->id)
                ->whereIn('status', ['Pending', 'Approved'])
                ->count();

            $counts['suppliers_with_balance'] = Supplier::where('tenant_id', $tenant->id)
                ->where('outstanding_balance', '>', 0)
                ->count();
        }

        if ($canView('customers')) {
            $counts['customers_with_balance'] = Customer::where('tenant_id', $tenant->id)
                ->where('current_balance', '>', 0)
                ->count();
        }

        if ($canView('users')) {
            $counts['suspended_users'] = User::where('tenant_id', $tenant->id)
                ->where('status', 'Suspended')
                ->count();
        }

        if ($canView('branches')) {
            $counts['inactive_branches'] = Branch::where('tenant_id', $tenant->id)
                ->where('status', '!=', 'Active')
                ->count();
        }

        if ($user->role === 'Owner') {
            $activityCounts = [];

            if ($canView('sales')) {
                $activityCounts['sales_today'] = Sale::where('tenant_id', $tenant->id)
                    ->whereDate('created_at', today())
                    ->count();
            }

            if ($canView('products')) {
                $activityCounts['products_added_today'] = Product::where('tenant_id', $tenant->id)
                    ->whereDate('created_at', today())
                    ->count();
                $activityCounts['categories_added_today'] = ProductCategory::where('tenant_id', $tenant->id)
                    ->whereDate('created_at', today())
                    ->count();
            }

            if ($canView('expenses')) {
                $activityCounts['expenses_today'] = Expense::where('tenant_id', $tenant->id)
                    ->whereDate('date', today())
                    ->count();
            }

            if ($canView('sales')) {
                $activityCounts['returns_today'] = SaleReturn::where('tenant_id', $tenant->id)
                    ->whereDate('created_at', today())
                    ->count();
            }

            $counts = [...$counts, ...$activityCounts];
            $counts['dashboard_activity'] = array_sum($activityCounts);
        }

        return response()->json(['counts' => $counts]);
    }
}
