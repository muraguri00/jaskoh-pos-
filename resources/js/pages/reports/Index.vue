<script setup lang="ts">
import ReportsGuideOverlay from '@/components/reports/ReportsGuideOverlay.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import ChartBar from '@/components/ui/chart/ChartBar.vue';
import ChartLine from '@/components/ui/chart/ChartLine.vue';
import ChartPie from '@/components/ui/chart/ChartPie.vue';
import StatCard from '@/components/ui/StatCard.vue';
import StatsToggle from '@/components/ui/StatsToggle.vue';
import { formatCurrency } from '@/composables/useCurrency';
import { useTenant } from '@/composables/useTenant';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { useMediaQuery } from '@vueuse/core';
import type { ChartData, ChartOptions } from 'chart.js';
import {
    ArrowLeft,
    ArrowRight,
    BarChart3,
    ChevronLeft,
    ChevronRight,
    CircleDollarSign,
    Compass,
    Download,
    FileSpreadsheet,
    PieChart,
    TrendingUp,
} from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';

const isMobile = useMediaQuery('(max-width: 768px)');
const showStats = ref(false);

const props = defineProps<{
    pnl?: {
        grossSales: number;
        refunds: number;
        revenue: number;
        cogs: number;
        grossProfit: number;
        operatingExpenses: number;
        netProfit: number;
        margin: number;
    };
    categoryBreakdown?: Array<{
        name: string;
        sales: number;
        margin: number;
    }>;
    salesTrend?: Array<{
        date: string;
        label: string;
        sales: number;
        transactions: number;
    }>;
    cashierPerformance?: Array<{
        cashier: string;
        shift: string;
        tickets: number;
        volume: number;
        avgTicket: number;
    }>;
    currentRange?: string;
    branches?: Array<{ id: number | string; name: string }>;
    currentBranchId?: string;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Reports & P&L', href: '/reports' },
];

const { currentTenant, isDemo } = useTenant();
const { success, info } = useToast();
const formatAmount = (amount: number) => formatCurrency(amount, currentTenant.value.currency);

const selectedRange = ref(props.currentRange || 'month');
const selectedBranchId = ref(props.currentBranchId || '');

watch(
    () => props.currentRange,
    (range) => {
        if (range) selectedRange.value = range;
    },
);
watch(
    () => props.currentBranchId,
    (branchId) => {
        selectedBranchId.value = branchId || '';
    },
);

const pnl = computed(
    () =>
        props.pnl ?? {
            grossSales: 0,
            refunds: 0,
            revenue: 0,
            cogs: 0,
            grossProfit: 0,
            operatingExpenses: 0,
            netProfit: 0,
            margin: 0,
        },
);

const categoryBreakdown = computed(() => props.categoryBreakdown ?? []);
const cashierPerformance = computed(() => props.cashierPerformance ?? []);
const salesTrend = computed(() => props.salesTrend ?? []);
const chartColors = ['#4f46e5', '#059669', '#0284c7', '#d97706', '#7c3aed', '#db2777', '#0891b2'];
const categorySlices = computed(() => {
    const total = categoryBreakdown.value.reduce((sum, category) => sum + category.sales, 0);

    return categoryBreakdown.value.map((category, index) => {
        const share = total > 0 ? (category.sales / total) * 100 : 0;
        return {
            ...category,
            color: chartColors[index % chartColors.length],
            share,
        };
    });
});
const salesTrendMax = computed(() => Math.max(0, ...salesTrend.value.map((day) => day.sales)));
const summaryChartMode = ref<'financial' | 'trend'>('financial');
const financialChartData = computed<ChartData<'bar'>>(() => ({
    labels: ['Gross sales', 'Net revenue', 'COGS', 'Expenses', 'Net profit'],
    datasets: [
        {
            label: 'Amount',
            data: [pnl.value.grossSales, pnl.value.revenue, pnl.value.cogs, pnl.value.operatingExpenses, pnl.value.netProfit],
            backgroundColor: ['#4f46e5', '#059669', '#0284c7', '#d97706', pnl.value.netProfit < 0 ? '#e11d48' : '#7c3aed'],
            borderRadius: 5,
        },
    ],
}));
const salesTrendLineData = computed<ChartData<'line'>>(() => ({
    labels: salesTrend.value.map((day) => day.label),
    datasets: [
        {
            label: 'Daily sales',
            data: salesTrend.value.map((day) => day.sales),
            backgroundColor: 'rgba(79, 70, 229, 0.15)',
            borderColor: '#4f46e5',
            borderWidth: 2,
            fill: true,
            tension: 0.3,
            pointRadius: 3,
        },
    ],
}));
const categoryChartData = computed<ChartData<'pie'>>(() => ({
    labels: categorySlices.value.map((slice) => slice.name),
    datasets: [
        {
            data: categorySlices.value.map((slice) => slice.sales),
            backgroundColor: categorySlices.value.map((slice) => slice.color),
            borderColor: '#ffffff',
            borderWidth: 2,
        },
    ],
}));
const financialChartOptions: ChartOptions<'bar'> = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { display: false },
        tooltip: { callbacks: { label: (context) => formatAmount(Number(context.raw)) } },
    },
    scales: {
        x: { grid: { display: false } },
        y: {
            beginAtZero: true,
            ticks: { callback: (value) => formatAmount(Number(value)) },
        },
    },
};
const salesTrendLineOptions: ChartOptions<'line'> = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { display: false },
        tooltip: {
            callbacks: {
                label: (context) => {
                    const day = salesTrend.value[context.dataIndex];
                    return `${formatAmount(Number(context.raw))}${day ? ` · ${day.transactions} transactions` : ''}`;
                },
            },
        },
    },
    scales: {
        x: { grid: { display: false }, ticks: { maxTicksLimit: 12 } },
        y: {
            beginAtZero: true,
            ticks: { callback: (value) => formatAmount(Number(value)) },
        },
    },
    elements: { line: { tension: 0.3 }, point: { radius: 3, hoverRadius: 5 } },
};
const categoryChartOptions = computed<ChartOptions<'pie'>>(() => ({
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { position: isMobile.value ? 'bottom' : 'right', labels: { boxWidth: 12, padding: 12 } },
        tooltip: { callbacks: { label: (context) => `${context.label}: ${formatAmount(Number(context.raw))}` } },
    },
}));
const showNextSalesChart = () => {
    summaryChartMode.value = summaryChartMode.value === 'financial' ? 'trend' : 'financial';
};
const reportTabs = [
    { id: 'summary', label: 'Summary' },
    { id: 'pnl', label: 'Profit & Loss' },
    { id: 'categories', label: 'Category Sales' },
    { id: 'cashiers', label: 'Cashier Performance' },
] as const;

const handleReportTabKeydown = (event: KeyboardEvent) => {
    const currentIndex = reportTabs.findIndex((tab) => tab.id === activeTab.value);
    let nextIndex: number | undefined;

    if (event.key === 'ArrowRight') nextIndex = (currentIndex + 1) % reportTabs.length;
    if (event.key === 'ArrowLeft') nextIndex = (currentIndex - 1 + reportTabs.length) % reportTabs.length;
    if (event.key === 'Home') nextIndex = 0;
    if (event.key === 'End') nextIndex = reportTabs.length - 1;
    if (nextIndex === undefined) return;

    event.preventDefault();
    activeTab.value = reportTabs[nextIndex].id;
    nextTick(() => document.getElementById(`reports-tab-${activeTab.value}`)?.focus());
};

const updateFilters = (range = selectedRange.value, branchId = selectedBranchId.value) => {
    selectedRange.value = range;
    selectedBranchId.value = branchId;
    router.get('/reports', { range, branch_id: branchId || undefined }, { preserveState: true, preserveScroll: true, replace: true });
};
const switchRange = (range: string) => updateFilters(range);
const switchBranch = (event: Event) => {
    updateFilters(selectedRange.value, (event.target as HTMLSelectElement).value);
};

const handleExportPDF = () => {
    activeTab.value = 'pnl';
    info('Generating Report', 'Exporting Profit & Loss PDF statement...');
    setTimeout(() => {
        window.print();
        success('Print Dialog Opened', 'Report statement ready.');
    }, 500);
};

const handleExportCSV = () => {
    info('Generating CSV', 'Preparing report summary and breakdown data...');
    const rows = [
        ['Report', 'Business Reports & P&L'],
        ['Period', selectedRange.value],
        ['Branch', props.branches?.find((branch) => String(branch.id) === selectedBranchId.value)?.name ?? 'All branches'],
        [],
        ['Profit & Loss', 'Amount'],
        ['Gross Sales', pnl.value.grossSales],
        ['Customer Refunds', pnl.value.refunds],
        ['Net Sales Revenue', pnl.value.revenue],
        ['Cost of Goods Sold', pnl.value.cogs],
        ['Gross Profit', pnl.value.grossProfit],
        ['Operating Expenses', pnl.value.operatingExpenses],
        ['Net Profit', pnl.value.netProfit],
        ['Gross Margin', `${pnl.value.margin}%`],
        [],
        ['Daily Sales Trend', 'Date', 'Sales', 'Transactions'],
        ...salesTrend.value.map((day) => [day.date, day.label, day.sales, day.transactions]),
        [],
        ['Category', 'Gross Sales', 'Gross Margin'],
        ...categoryBreakdown.value.map((category) => [category.name, category.sales, `${category.margin}%`]),
        [],
        ['Cashier', 'Receipts', 'Sales Volume', 'Average Ticket'],
        ...cashierPerformance.value.map((cashier) => [cashier.cashier, cashier.tickets, cashier.volume, cashier.avgTicket]),
    ];
    const escapeCsvCell = (value: unknown) => {
        const safeValue = String(value ?? '').replace(/^[=+\-@]/, "'$&");
        return `"${safeValue.replace(/"/g, '""')}"`;
    };
    const csvContent = rows.map((row) => row.map(escapeCsvCell).join(',')).join('\r\n');
    const blob = new Blob(['\uFEFF', csvContent], { type: 'text/csv;charset=utf-8' });
    const objectUrl = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.setAttribute('href', objectUrl);
    link.setAttribute('download', `report-${selectedRange.value}.csv`);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    window.setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
    success('CSV Exported', 'Downloaded report summary and breakdowns.');
};

// --- Mobile Non-Auto Carousel State ---
const kpiCardsRef = ref<HTMLElement | null>(null);
const activeKpiIdx = ref(0);

const handleKpiScroll = () => {
    if (!kpiCardsRef.value) return;
    const el = kpiCardsRef.value;
    const cardWidth = el.scrollWidth / 5;
    if (cardWidth > 0) {
        activeKpiIdx.value = Math.min(4, Math.max(0, Math.round(el.scrollLeft / cardWidth)));
    }
};

const scrollToKpi = (index: number) => {
    if (!kpiCardsRef.value) return;
    const el = kpiCardsRef.value;
    const children = el.children;
    if (children[index]) {
        (children[index] as HTMLElement).scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
        activeKpiIdx.value = index;
    }
};

const chartCardsRef = ref<HTMLElement | null>(null);
const activeChartIdx = ref(0);

const handleChartScroll = () => {
    if (!chartCardsRef.value) return;
    const el = chartCardsRef.value;
    const cardWidth = el.clientWidth;
    if (cardWidth > 0) {
        activeChartIdx.value = Math.min(1, Math.max(0, Math.round(el.scrollLeft / cardWidth)));
    }
};

const scrollToChart = (index: number) => {
    if (!chartCardsRef.value) return;
    const el = chartCardsRef.value;
    const children = el.children;
    if (children[index]) {
        (children[index] as HTMLElement).scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
        activeChartIdx.value = index;
    }
};

// --- Page Guide Overlay State ---
const guideOverlayOpen = ref(false);
const guideCurrentStep = ref(0);
const activeTab = ref<'summary' | 'pnl' | 'categories' | 'cashiers'>('summary');

watch([guideOverlayOpen, guideCurrentStep], ([isOpen, step]) => {
    if (!isOpen) return;

    activeTab.value = step === 6 ? 'categories' : step === 7 ? 'cashiers' : step === 5 ? 'pnl' : 'summary';
});

const openGuide = (step = 0) => {
    if (!isDemo.value) return;
    guideCurrentStep.value = step;
    guideOverlayOpen.value = true;
};

const handleGuideAction = (actionType: string) => {
    if (actionType === 'start-walkthrough') {
        guideCurrentStep.value = 1;
    } else if (actionType === 'filter-month') {
        switchRange('month');
    } else if (actionType === 'export-csv') {
        handleExportCSV();
    } else if (actionType === 'print-statement') {
        handleExportPDF();
    }
};
</script>

<template>
    <Head title="Business Reports & P&L" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="w-full min-w-0 max-w-full space-y-6 overflow-x-hidden px-3.5 py-4 pb-24 sm:px-6 sm:py-6 md:pb-8 lg:py-8">
            <!-- Header -->
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-2xl font-bold text-foreground">Financial & Operational Analytics</h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">Profit & Loss (P&L), category performance, cashier auditing, and tax reports.</p>
                </div>

                <div class="flex max-w-full flex-wrap items-center gap-2">
                    <StatsToggle v-model="showStats" />
                    <Button
                        v-if="isDemo"
                        id="reports-tour-guide-btn"
                        variant="outline"
                        size="sm"
                        class="hidden h-8 shrink-0 gap-1.5 border-primary/30 px-2.5 text-[11px] font-semibold text-primary hover:bg-primary/5 sm:inline-flex sm:h-9 sm:px-3 sm:text-xs"
                        @click="openGuide(0)"
                        title="Page Guide"
                    >
                        <Compass class="size-3.5" />
                        <span class="hidden sm:inline">Page Guide</span>
                    </Button>

                    <div
                        id="reports-tour-date-filter"
                        class="scrollbar-none flex max-w-full shrink-0 touch-pan-x overflow-x-auto rounded-lg border border-border bg-card p-0.5 text-xs font-medium"
                    >
                        <button
                            type="button"
                            :class="[
                                'shrink-0 whitespace-nowrap rounded-md px-2.5 py-1 transition-colors',
                                selectedRange === 'quarter'
                                    ? 'bg-primary text-primary-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground',
                            ]"
                            @click="switchRange('quarter')"
                        >
                            This Quarter
                        </button>
                        <button
                            type="button"
                            :class="[
                                'shrink-0 whitespace-nowrap rounded-md px-2.5 py-1 transition-colors',
                                selectedRange === 'today'
                                    ? 'bg-primary text-primary-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground',
                            ]"
                            @click="switchRange('today')"
                        >
                            Today
                        </button>
                        <button
                            type="button"
                            :class="[
                                'shrink-0 whitespace-nowrap rounded-md px-2.5 py-1 transition-colors',
                                selectedRange === 'week'
                                    ? 'bg-primary text-primary-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground',
                            ]"
                            @click="switchRange('week')"
                        >
                            7 Days
                        </button>
                        <button
                            type="button"
                            :class="[
                                'shrink-0 whitespace-nowrap rounded-md px-2.5 py-1 transition-colors',
                                selectedRange === 'month'
                                    ? 'bg-primary text-primary-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground',
                            ]"
                            @click="switchRange('month')"
                        >
                            This Month
                        </button>
                        <button
                            type="button"
                            :class="[
                                'shrink-0 whitespace-nowrap rounded-md px-2.5 py-1 transition-colors',
                                selectedRange === 'year'
                                    ? 'bg-primary text-primary-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground',
                            ]"
                            @click="switchRange('year')"
                        >
                            This Year
                        </button>
                    </div>

                    <select
                        :value="selectedBranchId"
                        aria-label="Filter reports by branch"
                        class="h-9 max-w-full rounded-md border border-input bg-background px-2.5 text-xs text-foreground"
                        @change="switchBranch"
                    >
                        <option value="">All branches</option>
                        <option v-for="branch in props.branches ?? []" :key="branch.id" :value="String(branch.id)">{{ branch.name }}</option>
                    </select>

                    <Button
                        id="reports-tour-export-csv"
                        variant="outline"
                        size="sm"
                        class="h-8 shrink-0 gap-1.5 px-2.5 text-[11px] sm:h-9 sm:px-3 sm:text-xs"
                        @click="handleExportCSV"
                        title="Export Excel / CSV"
                    >
                        <FileSpreadsheet class="size-3.5" />
                        <span class="hidden sm:inline">Export Excel / CSV</span>
                    </Button>
                    <Button
                        id="reports-tour-print-pdf"
                        size="sm"
                        class="h-8 shrink-0 gap-1.5 bg-primary px-2.5 text-[11px] sm:h-9 sm:px-3 sm:text-xs"
                        @click="handleExportPDF"
                        title="Print Statement"
                    >
                        <Download class="size-3.5" />
                        <span class="hidden sm:inline">Print Statement</span>
                    </Button>
                </div>
            </div>

            <div
                role="tablist"
                aria-label="Report sections"
                class="scrollbar-none flex max-w-full touch-pan-x flex-nowrap gap-1.5 overflow-x-auto overscroll-x-contain border-b border-border pb-2 sm:flex-wrap sm:gap-2 sm:pb-3"
            >
                <Button
                    v-for="tab in reportTabs"
                    :key="tab.id"
                    :id="`reports-tab-${tab.id}`"
                    role="tab"
                    :aria-selected="activeTab === tab.id"
                    :tabindex="activeTab === tab.id ? 0 : -1"
                    :aria-controls="`reports-panel-${tab.id}`"
                    :variant="activeTab === tab.id ? 'default' : 'outline'"
                    size="sm"
                    class="shrink-0 px-2.5 py-1 text-[11px] sm:px-3 sm:py-1.5 sm:text-xs"
                    @click="activeTab = tab.id"
                    @keydown="handleReportTabKeydown"
                >
                    {{ tab.label }}
                </Button>
            </div>

            <!-- P&L Summary Cards -->
            <div v-if="activeTab === 'summary'" id="reports-panel-summary" role="tabpanel" aria-labelledby="reports-tab-summary" class="space-y-4">
                <div v-show="isMobile ? showStats : true" class="space-y-1.5">
                    <div
                        id="reports-tour-kpis"
                        ref="kpiCardsRef"
                        class="scrollbar-none -mx-3.5 flex touch-pan-x snap-x snap-mandatory gap-3 overflow-x-auto px-3.5 pb-1 sm:mx-0 sm:grid sm:snap-none sm:grid-cols-2 sm:overflow-visible sm:px-0 lg:grid-cols-5"
                        @scroll="handleKpiScroll"
                    >
                        <div class="w-[82vw] shrink-0 snap-center sm:w-auto sm:shrink">
                            <StatCard
                                title="Net Sales Revenue"
                                :value="formatAmount(pnl.revenue)"
                                change-text="top-line revenue"
                                :icon="TrendingUp"
                                icon-color="text-emerald-600"
                            />
                        </div>
                        <div class="w-[82vw] shrink-0 snap-center sm:w-auto sm:shrink">
                            <StatCard
                                title="Cost of Goods Sold (COGS)"
                                :value="formatAmount(pnl.cogs)"
                                change-text="inventory procurement"
                                :icon="CircleDollarSign"
                                icon-color="text-muted-foreground"
                            />
                        </div>
                        <div class="w-[82vw] shrink-0 snap-center sm:w-auto sm:shrink">
                            <StatCard
                                title="Gross Profit"
                                :value="formatAmount(pnl.grossProfit)"
                                :change-text="`margin ~${pnl.margin}%`"
                                :icon="PieChart"
                                icon-color="text-primary"
                            />
                        </div>
                        <div class="w-[82vw] shrink-0 snap-center sm:w-auto sm:shrink">
                            <StatCard
                                title="Operating Expenses"
                                :value="formatAmount(pnl.operatingExpenses)"
                                change-text="rent, utilities, overheads"
                                :icon="CircleDollarSign"
                                icon-color="text-rose-600"
                            />
                        </div>
                        <div class="w-[82vw] shrink-0 snap-center sm:w-auto sm:shrink">
                            <StatCard
                                title="Net Profit (EBITDA)"
                                :value="formatAmount(pnl.netProfit)"
                                :change-text="pnl.netProfit >= 0 ? 'profitable period' : 'operating loss'"
                                :icon="BarChart3"
                                :icon-color="pnl.netProfit >= 0 ? 'text-emerald-600' : 'text-rose-600'"
                                :icon-bg="pnl.netProfit >= 0 ? 'bg-emerald-500/10' : 'bg-rose-500/10'"
                            />
                        </div>
                    </div>

                    <!-- Mobile Carousel Indicator Dots for KPIs -->
                    <div v-if="showStats" class="flex items-center justify-center gap-1.5 pb-1 pt-0.5 sm:hidden">
                        <button
                            v-for="i in 5"
                            :key="i"
                            type="button"
                            class="h-1.5 rounded-full transition-all"
                            :class="activeKpiIdx === i - 1 ? 'w-5 bg-primary' : 'w-1.5 bg-muted-foreground/30'"
                            @click="scrollToKpi(i - 1)"
                            :aria-label="`Go to KPI card ${i}`"
                        />
                    </div>
                </div>

                <!-- Mobile Chart Carousel Indicators & Switcher -->
                <div class="flex items-center justify-between px-1 text-xs text-muted-foreground sm:hidden">
                    <div class="flex items-center gap-1.5">
                        <span class="text-[11px] font-medium">Chart Cards:</span>
                        <button
                            v-for="idx in 2"
                            :key="idx"
                            type="button"
                            class="h-1.5 rounded-full transition-all"
                            :class="activeChartIdx === idx - 1 ? 'w-5 bg-primary' : 'w-1.5 bg-muted-foreground/30'"
                            @click="scrollToChart(idx - 1)"
                            :aria-label="`Go to Chart card ${idx}`"
                        />
                    </div>
                    <div class="flex items-center gap-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-6 gap-0.5 px-1.5 text-[11px] text-muted-foreground hover:text-foreground"
                            :disabled="activeChartIdx === 0"
                            @click="scrollToChart(0)"
                        >
                            <ChevronLeft class="size-3" />
                            <span>Financial</span>
                        </Button>
                        <span class="text-border">|</span>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-6 gap-0.5 px-1.5 text-[11px] text-muted-foreground hover:text-foreground"
                            :disabled="activeChartIdx === 1"
                            @click="scrollToChart(1)"
                        >
                            <span>Categories</span>
                            <ChevronRight class="size-3" />
                        </Button>
                    </div>
                </div>

                <div
                    ref="chartCardsRef"
                    class="scrollbar-none flex touch-pan-x snap-x snap-mandatory gap-4 overflow-x-auto pb-2 sm:grid sm:snap-none sm:grid-cols-1 sm:overflow-visible sm:pb-0 xl:grid-cols-2"
                    @scroll="handleChartScroll"
                >
                    <Card class="w-full min-w-0 shrink-0 snap-center overflow-hidden border-border/80 sm:w-auto sm:shrink">
                        <CardHeader class="flex flex-col gap-2 pb-2 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <CardTitle class="flex items-center gap-2 text-base font-bold">
                                    <BarChart3 v-if="summaryChartMode === 'financial'" class="size-4 text-primary" />
                                    <TrendingUp v-else class="size-4 text-primary" />
                                    {{ summaryChartMode === 'financial' ? 'Financial Overview' : 'Daily Sales Trend' }}
                                </CardTitle>
                                <CardDescription class="text-xs">
                                    {{
                                        summaryChartMode === 'financial'
                                            ? 'Compare sales, costs, and profit for the selected period'
                                            : 'Completed sales for each day in the selected period'
                                    }}
                                </CardDescription>
                            </div>
                            <div class="flex shrink-0 items-center gap-2 self-end sm:self-auto">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    class="size-8"
                                    :aria-label="`Show ${summaryChartMode === 'financial' ? 'daily sales trend' : 'financial overview'}`"
                                    @click="showNextSalesChart"
                                >
                                    <ArrowLeft class="size-4" />
                                </Button>
                                <span class="min-w-14 text-center text-xs font-medium text-muted-foreground" aria-live="polite">
                                    {{ summaryChartMode === 'financial' ? '1 of 2' : '2 of 2' }}
                                </span>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    class="size-8"
                                    :aria-label="`Show ${summaryChartMode === 'financial' ? 'daily sales trend' : 'financial overview'}`"
                                    @click="showNextSalesChart"
                                >
                                    <ArrowRight class="size-4" />
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent class="touch-pan-y">
                            <ChartBar
                                v-if="summaryChartMode === 'financial'"
                                :data="financialChartData"
                                :options="financialChartOptions"
                                ariaLabel="Bar chart comparing gross sales, net revenue, cost of goods sold, expenses, and net profit"
                            />
                            <ChartLine
                                v-else-if="salesTrend.length"
                                :data="salesTrendLineData"
                                :options="salesTrendLineOptions"
                                :ariaLabel="`Line chart showing daily sales from ${salesTrend[0].date} to ${salesTrend[salesTrend.length - 1].date}`"
                            />
                            <div v-else class="flex h-56 items-center justify-center text-xs text-muted-foreground">
                                No sales trend data for this period.
                            </div>
                            <div
                                v-if="summaryChartMode === 'trend' && salesTrend.length"
                                class="mt-2 flex justify-between text-[11px] text-muted-foreground"
                            >
                                <span>{{ salesTrend[0].label }}</span>
                                <span>{{ formatAmount(salesTrendMax) }} peak daily sales</span>
                                <span>{{ salesTrend[salesTrend.length - 1].label }}</span>
                            </div>
                        </CardContent>
                    </Card>
                    <Card class="w-full min-w-0 shrink-0 snap-center overflow-hidden border-border/80 sm:w-auto sm:shrink">
                        <CardHeader class="pb-3">
                            <CardTitle class="flex items-center gap-2 text-base font-bold">
                                <PieChart class="size-4 text-primary" />
                                Sales by Category
                            </CardTitle>
                            <CardDescription class="text-xs">Share of sales across categories in this report</CardDescription>
                        </CardHeader>
                        <CardContent class="touch-pan-y">
                            <div v-if="categorySlices.length">
                                <ChartPie
                                    :data="categoryChartData"
                                    :options="categoryChartOptions"
                                    :ariaLabel="`Category sales distribution: ${categorySlices.map((slice) => `${slice.name} ${Math.round(slice.share)}%`).join(', ')}`"
                                />
                            </div>
                            <div v-else class="flex h-56 items-center justify-center text-xs text-muted-foreground">
                                No category sales recorded for this period.
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>

            <!-- Profit & Loss Statement Table Component -->
            <Card
                v-if="activeTab === 'pnl'"
                id="reports-panel-pnl"
                role="tabpanel"
                aria-labelledby="reports-tab-pnl"
                class="min-w-0 overflow-hidden border-border/80"
            >
                <CardHeader class="flex flex-col gap-2 border-b border-border/70 pb-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <CardTitle class="text-base font-bold">Comprehensive Profit & Loss Statement</CardTitle>
                        <CardDescription class="text-xs">
                            Period: {{ selectedRange.toUpperCase() }} ·
                            {{ props.branches?.find((branch) => String(branch.id) === selectedBranchId)?.name ?? 'All branches' }}
                        </CardDescription>
                    </div>
                    <Badge :variant="pnl.netProfit >= 0 ? 'success' : 'destructive'" class="shrink-0 self-start sm:self-auto">
                        {{ pnl.netProfit >= 0 ? 'Positive Net Return' : 'Overhead Deficit' }}
                    </Badge>
                </CardHeader>
                <CardContent class="p-0">
                    <div class="divide-y divide-border/60 font-mono text-xs">
                        <div class="flex items-center justify-between gap-2 bg-muted/20 p-3 text-xs font-bold sm:p-4 sm:text-sm">
                            <span class="min-w-0">1. GROSS SALES</span>
                            <span class="shrink-0 text-foreground">{{ formatAmount(pnl.grossSales) }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2 p-2.5 pl-4 text-muted-foreground sm:p-3.5 sm:pl-8">
                            <span class="min-w-0">Less: Customer Refunds</span>
                            <span class="shrink-0 text-rose-600">- {{ formatAmount(pnl.refunds) }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2 bg-muted/20 p-2.5 font-bold sm:p-3.5">
                            <span class="min-w-0">NET SALES REVENUE</span>
                            <span class="shrink-0 text-foreground">{{ formatAmount(pnl.revenue) }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2 p-2.5 pl-4 text-muted-foreground sm:p-3.5 sm:pl-8">
                            <span class="min-w-0">Less: Cost of Goods Sold (COGS)</span>
                            <span class="shrink-0 text-rose-600">- {{ formatAmount(pnl.cogs) }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2 bg-muted/40 p-3 text-xs font-bold sm:p-4 sm:text-sm">
                            <span class="min-w-0">2. GROSS PROFIT</span>
                            <span class="shrink-0 text-primary">{{ formatAmount(pnl.grossProfit) }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2 p-2.5 pl-4 text-muted-foreground sm:p-3.5 sm:pl-8">
                            <span class="min-w-0 break-words">Operating Overheads (Electricity, Rent, Transport, Maintenance)</span>
                            <span class="shrink-0 text-rose-600">- {{ formatAmount(pnl.operatingExpenses) }}</span>
                        </div>
                        <div
                            class="flex items-center justify-between gap-2 bg-emerald-500/10 p-3 text-sm font-black text-emerald-900 dark:text-emerald-300 sm:p-4 sm:text-base"
                        >
                            <span class="min-w-0">3. NET PROFIT</span>
                            <span class="shrink-0">{{ formatAmount(pnl.netProfit) }}</span>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- Bottom Row: Category Performance & Cashier Auditing -->
            <div
                v-if="activeTab === 'categories'"
                id="reports-panel-categories"
                role="tabpanel"
                aria-labelledby="reports-tab-categories"
                class="grid grid-cols-1 gap-6 lg:grid-cols-2"
            >
                <!-- Category Breakdown -->
                <Card id="reports-tour-category-breakdown" class="min-w-0 overflow-hidden border-border/80">
                    <CardHeader class="pb-3">
                        <CardTitle class="text-base font-bold">Category Sales</CardTitle>
                        <CardDescription class="text-xs">Gross sales contribution and profit margin by department</CardDescription>
                    </CardHeader>
                    <CardContent class="p-0">
                        <div v-if="categoryBreakdown.length === 0" class="p-6 text-center text-xs text-muted-foreground">
                            No sales transactions recorded in this period yet.
                        </div>
                        <div v-else class="divide-y divide-border/60 text-xs">
                            <div
                                v-for="cat in categoryBreakdown"
                                :key="cat.name"
                                class="flex items-center justify-between gap-3 p-3 hover:bg-muted/20 sm:p-3.5"
                            >
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-bold text-foreground">{{ cat.name }}</p>
                                    <p class="text-[11px] text-muted-foreground">Avg gross margin: {{ cat.margin }}%</p>
                                </div>
                                <div class="shrink-0 text-right font-mono">
                                    <p class="font-bold text-foreground">{{ formatAmount(cat.sales) }}</p>
                                    <Badge variant="outline" class="mt-0.5 text-[10px]">
                                        {{ pnl.grossSales > 0 ? Math.round((cat.sales / pnl.grossSales) * 100) : 0 }}% share
                                    </Badge>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <div v-if="activeTab === 'cashiers'" id="reports-panel-cashiers" role="tabpanel" aria-labelledby="reports-tab-cashiers">
                <!-- Cashier Performance Auditing -->
                <Card id="reports-tour-cashier-performance" class="min-w-0 overflow-hidden border-border/80">
                    <CardHeader class="pb-3">
                        <CardTitle class="text-base font-bold">Cashier Shift Performance</CardTitle>
                        <CardDescription class="text-xs">Transaction volume & average basket size per operator</CardDescription>
                    </CardHeader>
                    <CardContent class="p-0">
                        <div v-if="cashierPerformance.length === 0" class="p-6 text-center text-xs text-muted-foreground">
                            No cashier shift data recorded in this period yet.
                        </div>
                        <div v-else class="divide-y divide-border/60 text-xs">
                            <div
                                v-for="c in cashierPerformance"
                                :key="c.cashier"
                                class="flex items-center justify-between gap-3 p-3 hover:bg-muted/20 sm:p-3.5"
                            >
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-bold text-foreground">{{ c.cashier }}</p>
                                    <p class="text-[11px] text-muted-foreground">{{ c.shift }} • {{ c.tickets }} receipts issued</p>
                                </div>
                                <div class="shrink-0 text-right font-mono">
                                    <p class="font-bold text-foreground">{{ formatAmount(c.volume) }}</p>
                                    <p class="text-[11px] text-muted-foreground">Avg: {{ formatAmount(c.avgTicket) }}</p>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>

        <!-- Reports & P&L Interactive Tour Overlay -->
        <ReportsGuideOverlay v-if="isDemo" v-model:open="guideOverlayOpen" v-model:current-step="guideCurrentStep" @action="handleGuideAction" />
    </AppLayout>
</template>
