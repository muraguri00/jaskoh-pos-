<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function index(Request $request): Response
    {
        $tenant = $this->currentTenant($request);
        $tenantId = $tenant?->id;

        $filters = $request->validate([
            'range' => ['sometimes', 'required', 'string', Rule::in(['today', 'week', 'month', 'quarter', 'year'])],
            'branch_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')->where('tenant_id', $tenant->id),
            ],
        ]);
        $range = $filters['range'] ?? 'month';
        $branchId = $filters['branch_id'] ?? null;

        $startDate = match ($range) {
            'today' => now()->startOfDay(),
            'week' => now()->subDays(6)->startOfDay(),
            'quarter' => now()->startOfQuarter(),
            'year' => now()->startOfYear(),
            default => now()->startOfMonth(),
        };
        $endDate = now()->endOfDay();

        $salesQuery = Sale::where('tenant_id', $tenantId)
            ->where('payment_status', 'Completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->when($branchId, fn ($query) => $query->where('branch_id', $branchId));
        $grossSales = (float) (clone $salesQuery)->sum('total');
        $salesGrossProfit = (float) (clone $salesQuery)->sum('profit');

        $returnsQuery = SaleReturn::where('tenant_id', $tenantId)
            ->where('status', 'Completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->when($branchId, fn ($query) => $query->whereHas('sale', fn ($saleQuery) => $saleQuery->where('branch_id', $branchId)));
        $refunds = (float) (clone $returnsQuery)->sum('refund_amount');

        $restockedCost = (float) SaleReturn::join('sale_items', 'sale_returns.sale_item_id', '=', 'sale_items.id')
            ->join('sales', 'sale_returns.sale_id', '=', 'sales.id')
            ->where('sale_returns.tenant_id', $tenantId)
            ->where('sale_returns.status', 'Completed')
            ->where('sale_returns.restock', true)
            ->where('sales.tenant_id', $tenantId)
            ->whereBetween('sale_returns.created_at', [$startDate, $endDate])
            ->when($branchId, fn ($query) => $query->where('sales.branch_id', $branchId))
            ->selectRaw('COALESCE(SUM(sale_items.cost_price * sale_returns.quantity), 0) as restocked_cost')
            ->value('restocked_cost');

        $revenue = $grossSales - $refunds;
        $cogs = max(0, $grossSales - $salesGrossProfit - $restockedCost);
        $grossProfit = $revenue - $cogs;

        // Operating Expenses
        $operatingExpenses = (float) Expense::where('tenant_id', $tenantId)
            ->whereDate('date', '>=', $startDate->toDateString())
            ->whereDate('date', '<=', $endDate->toDateString())
            ->when($branchId, fn ($query) => $query->where('branch_id', $branchId))
            ->sum('amount');

        $netProfit = $grossProfit - $operatingExpenses;
        $margin = $revenue > 0 ? round(($grossProfit / $revenue) * 100, 1) : 0;

        $pnl = [
            'grossSales' => $grossSales,
            'refunds' => $refunds,
            'revenue' => $revenue,
            'cogs' => $cogs,
            'grossProfit' => $grossProfit,
            'operatingExpenses' => $operatingExpenses,
            'netProfit' => $netProfit,
            'margin' => $margin,
        ];

        // Category Breakdown from Products and SaleItems
        $categoryBreakdown = SaleItem::join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->leftJoin('products', function ($join) use ($tenantId) {
                $join->on('sale_items.product_id', '=', 'products.id')
                    ->where('products.tenant_id', '=', $tenantId);
            })
            ->where('sales.tenant_id', $tenantId)
            ->where('sales.payment_status', 'Completed')
            ->whereBetween('sales.created_at', [$startDate, $endDate])
            ->when($branchId, fn ($query) => $query->where('sales.branch_id', $branchId))
            ->selectRaw('COALESCE(products.category, ?) as name, SUM(sale_items.total) as sales, SUM((sale_items.unit_price - sale_items.cost_price) * sale_items.quantity) as profit', ['General'])
            ->groupBy('products.category')
            ->orderByDesc('sales')
            ->get()
            ->map(fn ($cat) => [
                'name' => $cat->name,
                'sales' => (float) $cat->sales,
                'margin' => (float) $cat->sales > 0 ? round(((float) $cat->profit / (float) $cat->sales) * 100, 1) : 0,
            ]);

        $dailySales = Sale::where('tenant_id', $tenantId)
            ->where('payment_status', 'Completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->when($branchId, fn ($query) => $query->where('branch_id', $branchId))
            ->selectRaw('DATE(created_at) as date, SUM(total) as sales, COUNT(*) as transactions')
            ->groupByRaw('DATE(created_at)')
            ->get()
            ->keyBy('date');

        $salesTrend = [];
        $trendDate = $startDate->copy()->startOfDay();
        $lastTrendDate = $endDate->copy()->startOfDay();

        while ($trendDate->lte($lastTrendDate)) {
            $date = $trendDate->toDateString();
            $dailyTotal = $dailySales->get($date);
            $salesTrend[] = [
                'date' => $date,
                'label' => $trendDate->format('M j'),
                'sales' => (float) ($dailyTotal?->sales ?? 0),
                'transactions' => (int) ($dailyTotal?->transactions ?? 0),
            ];
            $trendDate->addDay();
        }

        // Cashier shift performance
        $cashierStats = Sale::where('tenant_id', $tenantId)
            ->where('payment_status', 'Completed')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->when($branchId, fn ($query) => $query->where('branch_id', $branchId))
            ->selectRaw('user_id, COUNT(*) as tickets, SUM(total) as volume')
            ->groupBy('user_id')
            ->with('user')
            ->get()
            ->map(function ($cs) {
                $vol = (float) $cs->volume;
                $tix = (int) $cs->tickets;

                return [
                    'cashier' => $cs->user?->name ?? 'Staff Cashier',
                    'shift' => 'General Shift',
                    'tickets' => $tix,
                    'volume' => $vol,
                    'avgTicket' => $tix > 0 ? round($vol / $tix) : 0,
                ];
            });

        return Inertia::render('reports/Index', [
            'pnl' => $pnl,
            'categoryBreakdown' => $categoryBreakdown,
            'salesTrend' => $salesTrend,
            'cashierPerformance' => $cashierStats,
            'currentRange' => $range,
            'currentBranchId' => $branchId ? (string) $branchId : '',
            'branches' => Branch::where('tenant_id', $tenantId)
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }
}
