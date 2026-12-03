<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import CollapsibleStats from '@/components/ui/CollapsibleStats.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import DataTable from '@/components/ui/DataTable.vue';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import StatCard from '@/components/ui/StatCard.vue';
import StatsToggle from '@/components/ui/StatsToggle.vue';
import { formatCurrency } from '@/composables/useCurrency';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowUpRight,
    BadgeCheck,
    Ban,
    Building2,
    Calendar,
    CheckCircle2,
    ChevronRight,
    CreditCard,
    DollarSign,
    Edit,
    ExternalLink,
    FileText,
    Globe,
    Mail,
    Package,
    Phone,
    Plus,
    Receipt,
    RefreshCw,
    ShieldAlert,
    Trash2,
    TrendingUp,
    Truck,
    X,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface SupplierRow {
    id: number;
    name: string;
    contactPerson: string;
    phone: string;
    email: string;
    address: string;
    website: string;
    taxPin: string;
    creditTerms: string;
    totalPurchases: number;
    outstandingBalance: number;
    status: string;
    notes: string;
    purchasesCount: number;
    invoicesCount: number;
}
interface PORow {
    id: number;
    refNumber: string;
    docType: string;
    location: string;
    amount: number;
    balanceDue: number;
    status: string;
    payStatus: string;
    date: string;
    description: string;
}
interface InvRow {
    id: number;
    invoiceNumber: string;
    date: string;
    amount: number;
    status: string;
    hasDoc: boolean;
}
interface SupplierDetail {
    purchases: PORow[];
    invoices: InvRow[];
}

const props = defineProps<{
    suppliers: SupplierRow[];
    supplierDetails: Record<number, SupplierDetail>;
    stats: {
        totalSuppliers: number;
        activeSuppliers: number;
        totalPayables: number;
        totalProcurement: number;
        suppliersWithDebt: number;
        topSupplierName: string;
        topSupplierSpend: number;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Suppliers', href: '/suppliers' },
];
const { success, error } = useToast();
const showStats = ref(false);

// ── Filter ────────────────────────────────────────────────────────────────────
const statusFilter = ref<'ALL' | 'Active' | 'Inactive' | 'Suspended'>('ALL');
const searchQuery = ref('');
const filteredSuppliers = computed(() => {
    let list = props.suppliers;
    if (statusFilter.value !== 'ALL') list = list.filter((s) => s.status === statusFilter.value);
    if (searchQuery.value.trim()) {
        const q = searchQuery.value.toLowerCase();
        list = list.filter(
            (s) =>
                s.name.toLowerCase().includes(q) ||
                s.contactPerson.toLowerCase().includes(q) ||
                s.phone.toLowerCase().includes(q) ||
                s.email.toLowerCase().includes(q) ||
                (s.creditTerms ?? '').toLowerCase().includes(q),
        );
    }
    return list;
});

const columns = [
    { key: 'name', label: 'Supplier & Contact' },
    { key: 'phone', label: 'Phone / Email' },
    { key: 'creditTerms', label: 'Credit Terms' },
    { key: 'activity', label: 'Activity', align: 'center' as const },
    { key: 'totalPurchases', label: 'Total Procurement', align: 'right' as const },
    { key: 'outstandingBalance', label: 'Outstanding', align: 'right' as const },
    { key: 'status', label: 'Status', align: 'center' as const },
    { key: 'actions', label: 'Actions', align: 'right' as const },
];

// ── Create ────────────────────────────────────────────────────────────────────
const newSupplierModal = ref(false);
const isSavingSupplier = ref(false);
const newSupp = ref({ name: '', contact_person: '', phone: '', email: '', address: '', notes: '', credit_terms: '', tax_pin: '', website: '' });
const handleCreateSupplier = () => {
    isSavingSupplier.value = true;
    router.post(
        '/suppliers',
        { ...newSupp.value },
        {
            onSuccess: () => {
                newSupplierModal.value = false;
                success('Supplier Registered', `${newSupp.value.name} added to vendor directory.`);
                newSupp.value = {
                    name: '',
                    contact_person: '',
                    phone: '',
                    email: '',
                    address: '',
                    notes: '',
                    credit_terms: '',
                    tax_pin: '',
                    website: '',
                };
            },
            onError: (errs) => error('Failed', Object.values(errs)[0] as string),
            onFinish: () => (isSavingSupplier.value = false),
        },
    );
};

// ── Edit ──────────────────────────────────────────────────────────────────────
const editModalOpen = ref(false);
const isUpdating = ref(false);
const editForm = ref<any>({});
const openEditModal = (s: SupplierRow) => {
    editForm.value = {
        id: s.id,
        name: s.name,
        contact_person: s.contactPerson === 'N/A' ? '' : s.contactPerson,
        phone: s.phone === 'N/A' ? '' : s.phone,
        email: s.email,
        address: s.address,
        status: s.status,
        notes: s.notes ?? '',
        credit_terms: s.creditTerms ?? '',
        tax_pin: s.taxPin ?? '',
        website: s.website ?? '',
    };
    editModalOpen.value = true;
};
const handleUpdateSupplier = () => {
    isUpdating.value = true;
    router.patch(
        `/suppliers/${editForm.value.id}`,
        { ...editForm.value },
        {
            onSuccess: () => {
                editModalOpen.value = false;
                success('Updated', `${editForm.value.name} profile updated.`);
            },
            onError: (errs) => error('Update Failed', Object.values(errs)[0] as string),
            onFinish: () => (isUpdating.value = false),
        },
    );
};

// ── Detail Drawer ─────────────────────────────────────────────────────────────
const drawerOpen = ref(false);
const drawerSupplier = ref<SupplierRow | null>(null);
const drawerTab = ref<'PO' | 'LPO' | 'invoices'>('PO');
const drawerDetail = computed<SupplierDetail | null>(() => (drawerSupplier.value ? (props.supplierDetails[drawerSupplier.value.id] ?? null) : null));
const drawerPurchases = computed(() => drawerDetail.value?.purchases.filter((purchase) => purchase.docType === drawerTab.value) ?? []);
const drawerPurchaseCounts = computed(() => ({
    PO: drawerDetail.value?.purchases.filter((purchase) => purchase.docType === 'PO').length ?? 0,
    LPO: drawerDetail.value?.purchases.filter((purchase) => purchase.docType === 'LPO').length ?? 0,
}));
const openDrawer = (s: SupplierRow) => {
    drawerSupplier.value = s;
    drawerTab.value = 'PO';
    drawerOpen.value = true;
};

// ── Pay ───────────────────────────────────────────────────────────────────────
const paySupplierModal = ref(false);
const selectedSupp = ref<SupplierRow | null>(null);
const payAmount = ref(0);
const isPayingSupplier = ref(false);
const openPayModal = (s: SupplierRow) => {
    selectedSupp.value = s;
    payAmount.value = s.outstandingBalance;
    paySupplierModal.value = true;
};
const handleRecordPayment = () => {
    if (!selectedSupp.value) return;
    isPayingSupplier.value = true;
    router.post(
        `/suppliers/${selectedSupp.value.id}/payment`,
        { amount: payAmount.value },
        {
            onSuccess: () => {
                paySupplierModal.value = false;
                success('Payment Recorded', `Disbursed ${formatCurrency(payAmount.value)} to ${selectedSupp.value?.name}.`);
            },
            onError: (errs) => error('Payment Failed', Object.values(errs)[0] as string),
            onFinish: () => (isPayingSupplier.value = false),
        },
    );
};

// ── Delete ────────────────────────────────────────────────────────────────────
const deleteConfirmOpen = ref(false);
const supplierToDelete = ref<SupplierRow | null>(null);
const isDeletingSupplier = ref(false);
const openDeleteSupplier = (s: SupplierRow) => {
    supplierToDelete.value = s;
    deleteConfirmOpen.value = true;
};
const confirmDeleteSupplier = () => {
    if (!supplierToDelete.value) return;
    isDeletingSupplier.value = true;
    router.delete(`/suppliers/${supplierToDelete.value.id}`, {
        onSuccess: () => {
            success('Removed', `${supplierToDelete.value?.name} deleted.`);
            deleteConfirmOpen.value = false;
        },
        onError: (errs) => error('Delete Failed', (Object.values(errs)[0] as string) || 'Could not delete.'),
        onFinish: () => (isDeletingSupplier.value = false),
    });
};

// ── Quick Status Toggle ───────────────────────────────────────────────────────
const quickStatusUpdate = (s: SupplierRow, newStatus: string) => {
    router.patch(
        `/suppliers/${s.id}`,
        {
            name: s.name,
            contact_person: s.contactPerson,
            phone: s.phone,
            email: s.email,
            address: s.address,
            status: newStatus,
            notes: s.notes,
            credit_terms: s.creditTerms,
            tax_pin: s.taxPin,
            website: s.website,
        },
        {
            onSuccess: () => success('Status Updated', `${s.name} is now ${newStatus}.`),
            onError: () => error('Failed', 'Could not update status.'),
            preserveScroll: true,
        },
    );
};

// ── Helpers ───────────────────────────────────────────────────────────────────
const statusVariant = (s: string) => (s === 'Active' ? 'success' : s === 'Suspended' ? 'destructive' : 'secondary');
const statusIcon = (s: string) => (s === 'Active' ? BadgeCheck : s === 'Suspended' ? Ban : ShieldAlert);
const creditTermsClass = (t: string) => {
    if (!t) return 'bg-muted/40 text-muted-foreground border-transparent';
    if (/cod|cash/i.test(t)) return 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border-emerald-500/30';
    if (/net|30|14|7/i.test(t)) return 'bg-sky-500/10 text-sky-700 dark:text-sky-400 border-sky-500/30';
    if (/consignment/i.test(t)) return 'bg-purple-500/10 text-purple-700 dark:text-purple-400 border-purple-500/30';
    return 'bg-amber-500/10 text-amber-700 dark:text-amber-400 border-amber-500/30';
};
const CREDIT_TERMS_OPTIONS = ['COD', 'Net 7', 'Net 14', 'Net 30', 'Net 45', 'Net 60', 'Consignment', 'Prepaid'];
</script>

<template>
    <Head title="Suppliers Directory" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="w-full space-y-6 px-4 py-4 sm:px-6 sm:py-6">
            <!-- Header -->
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">Vendors &amp; Suppliers</h1>
                    <p class="mt-0.5 text-xs text-muted-foreground">Manage distributor profiles, credit terms, payables, and procurement history.</p>
                </div>
                <div class="scrollbar-none flex items-center gap-1.5 overflow-x-auto pb-0.5 sm:overflow-visible sm:pb-0">
                    <Button
                        size="sm"
                        class="h-8 shrink-0 gap-1.5 bg-primary px-2.5 text-[11px] font-bold sm:h-9 sm:px-3 sm:text-xs"
                        @click="newSupplierModal = true"
                        title="Register Supplier"
                    >
                        <Plus class="size-3.5" /> <span class="hidden sm:inline">Register Supplier</span>
                    </Button>
                    <StatsToggle v-model="showStats" />
                </div>
            </div>

            <!-- KPI Cards -->
            <CollapsibleStats :open="showStats" grid-class="grid-cols-2 gap-3 md:grid-cols-4">
                <StatCard
                    title="Total Suppliers"
                    :value="stats.totalSuppliers.toString()"
                    description="Registered vendors"
                    :icon="Building2"
                    variant="primary"
                />
                <StatCard
                    title="Active Vendors"
                    :value="stats.activeSuppliers.toString()"
                    description="Currently supplying"
                    :icon="BadgeCheck"
                    variant="success"
                />
                <StatCard
                    title="Outstanding Payables"
                    :value="formatCurrency(stats.totalPayables)"
                    description="Unsettled balances"
                    :icon="AlertTriangle"
                    :variant="stats.totalPayables > 0 ? 'warning' : 'info'"
                />
                <StatCard
                    title="Total Procurement"
                    :value="formatCurrency(stats.totalProcurement)"
                    description="Lifetime supplier spend"
                    :icon="TrendingUp"
                    variant="info"
                />
            </CollapsibleStats>

            <!-- Toolbar -->
            <div class="shadow-xs flex flex-col gap-3 rounded-xl border border-border bg-card p-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex flex-wrap items-center gap-1.5">
                    <button
                        v-for="tab in ['ALL', 'Active', 'Inactive', 'Suspended'] as const"
                        :key="tab"
                        type="button"
                        :class="[
                            'cursor-pointer rounded-lg px-3 py-1.5 text-xs font-semibold transition-all',
                            statusFilter === tab
                                ? 'shadow-xs bg-primary text-primary-foreground'
                                : 'bg-muted/40 text-muted-foreground hover:bg-muted hover:text-foreground',
                        ]"
                        @click="statusFilter = tab"
                    >
                        {{ tab === 'ALL' ? `All (${suppliers.length})` : tab }}
                    </button>
                </div>
                <div class="flex flex-1 items-center gap-3 lg:max-w-md lg:justify-end">
                    <div class="relative flex-1">
                        <Input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Search name, contact, terms..."
                            class="h-9 w-full rounded-lg border-border bg-muted/20 pr-8 text-xs"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            class="absolute right-2.5 top-2 cursor-pointer text-muted-foreground hover:text-foreground"
                            @click="searchQuery = ''"
                        >
                            <X class="size-4" />
                        </button>
                    </div>
                    <div
                        v-if="stats.topSupplierName !== 'N/A'"
                        class="hidden shrink-0 items-center gap-2 rounded-lg border border-primary/20 bg-primary/5 px-3 py-1.5 text-xs lg:flex"
                    >
                        <TrendingUp class="size-3.5 text-primary" />
                        <span class="font-bold text-foreground">{{ stats.topSupplierName }}</span>
                        <span class="font-mono text-primary">{{ formatCurrency(stats.topSupplierSpend) }}</span>
                    </div>
                </div>
            </div>

            <!-- Suppliers DataTable -->
            <DataTable :columns="columns" :data="filteredSuppliers" :searchable="false" :page-size="15">
                <template #cell-name="{ row }">
                    <button type="button" class="text-left" @click="openDrawer(row)">
                        <div class="font-bold text-foreground hover:text-primary hover:underline">{{ row.name }}</div>
                        <div class="flex items-center gap-1 text-[11px] text-muted-foreground">
                            <Truck class="size-3 shrink-0" /><span>{{ row.contactPerson }}</span>
                        </div>
                    </button>
                </template>

                <template #cell-phone="{ row }">
                    <div class="flex items-center gap-1 font-mono text-xs">
                        <Phone class="size-3 shrink-0 text-muted-foreground" />{{ row.phone }}
                    </div>
                    <div v-if="row.email" class="flex items-center gap-1 text-[11px] text-muted-foreground">
                        <Mail class="size-3 shrink-0" />{{ row.email }}
                    </div>
                </template>

                <template #cell-creditTerms="{ row }">
                    <span
                        v-if="row.creditTerms"
                        :class="[
                            'inline-flex items-center gap-1 rounded-md border px-2 py-0.5 text-[10px] font-bold',
                            creditTermsClass(row.creditTerms),
                        ]"
                    >
                        <CreditCard class="size-3" />{{ row.creditTerms }}
                    </span>
                    <span v-else class="text-[11px] italic text-muted-foreground">Not set</span>
                </template>

                <template #cell-activity="{ row }">
                    <div class="flex flex-col items-center gap-0.5 text-[10px]">
                        <span class="flex items-center gap-1 font-mono font-semibold text-foreground">
                            <Package class="size-3 text-sky-500" />{{ row.purchasesCount }} POs
                        </span>
                        <span class="flex items-center gap-1 text-muted-foreground">
                            <Receipt class="size-3 text-primary" />{{ row.invoicesCount }} inv.
                        </span>
                    </div>
                </template>

                <template #cell-totalPurchases="{ row }">
                    <span class="font-mono text-xs font-bold text-foreground">{{ formatCurrency(row.totalPurchases) }}</span>
                </template>

                <template #cell-outstandingBalance="{ row }">
                    <div class="text-right">
                        <span
                            :class="[
                                'font-mono text-xs font-bold',
                                row.outstandingBalance > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400',
                            ]"
                        >
                            {{ formatCurrency(row.outstandingBalance) }}
                        </span>
                        <div v-if="row.outstandingBalance <= 0" class="text-[10px] text-emerald-600 dark:text-emerald-400">Settled ✓</div>
                    </div>
                </template>

                <template #cell-status="{ row }">
                    <Badge :variant="statusVariant(row.status)" class="gap-1 text-[10px] font-semibold">
                        <component :is="statusIcon(row.status)" class="size-3" />{{ row.status }}
                    </Badge>
                </template>

                <template #cell-actions="{ row }">
                    <div class="flex items-center justify-end gap-1">
                        <Button
                            size="sm"
                            variant="outline"
                            class="h-7 gap-1 border-primary/30 px-2 text-xs text-primary hover:bg-primary/10"
                            @click="openDrawer(row)"
                            title="View profile"
                        >
                            <ChevronRight class="size-3" />Profile
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            class="h-7 gap-1.5 px-2 text-muted-foreground hover:text-foreground"
                            @click="openEditModal(row)"
                            title="Edit"
                        >
                            <Edit class="size-3.5" />
                            <span class="inline text-xs sm:hidden">Edit</span>
                        </Button>
                        <Button v-if="row.outstandingBalance > 0" size="sm" class="h-7 bg-primary px-2 text-xs font-bold" @click="openPayModal(row)"
                            >Pay</Button
                        >
                        <button
                            v-if="row.status === 'Active'"
                            type="button"
                            class="inline-flex h-7 items-center justify-center gap-1.5 rounded-md px-2 text-muted-foreground hover:text-amber-600"
                            title="Suspend"
                            @click="quickStatusUpdate(row, 'Suspended')"
                        >
                            <Ban class="size-3.5" />
                            <span class="inline text-xs sm:hidden">Suspend</span>
                        </button>
                        <button
                            v-else
                            type="button"
                            class="inline-flex h-7 items-center justify-center gap-1.5 rounded-md px-2 text-muted-foreground hover:text-emerald-600"
                            title="Reactivate"
                            @click="quickStatusUpdate(row, 'Active')"
                        >
                            <RefreshCw class="size-3.5" />
                            <span class="inline text-xs sm:hidden">Reactivate</span>
                        </button>
                        <Button
                            variant="ghost"
                            size="sm"
                            class="h-7 gap-1.5 px-2 text-muted-foreground hover:text-destructive"
                            @click="openDeleteSupplier(row)"
                        >
                            <Trash2 class="size-3.5" />
                            <span class="inline text-xs sm:hidden">Delete</span>
                        </Button>
                    </div>
                </template>
            </DataTable>
        </div>

        <!-- ================================================================ -->
        <!-- SUPPLIER DETAIL DRAWER                                           -->
        <!-- ================================================================ -->
        <Dialog :open="drawerOpen" @update:open="(open) => (drawerOpen = open)">
            <DialogContent class="flex max-h-[92vh] w-[96vw] max-w-6xl flex-col gap-0 overflow-hidden p-0">
                <DialogHeader class="border-b border-border bg-card px-6 py-4 pr-14 text-left">
                    <div>
                        <DialogTitle class="text-base font-bold text-foreground">{{ drawerSupplier?.name }}</DialogTitle>
                        <div class="mt-1 flex items-center gap-2">
                            <Badge :variant="statusVariant(drawerSupplier?.status ?? '')" class="gap-1 text-[10px]">
                                <component :is="statusIcon(drawerSupplier?.status ?? '')" class="size-3" />
                                {{ drawerSupplier?.status }}
                            </Badge>
                            <span class="text-xs text-muted-foreground">{{ drawerSupplier?.contactPerson }}</span>
                        </div>
                    </div>
                </DialogHeader>

                <!-- Contact & Details -->
                <div class="border-b border-border bg-muted/20 px-6 py-4">
                    <div class="grid gap-4 lg:grid-cols-[1.5fr_1fr]">
                        <div class="grid grid-cols-1 gap-2 text-xs sm:grid-cols-2">
                            <div class="flex items-center gap-2">
                                <Phone class="size-3.5 shrink-0 text-muted-foreground" /><span class="font-mono">{{ drawerSupplier?.phone }}</span>
                            </div>
                            <div v-if="drawerSupplier?.email" class="flex items-center gap-2">
                                <Mail class="size-3.5 shrink-0 text-muted-foreground" /><span class="truncate">{{ drawerSupplier?.email }}</span>
                            </div>
                            <div v-if="drawerSupplier?.creditTerms" class="flex items-center gap-2">
                                <CreditCard class="size-3.5 shrink-0 text-muted-foreground" />
                                <span
                                    :class="[
                                        'rounded border px-1.5 py-0.5 text-[10px] font-bold',
                                        creditTermsClass(drawerSupplier?.creditTerms ?? ''),
                                    ]"
                                    >{{ drawerSupplier?.creditTerms }}</span
                                >
                            </div>
                            <div v-if="drawerSupplier?.taxPin" class="flex items-center gap-2">
                                <FileText class="size-3.5 shrink-0 text-muted-foreground" /><span class="font-mono text-[11px]"
                                    >KRA: {{ drawerSupplier?.taxPin }}</span
                                >
                            </div>
                            <div v-if="drawerSupplier?.website" class="col-span-2 flex items-center gap-2">
                                <Globe class="size-3.5 shrink-0 text-muted-foreground" /><a
                                    :href="drawerSupplier.website"
                                    target="_blank"
                                    class="truncate text-xs text-primary hover:underline"
                                    >{{ drawerSupplier.website }}</a
                                >
                            </div>
                        </div>

                        <!-- Financial Summary -->
                        <div class="grid grid-cols-2 gap-2">
                            <div class="rounded-lg border border-border bg-background px-3 py-2 text-center">
                                <div class="font-mono text-sm font-bold text-foreground">
                                    {{ formatCurrency(drawerSupplier?.totalPurchases ?? 0) }}
                                </div>
                                <div class="text-[10px] text-muted-foreground">Total Procurement</div>
                            </div>
                            <div class="rounded-lg border border-border bg-background px-3 py-2 text-center">
                                <div
                                    :class="[
                                        'font-mono text-sm font-bold',
                                        (drawerSupplier?.outstandingBalance ?? 0) > 0 ? 'text-rose-600' : 'text-emerald-600',
                                    ]"
                                >
                                    {{ formatCurrency(drawerSupplier?.outstandingBalance ?? 0) }}
                                </div>
                                <div class="text-[10px] text-muted-foreground">Outstanding</div>
                            </div>
                        </div>

                        <!-- Quick Actions -->
                        <div class="mt-3 flex gap-2 lg:col-span-2">
                            <Button
                                size="sm"
                                variant="outline"
                                class="flex-1 gap-1 text-xs"
                                @click="
                                    openEditModal(drawerSupplier!);
                                    drawerOpen = false;
                                "
                            >
                                <Edit class="size-3.5" />Edit Profile
                            </Button>
                            <Button
                                v-if="(drawerSupplier?.outstandingBalance ?? 0) > 0"
                                size="sm"
                                class="flex-1 gap-1 bg-primary text-xs font-bold"
                                @click="
                                    openPayModal(drawerSupplier!);
                                    drawerOpen = false;
                                "
                            >
                                <DollarSign class="size-3.5" />Record Payment
                            </Button>
                            <div v-else class="flex flex-1 items-center justify-center gap-1 text-xs font-bold text-emerald-600">
                                <CheckCircle2 class="size-3.5" />All Settled
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex min-h-0 flex-1 flex-col">
                    <!-- Tab Nav -->
                    <div class="scrollbar-none flex shrink-0 overflow-x-auto border-b border-border bg-card px-3 sm:px-5">
                        <button
                            v-for="tab in ['PO', 'LPO'] as const"
                            :key="tab"
                            type="button"
                            :class="[
                                'flex shrink-0 items-center gap-1 border-b-2 px-2.5 py-2 text-[11px] font-semibold transition-colors sm:gap-1.5 sm:px-3 sm:py-2.5 sm:text-xs',
                                drawerTab === tab ? 'border-primary text-primary' : 'border-transparent text-muted-foreground hover:text-foreground',
                            ]"
                            @click="drawerTab = tab"
                        >
                            {{ tab === 'PO' ? 'Purchase Orders' : 'Local Purchase Orders' }}
                            <span class="rounded-full bg-muted px-1.5 font-mono text-[10px]">{{ drawerPurchaseCounts[tab] }}</span>
                        </button>
                        <button
                            type="button"
                            :class="[
                                'flex shrink-0 items-center gap-1 border-b-2 px-2.5 py-2 text-[11px] font-semibold transition-colors sm:gap-1.5 sm:px-3 sm:py-2.5 sm:text-xs',
                                drawerTab === 'invoices'
                                    ? 'border-primary text-primary'
                                    : 'border-transparent text-muted-foreground hover:text-foreground',
                            ]"
                            @click="drawerTab = 'invoices'"
                        >
                            Stored Invoices
                            <span class="rounded-full bg-muted px-1.5 font-mono text-[10px]">{{ drawerDetail?.invoices.length ?? 0 }}</span>
                        </button>
                    </div>

                    <!-- Tab Content -->
                    <div class="min-h-0 flex-1 space-y-2 overflow-y-auto px-6 py-4">
                        <!-- Purchase Orders and Local Purchase Orders -->
                        <template v-if="drawerTab === 'PO' || drawerTab === 'LPO'">
                            <div v-if="drawerPurchases.length === 0" class="py-10 text-center text-xs text-muted-foreground">
                                <Truck class="mx-auto mb-2 size-8 opacity-30" />
                                No {{ drawerTab === 'PO' ? 'purchase orders' : 'local purchase orders' }} linked yet.
                            </div>
                            <div
                                v-for="po in drawerPurchases"
                                :key="po.id"
                                class="flex items-start justify-between rounded-lg border border-border bg-card p-3 text-xs"
                            >
                                <div>
                                    <div class="flex items-center gap-1.5 font-mono font-bold text-foreground">
                                        <Package class="size-3.5 text-primary" />{{ po.refNumber }}
                                    </div>
                                    <div class="mt-0.5 flex items-center gap-1 text-muted-foreground"><Calendar class="size-3" />{{ po.date }}</div>
                                    <div class="mt-0.5 flex items-center gap-1 text-muted-foreground">
                                        <Building2 class="size-3" />{{ po.location }}
                                    </div>
                                    <div v-if="po.description" class="mt-0.5 max-w-[240px] truncate text-[10px] text-muted-foreground">
                                        {{ po.description }}
                                    </div>
                                </div>
                                <div class="shrink-0 text-right">
                                    <div class="font-mono font-bold text-foreground">{{ formatCurrency(po.amount) }}</div>
                                    <div v-if="po.balanceDue > 0" class="mt-0.5 text-[10px] text-rose-600">
                                        Due: {{ formatCurrency(po.balanceDue) }}
                                    </div>
                                    <Badge
                                        :variant="po.status === 'Received' ? 'success' : po.status === 'Cancelled' ? 'destructive' : 'outline'"
                                        class="mt-0.5 text-[9px]"
                                        >{{ po.status }}</Badge
                                    >
                                </div>
                            </div>
                            <Link
                                :href="drawerTab === 'PO' ? '/purchases?type=PO' : '/purchases?type=LPO'"
                                class="mt-2 flex items-center justify-center gap-1.5 rounded-lg border border-dashed border-border py-2 text-xs font-semibold text-primary hover:bg-primary/5"
                            >
                                <ArrowUpRight class="size-3.5" />View all {{ drawerTab === 'PO' ? 'Purchase Orders' : 'Local Purchase Orders' }}
                            </Link>
                        </template>

                        <!-- Stored Invoices -->
                        <template v-if="drawerTab === 'invoices'">
                            <div v-if="!drawerDetail?.invoices.length" class="py-10 text-center text-xs text-muted-foreground">
                                <Receipt class="mx-auto mb-2 size-8 opacity-30" />
                                No invoices stored for this supplier yet.
                            </div>
                            <div
                                v-for="inv in drawerDetail?.invoices"
                                :key="inv.id"
                                class="flex items-center justify-between rounded-lg border border-border bg-card p-3 text-xs"
                            >
                                <div>
                                    <div class="flex items-center gap-1.5 font-mono font-bold text-foreground">
                                        <Receipt class="size-3.5 text-primary" />{{ inv.invoiceNumber }}
                                        <span
                                            v-if="inv.hasDoc"
                                            class="rounded bg-emerald-500/10 px-1 py-0.5 text-[9px] font-bold text-emerald-700 dark:text-emerald-400"
                                            >DOC</span
                                        >
                                    </div>
                                    <div class="mt-0.5 flex items-center gap-1 text-muted-foreground"><Calendar class="size-3" />{{ inv.date }}</div>
                                </div>
                                <div class="flex shrink-0 flex-col items-end gap-1">
                                    <div class="font-mono font-bold text-foreground">{{ formatCurrency(inv.amount) }}</div>
                                    <div class="flex items-center gap-2">
                                        <Link
                                            :href="`/inventory/invoices?view=${encodeURIComponent(inv.invoiceNumber)}`"
                                            class="inline-flex items-center gap-1 text-[10px] font-bold text-primary hover:underline"
                                            title="View full tabular invoice document"
                                        >
                                            <FileText class="size-3" />View Document
                                        </Link>
                                        <a
                                            v-if="inv.hasDoc"
                                            :href="`/inventory/invoices/${inv.id}/document`"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="inline-flex items-center gap-0.5 text-[10px] text-muted-foreground hover:text-foreground hover:underline"
                                            title="Open raw attachment in new tab"
                                        >
                                            <ExternalLink class="size-3" />File
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <Link
                                href="/inventory/invoices"
                                class="mt-2 flex items-center justify-center gap-1.5 rounded-lg border border-dashed border-border py-2 text-xs font-semibold text-primary hover:bg-primary/5"
                            >
                                <ArrowUpRight class="size-3.5" />Go to Supplier Invoices (full data view)
                            </Link>
                        </template>
                    </div>
                </div>
            </DialogContent>
        </Dialog>

        <!-- CREATE SUPPLIER MODAL -->
        <Dialog :open="newSupplierModal" @update:open="(v) => (newSupplierModal = v)">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle class="flex items-center gap-2 text-base font-bold">
                        <Building2 class="size-5 text-primary" />Register New Vendor / Supplier
                    </DialogTitle>
                </DialogHeader>
                <div class="space-y-3 py-2 text-xs">
                    <div>
                        <Label class="text-xs font-semibold">Company Name <span class="text-destructive">*</span></Label>
                        <Input v-model="newSupp.name" placeholder="e.g. Brookside Dairy Ltd" class="mt-1 text-xs" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <Label class="text-xs">Contact Person</Label
                            ><Input v-model="newSupp.contact_person" placeholder="e.g. Martin Ndungu" class="mt-1 text-xs" />
                        </div>
                        <div>
                            <Label class="text-xs">Phone</Label
                            ><Input v-model="newSupp.phone" placeholder="+254 7XX XXX XXX" class="mt-1 font-mono text-xs" />
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <Label class="text-xs">Email</Label
                            ><Input v-model="newSupp.email" type="email" placeholder="orders@supplier.co.ke" class="mt-1 text-xs" />
                        </div>
                        <div>
                            <Label class="text-xs">Address / Depot</Label
                            ><Input v-model="newSupp.address" placeholder="e.g. Industrial Area" class="mt-1 text-xs" />
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <Label class="text-xs">Credit Terms</Label>
                            <select
                                v-model="newSupp.credit_terms"
                                class="shadow-xs mt-1 h-9 w-full cursor-pointer rounded-md border border-input bg-background px-3 text-xs focus:ring-1 focus:ring-primary"
                            >
                                <option value="">-- Select --</option>
                                <option v-for="t in CREDIT_TERMS_OPTIONS" :key="t" :value="t">{{ t }}</option>
                            </select>
                        </div>
                        <div>
                            <Label class="text-xs">KRA Tax PIN</Label
                            ><Input v-model="newSupp.tax_pin" placeholder="e.g. P051234567Z" class="mt-1 font-mono text-xs" />
                        </div>
                    </div>
                    <div>
                        <Label class="text-xs">Website</Label
                        ><Input v-model="newSupp.website" type="url" placeholder="https://supplier.co.ke" class="mt-1 text-xs" />
                    </div>
                    <div>
                        <Label class="text-xs">Notes</Label
                        ><Input v-model="newSupp.notes" placeholder="Delivery window or special terms..." class="mt-1 text-xs" />
                    </div>
                </div>
                <DialogFooter class="gap-2">
                    <Button variant="ghost" size="sm" @click="newSupplierModal = false">Cancel</Button>
                    <Button size="sm" class="bg-primary font-bold" :disabled="isSavingSupplier" @click="handleCreateSupplier">
                        <RefreshCw v-if="isSavingSupplier" class="mr-1 size-3.5 animate-spin" />Save Supplier
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- EDIT SUPPLIER MODAL -->
        <Dialog :open="editModalOpen" @update:open="(v) => (editModalOpen = v)">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle class="flex items-center gap-2 text-base font-bold">
                        <Edit class="size-5 text-primary" />Edit Supplier Profile
                    </DialogTitle>
                </DialogHeader>
                <div class="space-y-3 py-2 text-xs">
                    <div>
                        <Label class="text-xs font-semibold">Company Name <span class="text-destructive">*</span></Label
                        ><Input v-model="editForm.name" class="mt-1 text-xs" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><Label class="text-xs">Contact Person</Label><Input v-model="editForm.contact_person" class="mt-1 text-xs" /></div>
                        <div><Label class="text-xs">Phone</Label><Input v-model="editForm.phone" class="mt-1 font-mono text-xs" /></div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><Label class="text-xs">Email</Label><Input v-model="editForm.email" type="email" class="mt-1 text-xs" /></div>
                        <div><Label class="text-xs">Address</Label><Input v-model="editForm.address" class="mt-1 text-xs" /></div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <Label class="text-xs">Credit Terms</Label>
                            <select
                                v-model="editForm.credit_terms"
                                class="shadow-xs mt-1 h-9 w-full cursor-pointer rounded-md border border-input bg-background px-3 text-xs focus:ring-1 focus:ring-primary"
                            >
                                <option value="">-- Select --</option>
                                <option v-for="t in CREDIT_TERMS_OPTIONS" :key="t" :value="t">{{ t }}</option>
                            </select>
                        </div>
                        <div>
                            <Label class="text-xs">Status</Label>
                            <select
                                v-model="editForm.status"
                                class="shadow-xs mt-1 h-9 w-full cursor-pointer rounded-md border border-input bg-background px-3 text-xs focus:ring-1 focus:ring-primary"
                            >
                                <option value="Active">Active</option>
                                <option value="Inactive">Inactive</option>
                                <option value="Suspended">Suspended</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><Label class="text-xs">KRA Tax PIN</Label><Input v-model="editForm.tax_pin" class="mt-1 font-mono text-xs" /></div>
                        <div><Label class="text-xs">Website</Label><Input v-model="editForm.website" type="url" class="mt-1 text-xs" /></div>
                    </div>
                    <div><Label class="text-xs">Notes</Label><Input v-model="editForm.notes" class="mt-1 text-xs" /></div>
                </div>
                <DialogFooter class="gap-2">
                    <Button variant="ghost" size="sm" @click="editModalOpen = false">Cancel</Button>
                    <Button size="sm" class="bg-primary font-bold" :disabled="isUpdating" @click="handleUpdateSupplier">
                        <RefreshCw v-if="isUpdating" class="mr-1 size-3.5 animate-spin" />Save Changes
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- RECORD PAYMENT MODAL -->
        <Dialog :open="paySupplierModal" @update:open="(v) => (paySupplierModal = v)">
            <DialogContent class="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle class="flex items-center gap-2 text-base font-bold">
                        <DollarSign class="size-5 text-primary" />Record Supplier Payment
                    </DialogTitle>
                </DialogHeader>
                <div class="space-y-3 py-2 text-xs">
                    <div class="rounded-lg border border-border bg-muted/20 p-3">
                        <p class="font-bold text-foreground">{{ selectedSupp?.name }}</p>
                        <p class="mt-0.5 text-muted-foreground">
                            Outstanding:
                            <span class="font-mono font-bold text-rose-600">{{ formatCurrency(selectedSupp?.outstandingBalance || 0) }}</span>
                        </p>
                    </div>
                    <div>
                        <Label class="text-xs font-semibold">Amount Disbursed (KES)</Label>
                        <Input v-model.number="payAmount" type="number" min="1" class="mt-1 font-mono text-sm font-bold" />
                    </div>
                </div>
                <DialogFooter class="gap-2">
                    <Button variant="ghost" size="sm" @click="paySupplierModal = false">Cancel</Button>
                    <Button size="sm" class="bg-primary font-bold" :disabled="isPayingSupplier" @click="handleRecordPayment">
                        <RefreshCw v-if="isPayingSupplier" class="mr-1 size-3.5 animate-spin" />Record Disbursement
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- DELETE CONFIRM -->
        <ConfirmDialog
            v-model:open="deleteConfirmOpen"
            title="Delete Vendor / Supplier"
            description="Permanently delete this supplier? All vendor records will be removed."
            :item-name="supplierToDelete ? `${supplierToDelete.name} (${supplierToDelete.phone})` : undefined"
            :warning-note="
                supplierToDelete && supplierToDelete.outstandingBalance > 0
                    ? `Caution: Active payable of ${formatCurrency(supplierToDelete.outstandingBalance)}. Settle all open bills first.`
                    : undefined
            "
            confirm-text="Yes, Delete Supplier"
            :loading="isDeletingSupplier"
            @confirm="confirmDeleteSupplier"
        />
    </AppLayout>
</template>
