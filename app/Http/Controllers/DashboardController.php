<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\ClockSession;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $tenant = $this->currentTenant($request);
        $tenantId = $tenant?->id;
        $activeCustomerCount = Customer::where('tenant_id', $tenantId)->where('status', 'Active')->count();
        $hasBranchesModule = $tenant?->hasModule('branches') ?? false;
        $user = $request->user();
        $isCashier = $user && $user->role === 'Cashier';

        $today = now()->startOfDay();
        $sevenDaysAgo = now()->subDays(7)->startOfDay();
        $thirtyDaysAgo = now()->subDays(30)->startOfDay();

        // ─────────────────────────────────────────────────────────────────────
        // CASHIER-SCOPED DASHBOARD
        // Only shows data for the authenticated cashier's own sales/sessions.
        // ─────────────────────────────────────────────────────────────────────
        if ($isCashier) {
            $uid = $user->id;

            // Today's personal KPIs
            $todaySales = (float) Sale::where('tenant_id', $tenantId)->where('user_id', $uid)->where('created_at', '>=', $today)->sum('total');
            $todayProfit = (float) Sale::where('tenant_id', $tenantId)->where('user_id', $uid)->where('created_at', '>=', $today)->sum('profit');
            $todayTransactions = Sale::where('tenant_id', $tenantId)->where('user_id', $uid)->where('created_at', '>=', $today)->count();

            // 7-day personal
            $sevenDaysSales = (float) Sale::where('tenant_id', $tenantId)->where('user_id', $uid)->where('created_at', '>=', $sevenDaysAgo)->sum('total');
            $sevenDaysProfit = (float) Sale::where('tenant_id', $tenantId)->where('user_id', $uid)->where('created_at', '>=', $sevenDaysAgo)->sum('profit');
            $sevenDaysTransactions = Sale::where('tenant_id', $tenantId)->where('user_id', $uid)->where('created_at', '>=', $sevenDaysAgo)->count();

            // 30-day personal
            $thirtyDaysSales = (float) Sale::where('tenant_id', $tenantId)->where('user_id', $uid)->where('created_at', '>=', $thirtyDaysAgo)->sum('total');
            $thirtyDaysProfit = (float) Sale::where('tenant_id', $tenantId)->where('user_id', $uid)->where('created_at', '>=', $thirtyDaysAgo)->sum('profit');
            $thirtyDaysTransactions = Sale::where('tenant_id', $tenantId)->where('user_id', $uid)->where('created_at', '>=', $thirtyDaysAgo)->count();

            // Today's refund count & amount (negative-profit or voided sales)
            $todayRefundsCount = Sale::where('tenant_id', $tenantId)->where('user_id', $uid)->where('created_at', '>=', $today)->where('payment_status', 'Refunded')->count();
            $todayRefundsAmount = (float) Sale::where('tenant_id', $tenantId)->where('user_id', $uid)->where('created_at', '>=', $today)->where('payment_status', 'Refunded')->sum('total');

            // Cashier's payment breakdown today
            $cashierPayments = Sale::where('tenant_id', $tenantId)
                ->where('user_id', $uid)
                ->where('created_at', '>=', $today)
                ->selectRaw('payment_method, SUM(total) as amount, COUNT(*) as count')
                ->groupBy('payment_method')
                ->get();

            $cashierPaymentBase = $todaySales > 0 ? $todaySales : 1;
            $cashierPaymentMix = $cashierPayments->map(fn ($pm) => [
                'method' => $pm->payment_method,
                'amount' => (float) $pm->amount,
                'percent' => round(((float) $pm->amount / $cashierPaymentBase) * 100, 1),
                'count' => (int) $pm->count,
            ]);

            // Helper: extract a single payment method's total from the mix
            $cashierPaymentFor = fn (string $label) => (float) $cashierPayments
                ->first(fn ($pm) => str_contains(strtolower($pm->payment_method ?? ''), strtolower($label)))?->amount ?? 0.0;

            $cashInDrawer = $cashierPaymentFor('Cash');
            $mpesaCollected = $cashierPaymentFor('M-Pesa');
            $cardCollected = $cashierPaymentFor('Card');
            $creditSales = $cashierPaymentFor('Credit');

            // Cashier's own recent receipts (today, most recent 8)
            $myRecentSales = Sale::where('tenant_id', $tenantId)
                ->where('user_id', $uid)
                ->with(['branch'])
                ->latest()
                ->take(8)
                ->get()
                ->map(fn ($s) => [
                    'id' => $s->id,
                    'receipt_number' => $s->receipt_number,
                    'total' => (float) $s->total,
                    'payment_method' => $s->payment_method,
                    'payment_status' => $s->payment_status,
                    'customer_name' => $s->customer_name,
                    'cashier' => $user->name,
                    'cashier_avatar' => $user->avatar_url,
                    'branch' => $hasBranchesModule ? ($s->branch?->name ?? 'Main Store') : null,
                    'time' => $s->created_at->diffForHumans(),
                    'items_count' => $s->items()->count(),
                ]);

            // Cashier's active clock session (if clocked in)
            $activeClockSession = ClockSession::where('tenant_id', $tenantId)
                ->where('user_id', $uid)
                ->where('status', 'Active')
                ->with('branch')
                ->first();

            $cashierShift = $activeClockSession ? [
                'clocked_in_at' => $activeClockSession->clocked_in_at->format('h:i A'),
                'duration' => $activeClockSession->clocked_in_at->diffForHumans(null, true),
                'branch' => $hasBranchesModule ? ($activeClockSession->branch?->name ?? 'Main Store') : null,
                'status' => 'Active',
            ] : null;

            $kpis = [
                'today' => [
                    'sales' => $todaySales,
                    'profit' => $todayProfit,
                    'transactions' => $todayTransactions,
                    'stock_value' => 0,
                    'expenses' => 0,
                ],
                'seven_days' => [
                    'sales' => $sevenDaysSales,
                    'profit' => $sevenDaysProfit,
                    'transactions' => $sevenDaysTransactions,
                    'stock_value' => 0,
                    'expenses' => 0,
                ],
                'thirty_days' => [
                    'sales' => $thirtyDaysSales,
                    'profit' => $thirtyDaysProfit,
                    'transactions' => $thirtyDaysTransactions,
                    'stock_value' => 0,
                    'expenses' => 0,
                ],
            ];

            // Cashier's clock-in sessions and shift history for current month / 30 days
            $monthStart = now()->startOfMonth();
            $userClockSessions = ClockSession::where('tenant_id', $tenantId)
                ->where('user_id', $uid)
                ->where('clocked_in_at', '>=', $thirtyDaysAgo)
                ->orderBy('clocked_in_at')
                ->get();

            $userDailySales = Sale::where('tenant_id', $tenantId)
                ->where('user_id', $uid)
                ->where('created_at', '>=', $thirtyDaysAgo)
                ->selectRaw('DATE(created_at) as sale_date, SUM(total) as daily_total, COUNT(*) as daily_orders')
                ->groupBy('sale_date')
                ->get()
                ->keyBy('sale_date');

            $tenantRoster = $tenant?->settings['duty_roster'] ?? [];
            $userRoster = collect($tenantRoster)->filter(fn ($e) => (string) ($e['staffId'] ?? '') === (string) $uid);

            $calendarShifts = [];

            // Add all recorded clock sessions
            foreach ($userClockSessions as $cs) {
                $dateKey = $cs->clocked_in_at->toDateString();
                $salesData = $userDailySales->get($dateKey);
                $rosterMatch = $userRoster->first(fn ($e) => str_starts_with($e['shiftDate'] ?? '', $dateKey));

                $calendarShifts[$dateKey] = [
                    'date' => (int) $cs->clocked_in_at->format('j'),
                    'status' => $cs->status === 'Active' ? 'active' : 'completed',
                    'shiftLabel' => $rosterMatch['shiftType'] ?? 'General Shift',
                    'clockIn' => $cs->clocked_in_at->format('h:i A'),
                    'clockOut' => $cs->clocked_out_at?->format('h:i A'),
                    'shiftSales' => (float) ($salesData?->daily_total ?? 0),
                    'orders' => (int) ($salesData?->daily_orders ?? 0),
                ];
            }

            // Add scheduled shifts from roster that haven't occurred yet
            foreach ($userRoster as $re) {
                $dateKey = substr($re['shiftDate'] ?? '', 0, 10);
                if ($dateKey && ! isset($calendarShifts[$dateKey])) {
                    $calendarShifts[$dateKey] = [
                        'date' => (int) date('j', strtotime($dateKey)),
                        'status' => 'scheduled',
                        'shiftLabel' => $re['shiftType'] ?? 'Morning',
                        'station' => $re['station'] ?? null,
                    ];
                }
            }

            // Month summary for cashier strip
            $thisMonthWorked = $userClockSessions->filter(fn ($cs) => $cs->clocked_in_at >= $monthStart)->count();
            $thisMonthScheduled = $userRoster->filter(fn ($re) => substr($re['shiftDate'] ?? '', 0, 7) === $monthStart->format('Y-m'))->count();
            $thisMonthSales = (float) Sale::where('tenant_id', $tenantId)->where('user_id', $uid)->where('created_at', '>=', $monthStart)->sum('total');
            $thisMonthOrders = (int) Sale::where('tenant_id', $tenantId)->where('user_id', $uid)->where('created_at', '>=', $monthStart)->count();

            $cashierMonthSummary = [
                'worked' => $thisMonthWorked,
                'absent' => 0,
                'scheduled' => max(0, $thisMonthScheduled - $thisMonthWorked),
                'totalSales' => $thisMonthSales,
                'totalOrders' => $thisMonthOrders,
            ];

            // Cashier's top-selling items on this terminal
            // Priority 1: Items sold by this cashier today
            $cashierTopItems = SaleItem::query()
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->where('sales.tenant_id', $tenantId)
                ->where('sales.user_id', $uid)
                ->where('sales.created_at', '>=', $today)
                ->selectRaw('sale_items.product_name as name, SUM(sale_items.quantity) as qty, SUM(sale_items.total) as amount')
                ->groupBy('sale_items.product_name')
                ->orderByDesc('qty')
                ->take(6)
                ->get()
                ->map(fn ($p) => [
                    'name' => $p->name,
                    'qty' => (int) $p->qty,
                    'amount' => (float) $p->amount,
                ]);

            // Priority 2: If none today, items sold by this cashier in the last 30 days
            if ($cashierTopItems->isEmpty()) {
                $cashierTopItems = SaleItem::query()
                    ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                    ->where('sales.tenant_id', $tenantId)
                    ->where('sales.user_id', $uid)
                    ->where('sales.created_at', '>=', $thirtyDaysAgo)
                    ->selectRaw('sale_items.product_name as name, SUM(sale_items.quantity) as qty, SUM(sale_items.total) as amount')
                    ->groupBy('sale_items.product_name')
                    ->orderByDesc('qty')
                    ->take(6)
                    ->get()
                    ->map(fn ($p) => [
                        'name' => $p->name,
                        'qty' => (int) $p->qty,
                        'amount' => (float) $p->amount,
                    ]);
            }

            // Priority 3: If this cashier has never rung up any items, show tenant's top sellers
            if ($cashierTopItems->isEmpty()) {
                $cashierTopItems = SaleItem::query()
                    ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                    ->where('sales.tenant_id', $tenantId)
                    ->selectRaw('sale_items.product_name as name, SUM(sale_items.quantity) as qty, SUM(sale_items.total) as amount')
                    ->groupBy('sale_items.product_name')
                    ->orderByDesc('qty')
                    ->take(6)
                    ->get()
                    ->map(fn ($p) => [
                        'name' => $p->name,
                        'qty' => (int) $p->qty,
                        'amount' => (float) $p->amount,
                    ]);
            }

            // Priority 4: If no sales at all exist in the system, show active catalog products
            if ($cashierTopItems->isEmpty()) {
                $cashierTopItems = Product::where('tenant_id', $tenantId)
                    ->where('status', 'Active')
                    ->take(6)
                    ->get()
                    ->map(fn ($p) => [
                        'name' => $p->name,
                        'qty' => 0,
                        'amount' => (float) $p->selling_price,
                    ]);
            }

            // Hourly terminal sales for today
            $todayCashierSales = Sale::where('tenant_id', $tenantId)
                ->where('user_id', $uid)
                ->where('created_at', '>=', $today)
                ->get(['created_at', 'total']);

            $cashierHourlySales = [];
            foreach ($todayCashierSales as $s) {
                $hourKey = $s->created_at->format('H:00');
                $cashierHourlySales[$hourKey] = ($cashierHourlySales[$hourKey] ?? 0) + (float) $s->total;
            }

            return Inertia::render('Dashboard', [
                'kpis' => $kpis,
                'customerCount' => $activeCustomerCount,
                'paymentMix' => $cashierPaymentMix,
                'recentSales' => $myRecentSales,
                'activeSessions' => [],
                'staffRoster' => null,
                'branches' => [],
                'cashierShift' => $cashierShift,
                'cashierCalendarShifts' => $calendarShifts,
                'cashierMonthSummary' => $cashierMonthSummary,
                'cashierTopItems' => $cashierTopItems,
                'cashierHourlySales' => $cashierHourlySales,
                'cashierExtraStats' => [
                    'cashInDrawer' => $cashInDrawer,
                    'mpesaCollected' => $mpesaCollected,
                    'cardCollected' => $cardCollected,
                    'creditSales' => $creditSales,
                    'refundsCount' => $todayRefundsCount,
                    'refundsAmount' => $todayRefundsAmount,
                ],
            ]);
        }

        // ─────────────────────────────────────────────────────────────────────
        // OWNER / MANAGER / ADMIN — store-wide aggregation (unchanged)
        // ─────────────────────────────────────────────────────────────────────

        // Real Sales Calculations
        $todaySales = (float) Sale::where('tenant_id', $tenantId)->where('created_at', '>=', $today)->sum('total');
        $todayProfit = (float) Sale::where('tenant_id', $tenantId)->where('created_at', '>=', $today)->sum('profit');
        $todayTransactions = Sale::where('tenant_id', $tenantId)->where('created_at', '>=', $today)->count();

        // 7 Days
        $sevenDaysSales = (float) Sale::where('tenant_id', $tenantId)->where('created_at', '>=', $sevenDaysAgo)->sum('total');
        $sevenDaysProfit = (float) Sale::where('tenant_id', $tenantId)->where('created_at', '>=', $sevenDaysAgo)->sum('profit');
        $sevenDaysTransactions = Sale::where('tenant_id', $tenantId)->where('created_at', '>=', $sevenDaysAgo)->count();

        // 30 Days
        $thirtyDaysSales = (float) Sale::where('tenant_id', $tenantId)->where('created_at', '>=', $thirtyDaysAgo)->sum('total');
        $thirtyDaysProfit = (float) Sale::where('tenant_id', $tenantId)->where('created_at', '>=', $thirtyDaysAgo)->sum('profit');
        $thirtyDaysTransactions = Sale::where('tenant_id', $tenantId)->where('created_at', '>=', $thirtyDaysAgo)->count();

        // Stock Value
        $stockValue = (float) (Product::where('tenant_id', $tenantId)->selectRaw('SUM(cost_price * stock_quantity) as total_val')->value('total_val') ?: 0);
        $supplierPayables = (float) Supplier::where('tenant_id', $tenantId)->sum('outstanding_balance');
        $inventorySummary = Product::where('tenant_id', $tenantId)
            ->selectRaw(
                'COUNT(*) as product_count,
                COALESCE(SUM(stock_quantity), 0) as units_on_hand,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as active_products,
                COALESCE(SUM(CASE WHEN status = ? AND stock_quantity <= reorder_level THEN 1 ELSE 0 END), 0) as low_stock_products',
                ['Active', 'Active']
            )
            ->first();

        // Expenses
        $todayExpenses = (float) Expense::where('tenant_id', $tenantId)->where('date', now()->toDateString())->sum('amount');
        $thirtyDaysExpenses = (float) Expense::where('tenant_id', $tenantId)->where('date', '>=', $thirtyDaysAgo->toDateString())->sum('amount');
        $expenseAnalysis = Expense::where('tenant_id', $tenantId)
            ->where('date', '>=', $thirtyDaysAgo->toDateString())
            ->selectRaw('category, SUM(amount) as total, COUNT(*) as count')
            ->groupBy('category')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($expense) => [
                'category' => $expense->category,
                'total' => (float) $expense->total,
                'count' => (int) $expense->count,
            ])
            ->values();

        // Payment Breakdown (30 days)
        $paymentMethods = Sale::where('tenant_id', $tenantId)
            ->where('created_at', '>=', $thirtyDaysAgo)
            ->selectRaw('payment_method, SUM(total) as amount, COUNT(*) as count')
            ->groupBy('payment_method')
            ->get();

        $totalThirtyDaysSales = $thirtyDaysSales > 0 ? $thirtyDaysSales : 1;
        $paymentMix = $paymentMethods->map(fn ($pm) => [
            'method' => $pm->payment_method,
            'amount' => (float) $pm->amount,
            'percent' => round(((float) $pm->amount / $totalThirtyDaysSales) * 100, 1),
            'count' => $pm->count,
        ]);

        $chartFilters = $request->validate([
            'chart_date' => ['sometimes', 'required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'chart_days' => ['sometimes', 'required', 'integer', 'in:7,30'],
            'staff_sales_date' => ['sometimes', 'required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        $chartDate = $chartFilters['chart_date'] ?? $today->toDateString();
        $chartDays = (int) ($chartFilters['chart_days'] ?? 7);
        $staffSalesDate = $chartFilters['staff_sales_date'] ?? $today->toDateString();
        $chartEnd = Carbon::parse($chartDate)->endOfDay();
        $chartStart = $chartEnd->copy()->startOfDay()->subDays($chartDays - 1);

        $dailySales = Sale::where('tenant_id', $tenantId)
            ->whereBetween('created_at', [$chartStart, $chartEnd])
            ->selectRaw('DATE(created_at) as sale_date, SUM(total) as total_sales, COUNT(*) as transactions')
            ->groupBy('sale_date')
            ->get()
            ->keyBy('sale_date');

        $salesTrend = [];
        for ($date = $chartStart->copy()->startOfDay(); $date->lte($chartEnd); $date->addDay()) {
            $dateKey = $date->toDateString();
            $daySales = $dailySales->get($dateKey);

            $salesTrend[] = [
                'date' => $dateKey,
                'label' => $date->format('M j'),
                'sales' => (float) ($daySales?->total_sales ?? 0),
                'transactions' => (int) ($daySales?->transactions ?? 0),
            ];
        }

        // Recent Sales
        $recentSales = Sale::where('tenant_id', $tenantId)
            ->with(['branch', 'user'])
            ->latest()
            ->take(8)
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'receipt_number' => $s->receipt_number,
                'total' => (float) $s->total,
                'payment_method' => $s->payment_method,
                'payment_status' => $s->payment_status,
                'cashier' => $s->user?->name ?? 'Staff',
                'cashier_avatar' => $s->user?->avatar_url,
                'branch' => $hasBranchesModule ? ($s->branch?->name ?? 'Main Store') : null,
                'time' => $s->created_at->diffForHumans(),
            ]);

        // Clocked in staff
        $activeSessions = ClockSession::where('tenant_id', $tenantId)
            ->where('status', 'Active')
            ->with(['user', 'branch'])
            ->get()
            ->map(fn ($cs) => [
                'id' => $cs->id,
                'name' => $cs->user?->name ?? 'User',
                'avatar' => $cs->user?->avatar_url,
                'role' => $cs->user?->role ?? 'Staff',
                'branch' => $hasBranchesModule ? ($cs->branch?->name ?? 'Main Store') : null,
                'clocked_in_at' => $cs->clocked_in_at->format('h:i A'),
                'duration' => $cs->clocked_in_at->diffForHumans(null, true),
            ]);

        // All tenant staff (excluding Owner) with sales for the selected day + active clock session
        $staffSalesStart = Carbon::parse($staffSalesDate)->startOfDay();
        $staffSalesEnd = $staffSalesStart->copy()->endOfDay();
        $staffUserSales = Sale::where('tenant_id', $tenantId)
            ->whereBetween('created_at', [$staffSalesStart, $staffSalesEnd])
            ->selectRaw('user_id, SUM(total) as total_sales, COUNT(*) as tx_count')
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $activeClockMap = ClockSession::where('tenant_id', $tenantId)
            ->where('status', 'Active')
            ->with('branch')
            ->get()
            ->keyBy('user_id');

        $staffRoster = User::where('tenant_id', $tenantId)
            ->where('role', '!=', 'Owner')
            ->get()
            ->map(function ($u) use ($staffUserSales, $activeClockMap, $hasBranchesModule) {
                $sales = $staffUserSales->get($u->id);
                $clock = $activeClockMap->get($u->id);

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'avatar' => $u->avatar_url,
                    'role' => $u->role,
                    'branch' => $hasBranchesModule ? $clock?->branch?->name : null,
                    'branch_id' => $hasBranchesModule ? $clock?->branch_id : null,
                    'clocked_in_at' => $clock?->clocked_in_at?->format('h:i A'),
                    'duration' => $clock?->clocked_in_at?->diffForHumans(null, true),
                    'is_active' => $clock !== null,
                    'sales_selected_day' => (float) ($sales?->total_sales ?? 0),
                    'transactions_selected_day' => (int) ($sales?->tx_count ?? 0),
                ];
            });

        // Pre-aggregate branch statistics to eliminate N+1 queries
        $branchStockValues = Product::where('tenant_id', $tenantId)
            ->whereNotNull('branch_id')
            ->selectRaw('branch_id, SUM(cost_price * stock_quantity) as val')
            ->groupBy('branch_id')
            ->pluck('val', 'branch_id');

        $branchTodaySales = Sale::where('tenant_id', $tenantId)
            ->where('created_at', '>=', $today)
            ->whereNotNull('branch_id')
            ->selectRaw('branch_id, SUM(total) as total_sales, COUNT(*) as tx_count')
            ->groupBy('branch_id')
            ->get()
            ->keyBy('branch_id');

        $branchSelectedDaySales = Sale::where('tenant_id', $tenantId)
            ->whereBetween('created_at', [$staffSalesStart, $staffSalesEnd])
            ->whereNotNull('branch_id')
            ->selectRaw('branch_id, SUM(total) as total_sales')
            ->groupBy('branch_id')
            ->pluck('total_sales', 'branch_id');

        // Branches with real stats
        $branches = Branch::where('tenant_id', $tenantId)
            ->get()
            ->map(function ($b) use ($branchStockValues, $branchTodaySales, $branchSelectedDaySales) {
                $salesData = $branchTodaySales->get($b->id);

                return [
                    'id' => $b->id,
                    'name' => $b->name,
                    'code' => $b->code,
                    'type' => $b->type,
                    'location' => $b->location,
                    'manager' => $b->manager,
                    'status' => $b->status,
                    'is_main' => (bool) $b->is_main,
                    'stock_value' => (float) ($branchStockValues->get($b->id) ?? 0),
                    'today_sales' => (float) ($salesData?->total_sales ?? 0),
                    'transactions_today' => (int) ($salesData?->tx_count ?? 0),
                    'selected_day_sales' => (float) ($branchSelectedDaySales->get($b->id) ?? 0),
                ];
            });

        $kpis = [
            'today' => [
                'sales' => $todaySales,
                'profit' => $todayProfit,
                'transactions' => $todayTransactions,
                'stock_value' => $stockValue,
                'expenses' => $todayExpenses,
            ],
            'seven_days' => [
                'sales' => $sevenDaysSales,
                'profit' => $sevenDaysProfit,
                'transactions' => $sevenDaysTransactions,
                'stock_value' => $stockValue,
                'expenses' => $thirtyDaysExpenses,
            ],
            'thirty_days' => [
                'sales' => $thirtyDaysSales,
                'profit' => $thirtyDaysProfit,
                'transactions' => $thirtyDaysTransactions,
                'stock_value' => $stockValue,
                'expenses' => $thirtyDaysExpenses,
            ],
        ];

        // Top Selling Products (by volume & revenue)
        $topProducts = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->leftJoin('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.tenant_id', $tenantId)
            ->selectRaw('
                sale_items.product_name as name,
                COALESCE(products.category, "General") as category,
                SUM(sale_items.quantity) as sold,
                SUM(sale_items.total) as revenue,
                SUM((sale_items.unit_price - sale_items.cost_price) * sale_items.quantity) as profit
            ')
            ->groupBy('sale_items.product_id', 'sale_items.product_name', 'products.category')
            ->orderByDesc('revenue')
            ->take(6)
            ->get()
            ->map(function ($p) {
                $rev = (float) $p->revenue;
                $prof = (float) $p->profit;
                $margin = $rev > 0 ? round(($prof / $rev) * 100) : 0;

                return [
                    'name' => $p->name,
                    'category' => $p->category ?: 'General',
                    'sold' => (int) $p->sold,
                    'revenue' => $rev,
                    'profit' => $prof,
                    'margin' => $margin,
                ];
            });

        // Fallback: if no sales yet, show top catalog items
        if ($topProducts->isEmpty()) {
            $topProducts = Product::where('tenant_id', $tenantId)
                ->where('status', 'Active')
                ->take(5)
                ->get()
                ->map(function ($p) {
                    $profit = (float) max(0, $p->selling_price - $p->cost_price);
                    $margin = $p->selling_price > 0 ? round(($profit / (float) $p->selling_price) * 100) : 0;

                    return [
                        'name' => $p->name,
                        'category' => $p->category ?: 'General',
                        'sold' => 0,
                        'revenue' => (float) $p->selling_price,
                        'profit' => $profit,
                        'margin' => $margin,
                    ];
                });
        }

        // Low Stock Reorder Items (threshold alerts)
        $lowStockItems = Product::where('tenant_id', $tenantId)
            ->where('status', 'Active')
            ->whereColumn('stock_quantity', '<=', 'reorder_level')
            ->orderBy('stock_quantity', 'asc')
            ->take(6)
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'min' => (int) $p->reorder_level,
                'current' => (int) $p->stock_quantity,
                'status' => $p->stock_quantity <= 0 ? 'Critical' : ($p->stock_quantity <= ($p->reorder_level / 2) ? 'Critical' : 'Low'),
            ]);

        // Fallback: if no products strictly below threshold, list lowest stock items closest to threshold
        if ($lowStockItems->isEmpty()) {
            $lowStockItems = Product::where('tenant_id', $tenantId)
                ->where('status', 'Active')
                ->orderBy('stock_quantity', 'asc')
                ->take(5)
                ->get()
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'min' => (int) $p->reorder_level,
                    'current' => (int) $p->stock_quantity,
                    'status' => $p->stock_quantity <= $p->reorder_level ? 'Critical' : 'Low',
                ]);
        }

        return Inertia::render('Dashboard', [
            'kpis' => $kpis,
            'customerCount' => $activeCustomerCount,
            'supplierPayables' => $supplierPayables,
            'expenseAnalysis' => $expenseAnalysis,
            'paymentMix' => $paymentMix,
            'inventorySummary' => [
                'product_count' => (int) ($inventorySummary?->product_count ?? 0),
                'active_products' => (int) ($inventorySummary?->active_products ?? 0),
                'low_stock_products' => (int) ($inventorySummary?->low_stock_products ?? 0),
                'units_on_hand' => (int) ($inventorySummary?->units_on_hand ?? 0),
            ],
            'salesTrend' => $salesTrend,
            'chartDate' => $chartDate,
            'chartTodayDate' => $today->toDateString(),
            'chartDays' => $chartDays,
            'staffSalesDate' => $staffSalesDate,
            'recentSales' => $recentSales,
            'activeSessions' => $activeSessions,
            'staffRoster' => $staffRoster,
            'branches' => $hasBranchesModule ? $branches : [],
            'topProducts' => $topProducts,
            'lowStockItems' => $lowStockItems,
            'cashierShift' => null,
            'cashierCalendarShifts' => null,
            'cashierMonthSummary' => null,
            'cashierExtraStats' => null,
        ]);
    }
}
