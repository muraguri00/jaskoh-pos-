<script setup lang="ts">
import DashboardGuideOverlay from '@/components/dashboard/DashboardGuideOverlay.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import ChartBar from '@/components/ui/chart/ChartBar.vue';
import CollapsibleStats from '@/components/ui/CollapsibleStats.vue';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import StatCard from '@/components/ui/StatCard.vue';
import { useBranch } from '@/composables/useBranch';
import { formatCurrency } from '@/composables/useCurrency';
import { useFeatures } from '@/composables/useFeatures';
import { usePermissions } from '@/composables/usePermissions';
import { useTenant } from '@/composables/useTenant';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import type { ChartData, ChartOptions } from 'chart.js';
import {
    AlertTriangle,
    Banknote,
    BarChart3,
    Building2,
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    CircleDollarSign,
    Clock,
    Coffee,
    Compass,
    CreditCard,
    DollarSign,
    LogIn,
    LogOut,
    Receipt,
    RotateCcw,
    Search,
    ShieldCheck,
    ShoppingCart,
    Smartphone,
    Star,
    TrendingUp,
    Users,
    Wallet,
    Warehouse,
    Zap,
} from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

const props = defineProps<{
    kpis?: {
        today: { sales: number; profit: number; transactions: number; stock_value: number; expenses: number };
        seven_days: { sales: number; profit: number; transactions: number; stock_value: number; expenses: number };
        thirty_days: { sales: number; profit: number; transactions: number; stock_value: number; expenses: number };
    };
    customerCount?: number;
    supplierPayables?: number;
    expenseAnalysis?: { category: string; total: number; count: number }[];
    paymentMix?: { method: string; amount: number; percent: number; count: number }[];
    inventorySummary?: { product_count: number; active_products: number; low_stock_products: number; units_on_hand: number };
    salesTrend?: { date: string; label: string; sales: number; transactions: number }[];
    chartDate?: string;
    chartTodayDate?: string;
    chartDays?: number;
    staffSalesDate?: string;
    recentSales?: any[];
    activeSessions?: any[];
    staffRoster?: any[];
    branches?: any[];
    topProducts?: any[];
    lowStockItems?: any[];
    cashierTopItems?: { name: string; qty: number; amount: number }[];
    cashierHourlySales?: Record<string, number>;
    /** Set by backend only when the logged-in user is a Cashier. Null for Owner/Manager. */
    cashierShift?: { clocked_in_at: string; duration: string; branch: string | null; status: string } | null;
    cashierCalendarShifts?: Record<string, ShiftDay> | null;
    cashierMonthSummary?: {
        worked: number;
        absent: number;
        scheduled: number;
        totalSales: number;
        totalOrders: number;
    } | null;
    /** Real payment breakdown totals for today, scoped to the cashier. Null for non-cashier roles. */
    cashierExtraStats?: {
        cashInDrawer: number;
        mpesaCollected: number;
        cardCollected: number;
        creditSales: number;
        refundsCount: number;
        refundsAmount: number;
        targetSales?: number;
    } | null;
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

const page = usePage();
const { currentTenant, isDemo } = useTenant();
const { currentBranch } = useBranch();
const { isMultiBranch, hasModule } = useFeatures();
const { currentRole, can } = usePermissions();

const authUser = computed(() => page?.props?.auth?.user as any);
const showInitialSetupNotice = computed(() => Boolean((page?.props as any)?.initialSetupRequired) && !isDemo.value);
const isCashier = computed(() => currentRole.value === 'Cashier' || authUser.value?.role === 'Cashier');
const isOwnerDashboard = computed(() => currentRole.value === 'Owner' || authUser.value?.role === 'Owner');
const canAccessPosQuickAction = computed(() => hasModule('pos') && can('pos', 'create'));
const canViewModule = (module: string) => hasModule(module) && can(module, 'view');
const dashboardRoleLabel = computed(() => {
    const role = currentRole.value || authUser.value?.role || 'Owner';

    if (role === 'Owner') return 'Owner';
    if (role === 'Administrator') return 'Administrator';
    if (role === 'Manager') return 'Manager';
    if (role === 'Supervisor') return 'Supervisor';
    if (role === 'Inventory Manager') return 'Inventory Manager';
    if (role === 'Accountant') return 'Accountant';

    return 'Operations';
});

// ─────────────────────────────────────────────────────────────
// OWNER / MANAGEMENT DATA
// ─────────────────────────────────────────────────────────────
const ownerTimeFilter = ref<'Today' | '7 Days' | '30 Days' | 'This Month' | 'This Year'>('Today');
const expenseAnalysisOpen = ref(false);
const expenseAnalysisTotal = computed(() => (props.expenseAnalysis ?? []).reduce((total, item) => total + item.total, 0));

const ownerKpis = computed(() => {
    const k = props.kpis;
    if (!k) {
        return {
            sales: 0,
            profit: 0,
            transactions: 0,
            customers: props.customerCount ?? 0,
            custBalance: 0,
            suppBalance: props.supplierPayables ?? 0,
            stockValue: 0,
            expenses: 0,
            salesGrowth: 0,
            profitGrowth: 0,
            transGrowth: 0,
        };
    }
    switch (ownerTimeFilter.value) {
        case '7 Days':
            return {
                sales: k.seven_days.sales,
                profit: k.seven_days.profit,
                transactions: k.seven_days.transactions,
                customers: props.customerCount ?? 0,
                custBalance: 0,
                suppBalance: props.supplierPayables ?? 0,
                stockValue: k.seven_days.stock_value,
                expenses: k.seven_days.expenses,
                salesGrowth: 0,
                profitGrowth: 0,
                transGrowth: 0,
            };
        case '30 Days':
        case 'This Month':
        case 'This Year':
            return {
                sales: k.thirty_days.sales,
                profit: k.thirty_days.profit,
                transactions: k.thirty_days.transactions,
                customers: props.customerCount ?? 0,
                custBalance: 0,
                suppBalance: props.supplierPayables ?? 0,
                stockValue: k.thirty_days.stock_value,
                expenses: k.thirty_days.expenses,
                salesGrowth: 0,
                profitGrowth: 0,
                transGrowth: 0,
            };
        default:
            return {
                sales: k.today.sales,
                profit: k.today.profit,
                transactions: k.today.transactions,
                customers: props.customerCount ?? 0,
                custBalance: 0,
                suppBalance: props.supplierPayables ?? 0,
                stockValue: k.today.stock_value,
                expenses: k.today.expenses,
                salesGrowth: 0,
                profitGrowth: 0,
                transGrowth: 0,
            };
    }
});

const salesTrendChartData = computed<ChartData<'bar'>>(() => ({
    labels: (props.salesTrend ?? []).map((day) => (props.chartDays === 30 ? day.date.slice(8, 10) : day.label)),
    datasets: [
        {
            label: 'Daily sales',
            data: (props.salesTrend ?? []).map((day) => day.sales),
            backgroundColor: '#4f46e5',
            borderRadius: 4,
        },
    ],
}));
const salesTrendChartOptions: ChartOptions<'bar'> = {
    responsive: true,
    maintainAspectRatio: false,
    animation: { duration: 850, easing: 'easeOutQuart' },
    plugins: {
        legend: { display: false },
        tooltip: {
            callbacks: {
                label: (context) => {
                    const day = props.salesTrend?.[context.dataIndex];
                    return `${formatCurrency(Number(context.raw))}${day ? ` · ${day.transactions} transactions` : ''}`;
                },
            },
        },
    },
    scales: {
        x: { grid: { display: false }, ticks: { maxTicksLimit: 12 } },
        y: { beginAtZero: true, ticks: { callback: (value) => formatCurrency(Number(value)) } },
    },
};
const loadSalesTrend = (date: string, days = props.chartDays ?? 7) => {
    if (!date) return;

    router.get(
        '/dashboard',
        { chart_date: date, chart_days: days, staff_sales_date: props.staffSalesDate },
        { preserveScroll: true, preserveState: true, replace: true },
    );
};
const shiftSalesTrend = (direction: -1 | 1) => {
    const endDate = new Date(`${props.chartDate ?? props.chartTodayDate}T12:00:00`);
    endDate.setDate(endDate.getDate() + direction * (props.chartDays ?? 7));
    let date = `${endDate.getFullYear()}-${String(endDate.getMonth() + 1).padStart(2, '0')}-${String(endDate.getDate()).padStart(2, '0')}`;

    if (direction > 0 && date > (props.chartTodayDate ?? '')) date = props.chartTodayDate ?? date;
    if (date === props.chartDate) return;
    loadSalesTrend(date);
};
const loadStaffSalesDate = (date: string) => {
    if (!date) return;

    router.get(
        '/dashboard',
        {
            chart_date: props.chartDate,
            chart_days: props.chartDays,
            staff_sales_date: date,
        },
        { preserveScroll: true, preserveState: true, replace: true },
    );
};
const shiftStaffSalesDate = (direction: -1 | 1) => {
    const selectedDate = props.staffSalesDate ?? props.chartTodayDate;
    if (!selectedDate) return;

    const dateValue = new Date(`${selectedDate}T12:00:00`);
    dateValue.setDate(dateValue.getDate() + direction);
    let date = `${dateValue.getFullYear()}-${String(dateValue.getMonth() + 1).padStart(2, '0')}-${String(dateValue.getDate()).padStart(2, '0')}`;

    if (direction > 0 && date > (props.chartTodayDate ?? '')) date = props.chartTodayDate ?? date;
    if (date === selectedDate) return;
    loadStaffSalesDate(date);
};
const staffSalesDateLabel = computed(() => {
    const date = props.staffSalesDate ?? props.chartTodayDate;
    return date ? new Date(`${date}T12:00:00`).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' }) : 'Selected day';
});

const paymentMix = computed(() => {
    if (props.paymentMix && props.paymentMix.length > 0) {
        return props.paymentMix.map((p) => ({
            method: p.method,
            amount: p.amount,
            percent: p.percent,
            color: p.method === 'Cash' ? 'bg-amber-500' : p.method.includes('M-Pesa') ? 'bg-emerald-500' : 'bg-sky-500',
            icon: p.method === 'Cash' ? Banknote : p.method.includes('M-Pesa') ? Smartphone : CreditCard,
        }));
    }
    return [
        { method: 'M-Pesa Express / Till', amount: 0, percent: 0, color: 'bg-emerald-500', icon: Smartphone },
        { method: 'Cash', amount: 0, percent: 0, color: 'bg-amber-500', icon: Banknote },
        { method: 'Card (Visa / Mastercard)', amount: 0, percent: 0, color: 'bg-sky-500', icon: CreditCard },
    ];
});

const rolePerformanceBars = computed(() => {
    const bars: { label: string; value: number; color: string }[] = [];

    if (canViewModule('sales')) bars.push({ label: 'Sales', value: ownerKpis.value.sales, color: 'bg-primary' });
    if (canViewModule('reports')) bars.push({ label: 'Profit', value: ownerKpis.value.profit, color: 'bg-emerald-500' });
    if (canViewModule('expenses')) bars.push({ label: 'Expenses', value: ownerKpis.value.expenses, color: 'bg-amber-500' });
    if (canViewModule('inventory')) bars.push({ label: 'Inventory', value: ownerKpis.value.stockValue, color: 'bg-sky-500' });
    return bars;
});
const rolePerformanceChartData = computed<ChartData<'bar'>>(() => ({
    labels: rolePerformanceBars.value.map((bar) => bar.label),
    datasets: [
        {
            label: 'Performance',
            data: rolePerformanceBars.value.map((bar) => bar.value),
            backgroundColor: rolePerformanceBars.value.map((bar) => {
                if (bar.label === 'Profit') return '#10b981';
                if (bar.label === 'Expenses') return '#f59e0b';
                if (bar.label === 'Inventory') return '#0ea5e9';
                return '#6366f1';
            }),
            borderRadius: 5,
        },
    ],
}));
const dashboardChartOptions: ChartOptions<'bar'> = {
    responsive: true,
    maintainAspectRatio: false,
    animation: { duration: 850, easing: 'easeOutQuart' },
    plugins: {
        legend: { display: false },
        tooltip: { callbacks: { label: (context) => formatCurrency(Number(context.raw)) } },
    },
    scales: {
        x: { grid: { display: false } },
        y: { beginAtZero: true, ticks: { callback: (value) => formatCurrency(Number(value)) } },
    },
};

const roleInsightCards = computed(() => {
    const role = dashboardRoleLabel.value;
    const cards: { title: string; value: string; changeText: string; icon: typeof TrendingUp }[] = [];
    const today = props.kpis?.today;
    const sevenDays = props.kpis?.seven_days;
    const thirtyDays = props.kpis?.thirty_days;
    const activeStaff = props.activeSessions?.length ?? 0;
    const totalStaff = props.staffRoster?.length ?? 0;
    const branchCount = props.branches?.filter((branch) => branch.status === 'Active').length ?? 0;

    if (role === 'Inventory Manager') {
        if (canViewModule('inventory') && can('products', 'view')) {
            cards.push({
                title: 'Active Products',
                value: String(props.inventorySummary?.active_products ?? 0),
                changeText: `${props.inventorySummary?.product_count ?? 0} total in catalogue`,
                icon: ShoppingCart,
            });
        }
        if (canViewModule('inventory')) {
            cards.push({
                title: 'Low-stock Products',
                value: String(props.inventorySummary?.low_stock_products ?? 0),
                changeText: 'At or below reorder level',
                icon: AlertTriangle,
            });
            cards.push({
                title: 'Units on Hand',
                value: (props.inventorySummary?.units_on_hand ?? 0).toLocaleString(),
                changeText: 'Across the catalogue',
                icon: Warehouse,
            });
            cards.push({
                title: 'Stock Valuation',
                value: formatCurrency(ownerKpis.value.stockValue),
                changeText: 'At purchase cost',
                icon: CircleDollarSign,
            });
        }
    } else if (role === 'Accountant') {
        if (canViewModule('sales')) {
            cards.push({
                title: 'Revenue · 30 Days',
                value: formatCurrency(thirtyDays?.sales ?? 0),
                changeText: `${thirtyDays?.transactions ?? 0} recorded transactions`,
                icon: TrendingUp,
            });
        }
        if (canViewModule('reports')) {
            cards.push({
                title: 'Profit · 30 Days',
                value: formatCurrency(thirtyDays?.profit ?? 0),
                changeText: 'Recorded gross profit',
                icon: CircleDollarSign,
            });
        }
        if (canViewModule('expenses')) {
            cards.push({
                title: 'Expenses · 30 Days',
                value: formatCurrency(thirtyDays?.expenses ?? 0),
                changeText: 'Recorded operating expenses',
                icon: Wallet,
            });
        }
        if (canViewModule('sales') && (thirtyDays?.transactions ?? 0) > 0) {
            cards.push({
                title: 'Average Transaction',
                value: formatCurrency((thirtyDays?.sales ?? 0) / (thirtyDays?.transactions ?? 1)),
                changeText: 'Revenue per transaction · 30 days',
                icon: Receipt,
            });
        }
    } else if (role === 'Administrator') {
        if (canViewModule('users')) {
            cards.push({
                title: 'Staff Accounts',
                value: String(totalStaff),
                changeText: `${activeStaff} currently clocked in`,
                icon: Users,
            });
        }
        if (canViewModule('branches')) {
            cards.push({
                title: 'Active Branches',
                value: String(branchCount),
                changeText: `${props.branches?.length ?? 0} branches configured`,
                icon: Building2,
            });
        }
        if (canViewModule('sales')) {
            cards.push({
                title: "Today's Transactions",
                value: String(today?.transactions ?? 0),
                changeText: `${formatCurrency(today?.sales ?? 0)} revenue`,
                icon: Receipt,
            });
        }
        if (canViewModule('inventory')) {
            cards.push({
                title: 'Low-stock Products',
                value: String(props.inventorySummary?.low_stock_products ?? 0),
                changeText: 'At or below reorder level',
                icon: AlertTriangle,
            });
        }
    } else if (role === 'Manager' || role === 'Supervisor') {
        if (canViewModule('sales')) {
            cards.push({
                title: "Today's Sales",
                value: formatCurrency(today?.sales ?? 0),
                changeText: `${today?.transactions ?? 0} completed transactions`,
                icon: TrendingUp,
            });
            cards.push({
                title: 'Sales · 7 Days',
                value: formatCurrency(sevenDays?.sales ?? 0),
                changeText: `${sevenDays?.transactions ?? 0} transactions this week`,
                icon: BarChart3,
            });
        }
        if (canViewModule('users')) {
            cards.push({
                title: 'Staff on Shift',
                value: String(activeStaff),
                changeText: `${totalStaff} staff accounts`,
                icon: Users,
            });
        }
        if (canViewModule('inventory')) {
            cards.push({
                title: 'Low-stock Products',
                value: String(props.inventorySummary?.low_stock_products ?? 0),
                changeText: 'At or below reorder level',
                icon: AlertTriangle,
            });
        }
    } else {
        if (canViewModule('sales')) {
            cards.push({
                title: "Today's Sales",
                value: formatCurrency(today?.sales ?? 0),
                changeText: `${today?.transactions ?? 0} transactions`,
                icon: TrendingUp,
            });
        }
        if (canViewModule('inventory')) {
            cards.push({
                title: 'Stock Valuation',
                value: formatCurrency(ownerKpis.value.stockValue),
                changeText: `${props.inventorySummary?.low_stock_products ?? 0} low-stock products`,
                icon: Warehouse,
            });
        }
        if (canViewModule('users')) {
            cards.push({
                title: 'Staff on Shift',
                value: String(activeStaff),
                changeText: `${totalStaff} staff accounts`,
                icon: Users,
            });
        }
        if (canViewModule('branches')) {
            cards.push({
                title: 'Active Branches',
                value: String(branchCount),
                changeText: `${props.branches?.length ?? 0} branches configured`,
                icon: Building2,
            });
        }
    }

    return cards;
});

const topProducts = computed(() => {
    if (props.topProducts && props.topProducts.length > 0) {
        return props.topProducts;
    }
    return [];
});

const lowStockItems = computed(() => {
    if (props.lowStockItems && props.lowStockItems.length > 0) {
        return props.lowStockItems;
    }
    return [];
});

const recentSales = computed(() => {
    if (props.recentSales && props.recentSales.length > 0) {
        return props.recentSales.map((s) => ({
            receipt: s.receipt_number,
            time: s.time,
            customer: s.customer_name || 'Walk-in Customer',
            cashier: s.cashier,
            amount: s.total,
            method: s.payment_method,
            status: s.payment_status,
        }));
    }
    return [];
});

// Branch performance for multi-branch owners
const branchPerformance = computed(() => {
    if (props.branches && props.branches.length > 0) {
        return props.branches.map((b) => ({
            name: b.name,
            revenue: b.today_sales,
            target: 50000,
            staff: 1,
            status: b.status === 'Active' ? 'Active' : 'Suspended',
        }));
    }
    return [];
});

// ─────────────────────────────────────────────────────────────
// CASHIER-SPECIFIC DATA
// ─────────────────────────────────────────────────────────────

// Cashier's personal shift stats (scoped to their terminal/shift): clean for real accounts
const cashierShiftStats = computed(() => {
    if (isDemo.value) {
        return {
            shiftSales: 38450,
            shiftOrders: 47,
            avgBasket: 818,
            cashInDrawer: 8460,
            mpesaCollected: 22300,
            cardCollected: 5840,
            creditSales: 1850,
            refundsCount: 1,
            refundsAmount: 890,
            shiftStartTime: '08:00 AM',
            currentTime: '10:45 AM',
            shiftDuration: '2h 45m',
            targetSales: 80000,
            targetCompletion: 48.1,
        };
    }
    const todaySales = props.kpis?.today?.sales ?? 0;
    const todayOrders = props.kpis?.today?.transactions ?? 0;
    const avgBasket = todayOrders > 0 ? Math.round(todaySales / todayOrders) : 0;
    const extra = props.cashierExtraStats;
    const shift = props.cashierShift;
    return {
        shiftSales: todaySales,
        shiftOrders: todayOrders,
        avgBasket,
        cashInDrawer: extra?.cashInDrawer ?? 0,
        mpesaCollected: extra?.mpesaCollected ?? 0,
        cardCollected: extra?.cardCollected ?? 0,
        creditSales: extra?.creditSales ?? 0,
        refundsCount: extra?.refundsCount ?? 0,
        refundsAmount: extra?.refundsAmount ?? 0,
        shiftStartTime: shift?.clocked_in_at ?? '—',
        currentTime: 'Now',
        shiftDuration: shift ? shift.duration : 'Not clocked in',
        targetSales: extra?.targetSales ?? 50000,
        targetCompletion: (extra?.targetSales ?? 50000) > 0 ? Math.min(100, Math.round((todaySales / (extra?.targetSales ?? 50000)) * 100)) : 0,
    };
});

// Helpers: per-method % label for the cashier payment breakdown cards
const cashierPaymentPct = computed(() => {
    const total = cashierShiftStats.value.shiftSales;
    if (!total) return { mpesa: '0%', cash: '0%', card: '0%', credit: '0%' };
    const pct = (v: number) => `${Math.round((v / total) * 100)}% of shift revenue`;
    return {
        mpesa: pct(cashierShiftStats.value.mpesaCollected),
        cash: pct(cashierShiftStats.value.cashInDrawer),
        card: pct(cashierShiftStats.value.cardCollected),
        credit: pct(cashierShiftStats.value.creditSales),
    };
});

// Cashier's personal recent receipts (their own terminal only)
const myRecentReceipts = computed(() => {
    if (props.recentSales && props.recentSales.length > 0) {
        return props.recentSales.map((s) => ({
            receipt: s.receipt_number,
            time: s.time,
            customer: s.customer_name || 'Walk-in Customer',
            items: s.items_count || 1,
            amount: s.total,
            method: s.payment_method,
            status: s.payment_status,
        }));
    }
    if (isDemo.value) {
        return [
            {
                receipt: 'REC-2026-904128',
                time: '10:32 AM',
                customer: 'Walk-in Customer',
                items: 5,
                amount: 4850,
                method: 'M-Pesa',
                status: 'Completed',
            },
            { receipt: 'REC-2026-904126', time: '10:05 AM', customer: 'Grace Muthoni', items: 3, amount: 1250, method: 'Cash', status: 'Completed' },
            {
                receipt: 'REC-2026-904125',
                time: '09:44 AM',
                customer: 'Sarit Cafe Supplies',
                items: 12,
                amount: 18900,
                method: 'Credit',
                status: 'Completed',
            },
            {
                receipt: 'REC-2026-904121',
                time: '09:12 AM',
                customer: 'Walk-in Customer',
                items: 2,
                amount: 680,
                method: 'M-Pesa',
                status: 'Completed',
            },
            { receipt: 'REC-2026-904119', time: '08:48 AM', customer: 'Peter Kimani', items: 8, amount: 12770, method: 'Card', status: 'Completed' },
        ];
    }
    return [];
});

// Cashier's hourly performance on their terminal
const cashierHourlyBars = computed(() => {
    const demoBars = [
        { label: '08:00', amount: 5200 },
        { label: '09:00', amount: 9600 },
        { label: '10:00', amount: 14800 },
        { label: '11:00', amount: 7900 },
        { label: '12:00', amount: 12200 },
        { label: '13:00', amount: 10500 },
        { label: '14:00', amount: 7100 },
        { label: '15:00', amount: 8800 },
        { label: '16:00', amount: 13200 },
        { label: '17:00', amount: 18400 },
        { label: '18:00', amount: 15900 },
        { label: '19:00', amount: 6100 },
    ];
    if (props.cashierHourlySales && Object.keys(props.cashierHourlySales).length > 0) {
        const maxAmount = Math.max(...Object.values(props.cashierHourlySales), 1);
        return Object.entries(props.cashierHourlySales)
            .sort(([a], [b]) => a.localeCompare(b))
            .map(([label, amount]) => ({ label, amount, h: `${Math.round((amount / maxAmount) * 100)}%` }));
    }
    if (isDemo.value) {
        const maxAmount = Math.max(...demoBars.map((b) => b.amount), 1);
        return demoBars.map((b) => ({ ...b, h: `${Math.round((b.amount / maxAmount) * 100)}%` }));
    }
    return [];
});
const cashierHourlyChartData = computed<ChartData<'bar'>>(() => ({
    labels: cashierHourlyBars.value.map((bar) => bar.label),
    datasets: [
        {
            label: 'Hourly sales',
            data: cashierHourlyBars.value.map((bar) => bar.amount),
            backgroundColor: '#10b981',
            borderRadius: 4,
        },
    ],
}));
const cashierHourlyChartOptions: ChartOptions<'bar'> = {
    responsive: true,
    maintainAspectRatio: false,
    animation: { duration: 850, easing: 'easeOutQuart' },
    plugins: {
        legend: { display: false },
        tooltip: { callbacks: { label: (context) => formatCurrency(Number(context.raw)) } },
    },
    scales: {
        x: { grid: { display: false } },
        y: { beginAtZero: true, ticks: { callback: (value) => formatCurrency(Number(value)) } },
    },
};

// Top items this cashier has sold today (or fallback to store/catalog)
const myCashierTopItems = computed(() => {
    if (props.cashierTopItems && props.cashierTopItems.length > 0) {
        return props.cashierTopItems;
    }
    if (isDemo.value) {
        return [
            { name: 'Brookside Whole Milk 500ml', qty: 48, amount: 3840 },
            { name: 'Pembe Maize Flour 2kg', qty: 32, amount: 5440 },
            { name: 'Mumias Sugar 1kg', qty: 27, amount: 4050 },
            { name: 'Ariel Washing Powder 1kg', qty: 19, amount: 6840 },
            { name: 'Broadways White Bread', qty: 41, amount: 2870 },
        ];
    }
    return [];
});

// ─────────────────────────────────────────────────────────────
// CASHIER SHIFT CALENDAR
// ─────────────────────────────────────────────────────────────
type ShiftStatus = 'completed' | 'active' | 'scheduled' | 'absent' | 'off';
interface ShiftDay {
    date: number;
    status: ShiftStatus;
    shiftLabel?: string;
    clockIn?: string;
    clockOut?: string;
    shiftSales?: number;
    orders?: number;
    note?: string;
}

const calendarYear = ref(new Date().getFullYear());
const calendarMonth = ref(new Date().getMonth()); // 0-indexed

const calendarMonthLabel = computed(() =>
    new Date(calendarYear.value, calendarMonth.value, 1).toLocaleString('default', { month: 'long', year: 'numeric' }),
);

function prevMonth() {
    if (calendarMonth.value === 0) {
        calendarMonth.value = 11;
        calendarYear.value--;
    } else calendarMonth.value--;
}
function nextMonth() {
    if (calendarMonth.value === 11) {
        calendarMonth.value = 0;
        calendarYear.value++;
    } else calendarMonth.value++;
}

// Shift data for the month (demo only — real accounts compute dynamically)
const demoShiftData: Record<string, ShiftDay> = {
    '2026-08-01': { date: 1, status: 'completed', shiftLabel: 'Morning', clockIn: '08:01 AM', clockOut: '04:03 PM', shiftSales: 42300, orders: 88 },
    '2026-08-02': { date: 2, status: 'off', shiftLabel: 'Day Off' },
    '2026-08-03': { date: 3, status: 'off', shiftLabel: 'Day Off' },
    '2026-08-04': { date: 4, status: 'completed', shiftLabel: 'Morning', clockIn: '07:58 AM', clockOut: '04:01 PM', shiftSales: 38900, orders: 81 },
    '2026-08-05': { date: 5, status: 'completed', shiftLabel: 'Morning', clockIn: '08:03 AM', clockOut: '04:10 PM', shiftSales: 51200, orders: 104 },
    '2026-08-06': { date: 6, status: 'completed', shiftLabel: 'Afternoon', clockIn: '12:00 PM', clockOut: '08:05 PM', shiftSales: 44800, orders: 96 },
    '2026-08-07': { date: 7, status: 'completed', shiftLabel: 'Morning', clockIn: '07:55 AM', clockOut: '04:00 PM', shiftSales: 36700, orders: 74 },
    '2026-08-08': { date: 8, status: 'completed', shiftLabel: 'Morning', clockIn: '08:00 AM', clockOut: '04:02 PM', shiftSales: 48100, orders: 99 },
    '2026-08-09': { date: 9, status: 'off', shiftLabel: 'Day Off' },
    '2026-08-10': { date: 10, status: 'off', shiftLabel: 'Day Off' },
    '2026-08-11': {
        date: 11,
        status: 'completed',
        shiftLabel: 'Afternoon',
        clockIn: '12:02 PM',
        clockOut: '08:00 PM',
        shiftSales: 53400,
        orders: 112,
    },
    '2026-08-12': { date: 12, status: 'completed', shiftLabel: 'Morning', clockIn: '08:00 AM', clockOut: '04:00 PM', shiftSales: 40100, orders: 83 },
    '2026-08-13': { date: 13, status: 'absent', shiftLabel: 'Morning', note: 'No clock-in recorded' },
    '2026-08-14': { date: 14, status: 'completed', shiftLabel: 'Morning', clockIn: '08:05 AM', clockOut: '04:10 PM', shiftSales: 39600, orders: 79 },
    '2026-08-15': { date: 15, status: 'completed', shiftLabel: 'Morning', clockIn: '07:59 AM', clockOut: '04:00 PM', shiftSales: 47200, orders: 91 },
    '2026-08-16': { date: 16, status: 'off', shiftLabel: 'Day Off' },
    '2026-08-17': { date: 17, status: 'off', shiftLabel: 'Day Off' },
    '2026-08-18': { date: 18, status: 'completed', shiftLabel: 'Morning', clockIn: '08:01 AM', clockOut: '04:05 PM', shiftSales: 44000, orders: 88 },
    '2026-08-19': {
        date: 19,
        status: 'completed',
        shiftLabel: 'Afternoon',
        clockIn: '12:00 PM',
        clockOut: '07:58 PM',
        shiftSales: 49800,
        orders: 103,
    },
    '2026-08-20': { date: 20, status: 'completed', shiftLabel: 'Morning', clockIn: '08:00 AM', clockOut: '04:00 PM', shiftSales: 41500, orders: 85 },
    '2026-08-21': { date: 21, status: 'completed', shiftLabel: 'Morning', clockIn: '08:04 AM', clockOut: '04:02 PM', shiftSales: 38200, orders: 76 },
    '2026-08-22': { date: 22, status: 'completed', shiftLabel: 'Morning', clockIn: '07:57 AM', clockOut: '04:00 PM', shiftSales: 43700, orders: 90 },
    '2026-08-23': { date: 23, status: 'off', shiftLabel: 'Day Off' },
    '2026-08-24': { date: 24, status: 'off', shiftLabel: 'Day Off' },
    '2026-08-25': { date: 25, status: 'completed', shiftLabel: 'Morning', clockIn: '08:00 AM', clockOut: '04:00 PM', shiftSales: 46900, orders: 94 },
    '2026-08-26': { date: 26, status: 'completed', shiftLabel: 'Morning', clockIn: '08:02 AM', clockOut: '04:08 PM', shiftSales: 35800, orders: 72 },
    '2026-08-27': {
        date: 27,
        status: 'completed',
        shiftLabel: 'Afternoon',
        clockIn: '11:59 AM',
        clockOut: '08:02 PM',
        shiftSales: 52600,
        orders: 108,
    },
    '2026-08-28': { date: 28, status: 'completed', shiftLabel: 'Morning', clockIn: '08:00 AM', clockOut: '04:00 PM', shiftSales: 40800, orders: 83 },
    '2026-08-29': { date: 29, status: 'active', shiftLabel: 'Morning', clockIn: '08:00 AM', shiftSales: 38450, orders: 47 },
    '2026-08-30': { date: 30, status: 'scheduled', shiftLabel: 'Morning' },
    '2026-08-31': { date: 31, status: 'scheduled', shiftLabel: 'Afternoon' },
};

const shiftData = computed<Record<string, ShiftDay>>(() => {
    if (props.cashierCalendarShifts && Object.keys(props.cashierCalendarShifts).length > 0) {
        return props.cashierCalendarShifts;
    }
    if (isDemo.value) {
        const y = calendarYear.value;
        const m = String(calendarMonth.value + 1).padStart(2, '0');
        const adjusted: Record<string, ShiftDay> = {};
        for (const [k, v] of Object.entries(demoShiftData)) {
            const dayNum = String(v.date).padStart(2, '0');
            const newKey = `${y}-${m}-${dayNum}`;
            adjusted[newKey] = { ...v, date: v.date };
        }
        return adjusted;
    }
    return {};
});

const calendarDays = computed(() => {
    const year = calendarYear.value;
    const month = calendarMonth.value;
    const firstDay = new Date(year, month, 1).getDay(); // 0=Sun
    const daysInMonth = new Date(year, month + 1, 0).getDate();
    const days: Array<{ day: number | null; key: string | null; shift: ShiftDay | null }> = [];
    // Leading empty slots (week starts Sunday)
    for (let i = 0; i < firstDay; i++) days.push({ day: null, key: null, shift: null });
    for (let d = 1; d <= daysInMonth; d++) {
        const mm = String(month + 1).padStart(2, '0');
        const dd = String(d).padStart(2, '0');
        const key = `${year}-${mm}-${dd}`;
        days.push({ day: d, key, shift: shiftData.value[key] ?? null });
    }
    return days;
});

const selectedShiftDay = ref<ShiftDay | null>(null);

function selectDay(shift: ShiftDay | null) {
    if (shift && shift.status !== 'off' && shift.status !== 'scheduled') {
        selectedShiftDay.value = selectedShiftDay.value?.date === shift.date ? null : shift;
    }
}

const shiftStatusConfig: Record<ShiftStatus, { bg: string; text: string; dot: string; label: string }> = {
    completed: {
        bg: 'bg-emerald-500/15 border border-emerald-500/40',
        text: 'text-emerald-700 dark:text-emerald-400',
        dot: 'bg-emerald-500',
        label: 'Completed',
    },
    active: {
        bg: 'bg-sky-500/15 border border-sky-500/40 ring-2 ring-sky-500/30',
        text: 'text-sky-700 dark:text-sky-400',
        dot: 'bg-sky-500 animate-pulse',
        label: 'Active Now',
    },
    scheduled: { bg: 'bg-muted/40 border border-border/60', text: 'text-muted-foreground', dot: 'bg-muted-foreground/40', label: 'Scheduled' },
    absent: { bg: 'bg-rose-500/10 border border-rose-500/30', text: 'text-rose-600', dot: 'bg-rose-500', label: 'Absent' },
    off: { bg: 'bg-transparent', text: 'text-muted-foreground/40', dot: '', label: 'Day Off' },
};

const calendarMonthSummary = computed(() => {
    if (
        props.cashierMonthSummary &&
        (props.cashierMonthSummary.worked > 0 || props.cashierMonthSummary.totalSales > 0 || props.cashierMonthSummary.scheduled > 0)
    ) {
        return props.cashierMonthSummary;
    }
    const month = String(calendarMonth.value + 1).padStart(2, '0');
    const year = calendarYear.value;
    const prefix = `${year}-${month}-`;
    const relevant = Object.entries(shiftData.value)
        .filter(([k]) => k.startsWith(prefix))
        .map(([, v]) => v);
    return {
        worked: relevant.filter((d) => d.status === 'completed' || d.status === 'active').length,
        absent: relevant.filter((d) => d.status === 'absent').length,
        scheduled: relevant.filter((d) => d.status === 'scheduled').length,
        totalSales: relevant.reduce((s, d) => s + (d.shiftSales ?? 0), 0),
        totalOrders: relevant.reduce((s, d) => s + (d.orders ?? 0), 0),
    };
});

const showCalendar = ref(false);

// ─────────────────────────────────────────────────────────────
// OWNER / MANAGEMENT: BUSINESS-WIDE STAFF SHIFTS & CLOCK-IN TRACKER
// ─────────────────────────────────────────────────────────────
interface StaffAttendanceSession {
    id: string;
    name: string;
    role: string;
    avatar: string;
    avatarUrl?: string | null;
    branchId: string;
    branchName: string;
    terminal: string;
    shiftName: string;
    shiftTime: string;
    status: 'clocked_in' | 'on_break' | 'scheduled' | 'completed' | 'absent';
    clockInTime?: string;
    clockOutTime?: string;
    punctuality: 'On Time' | 'Late' | 'Early' | 'Pending' | 'N/A';
    lateMinutes?: number;
    salesForDate: number;
    salesTarget: number;
    receiptsCount: number;
    avgOrderValue: number;
}

const showOwnerSchedule = ref(false);
const ownerBranchFilter = ref<string>('all');
const ownerStaffSearch = ref<string>('');

const ownerBranchTabs = computed(() => {
    if (props.branches && props.branches.length > 0) {
        return [{ id: 'all', name: 'All Branches' }, ...props.branches.map((b) => ({ id: String(b.id), name: b.name }))];
    }
    if (isDemo.value) {
        return [
            { id: 'all', name: 'All Branches' },
            { id: 'nairobi-central', name: 'Nairobi Central (HQ)' },
            { id: 'westlands-outlet', name: 'Westlands Outlet' },
            { id: 'mombasa-rd', name: 'Mombasa Road' },
        ];
    }
    return [{ id: 'all', name: 'All Branches' }];
});

const demoOwnerStaffMembers: StaffAttendanceSession[] = [
    {
        id: 'st-01',
        name: 'Wamtesh K.',
        role: 'Lead Cashier',
        avatar: 'WK',
        branchId: 'nairobi-central',
        branchName: 'Nairobi Central (HQ)',
        terminal: 'Terminal #01',
        shiftName: 'Morning Shift',
        shiftTime: '08:00 AM - 04:00 PM',
        status: 'clocked_in',
        clockInTime: '07:58 AM',
        punctuality: 'On Time',
        salesForDate: 38450,
        salesTarget: 80000,
        receiptsCount: 47,
        avgOrderValue: 818,
    },
    {
        id: 'st-02',
        name: 'David M.',
        role: 'Cashier',
        avatar: 'DM',
        branchId: 'nairobi-central',
        branchName: 'Nairobi Central (HQ)',
        terminal: 'Terminal #02',
        shiftName: 'Afternoon Shift',
        shiftTime: '12:00 PM - 08:00 PM',
        status: 'scheduled',
        punctuality: 'Pending',
        salesForDate: 0,
        salesTarget: 75000,
        receiptsCount: 0,
        avgOrderValue: 0,
    },
    {
        id: 'st-03',
        name: 'Grace Muthoni',
        role: 'Cashier',
        avatar: 'GM',
        branchId: 'westlands-outlet',
        branchName: 'Westlands Outlet',
        terminal: 'Terminal #01',
        shiftName: 'Morning Shift',
        shiftTime: '08:00 AM - 04:00 PM',
        status: 'clocked_in',
        clockInTime: '08:02 AM',
        punctuality: 'On Time',
        salesForDate: 34200,
        salesTarget: 65000,
        receiptsCount: 41,
        avgOrderValue: 834,
    },
    {
        id: 'st-04',
        name: 'Peter Kimani',
        role: 'Supervisor / Cashier',
        avatar: 'PK',
        branchId: 'westlands-outlet',
        branchName: 'Westlands Outlet',
        terminal: 'Terminal #02',
        shiftName: 'Full Day Shift',
        shiftTime: '08:00 AM - 06:00 PM',
        status: 'on_break',
        clockInTime: '07:55 AM',
        punctuality: 'Early',
        salesForDate: 28200,
        salesTarget: 50000,
        receiptsCount: 29,
        avgOrderValue: 972,
    },
    {
        id: 'st-05',
        name: 'Mercy Achieng',
        role: 'Cashier',
        avatar: 'MA',
        branchId: 'mombasa-rd',
        branchName: 'Mombasa Road',
        terminal: 'Terminal #01',
        shiftName: 'Morning Shift',
        shiftTime: '08:00 AM - 04:00 PM',
        status: 'clocked_in',
        clockInTime: '08:14 AM',
        punctuality: 'Late',
        lateMinutes: 14,
        salesForDate: 22800,
        salesTarget: 50000,
        receiptsCount: 24,
        avgOrderValue: 950,
    },
    {
        id: 'st-06',
        name: 'Brian Otieno',
        role: 'Relief Cashier',
        avatar: 'BO',
        branchId: 'mombasa-rd',
        branchName: 'Mombasa Road',
        terminal: 'Terminal #02',
        shiftName: 'Morning Shift',
        shiftTime: '08:00 AM - 04:00 PM',
        status: 'clocked_in',
        clockInTime: '07:50 AM',
        punctuality: 'Early',
        salesForDate: 16000,
        salesTarget: 35000,
        receiptsCount: 18,
        avgOrderValue: 888,
    },
];

const ownerStaffMembers = computed<StaffAttendanceSession[]>(() => {
    const source = props.staffRoster ?? props.activeSessions;
    if (source && source.length > 0) {
        return source.map((s, idx) => {
            const isActive = s.is_active !== undefined ? Boolean(s.is_active) : true;
            return {
                id: `st-${s.id || idx}`,
                name: s.name,
                role: s.role,
                avatar: s.name
                    .split(' ')
                    .map((n: string) => n[0])
                    .join('')
                    .slice(0, 2)
                    .toUpperCase(),
                avatarUrl: s.avatar || s.avatar_url || null,
                branchId: String(s.branch_id || 'main'),
                branchName: s.branch || '—',
                terminal: 'Terminal #01',
                shiftName: isActive ? 'Active Shift' : '—',
                shiftTime: isActive ? (s.duration ? `Active (${s.duration})` : '08:00 AM - 05:00 PM') : '—',
                status: isActive ? 'clocked_in' : 'scheduled',
                clockInTime: s.clocked_in_at || '—',
                punctuality: 'On Time',
                salesForDate: s.sales_selected_day ?? s.sales_today ?? 0,
                salesTarget: 50000,
                receiptsCount: s.transactions_selected_day ?? s.tx_count ?? 0,
                avgOrderValue:
                    (s.transactions_selected_day ?? s.tx_count ?? 0) > 0
                        ? Math.round((s.sales_selected_day ?? s.sales_today ?? 0) / (s.transactions_selected_day ?? s.tx_count))
                        : 0,
            };
        });
    }
    if (isDemo.value) {
        return demoOwnerStaffMembers;
    }
    return [];
});

const filteredOwnerStaff = computed(() => {
    return ownerStaffMembers.value.filter((staff) => {
        const matchesBranch = !isMultiBranch.value || ownerBranchFilter.value === 'all' || staff.branchId === ownerBranchFilter.value;
        const matchesSearch =
            !ownerStaffSearch.value.trim() ||
            staff.name.toLowerCase().includes(ownerStaffSearch.value.toLowerCase()) ||
            staff.role.toLowerCase().includes(ownerStaffSearch.value.toLowerCase()) ||
            (isMultiBranch.value && staff.branchName.toLowerCase().includes(ownerStaffSearch.value.toLowerCase())) ||
            (isMultiBranch.value && staff.terminal.toLowerCase().includes(ownerStaffSearch.value.toLowerCase()));
        return matchesBranch && matchesSearch;
    });
});

const ownerScheduleSummary = computed(() => {
    const list =
        ownerBranchFilter.value === 'all' ? ownerStaffMembers.value : ownerStaffMembers.value.filter((s) => s.branchId === ownerBranchFilter.value);

    const active = list.filter((s) => s.status === 'clocked_in').length;
    const onBreak = list.filter((s) => s.status === 'on_break').length;
    const scheduled = list.filter((s) => s.status === 'scheduled').length;
    const absent = list.filter((s) => s.status === 'absent').length;
    const totalSales = list.reduce((sum, s) => sum + s.salesForDate, 0);
    const totalTarget = list.reduce((sum, s) => sum + s.salesTarget, 0);
    const targetPercent = totalTarget > 0 ? Math.round((totalSales / totalTarget) * 100) : 0;
    const totalOrders = list.reduce((sum, s) => sum + s.receiptsCount, 0);

    return {
        totalStaff: list.length,
        active,
        onBreak,
        scheduled,
        absent,
        totalSales,
        totalTarget,
        targetPercent,
        totalOrders,
    };
});

// Interactive Dashboard Guide & Walkthrough State
const guideOverlayOpen = ref(false);
const guideCurrentStep = ref(0);

const openGuide = (step = 0) => {
    if (!isDemo.value) return;
    guideCurrentStep.value = step;
    guideOverlayOpen.value = true;
};

const handleGuideAction = (actionType: string) => {
    if (actionType === 'open-pos') {
        guideOverlayOpen.value = false;
        router.visit('/pos');
    }
};

onMounted(() => {
    // Auto-prompt guide on first visit or when initiated after login
    const shouldAutoOpen = sessionStorage.getItem('mde_auto_open_guide') === 'true' || !sessionStorage.getItem('mde_dashboard_guide_prompted');

    if (isDemo.value && shouldAutoOpen) {
        sessionStorage.setItem('mde_dashboard_guide_prompted', 'true');
        sessionStorage.removeItem('mde_auto_open_guide');
        setTimeout(() => {
            openGuide(0);
        }, 700);
    }
});
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="w-full px-2.5 py-3 sm:px-6 sm:py-6 lg:py-8">
            <div
                v-if="showInitialSetupNotice"
                class="mb-5 flex flex-col gap-3 rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <div>
                    <p class="text-sm font-bold text-foreground">
                        {{ isOwnerDashboard ? 'Finish setting up your business' : 'Complete your staff profile' }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{
                            isOwnerDashboard
                                ? 'Review your store details and payment methods before processing live sales.'
                                : 'Update your personal details, credentials, and contact information.'
                        }}
                    </p>
                </div>
                <Link
                    :href="isOwnerDashboard ? '/settings' : '/settings/profile'"
                    class="inline-flex h-9 shrink-0 items-center justify-center rounded-md bg-primary px-4 text-xs font-semibold text-primary-foreground hover:bg-primary/90"
                >
                    Continue setup
                </Link>
            </div>
            <!-- ═══════════════════════════════════════════════════════ -->
            <!-- CASHIER DASHBOARD                                       -->
            <!-- ═══════════════════════════════════════════════════════ -->
            <div v-if="isCashier" class="space-y-6">
                <!-- Header: Cashier Identity & Shift Status -->
                <div id="cashier-step-header" class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-center gap-4">
                        <div
                            class="relative flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-2xl border-2 border-emerald-500/20 bg-muted shadow-lg"
                        >
                            <img v-if="authUser?.avatar" :src="authUser.avatar" :alt="authUser?.name || 'Cashier'" class="size-full object-cover" />
                            <div v-else class="flex size-full items-center justify-center bg-gradient-to-br from-emerald-500 to-emerald-700">
                                <ShoppingCart class="size-7 text-white" />
                            </div>
                        </div>
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-xl font-bold text-foreground">My Register Dashboard</h2>
                                <Badge class="border-emerald-500/30 bg-emerald-500/15 font-mono text-[11px] text-emerald-700">
                                    <span class="mr-1.5 inline-block size-1.5 animate-pulse rounded-full bg-emerald-500"></span>
                                    Active Shift
                                </Badge>
                            </div>
                            <p class="mt-0.5 text-xs text-muted-foreground">
                                <strong>{{ authUser?.name || 'Lead Cashier' }}</strong>
                                <template v-if="canViewModule('branches')">• {{ props.cashierShift?.branch || currentBranch.name }}</template>
                                <template v-if="props.cashierShift">
                                    • Started {{ cashierShiftStats.shiftStartTime }} ({{ cashierShiftStats.shiftDuration }} elapsed)
                                </template>
                                <template v-else> • <span class="font-semibold text-rose-500">Not clocked in</span> </template>
                            </p>
                        </div>
                    </div>
                    <!-- Quick Actions -->
                    <div class="flex shrink-0 flex-wrap items-center gap-2">
                        <Button
                            v-if="isDemo"
                            id="cashier-tour-guide-btn"
                            type="button"
                            variant="outline"
                            size="sm"
                            class="shadow-2xs relative hidden h-8 shrink-0 cursor-pointer gap-1.5 border-primary/40 bg-primary/10 px-2.5 text-[11px] font-bold text-primary transition-all hover:border-primary/60 hover:bg-primary/20 sm:inline-flex sm:h-9 sm:px-3 sm:text-xs"
                            @click="openGuide(0)"
                            title="Dashboard Guide"
                        >
                            <Compass class="size-3.5 animate-spin" style="animation-duration: 12s" />
                            <span class="hidden sm:inline">Dashboard Guide</span>
                        </Button>
                        <Link href="/sales">
                            <Button
                                variant="outline"
                                size="sm"
                                class="h-8 shrink-0 gap-1.5 px-2.5 text-[11px] sm:h-9 sm:px-3 sm:text-xs"
                                title="My Sales Log"
                            >
                                <Receipt class="size-3.5" />
                                <span class="hidden sm:inline">My Sales Log</span>
                            </Button>
                        </Link>
                        <Link v-if="canAccessPosQuickAction" href="/pos">
                            <Button
                                id="cashier-step-pos-action"
                                size="sm"
                                class="h-8 shrink-0 gap-1.5 bg-primary px-2.5 text-[11px] font-bold text-primary-foreground shadow hover:bg-primary/90 sm:h-9 sm:px-3 sm:text-xs"
                                title="Open POS Register"
                            >
                                <Zap class="size-3.5" />
                                <span class="hidden sm:inline">Open POS Register</span>
                            </Button>
                        </Link>
                    </div>
                </div>

                <!-- ── COMPACT SHIFT CALENDAR TOGGLE STRIP ────────────────── -->
                <div id="cashier-step-calendar" class="overflow-hidden rounded-xl border border-border/80 bg-card shadow-sm">
                    <!-- Toggle trigger row -->
                    <button
                        type="button"
                        @click="showCalendar = !showCalendar"
                        class="group flex w-full items-center justify-between px-4 py-2.5 transition-colors hover:bg-muted/30"
                    >
                        <div class="flex items-center gap-3 text-xs">
                            <div class="flex items-center gap-1.5">
                                <span class="size-2 rounded-full bg-emerald-500"></span>
                                <span class="font-semibold text-emerald-700">{{ calendarMonthSummary.worked }} shifts worked</span>
                            </div>
                            <span class="text-border">|</span>
                            <div class="flex items-center gap-1.5">
                                <span class="size-2 rounded-full bg-rose-500"></span>
                                <span class="font-semibold text-rose-600">{{ calendarMonthSummary.absent }} absent</span>
                            </div>
                            <span class="text-border">|</span>
                            <div class="flex items-center gap-1.5">
                                <span class="size-2 rounded-full bg-muted-foreground/40"></span>
                                <span class="font-medium text-muted-foreground">{{ calendarMonthSummary.scheduled }} upcoming</span>
                            </div>
                            <span class="hidden text-border sm:block">|</span>
                            <span class="hidden font-mono font-bold text-primary sm:block"
                                >{{ formatCurrency(calendarMonthSummary.totalSales) }} this month</span
                            >
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <span class="text-[11px] font-medium text-muted-foreground transition-colors group-hover:text-foreground">
                                {{ showCalendar ? 'Hide' : 'My Shift Calendar' }}
                            </span>
                            <div
                                class="flex size-5 items-center justify-center rounded-md bg-muted/60 transition-transform duration-200"
                                :class="showCalendar ? 'rotate-180' : ''"
                            >
                                <ChevronRight class="size-3 rotate-90" />
                            </div>
                        </div>
                    </button>

                    <!-- Collapsible calendar body -->
                    <transition name="collapse">
                        <div v-if="showCalendar" class="border-t border-border/60 px-4 pb-4 pt-3">
                            <!-- Month navigator + header -->
                            <div class="mb-3 flex items-center justify-between">
                                <span class="text-xs font-semibold text-foreground">{{ calendarMonthLabel }}</span>
                                <div class="flex items-center gap-1.5">
                                    <button
                                        @click="prevMonth"
                                        class="flex size-6 items-center justify-center rounded-md border border-border/80 transition-colors hover:bg-muted/50"
                                    >
                                        <ChevronLeft class="size-3" />
                                    </button>
                                    <button
                                        @click="nextMonth"
                                        class="flex size-6 items-center justify-center rounded-md border border-border/80 transition-colors hover:bg-muted/50"
                                    >
                                        <ChevronRight class="size-3" />
                                    </button>
                                </div>
                            </div>

                            <!-- Day-of-week headers -->
                            <div class="mb-1.5 grid grid-cols-7 text-center text-[10px] font-bold text-muted-foreground">
                                <span v-for="d in ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']" :key="d">{{ d }}</span>
                            </div>

                            <!-- Calendar grid (compact) -->
                            <div class="grid grid-cols-7 gap-1">
                                <div
                                    v-for="(cell, idx) in calendarDays"
                                    :key="idx"
                                    @click="selectDay(cell.shift)"
                                    :class="[
                                        'relative min-h-[50px] rounded-md p-1 text-xs transition-all duration-150',
                                        cell.day === null ? '' : 'cursor-pointer hover:scale-[1.04]',
                                        cell.shift ? shiftStatusConfig[cell.shift.status].bg : '',
                                        cell.shift && selectedShiftDay?.date === cell.shift.date ? 'ring-2 ring-primary ring-offset-1' : '',
                                    ]"
                                >
                                    <template v-if="cell.day !== null">
                                        <div class="flex items-start justify-between">
                                            <span
                                                :class="[
                                                    'text-[10px] font-bold leading-none',
                                                    cell.shift ? shiftStatusConfig[cell.shift.status].text : 'text-muted-foreground',
                                                ]"
                                                >{{ cell.day }}</span
                                            >
                                            <span
                                                v-if="cell.shift && cell.shift.status !== 'off'"
                                                :class="['mt-0.5 size-1.5 shrink-0 rounded-full', shiftStatusConfig[cell.shift.status].dot]"
                                            ></span>
                                        </div>
                                        <div v-if="cell.shift && cell.shift.status !== 'off'" class="mt-1">
                                            <p
                                                :class="[
                                                    'truncate text-[9px] font-semibold leading-tight',
                                                    shiftStatusConfig[cell.shift.status].text,
                                                ]"
                                            >
                                                {{ cell.shift.shiftLabel }}
                                            </p>
                                            <p v-if="cell.shift.clockIn" class="text-[9px] leading-tight text-muted-foreground">
                                                {{ cell.shift.clockIn }}
                                            </p>
                                        </div>
                                        <p v-else-if="cell.shift?.status === 'off'" class="mt-1 text-[9px] text-muted-foreground/40">Off</p>
                                    </template>
                                </div>
                            </div>

                            <!-- Selected day detail panel -->
                            <transition name="fade-slide">
                                <div v-if="selectedShiftDay" class="mt-3 space-y-2 rounded-lg border border-border/80 bg-muted/30 p-3 text-xs">
                                    <div class="flex items-center justify-between">
                                        <span class="flex items-center gap-1.5 font-bold text-foreground">
                                            <CalendarDays class="size-3.5 text-primary" />
                                            Day {{ selectedShiftDay.date }} — {{ selectedShiftDay.shiftLabel }}
                                            <Badge
                                                :class="[
                                                    'ml-1 text-[10px]',
                                                    selectedShiftDay.status === 'completed'
                                                        ? 'border-emerald-500/30 bg-emerald-500/15 text-emerald-700'
                                                        : selectedShiftDay.status === 'active'
                                                          ? 'border-sky-500/30 bg-sky-500/15 text-sky-700'
                                                          : 'border-rose-500/30 bg-rose-500/15 text-rose-700',
                                                ]"
                                                >{{ shiftStatusConfig[selectedShiftDay.status].label }}</Badge
                                            >
                                        </span>
                                        <button
                                            @click="selectedShiftDay = null"
                                            class="text-[10px] text-muted-foreground underline hover:text-foreground"
                                        >
                                            ✕
                                        </button>
                                    </div>
                                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                        <div class="rounded-md border border-border/60 bg-card p-2">
                                            <div class="mb-0.5 flex items-center gap-1 text-[10px] text-muted-foreground">
                                                <LogIn class="size-2.5" /> Clock In
                                            </div>
                                            <p class="font-mono text-xs font-bold text-foreground">{{ selectedShiftDay.clockIn ?? 'N/A' }}</p>
                                        </div>
                                        <div class="rounded-md border border-border/60 bg-card p-2">
                                            <div class="mb-0.5 flex items-center gap-1 text-[10px] text-muted-foreground">
                                                <LogOut class="size-2.5" /> Clock Out
                                            </div>
                                            <p class="font-mono text-xs font-bold text-foreground">
                                                {{ selectedShiftDay.clockOut ?? (selectedShiftDay.status === 'active' ? 'Ongoing' : 'N/A') }}
                                            </p>
                                        </div>
                                        <div class="rounded-md border border-border/60 bg-card p-2">
                                            <div class="mb-0.5 flex items-center gap-1 text-[10px] text-muted-foreground">
                                                <BarChart3 class="size-2.5" /> Shift Sales
                                            </div>
                                            <p class="font-mono text-xs font-bold text-emerald-700">
                                                {{ selectedShiftDay.shiftSales ? formatCurrency(selectedShiftDay.shiftSales) : '—' }}
                                            </p>
                                        </div>
                                        <div class="rounded-md border border-border/60 bg-card p-2">
                                            <div class="mb-0.5 flex items-center gap-1 text-[10px] text-muted-foreground">
                                                <Receipt class="size-2.5" /> Orders
                                            </div>
                                            <p class="font-mono text-xs font-bold text-foreground">{{ selectedShiftDay.orders ?? '—' }} receipts</p>
                                        </div>
                                    </div>
                                    <p v-if="selectedShiftDay.note" class="flex items-center gap-1 text-[10px] font-semibold text-rose-600">
                                        <AlertTriangle class="size-3" /> {{ selectedShiftDay.note }}
                                    </p>
                                </div>
                            </transition>

                            <!-- Legend -->
                            <div class="mt-3 flex flex-wrap gap-2.5 text-[10px] text-muted-foreground">
                                <span class="flex items-center gap-1"><span class="size-2 rounded-full bg-emerald-500"></span> Completed</span>
                                <span class="flex items-center gap-1"><span class="size-2 animate-pulse rounded-full bg-sky-500"></span> Active</span>
                                <span class="flex items-center gap-1"
                                    ><span class="size-2 rounded-full bg-muted-foreground/40"></span> Scheduled</span
                                >
                                <span class="flex items-center gap-1"><span class="size-2 rounded-full bg-rose-500"></span> Absent</span>
                                <span class="flex items-center gap-1"
                                    ><span class="size-2 rounded-full border border-muted-foreground/30 bg-transparent"></span> Day Off</span
                                >
                            </div>
                        </div>
                    </transition>
                </div>

                <!-- Shift Progress Bar -->
                <div id="cashier-step-target" class="rounded-2xl border border-border/80 bg-card p-4 shadow-sm">
                    <div class="mb-2 flex items-center justify-between text-xs">
                        <span class="flex items-center gap-1.5 font-semibold text-foreground">
                            <BarChart3 class="size-3.5 text-emerald-600" />
                            Today's Shift Target Progress
                        </span>
                        <span class="font-mono font-bold text-emerald-700">
                            {{ formatCurrency(cashierShiftStats.shiftSales) }} / {{ formatCurrency(cashierShiftStats.targetSales) }}
                            <span class="ml-1 font-normal text-muted-foreground">({{ cashierShiftStats.targetCompletion }}%)</span>
                        </span>
                    </div>
                    <div class="h-3 w-full overflow-hidden rounded-full bg-muted/60">
                        <div
                            class="h-full rounded-full bg-gradient-to-r from-emerald-500 to-emerald-400 shadow-sm transition-all duration-700"
                            :style="{ width: `${cashierShiftStats.targetCompletion}%` }"
                        ></div>
                    </div>
                    <p class="mt-1.5 text-[11px] text-muted-foreground">
                        {{ formatCurrency(cashierShiftStats.targetSales - cashierShiftStats.shiftSales) }} remaining to hit today's shift target
                    </p>
                </div>

                <!-- 4 Personal KPI Cards -->
                <CollapsibleStats id="cashier-step-kpis" grid-class="grid-cols-2 gap-3 sm:grid-cols-4">
                    <StatCard
                        compact
                        title="My Shift Sales"
                        :value="formatCurrency(cashierShiftStats.shiftSales)"
                        change-text="since 08:00 AM"
                        :icon="TrendingUp"
                        icon-color="text-emerald-600"
                        icon-bg="bg-emerald-500/10"
                    />
                    <StatCard
                        compact
                        title="Orders Processed"
                        :value="cashierShiftStats.shiftOrders"
                        sub-value="receipts issued"
                        change-text="on this terminal"
                        :icon="Receipt"
                        icon-color="text-sky-600"
                        icon-bg="bg-sky-500/10"
                    />
                    <StatCard
                        compact
                        title="Average Basket"
                        :value="formatCurrency(cashierShiftStats.avgBasket)"
                        change-text="per transaction"
                        :icon="ShoppingCart"
                        icon-color="text-amber-600"
                        icon-bg="bg-amber-500/10"
                    />
                    <StatCard
                        compact
                        title="Refunds Issued"
                        :value="cashierShiftStats.refundsCount"
                        sub-value="items returned"
                        :change="-cashierShiftStats.refundsAmount"
                        change-text="value reversed"
                        :icon="RotateCcw"
                        icon-color="text-rose-600"
                        icon-bg="bg-rose-500/10"
                    />
                </CollapsibleStats>

                <!-- Payment Breakdown: Cash / M-Pesa / Card / Credit -->
                <div id="cashier-step-payments" class="grid grid-cols-2 gap-3 text-xs sm:grid-cols-4">
                    <div class="rounded-2xl border border-emerald-500/30 bg-emerald-500/5 p-4 shadow-sm">
                        <div class="mb-2 flex items-center gap-2">
                            <div class="flex size-7 items-center justify-center rounded-lg bg-emerald-500/15">
                                <Smartphone class="size-3.5 text-emerald-600" />
                            </div>
                            <span class="font-semibold text-muted-foreground">M-Pesa Collected</span>
                        </div>
                        <div class="font-mono text-xl font-bold text-emerald-700">{{ formatCurrency(cashierShiftStats.mpesaCollected) }}</div>
                        <p class="mt-0.5 text-[11px] text-muted-foreground">{{ cashierPaymentPct.mpesa }}</p>
                    </div>
                    <div class="rounded-2xl border border-amber-500/30 bg-amber-500/5 p-4 shadow-sm">
                        <div class="mb-2 flex items-center gap-2">
                            <div class="flex size-7 items-center justify-center rounded-lg bg-amber-500/15">
                                <Banknote class="size-3.5 text-amber-600" />
                            </div>
                            <span class="font-semibold text-muted-foreground">Cash in Drawer</span>
                        </div>
                        <div class="font-mono text-xl font-bold text-amber-700">{{ formatCurrency(cashierShiftStats.cashInDrawer) }}</div>
                        <p class="mt-0.5 text-[11px] text-muted-foreground">{{ cashierPaymentPct.cash }}</p>
                    </div>
                    <div class="rounded-2xl border border-sky-500/30 bg-sky-500/5 p-4 shadow-sm">
                        <div class="mb-2 flex items-center gap-2">
                            <div class="flex size-7 items-center justify-center rounded-lg bg-sky-500/15">
                                <CreditCard class="size-3.5 text-sky-600" />
                            </div>
                            <span class="font-semibold text-muted-foreground">Card Payments</span>
                        </div>
                        <div class="font-mono text-xl font-bold text-sky-700">{{ formatCurrency(cashierShiftStats.cardCollected) }}</div>
                        <p class="mt-0.5 text-[11px] text-muted-foreground">{{ cashierPaymentPct.card }}</p>
                    </div>
                    <div class="rounded-2xl border border-purple-500/30 bg-purple-500/5 p-4 shadow-sm">
                        <div class="mb-2 flex items-center gap-2">
                            <div class="flex size-7 items-center justify-center rounded-lg bg-purple-500/15">
                                <Wallet class="size-3.5 text-purple-600" />
                            </div>
                            <span class="font-semibold text-muted-foreground">Credit Sales</span>
                        </div>
                        <div class="font-mono text-xl font-bold text-purple-700">{{ formatCurrency(cashierShiftStats.creditSales) }}</div>
                        <p class="mt-0.5 text-[11px] text-muted-foreground">{{ cashierPaymentPct.credit }}</p>
                    </div>
                </div>

                <!-- Middle: Hourly Chart + Top Items Sold -->
                <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <!-- Hourly terminal chart -->
                    <Card id="cashier-step-chart" class="border-border/80 lg:col-span-2">
                        <CardHeader class="flex flex-row items-center justify-between pb-2">
                            <div>
                                <CardTitle class="text-base font-bold">My Hourly Terminal Activity</CardTitle>
                                <CardDescription class="text-xs">Sales rung up on this register by hour</CardDescription>
                            </div>
                            <Badge variant="outline" class="border-emerald-500/20 bg-emerald-500/10 font-mono text-xs text-emerald-600">
                                Peak: 10:00–11:00
                            </Badge>
                        </CardHeader>
                        <CardContent class="pt-2">
                            <ChartBar
                                compact
                                :data="cashierHourlyChartData"
                                :options="cashierHourlyChartOptions"
                                aria-label="Animated bar chart of hourly register sales"
                            />
                            <div class="mt-3 flex items-center justify-between text-xs text-muted-foreground">
                                <span class="flex items-center gap-1.5">
                                    <span class="size-2.5 rounded-full bg-emerald-500"></span>
                                    Hourly Register Revenue (KES)
                                </span>
                                <span class="font-medium">{{ cashierShiftStats.shiftOrders }} receipts issued this shift</span>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Top items I sold today -->
                    <Card id="cashier-step-top-items" class="border-border/80">
                        <CardHeader class="pb-3">
                            <CardTitle class="flex items-center gap-2 text-base font-bold">
                                <Star class="size-4 text-amber-500" />
                                My Top-Selling Items
                            </CardTitle>
                            <CardDescription class="text-xs">Highest volume rung on this terminal</CardDescription>
                        </CardHeader>
                        <CardContent class="p-0">
                            <div v-if="myCashierTopItems.length > 0" class="divide-y divide-border/60 text-xs">
                                <div
                                    v-for="(item, idx) in myCashierTopItems"
                                    :key="idx"
                                    class="flex items-center justify-between p-3.5 hover:bg-muted/20"
                                >
                                    <div class="flex items-center gap-3">
                                        <span
                                            class="flex size-5 shrink-0 items-center justify-center rounded-full bg-muted text-[10px] font-bold text-muted-foreground"
                                            >{{ idx + 1 }}</span
                                        >
                                        <div>
                                            <p class="max-w-[130px] truncate font-semibold text-foreground">{{ item.name }}</p>
                                            <p class="text-[11px] text-muted-foreground">
                                                {{ item.qty > 0 ? `${item.qty} units sold` : formatCurrency(item.amount) }}
                                            </p>
                                        </div>
                                    </div>
                                    <span class="font-mono font-bold text-foreground">{{
                                        item.qty > 0 ? formatCurrency(item.amount) : 'KES ' + item.amount.toLocaleString()
                                    }}</span>
                                </div>
                            </div>
                            <div v-else class="flex flex-col items-center justify-center gap-3 px-6 py-10 text-center">
                                <div class="flex size-12 items-center justify-center rounded-full bg-muted">
                                    <Star class="size-6 text-muted-foreground" />
                                </div>
                                <div>
                                    <p class="text-sm font-semibold text-foreground">No Items Rung Up Yet</p>
                                    <p class="mt-1 text-xs text-muted-foreground">
                                        Start a sale on the POS register to see your top products appear here.
                                    </p>
                                </div>
                                <Link
                                    v-if="canAccessPosQuickAction"
                                    href="/pos"
                                    class="mt-1 inline-flex items-center gap-1.5 rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700"
                                >
                                    Open POS Register
                                </Link>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <!-- Bottom: My Recent Receipts + Shift Summary -->
                <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <!-- My recent receipts (2 cols) -->
                    <Card id="cashier-step-recent-receipts" class="border-border/80 lg:col-span-2">
                        <CardHeader class="flex flex-row items-center justify-between pb-3">
                            <div>
                                <CardTitle class="text-base font-bold">My Recent Receipts</CardTitle>
                                <CardDescription class="text-xs">Transactions from this terminal only</CardDescription>
                            </div>
                            <Link href="/sales" class="text-xs font-semibold text-primary hover:underline">Full Sales Log</Link>
                        </CardHeader>
                        <CardContent class="p-0">
                            <div class="scrollbar-thin max-h-[308px] divide-y divide-border/60 overflow-y-auto overscroll-contain text-xs">
                                <div
                                    v-for="(sale, idx) in myRecentReceipts"
                                    :key="idx"
                                    class="flex items-center justify-between p-3.5 transition-colors hover:bg-muted/20"
                                >
                                    <div class="flex items-center gap-3">
                                        <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted/60">
                                            <Receipt class="size-4 text-muted-foreground" />
                                        </div>
                                        <div>
                                            <div class="flex items-center gap-1.5">
                                                <span class="font-mono text-[11px] font-bold text-primary">{{ sale.receipt }}</span>
                                                <span class="text-[10px] text-muted-foreground">{{ sale.time }}</span>
                                            </div>
                                            <p class="text-muted-foreground">{{ sale.customer }} • {{ sale.items }} items • {{ sale.method }}</p>
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <p class="font-mono font-bold text-foreground">{{ formatCurrency(sale.amount) }}</p>
                                        <Badge :variant="sale.status === 'Completed' ? 'success' : 'destructive'" class="py-0 text-[10px]">
                                            {{ sale.status }}
                                        </Badge>
                                    </div>
                                </div>
                                <div v-if="myRecentReceipts.length === 0" class="p-6 text-center text-xs text-muted-foreground">
                                    No receipts issued yet this shift
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Shift Summary Card -->
                    <Card id="cashier-step-shift-summary" class="border-border/80">
                        <CardHeader class="pb-3">
                            <CardTitle class="flex items-center gap-2 text-base font-bold">
                                <ShieldCheck class="size-4 text-sky-500" />
                                Shift Summary
                            </CardTitle>
                            <CardDescription class="text-xs">My cash register reconciliation</CardDescription>
                        </CardHeader>
                        <CardContent class="space-y-3 text-xs">
                            <div class="flex justify-between border-b border-border/60 py-2">
                                <span class="flex items-center gap-2 text-muted-foreground"><Clock class="size-3" /> Shift Start</span>
                                <span class="font-mono font-bold">{{ cashierShiftStats.shiftStartTime }}</span>
                            </div>
                            <div class="flex justify-between border-b border-border/60 py-2">
                                <span class="flex items-center gap-2 text-muted-foreground"><BarChart3 class="size-3" /> Total Orders</span>
                                <span class="font-mono font-bold">{{ cashierShiftStats.shiftOrders }} receipts</span>
                            </div>
                            <div class="flex justify-between border-b border-border/60 py-2">
                                <span class="flex items-center gap-2 text-muted-foreground"><Banknote class="size-3" /> Cash Drawer</span>
                                <span class="font-mono font-bold text-amber-600">{{ formatCurrency(cashierShiftStats.cashInDrawer) }}</span>
                            </div>
                            <div class="flex justify-between border-b border-border/60 py-2">
                                <span class="flex items-center gap-2 text-muted-foreground"><Smartphone class="size-3" /> M-Pesa Total</span>
                                <span class="font-mono font-bold text-emerald-600">{{ formatCurrency(cashierShiftStats.mpesaCollected) }}</span>
                            </div>
                            <div class="flex justify-between border-b border-border/60 py-2">
                                <span class="flex items-center gap-2 text-muted-foreground"><RotateCcw class="size-3" /> Refunds</span>
                                <span class="font-mono font-bold text-rose-600">-{{ formatCurrency(cashierShiftStats.refundsAmount) }}</span>
                            </div>
                            <div class="mt-1 flex justify-between border-t-2 border-emerald-500/40 py-2 pt-3">
                                <span class="font-bold text-foreground">Net Shift Revenue</span>
                                <span class="font-mono font-bold text-emerald-700">{{
                                    formatCurrency(cashierShiftStats.shiftSales - cashierShiftStats.refundsAmount)
                                }}</span>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
            <!-- ═══════════════════════════════════════════════════════ -->
            <!-- END CASHIER DASHBOARD                                   -->
            <!-- ═══════════════════════════════════════════════════════ -->

            <!-- ═══════════════════════════════════════════════════════ -->
            <!-- OWNER / MANAGEMENT DASHBOARD                            -->
            <!-- ═══════════════════════════════════════════════════════ -->
            <div v-else-if="isOwnerDashboard" class="space-y-4 sm:space-y-6">
                <!-- Header & Time Filter -->
                <div id="dashboard-step-header" class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <h2 class="flex items-center gap-2 text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                            <span class="max-w-[220px] truncate sm:max-w-none">{{ currentTenant.name }} Dashboard</span>
                            <Badge v-if="canViewModule('branches')" variant="outline" class="shrink-0 font-mono text-xs">{{
                                currentBranch.code
                            }}</Badge>
                        </h2>
                        <p class="mt-0.5 hidden text-xs text-muted-foreground sm:block">
                            Real-time sales and inventory valuation<template v-if="canViewModule('branches')"> for {{ currentBranch.name }}</template
                            >.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <!-- Quick POS Launcher Button -->
                        <Link v-if="canAccessPosQuickAction" href="/pos">
                            <Button
                                id="dashboard-step-pos-action"
                                size="sm"
                                class="h-8 shrink-0 gap-1.5 bg-emerald-600 px-2.5 text-[11px] font-bold text-white shadow-sm hover:bg-emerald-700 sm:h-9 sm:px-3 sm:text-xs"
                                title="Open POS Register"
                            >
                                <Zap class="size-3.5" />
                                <span class="hidden sm:inline">Open POS Register</span>
                            </Button>
                        </Link>

                        <!-- Dashboard Guide Button -->
                        <Button
                            v-if="isDemo"
                            id="dashboard-tour-guide-btn"
                            type="button"
                            variant="outline"
                            size="sm"
                            class="shadow-2xs relative hidden h-8 shrink-0 cursor-pointer gap-1.5 border-primary/40 bg-primary/10 px-2.5 text-[11px] font-bold text-primary transition-all hover:border-primary/60 hover:bg-primary/20 sm:inline-flex sm:h-9 sm:px-3 sm:text-xs"
                            @click="openGuide(0)"
                            title="Dashboard Guide"
                        >
                            <Compass class="size-3.5 animate-spin" style="animation-duration: 12s" />
                            <span class="hidden sm:inline">Dashboard Guide</span>
                        </Button>

                        <!-- Time Filter -->
                        <div
                            class="scrollbar-none flex items-center gap-1 overflow-x-auto rounded-xl border border-border/80 bg-card p-1 text-xs shadow-sm sm:gap-1.5"
                        >
                            <button
                                v-for="t in ['Today', '7 Days', '30 Days', 'This Month', 'This Year']"
                                :key="t"
                                type="button"
                                :class="[
                                    'whitespace-nowrap rounded-lg px-2.5 py-1 text-xs font-semibold transition-all sm:px-3 sm:py-1.5',
                                    ownerTimeFilter === t
                                        ? 'bg-primary text-primary-foreground shadow-sm'
                                        : 'text-muted-foreground hover:bg-muted/40 hover:text-foreground',
                                ]"
                                @click="ownerTimeFilter = t as any"
                            >
                                {{ t }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- ── OWNER COMPACT STAFF SHIFTS, CLOCK-IN & TARGETS STRIP ── -->
                <div
                    v-if="canViewModule('users')"
                    id="dashboard-step-shifts"
                    class="hidden overflow-hidden rounded-xl border border-border/80 bg-card shadow-sm sm:block"
                >
                    <!-- Toggle trigger row -->
                    <button
                        type="button"
                        @click="showOwnerSchedule = !showOwnerSchedule"
                        class="group flex w-full items-center justify-between px-4 py-2.5 transition-colors hover:bg-muted/30"
                    >
                        <div class="flex flex-wrap items-center gap-3 text-xs">
                            <div class="flex items-center gap-1.5">
                                <span class="size-2 animate-pulse rounded-full bg-primary"></span>
                                <span class="font-semibold text-primary">
                                    {{ ownerScheduleSummary.active }} / {{ ownerScheduleSummary.totalStaff }} Staff Active Now
                                </span>
                            </div>
                            <span class="text-border">|</span>
                            <div v-if="ownerScheduleSummary.onBreak > 0" class="flex items-center gap-1.5">
                                <span class="size-2 rounded-full bg-amber-500"></span>
                                <span class="font-semibold text-amber-600">{{ ownerScheduleSummary.onBreak }} On Break</span>
                                <span class="text-border">|</span>
                            </div>
                            <div v-if="ownerScheduleSummary.absent > 0" class="flex items-center gap-1.5">
                                <span class="size-2 rounded-full bg-rose-500"></span>
                                <span class="font-semibold text-rose-600">{{ ownerScheduleSummary.absent }} Absent Exception</span>
                                <span class="text-border">|</span>
                            </div>
                            <div v-if="canViewModule('branches') && isMultiBranch" class="flex items-center gap-1.5">
                                <span class="size-2 rounded-full bg-sky-500"></span>
                                <span class="font-medium text-sky-700 dark:text-sky-400">
                                    {{ props.branches && props.branches.length > 0 ? props.branches.length : 3 }} Branches Active
                                </span>
                            </div>
                            <span v-if="canViewModule('branches') && isMultiBranch" class="hidden text-border md:inline">|</span>
                            <div v-if="canViewModule('sales')" class="hidden items-center gap-2 md:flex">
                                <span class="text-muted-foreground">Combined Staff Sales · {{ staffSalesDateLabel }}:</span>
                                <span class="font-mono font-bold text-primary"
                                    >{{ formatCurrency(ownerScheduleSummary.totalSales) }} /
                                    {{ formatCurrency(ownerScheduleSummary.totalTarget) }}</span
                                >
                                <Badge variant="outline" class="border-primary/30 py-0 font-mono text-[10px] text-primary">
                                    {{ ownerScheduleSummary.targetPercent }}%
                                </Badge>
                            </div>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <span
                                class="flex items-center gap-1 text-[11px] font-medium text-muted-foreground transition-colors group-hover:text-foreground"
                            >
                                <Users class="size-3.5 text-primary" />
                                <span>{{
                                    showOwnerSchedule
                                        ? 'Hide Schedule'
                                        : isMultiBranch
                                          ? 'Branch Staff & Clock-In Tracker'
                                          : 'Staff & Clock-In Tracker'
                                }}</span>
                            </span>
                            <div
                                class="flex size-5 items-center justify-center rounded-md bg-muted/60 transition-transform duration-200"
                                :class="showOwnerSchedule ? 'rotate-180' : ''"
                            >
                                <ChevronRight class="size-3 rotate-90" />
                            </div>
                        </div>
                    </button>

                    <!-- Collapsible owner schedule body -->
                    <transition name="collapse">
                        <div v-if="showOwnerSchedule" class="space-y-4 border-t border-border/60 px-4 pb-4 pt-3">
                            <!-- Filter & Search Controls Bar -->
                            <div
                                class="flex flex-col gap-3 rounded-lg border border-border/60 bg-muted/30 p-3 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <!-- Branch filter buttons (only shown in multi-branch mode) -->
                                <div
                                    v-if="canViewModule('branches') && isMultiBranch && ownerBranchTabs.length > 2"
                                    class="scrollbar-none flex items-center gap-1.5 overflow-x-auto text-xs"
                                >
                                    <span class="mr-1 flex shrink-0 items-center gap-1 font-semibold text-muted-foreground">
                                        <Building2 class="size-3.5 text-primary" /> Branch:
                                    </span>
                                    <button
                                        v-for="b in ownerBranchTabs"
                                        :key="b.id"
                                        type="button"
                                        @click="ownerBranchFilter = b.id"
                                        :class="[
                                            'whitespace-nowrap rounded-md px-2.5 py-1 text-xs font-semibold transition-colors',
                                            ownerBranchFilter === b.id
                                                ? 'bg-primary text-primary-foreground shadow-sm'
                                                : 'border border-border/80 bg-card text-muted-foreground hover:text-foreground',
                                        ]"
                                    >
                                        {{ b.name }}
                                    </button>
                                </div>

                                <!-- Search Input -->
                                <div class="relative min-w-[200px] sm:w-64">
                                    <Search class="absolute left-2.5 top-1/2 size-3.5 -translate-y-1/2 text-muted-foreground" />
                                    <input
                                        v-model="ownerStaffSearch"
                                        type="text"
                                        :placeholder="isMultiBranch ? 'Search staff, role, terminal...' : 'Search staff, role...'"
                                        class="w-full rounded-md border border-border/80 bg-card py-1 pl-8 pr-3 text-xs placeholder:text-muted-foreground focus:outline-none focus:ring-1 focus:ring-primary"
                                    />
                                </div>
                                <div
                                    v-if="canViewModule('sales')"
                                    class="flex items-center gap-1 self-start rounded-md border border-border/80 bg-card p-1 sm:self-auto"
                                >
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        class="size-7"
                                        aria-label="Show previous staff sales day"
                                        @click="shiftStaffSalesDate(-1)"
                                    >
                                        <ChevronLeft class="size-3.5" />
                                    </Button>
                                    <Input
                                        type="date"
                                        :value="staffSalesDate"
                                        :max="chartTodayDate"
                                        aria-label="Select a day to view staff sales"
                                        class="h-7 min-w-0 border-0 bg-transparent px-1 py-0 text-xs text-foreground shadow-none focus-visible:ring-0"
                                        @change="loadStaffSalesDate(($event.target as HTMLInputElement).value)"
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        class="size-7"
                                        aria-label="Show next staff sales day"
                                        :disabled="staffSalesDate === chartTodayDate"
                                        @click="shiftStaffSalesDate(1)"
                                    >
                                        <ChevronRight class="size-3.5" />
                                    </Button>
                                </div>
                            </div>

                            <!-- Branch Attendance & Sales Summary Cards (only in multi-branch mode) -->
                            <div
                                v-if="
                                    canViewModule('branches') &&
                                    canViewModule('sales') &&
                                    isMultiBranch &&
                                    props.branches &&
                                    props.branches.length > 1
                                "
                                class="grid grid-cols-1 gap-3 text-xs sm:grid-cols-3"
                            >
                                <div v-for="b in props.branches" :key="b.id" class="rounded-xl border border-border/80 bg-card p-3.5 shadow-sm">
                                    <div class="flex items-center justify-between">
                                        <span class="flex items-center gap-1.5 font-medium text-muted-foreground">
                                            <Building2 class="size-3.5 text-primary" /> {{ b.name }}
                                        </span>
                                        <Badge variant="outline" class="py-0 text-[10px]">{{ b.status || 'Active' }}</Badge>
                                    </div>
                                    <div class="mt-2 flex items-baseline justify-between">
                                        <div class="font-mono text-base font-bold text-foreground">
                                            {{ formatCurrency(b.selected_day_sales ?? 0) }}
                                        </div>
                                        <span class="text-[11px] text-muted-foreground">Sales · {{ staffSalesDateLabel }}</span>
                                    </div>
                                </div>
                            </div>

                            <div
                                v-else-if="
                                    canViewModule('branches') &&
                                    canViewModule('sales') &&
                                    isMultiBranch &&
                                    isDemo &&
                                    (!props.branches || props.branches.length === 0)
                                "
                                class="grid grid-cols-1 gap-3 text-xs sm:grid-cols-3"
                            >
                                <div class="rounded-xl border border-border/80 bg-card p-3.5 shadow-sm">
                                    <div class="flex items-center justify-between">
                                        <span class="flex items-center gap-1.5 font-medium text-muted-foreground">
                                            <Building2 class="size-3.5 text-emerald-600" /> Nairobi Central (HQ)
                                        </span>
                                        <Badge variant="success" class="py-0 text-[10px]">2 / 3 Present</Badge>
                                    </div>
                                    <div class="mt-2 flex items-baseline justify-between">
                                        <div class="font-mono text-base font-bold text-foreground">{{ formatCurrency(38450) }}</div>
                                        <span class="text-[11px] text-muted-foreground">Target: {{ formatCurrency(215000) }} (17.8%)</span>
                                    </div>
                                    <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-muted/60">
                                        <div class="h-full rounded-full bg-emerald-500" style="width: 17.8%"></div>
                                    </div>
                                </div>

                                <div class="rounded-xl border border-border/80 bg-card p-3.5 shadow-sm">
                                    <div class="flex items-center justify-between">
                                        <span class="flex items-center gap-1.5 font-medium text-muted-foreground">
                                            <Building2 class="size-3.5 text-sky-600" /> Westlands Outlet
                                        </span>
                                        <Badge variant="success" class="py-0 text-[10px]">2 / 2 Present</Badge>
                                    </div>
                                    <div class="mt-2 flex items-baseline justify-between">
                                        <div class="font-mono text-base font-bold text-foreground">{{ formatCurrency(62400) }}</div>
                                        <span class="text-[11px] text-muted-foreground">Target: {{ formatCurrency(115000) }} (54.2%)</span>
                                    </div>
                                    <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-muted/60">
                                        <div class="h-full rounded-full bg-sky-500" style="width: 54.2%"></div>
                                    </div>
                                </div>

                                <div class="rounded-xl border border-border/80 bg-card p-3.5 shadow-sm">
                                    <div class="flex items-center justify-between">
                                        <span class="flex items-center gap-1.5 font-medium text-muted-foreground">
                                            <Building2 class="size-3.5 text-indigo-600" /> Mombasa Road
                                        </span>
                                        <Badge variant="success" class="py-0 text-[10px]">2 / 2 Present</Badge>
                                    </div>
                                    <div class="mt-2 flex items-baseline justify-between">
                                        <div class="font-mono text-base font-bold text-foreground">{{ formatCurrency(38800) }}</div>
                                        <span class="text-[11px] text-muted-foreground">Target: {{ formatCurrency(85000) }} (45.6%)</span>
                                    </div>
                                    <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-muted/60">
                                        <div class="h-full rounded-full bg-indigo-500" style="width: 45.6%"></div>
                                    </div>
                                </div>
                            </div>

                            <!-- Staff Attendance & Target Table -->
                            <div class="overflow-hidden rounded-xl border border-border/80 bg-card">
                                <div class="overflow-x-auto">
                                    <table class="w-full text-left text-xs">
                                        <thead class="border-b border-border/60 bg-muted/40 font-semibold text-muted-foreground">
                                            <tr>
                                                <th class="px-3.5 py-2.5">Staff Member</th>
                                                <th v-if="canViewModule('branches') && isMultiBranch" class="px-3 py-2.5">Branch & Terminal</th>
                                                <th class="px-3 py-2.5">Scheduled Shift</th>
                                                <th class="px-3 py-2.5">Clock-In Session</th>
                                                <th v-if="canViewModule('sales')" class="px-3 py-2.5">Sales · {{ staffSalesDateLabel }} vs Target</th>
                                                <th v-if="canViewModule('sales')" class="px-3 py-2.5 text-right">
                                                    Orders · {{ staffSalesDateLabel }}
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-border/60">
                                            <tr v-for="staff in filteredOwnerStaff" :key="staff.id" class="transition-colors hover:bg-muted/20">
                                                <!-- Staff Member -->
                                                <td class="px-3.5 py-3">
                                                    <div class="flex items-center gap-2.5">
                                                        <div
                                                            class="shadow-2xs relative flex size-8 shrink-0 items-center justify-center overflow-hidden rounded-full border border-border/70 bg-primary/10 text-xs font-bold text-primary"
                                                        >
                                                            <img
                                                                v-if="staff.avatarUrl"
                                                                :src="staff.avatarUrl"
                                                                :alt="staff.name"
                                                                class="size-full object-cover"
                                                            />
                                                            <span v-else>{{ staff.avatar }}</span>
                                                        </div>
                                                        <div>
                                                            <p class="font-bold text-foreground">{{ staff.name }}</p>
                                                            <p class="text-[11px] text-muted-foreground">{{ staff.role }}</p>
                                                        </div>
                                                    </div>
                                                </td>

                                                <!-- Branch & Terminal -->
                                                <td v-if="canViewModule('branches') && isMultiBranch" class="px-3 py-3">
                                                    <p class="font-medium text-foreground">{{ staff.branchName }}</p>
                                                    <Badge variant="outline" class="mt-0.5 py-0 font-mono text-[10px]">{{ staff.terminal }}</Badge>
                                                </td>

                                                <!-- Scheduled Shift -->
                                                <td class="px-3 py-3">
                                                    <p class="font-medium text-foreground">{{ staff.shiftName }}</p>
                                                    <p class="mt-0.5 flex items-center gap-1 text-[11px] text-muted-foreground">
                                                        <Clock class="size-3" /> {{ staff.shiftTime }}
                                                    </p>
                                                </td>

                                                <!-- Clock-In Session -->
                                                <td class="px-3 py-3">
                                                    <!-- Clocked In Active -->
                                                    <div v-if="staff.status === 'clocked_in'" class="space-y-0.5">
                                                        <div class="flex items-center gap-1.5">
                                                            <Badge
                                                                class="border-emerald-500/30 bg-emerald-500/15 py-0 text-[10px] text-emerald-700 dark:text-emerald-400"
                                                            >
                                                                <span
                                                                    class="mr-1 inline-block size-1.5 animate-pulse rounded-full bg-emerald-500"
                                                                ></span>
                                                                Active ({{ staff.clockInTime }})
                                                            </Badge>
                                                        </div>
                                                        <span
                                                            :class="[
                                                                'text-[10px]',
                                                                staff.punctuality === 'Late'
                                                                    ? 'font-semibold text-amber-600'
                                                                    : 'text-muted-foreground',
                                                            ]"
                                                        >
                                                            {{ staff.punctuality === 'Late' ? `Late +${staff.lateMinutes}m` : staff.punctuality }}
                                                        </span>
                                                    </div>

                                                    <!-- On Break -->
                                                    <div v-else-if="staff.status === 'on_break'" class="space-y-0.5">
                                                        <Badge
                                                            class="flex w-fit items-center gap-1 border-amber-500/30 bg-amber-500/15 py-0 text-[10px] text-amber-700 dark:text-amber-400"
                                                        >
                                                            <Coffee class="size-3" /> On Break
                                                        </Badge>
                                                        <p class="text-[10px] text-muted-foreground">Clocked: {{ staff.clockInTime }}</p>
                                                    </div>

                                                    <!-- Scheduled (Upcoming) -->
                                                    <div v-else-if="staff.status === 'scheduled'" class="space-y-0.5">
                                                        <Badge variant="outline" class="py-0 text-[10px] text-muted-foreground"> Scheduled </Badge>
                                                        <p class="text-[10px] text-muted-foreground">
                                                            {{
                                                                staff.shiftTime && staff.shiftTime !== '—'
                                                                    ? `Starts ${staff.shiftTime.split(' - ')[0]}`
                                                                    : 'Not Clocked In'
                                                            }}
                                                        </p>
                                                    </div>

                                                    <!-- Absent -->
                                                    <div v-else-if="staff.status === 'absent'" class="space-y-0.5">
                                                        <Badge
                                                            class="border-rose-500/30 bg-rose-500/15 py-0 text-[10px] text-rose-700 dark:text-rose-400"
                                                        >
                                                            Absent (No Clock-In)
                                                        </Badge>
                                                        <p class="text-[10px] font-medium text-rose-600">Shift unattended</p>
                                                    </div>
                                                </td>

                                                <!-- Selected day sales vs target -->
                                                <td v-if="canViewModule('sales')" class="px-3 py-3">
                                                    <div class="max-w-[180px] space-y-1">
                                                        <div class="flex items-center justify-between text-xs">
                                                            <span class="font-mono font-bold text-foreground">{{
                                                                formatCurrency(staff.salesForDate)
                                                            }}</span>
                                                            <span class="text-[11px] text-muted-foreground"
                                                                >/ {{ formatCurrency(staff.salesTarget) }}</span
                                                            >
                                                        </div>
                                                        <div class="h-1.5 w-full overflow-hidden rounded-full bg-muted/60">
                                                            <div
                                                                :class="[
                                                                    'h-full rounded-full transition-all duration-500',
                                                                    staff.salesForDate >= staff.salesTarget
                                                                        ? 'bg-emerald-500'
                                                                        : staff.salesForDate > 0
                                                                          ? 'bg-primary'
                                                                          : 'bg-muted-foreground/30',
                                                                ]"
                                                                :style="{
                                                                    width: `${staff.salesTarget > 0 ? Math.min(100, Math.round((staff.salesForDate / staff.salesTarget) * 100)) : 0}%`,
                                                                }"
                                                            ></div>
                                                        </div>
                                                        <div class="flex items-center justify-between text-[10px] text-muted-foreground">
                                                            <span
                                                                >{{
                                                                    staff.salesTarget > 0
                                                                        ? Math.round((staff.salesForDate / staff.salesTarget) * 100)
                                                                        : 0
                                                                }}% completed</span
                                                            >
                                                            <span v-if="staff.salesForDate < staff.salesTarget" class="font-medium text-amber-600">
                                                                {{ formatCurrency(staff.salesTarget - staff.salesForDate) }} left
                                                            </span>
                                                            <span v-else class="font-bold text-emerald-600">Goal Met!</span>
                                                        </div>
                                                    </div>
                                                </td>

                                                <!-- Orders Processed -->
                                                <td v-if="canViewModule('sales')" class="px-3 py-3 text-right">
                                                    <p class="font-mono font-bold text-foreground">{{ staff.receiptsCount }} orders</p>
                                                    <p v-if="staff.receiptsCount > 0" class="text-[11px] text-muted-foreground">
                                                        Avg: {{ formatCurrency(staff.avgOrderValue) }}
                                                    </p>
                                                    <p v-else class="text-[11px] text-muted-foreground/50">—</p>
                                                </td>
                                            </tr>
                                            <tr v-if="filteredOwnerStaff.length === 0">
                                                <td
                                                    :colspan="
                                                        (canViewModule('branches') && isMultiBranch ? 2 : 1) + 2 + (canViewModule('sales') ? 2 : 0)
                                                    "
                                                    class="py-8 text-center text-muted-foreground"
                                                >
                                                    No staff members found.
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </transition>
                </div>

                <!-- Primary KPIs: Revenue / Profit / Transactions / Stock -->
                <CollapsibleStats id="dashboard-step-kpis" grid-class="grid-cols-2 gap-3 lg:grid-cols-4">
                    <StatCard
                        compact
                        v-if="canViewModule('sales')"
                        title="Gross Revenue"
                        :value="formatCurrency(ownerKpis.sales)"
                        :change="ownerKpis.salesGrowth"
                        change-text="vs prior period"
                        :icon="TrendingUp"
                        icon-color="text-emerald-600"
                        icon-bg="bg-emerald-500/10"
                    />
                    <StatCard
                        compact
                        v-if="canViewModule('reports')"
                        title="Estimated Gross Profit"
                        :value="formatCurrency(ownerKpis.profit)"
                        :change="ownerKpis.profitGrowth"
                        change-text="~29.4% margin"
                        :icon="CircleDollarSign"
                        icon-color="text-amber-600"
                        icon-bg="bg-amber-500/10"
                    />
                    <StatCard
                        compact
                        v-if="canViewModule('sales')"
                        title="Total Transactions"
                        :value="ownerKpis.transactions"
                        sub-value="orders"
                        :change="ownerKpis.transGrowth"
                        change-text="vs prior period"
                        :icon="Receipt"
                        icon-color="text-sky-600"
                        icon-bg="bg-sky-500/10"
                    />
                    <div
                        v-if="canViewModule('expenses')"
                        role="button"
                        tabindex="0"
                        class="block h-full w-full text-left"
                        title="View expense analysis"
                        @click="expenseAnalysisOpen = true"
                        @keydown.enter="expenseAnalysisOpen = true"
                        @keydown.space.prevent="expenseAnalysisOpen = true"
                    >
                        <StatCard
                            compact
                            title="Operating Expenses"
                            :value="formatCurrency(ownerKpis.expenses)"
                            change-text="incl. payroll & utilities"
                            :icon="DollarSign"
                            icon-color="text-rose-600"
                            icon-bg="bg-rose-500/10"
                            class="h-full cursor-pointer"
                        />
                    </div>
                </CollapsibleStats>

                <!-- Secondary KPIs: Balance Sheet -->
                <CollapsibleStats id="dashboard-step-balances" grid-class="grid-cols-2 gap-2 text-xs sm:grid-cols-4 sm:gap-3">
                    <div v-if="canViewModule('customers')" class="rounded-xl border border-border/80 bg-card p-2.5 shadow-sm sm:p-4">
                        <span class="text-[10px] font-medium text-muted-foreground sm:text-xs">Customer Receivables</span>
                        <div class="mt-0.5 font-mono text-base font-bold text-amber-600 sm:mt-1 sm:text-lg">
                            {{ formatCurrency(ownerKpis.custBalance) }}
                        </div>
                        <p class="hidden text-[11px] text-muted-foreground sm:block">outstanding credit accounts</p>
                    </div>
                    <div
                        v-if="(hasModule('suppliers') && can('suppliers', 'view')) || (hasModule('purchases') && can('purchases', 'view'))"
                        class="rounded-xl border border-border/80 bg-card p-2.5 shadow-sm sm:p-4"
                    >
                        <span class="text-[10px] font-medium text-muted-foreground sm:text-xs">Supplier Payables</span>
                        <div class="mt-0.5 font-mono text-base font-bold text-rose-600 sm:mt-1 sm:text-lg">
                            {{ formatCurrency(ownerKpis.suppBalance) }}
                        </div>
                        <p class="hidden text-[11px] text-muted-foreground sm:block">due to suppliers</p>
                    </div>
                    <div v-if="canViewModule('inventory')" class="rounded-xl border border-border/80 bg-card p-2.5 shadow-sm sm:p-4">
                        <span class="text-[10px] font-medium text-muted-foreground sm:text-xs">Stock Valuation</span>
                        <div class="mt-0.5 font-mono text-base font-bold text-foreground sm:mt-1 sm:text-lg">
                            {{ formatCurrency(ownerKpis.stockValue) }}
                        </div>
                        <p class="hidden text-[11px] text-muted-foreground sm:block">at purchase cost</p>
                    </div>
                    <div v-if="canViewModule('customers')" class="rounded-xl border border-border/80 bg-card p-2.5 shadow-sm sm:p-4">
                        <span class="text-[10px] font-medium text-muted-foreground sm:text-xs">Active Customers</span>
                        <div class="mt-0.5 font-mono text-base font-bold text-primary sm:mt-1 sm:text-lg">
                            {{ ownerKpis.customers.toLocaleString() }}
                        </div>
                        <p class="hidden text-[11px] text-muted-foreground sm:block">registered accounts</p>
                    </div>
                </CollapsibleStats>

                <!-- Chart + Payment Mix -->
                <div v-if="canViewModule('sales')" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <!-- Sales Velocity Chart (2 cols) -->
                    <Card id="dashboard-step-chart" class="border-border/80 lg:col-span-2">
                        <CardHeader class="flex flex-col gap-2 p-3 pb-2 sm:flex-row sm:items-center sm:justify-between sm:gap-3 sm:p-6 sm:pb-2">
                            <div>
                                <CardTitle class="text-sm font-bold sm:text-base">Daily Sales Trend</CardTitle>
                                <CardDescription class="hidden text-xs sm:block">Recorded sales across all branches, grouped by day</CardDescription>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <div class="flex items-center gap-1">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="icon"
                                        class="size-8"
                                        aria-label="Show previous sales period"
                                        @click="shiftSalesTrend(-1)"
                                    >
                                        <ChevronLeft class="size-4" />
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="icon"
                                        class="size-8"
                                        aria-label="Show next sales period"
                                        :disabled="chartDate === chartTodayDate"
                                        @click="shiftSalesTrend(1)"
                                    >
                                        <ChevronRight class="size-4" />
                                    </Button>
                                </div>
                                <Input
                                    type="date"
                                    :value="chartDate"
                                    :max="chartTodayDate"
                                    aria-label="Select the last day in the sales chart period"
                                    class="hidden h-8 w-auto px-2 py-0 text-xs sm:block"
                                    @change="loadSalesTrend(($event.target as HTMLInputElement).value)"
                                />
                                <div class="flex items-center gap-1 rounded-lg border border-border/80 bg-muted/20 p-1 text-xs">
                                    <button
                                        v-for="days in [7, 30]"
                                        :key="days"
                                        type="button"
                                        :class="[
                                            'rounded-md px-2 py-1 font-semibold transition-colors',
                                            chartDays === days
                                                ? 'bg-primary text-primary-foreground'
                                                : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                        ]"
                                        @click="loadSalesTrend(chartDate, days)"
                                    >
                                        {{ days }} days
                                    </button>
                                </div>
                            </div>
                        </CardHeader>
                        <CardContent class="pt-4">
                            <ChartBar
                                v-if="salesTrend.length"
                                compact
                                :data="salesTrendChartData"
                                :options="salesTrendChartOptions"
                                :ariaLabel="`Daily sales bar chart from ${salesTrend[0].date} through ${salesTrend[salesTrend.length - 1].date}`"
                            />
                            <div v-else class="flex h-56 items-center justify-center text-xs text-muted-foreground">
                                No sales recorded for this period.
                            </div>
                            <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-[10px] text-muted-foreground sm:mt-4 sm:text-xs">
                                <span class="flex items-center gap-1.5">
                                    <span class="size-2.5 rounded-full bg-primary"></span>
                                    Daily sales (KES) — all branches
                                </span>
                                <span class="hidden font-medium sm:inline"
                                    >{{ salesTrend[0]?.date }} through {{ salesTrend[salesTrend.length - 1]?.date }}</span
                                >
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Payment Channels -->
                    <Card id="dashboard-step-payments" class="border-border/80">
                        <CardHeader class="pb-2">
                            <CardTitle class="text-base font-bold">Payment Channels</CardTitle>
                            <CardDescription class="text-xs">M-Pesa, Cash, Card & Credit split</CardDescription>
                        </CardHeader>
                        <CardContent class="space-y-4 pt-2">
                            <div v-for="(item, idx) in paymentMix" :key="idx" class="space-y-1.5 text-xs">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <component :is="item.icon" class="size-3.5 text-muted-foreground" />
                                        <span class="font-medium">{{ item.method }}</span>
                                    </div>
                                    <div class="text-right font-mono">
                                        <span class="font-bold">{{ formatCurrency(item.amount) }}</span>
                                        <span class="ml-1 text-muted-foreground">({{ item.percent }}%)</span>
                                    </div>
                                </div>
                                <div class="h-2 w-full overflow-hidden rounded-full bg-muted/60">
                                    <div
                                        :class="['h-full rounded-full transition-all duration-500', item.color]"
                                        :style="{ width: `${item.percent}%` }"
                                    ></div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <Card v-else-if="rolePerformanceBars.length" id="dashboard-step-chart" class="border-border/80">
                    <CardHeader>
                        <CardTitle class="flex items-center gap-2 text-base font-bold">
                            <BarChart3 class="size-4 text-primary" />
                            {{ dashboardRoleLabel }} Performance
                        </CardTitle>
                        <CardDescription class="text-xs">Summary of analytics available in your enabled modules</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <ChartBar
                            compact
                            :data="rolePerformanceChartData"
                            :options="dashboardChartOptions"
                            :ariaLabel="`${dashboardRoleLabel} performance for enabled modules`"
                        />
                    </CardContent>
                </Card>

                <!-- Multi-Branch Performance (Owner only, below management level) -->
                <Card v-if="canViewModule('branches')" id="dashboard-step-branches" class="border-border/80">
                    <CardHeader class="flex flex-row items-center justify-between pb-3">
                        <div>
                            <CardTitle class="flex items-center gap-2 text-base font-bold">
                                <Building2 class="size-4 text-sky-500" />
                                Branch Performance Tracker
                            </CardTitle>
                            <CardDescription class="text-xs">Today's revenue vs targets across all branches</CardDescription>
                        </div>
                        <Link
                            v-if="can('branches', 'edit') || can('branches', 'create')"
                            href="/branches"
                            class="text-xs font-semibold text-primary hover:underline"
                        >
                            Manage Branches
                        </Link>
                    </CardHeader>
                    <CardContent class="p-0">
                        <div class="divide-y divide-border/60 text-xs">
                            <div v-for="(branch, idx) in branchPerformance" :key="idx" class="p-4">
                                <div class="mb-2 flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <span class="font-semibold text-foreground">{{ branch.name }}</span>
                                        <Badge :variant="branch.status === 'On Track' ? 'success' : 'warning'" class="text-[10px]">{{
                                            branch.status
                                        }}</Badge>
                                    </div>
                                    <div class="text-right font-mono">
                                        <span class="font-bold">{{ formatCurrency(branch.revenue) }}</span>
                                        <span class="text-muted-foreground"> / {{ formatCurrency(branch.target) }}</span>
                                    </div>
                                </div>
                                <div class="h-1.5 w-full overflow-hidden rounded-full bg-muted/60">
                                    <div
                                        :class="[
                                            'h-full rounded-full transition-all duration-500',
                                            branch.status === 'On Track' ? 'bg-emerald-500' : 'bg-amber-500',
                                        ]"
                                        :style="{ width: `${Math.round((branch.revenue / branch.target) * 100)}%` }"
                                    ></div>
                                </div>
                                <p class="mt-1 text-[11px] text-muted-foreground">
                                    {{ branch.staff }} active staff • {{ Math.round((branch.revenue / branch.target) * 100) }}% of target reached
                                </p>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <!-- Bottom Row: Products / Low Stock / Recent Transactions -->
                <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <!-- Top Products -->
                    <Card
                        v-if="canViewModule('sales') && canViewModule('inventory') && can('products', 'view')"
                        id="dashboard-step-top-products"
                        class="border-border/80"
                    >
                        <CardHeader class="flex flex-row items-center justify-between pb-3">
                            <div>
                                <CardTitle class="text-base font-bold">Top Selling Products</CardTitle>
                                <CardDescription class="text-xs">By volume & revenue (all cashiers)</CardDescription>
                            </div>
                            <Link v-if="can('products', 'view')" href="/products" class="text-xs font-semibold text-primary hover:underline"
                                >View Catalog</Link
                            >
                        </CardHeader>
                        <CardContent class="p-0">
                            <div class="divide-y divide-border/60 text-xs">
                                <div v-for="(p, idx) in topProducts" :key="idx" class="flex items-center justify-between p-3.5 hover:bg-muted/20">
                                    <div class="max-w-[170px] truncate">
                                        <p class="truncate font-semibold text-foreground">{{ p.name }}</p>
                                        <p class="text-[11px] text-muted-foreground">{{ p.category }} • {{ p.sold }} sold</p>
                                    </div>
                                    <div class="text-right font-mono">
                                        <p class="font-bold text-foreground">{{ formatCurrency(p.revenue) }}</p>
                                        <p class="text-[11px] font-semibold text-emerald-600">+{{ formatCurrency(p.profit) }} ({{ p.margin }}%)</p>
                                    </div>
                                </div>
                                <div v-if="topProducts.length === 0" class="p-6 text-center text-xs text-muted-foreground">
                                    No top selling products recorded yet
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Low Stock -->
                    <Card v-if="canViewModule('inventory')" id="dashboard-step-low-stock" class="border-border/80">
                        <CardHeader class="flex flex-row items-center justify-between pb-3">
                            <div>
                                <CardTitle class="flex items-center gap-2 text-base font-bold">
                                    <AlertTriangle class="size-4 text-amber-500" />
                                    Low Stock Reorder
                                </CardTitle>
                                <CardDescription class="text-xs">
                                    Threshold alerts<template v-if="canViewModule('branches')"> for {{ currentBranch.name }}</template>
                                </CardDescription>
                            </div>
                            <Link v-if="canViewModule('inventory')" href="/inventory" class="text-xs font-semibold text-primary hover:underline"
                                >Stock Mgmt</Link
                            >
                        </CardHeader>
                        <CardContent class="p-0">
                            <div class="divide-y divide-border/60 text-xs">
                                <div
                                    v-for="(item, idx) in lowStockItems"
                                    :key="idx"
                                    class="flex items-center justify-between p-3.5 hover:bg-muted/20"
                                >
                                    <div>
                                        <p class="font-semibold text-foreground">{{ item.name }}</p>
                                        <p class="text-[11px] text-muted-foreground">Min stock: {{ item.min }} units</p>
                                    </div>
                                    <Badge :variant="item.status === 'Critical' ? 'destructive' : 'warning'" class="font-mono text-[10px]">
                                        {{ item.current }} Left
                                    </Badge>
                                </div>
                                <div v-if="lowStockItems.length === 0" class="p-6 text-center text-xs text-muted-foreground">
                                    No low stock items detected
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Recent Transactions (All Cashiers) -->
                    <Card v-if="canViewModule('sales')" id="dashboard-step-recent-sales" class="border-border/80">
                        <CardHeader class="flex flex-row items-center justify-between pb-3">
                            <div>
                                <CardTitle class="text-base font-bold">Recent Transactions</CardTitle>
                                <CardDescription class="text-xs">All cashiers live feed</CardDescription>
                            </div>
                            <Link href="/sales" class="text-xs font-semibold text-primary hover:underline">Sales Log</Link>
                        </CardHeader>
                        <CardContent class="p-0">
                            <div class="scrollbar-thin max-h-[308px] divide-y divide-border/60 overflow-y-auto overscroll-contain text-xs">
                                <div
                                    v-for="(sale, idx) in recentSales"
                                    :key="idx"
                                    class="flex items-center justify-between p-3.5 transition-colors hover:bg-muted/20"
                                >
                                    <div>
                                        <div class="flex items-center gap-1.5">
                                            <span class="font-mono text-[11px] font-bold text-primary">{{ sale.receipt }}</span>
                                            <span class="text-[10px] text-muted-foreground">{{ sale.time }}</span>
                                        </div>
                                        <p class="text-muted-foreground">{{ sale.customer }} • {{ sale.cashier }} • {{ sale.method }}</p>
                                    </div>
                                    <div class="text-right">
                                        <p class="font-mono font-bold text-foreground">{{ formatCurrency(sale.amount) }}</p>
                                        <Badge :variant="sale.status === 'Completed' ? 'success' : 'destructive'" class="py-0 text-[10px]">
                                            {{ sale.status }}
                                        </Badge>
                                    </div>
                                </div>
                                <div v-if="recentSales.length === 0" class="p-6 text-center text-xs text-muted-foreground">
                                    No recent transactions found
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
            <!-- ═══════════════════════════════════════════════════════ -->
            <!-- END OWNER / MANAGEMENT DASHBOARD                        -->
            <!-- ═══════════════════════════════════════════════════════ -->

            <!-- ═══════════════════════════════════════════════════════ -->
            <!-- OTHER ROLE DASHBOARD                                     -->
            <!-- ═══════════════════════════════════════════════════════ -->
            <div v-else class="space-y-6">
                <div id="role-dashboard-step-header" class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <h2 class="flex items-center gap-2 text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                            <span class="max-w-[220px] truncate sm:max-w-none">{{ dashboardRoleLabel }} Dashboard</span>
                            <Badge v-if="canViewModule('branches')" variant="outline" class="shrink-0 font-mono text-xs">{{
                                currentBranch.code
                            }}</Badge>
                        </h2>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            Operational overview for {{ dashboardRoleLabel.toLowerCase() }} responsibilities<template
                                v-if="canViewModule('branches')"
                            >
                                across {{ currentBranch.name }}</template
                            >.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <Link v-if="canAccessPosQuickAction" href="/pos">
                            <Button size="sm" class="h-9 gap-1.5 bg-emerald-600 text-xs font-bold text-white shadow-sm hover:bg-emerald-700">
                                <Zap class="size-3.5" />
                                <span>Open POS Register</span>
                            </Button>
                        </Link>
                    </div>
                </div>

                <CollapsibleStats grid-class="grid-cols-2 gap-3 xl:grid-cols-4">
                    <StatCard
                        v-for="card in roleInsightCards"
                        compact
                        :key="card.title"
                        :title="card.title"
                        :value="card.value"
                        :change-text="card.changeText"
                        :icon="card.icon"
                    />
                    <div
                        v-if="roleInsightCards.length === 0"
                        class="col-span-full rounded-xl border border-border/80 bg-card p-5 text-sm text-muted-foreground shadow-sm"
                    >
                        No dashboard summaries are available for your current permissions.
                    </div>
                </CollapsibleStats>

                <Card v-if="canViewModule('sales')" class="border-border/80">
                    <CardHeader class="flex flex-col gap-3 pb-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <CardTitle class="text-base font-bold">Daily Sales History</CardTitle>
                            <CardDescription class="text-xs">Recorded sales across the selected period</CardDescription>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <div class="flex items-center gap-1">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    class="size-8"
                                    aria-label="Show previous sales period"
                                    @click="shiftSalesTrend(-1)"
                                >
                                    <ChevronLeft class="size-4" />
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    class="size-8"
                                    aria-label="Show next sales period"
                                    :disabled="chartDate === chartTodayDate"
                                    @click="shiftSalesTrend(1)"
                                >
                                    <ChevronRight class="size-4" />
                                </Button>
                            </div>
                            <Input
                                type="date"
                                :value="chartDate"
                                :max="chartTodayDate"
                                aria-label="Select the last day in the sales history chart"
                                class="h-8 w-auto px-2 py-0 text-xs"
                                @change="loadSalesTrend(($event.target as HTMLInputElement).value)"
                            />
                            <div class="flex items-center gap-1 rounded-lg border border-border/80 bg-muted/20 p-1 text-xs">
                                <button
                                    v-for="days in [7, 30]"
                                    :key="days"
                                    type="button"
                                    :class="[
                                        'rounded-md px-2 py-1 font-semibold transition-colors',
                                        chartDays === days
                                            ? 'bg-primary text-primary-foreground'
                                            : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                    ]"
                                    @click="loadSalesTrend(chartDate, days)"
                                >
                                    {{ days }} days
                                </button>
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent class="pt-4">
                        <ChartBar
                            v-if="salesTrend.length"
                            compact
                            :data="salesTrendChartData"
                            :options="salesTrendChartOptions"
                            :ariaLabel="`Daily sales bar chart from ${salesTrend[0].date} through ${salesTrend[salesTrend.length - 1].date}`"
                        />
                        <div v-else class="flex h-56 items-center justify-center text-xs text-muted-foreground">
                            No sales recorded for this period.
                        </div>
                        <div class="mt-4 flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                            <span class="flex items-center gap-1.5">
                                <span class="size-2.5 rounded-full bg-primary"></span>
                                Daily sales — all branches
                            </span>
                            <span class="font-medium">{{ salesTrend[0]?.date }} through {{ salesTrend[salesTrend.length - 1]?.date }}</span>
                        </div>
                    </CardContent>
                </Card>

                <div class="grid gap-6" :class="canViewModule('sales') ? 'xl:grid-cols-[1.5fr_1fr]' : 'xl:grid-cols-1'">
                    <Card class="border-border/80">
                        <CardHeader class="flex flex-col gap-3 pb-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <CardTitle class="flex items-center gap-2 text-base font-bold">
                                    <BarChart3 class="size-4 text-primary" />
                                    {{ dashboardRoleLabel }} Performance
                                </CardTitle>
                                <CardDescription class="text-xs">Performance overview for {{ ownerTimeFilter.toLowerCase() }}</CardDescription>
                            </div>
                            <div class="flex items-center gap-1 self-start rounded-lg border border-border/80 bg-muted/20 p-1 text-xs sm:self-auto">
                                <button
                                    v-for="period in ['Today', '7 Days', '30 Days']"
                                    :key="period"
                                    type="button"
                                    :class="[
                                        'rounded-md px-2.5 py-1 font-semibold transition-colors',
                                        ownerTimeFilter === period
                                            ? 'bg-primary text-primary-foreground'
                                            : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                    ]"
                                    @click="ownerTimeFilter = period as 'Today' | '7 Days' | '30 Days'"
                                >
                                    {{ period }}
                                </button>
                            </div>
                        </CardHeader>
                        <CardContent>
                            <ChartBar
                                v-if="rolePerformanceBars.length"
                                compact
                                :data="rolePerformanceChartData"
                                :options="dashboardChartOptions"
                                :ariaLabel="`${dashboardRoleLabel} performance bar chart`"
                            />
                            <div v-else class="flex h-56 items-center justify-center text-sm text-muted-foreground">
                                No performance metrics are available for your permissions.
                            </div>
                        </CardContent>
                    </Card>

                    <Card v-if="canViewModule('sales')" class="border-border/80">
                        <CardHeader class="pb-3">
                            <CardTitle class="text-base font-bold">Payment Channels</CardTitle>
                            <CardDescription class="text-xs">Payment mix for the current dashboard data</CardDescription>
                        </CardHeader>
                        <CardContent class="space-y-4 pt-2">
                            <div v-for="(item, idx) in paymentMix" :key="idx" class="space-y-1.5 text-xs">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="flex min-w-0 items-center gap-2">
                                        <component :is="item.icon" class="size-3.5 shrink-0 text-muted-foreground" />
                                        <span class="truncate font-medium">{{ item.method }}</span>
                                    </div>
                                    <div class="shrink-0 text-right font-mono">
                                        <span class="font-bold">{{ formatCurrency(item.amount) }}</span>
                                        <span class="ml-1 text-muted-foreground">({{ item.percent }}%)</span>
                                    </div>
                                </div>
                                <div
                                    class="h-2 w-full overflow-hidden rounded-full bg-muted/60"
                                    role="progressbar"
                                    :aria-valuenow="item.percent"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                    :aria-label="`${item.method} payment share`"
                                >
                                    <div
                                        :class="['h-full rounded-full transition-all duration-500', item.color]"
                                        :style="{ width: `${item.percent}%` }"
                                    ></div>
                                </div>
                            </div>
                            <p v-if="paymentMix.every((item) => item.amount === 0)" class="text-center text-xs text-muted-foreground">
                                No payment data is available for this period.
                            </p>
                        </CardContent>
                    </Card>
                </div>
            </div>
            <!-- ═══════════════════════════════════════════════════════ -->
            <!-- END OTHER ROLE DASHBOARD                                 -->
            <!-- ═══════════════════════════════════════════════════════ -->
            <Dialog :open="expenseAnalysisOpen" @update:open="(value) => (expenseAnalysisOpen = value)">
                <DialogContent class="w-[94vw] max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Operating Expense Analysis</DialogTitle>
                        <DialogDescription>Expense totals by category for the last 30 days.</DialogDescription>
                    </DialogHeader>

                    <div class="space-y-3">
                        <div class="flex items-center justify-between rounded-lg bg-muted/40 px-3 py-2 text-sm">
                            <span class="font-medium text-muted-foreground">Total expenses</span>
                            <span class="font-mono font-bold text-foreground">{{ formatCurrency(expenseAnalysisTotal) }}</span>
                        </div>
                        <div v-if="expenseAnalysis?.length" class="divide-y divide-border/60 rounded-lg border border-border/70">
                            <div
                                v-for="item in expenseAnalysis"
                                :key="item.category"
                                class="flex items-center justify-between gap-4 px-3 py-2.5 text-xs"
                            >
                                <span class="font-medium text-foreground">{{ item.category }}</span>
                                <span class="text-right font-mono text-muted-foreground">
                                    {{ formatCurrency(item.total) }} · {{ item.count }} {{ item.count === 1 ? 'entry' : 'entries' }}
                                </span>
                            </div>
                        </div>
                        <p v-else class="rounded-lg border border-dashed border-border p-5 text-center text-xs text-muted-foreground">
                            No expenses recorded in the last 30 days.
                        </p>
                    </div>

                    <DialogFooter>
                        <Button variant="outline" size="sm" @click="expenseAnalysisOpen = false">Close</Button>
                        <Link href="/expenses">
                            <Button size="sm">View All Expenses</Button>
                        </Link>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>

        <!-- Interactive Dashboard Guide Overlay with Text Bubbles -->
        <DashboardGuideOverlay
            v-if="isDemo"
            v-model:open="guideOverlayOpen"
            v-model:current-step="guideCurrentStep"
            :is-cashier="isCashier"
            @action="handleGuideAction"
        />
    </AppLayout>
</template>

<style scoped>
.fade-slide-enter-active,
.fade-slide-leave-active {
    transition:
        opacity 0.2s ease,
        transform 0.2s ease;
}
.fade-slide-enter-from,
.fade-slide-leave-to {
    opacity: 0;
    transform: translateY(-6px);
}

.collapse-enter-active,
.collapse-leave-active {
    transition: all 0.25s ease-out;
    max-height: 800px;
    opacity: 1;
    overflow: hidden;
}
.collapse-enter-from,
.collapse-leave-to {
    max-height: 0px;
    opacity: 0;
    overflow: hidden;
}
</style>
