<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import CollapsibleStats from '@/components/ui/CollapsibleStats.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import DataTable from '@/components/ui/DataTable.vue';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import StatsToggle from '@/components/ui/StatsToggle.vue';
import { formatCurrency } from '@/composables/useCurrency';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { ArrowUpRight, CalendarDays, Phone, Plus, Receipt, ShoppingBag, Trash2, TrendingUp, Users, Wallet } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface Receipt {
    id: number;
    receipt_number: string;
    total: number;
    payment_method: string;
    payment_status: string;
    mpesa_code: string | null;
    created_at: string;
}

interface CustomerItem {
    id: number;
    name: string;
    phone: string;
    email: string;
    group: string;
    creditLimit: number;
    currentBalance: number;
    status: string;
    notes: string;
    salesCount: number;
    totalSpent: number;
    lastVisit: string | null;
    recentReceipts: Receipt[];
}

const props = defineProps<{
    customers?: CustomerItem[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Customers', href: '/customers' },
];

const { success, error } = useToast();
const showStats = ref(false);

const customerList = computed(() => props.customers ?? []);

// Summary KPIs
const totalCustomers = computed(() => customerList.value.length);
const totalRevenue = computed(() => customerList.value.reduce((s, c) => s + c.totalSpent, 0));
const totalOutstanding = computed(() => customerList.value.reduce((s, c) => s + c.currentBalance, 0));
const repeatCustomers = computed(() => customerList.value.filter((c) => c.salesCount > 1).length);

const columns = [
    { key: 'name', label: 'Customer Account' },
    { key: 'phone', label: 'Contact' },
    { key: 'visits', label: 'Visits', align: 'center' as const },
    { key: 'totalSpent', label: 'Total Spent', align: 'right' as const },
    { key: 'group', label: 'Tier', align: 'center' as const },
    { key: 'currentBalance', label: 'Balance', align: 'right' as const },
    { key: 'actions', label: 'Actions', align: 'right' as const },
];

// ── New Customer Modal ───────────────────────────────────────────────────
const newCustomerModal = ref(false);
const newCust = ref({
    name: '',
    phone: '',
    email: '',
    group: 'Retail',
    credit_limit: 0,
    notes: '',
});

const handleCreateCustomer = () => {
    router.post(
        '/customers',
        {
            name: newCust.value.name,
            phone: newCust.value.phone,
            email: newCust.value.email,
            group: newCust.value.group,
            credit_limit: newCust.value.credit_limit,
            notes: newCust.value.notes,
        },
        {
            onSuccess: () => {
                newCustomerModal.value = false;
                success('Customer Created', `Account for ${newCust.value.name} registered.`);
                newCust.value = { name: '', phone: '', email: '', group: 'Retail', credit_limit: 0, notes: '' };
            },
            onError: (errs) => error('Failed', Object.values(errs)[0] as string),
        },
    );
};

// ── Collect Credit Payment Modal ─────────────────────────────────────────
const payCreditModal = ref(false);
const selectedCust = ref<CustomerItem | null>(null);
const paymentReceived = ref(0);

const openPayModal = (c: CustomerItem) => {
    selectedCust.value = c;
    paymentReceived.value = c.currentBalance;
    payCreditModal.value = true;
};

const handleRecordCustomerPayment = () => {
    if (!selectedCust.value) return;
    router.post(
        `/customers/${selectedCust.value.id}/payment`,
        { amount: paymentReceived.value },
        {
            onSuccess: () => {
                payCreditModal.value = false;
                success('Payment Received', `Recorded ${formatCurrency(paymentReceived.value)} from ${selectedCust.value!.name}.`);
            },
            onError: (errs) => error('Payment Failed', Object.values(errs)[0] as string),
        },
    );
};

// ── Receipts History Modal ───────────────────────────────────────────────
const receiptsModalOpen = ref(false);
const receiptsTarget = ref<CustomerItem | null>(null);

const openReceiptsModal = (c: CustomerItem) => {
    receiptsTarget.value = c;
    receiptsModalOpen.value = true;
};

// ── Delete Customer ──────────────────────────────────────────────────────
const deleteConfirmOpen = ref(false);
const customerToDelete = ref<CustomerItem | null>(null);
const isDeletingCustomer = ref(false);

const openDeleteCustomer = (c: CustomerItem) => {
    customerToDelete.value = c;
    deleteConfirmOpen.value = true;
};

const confirmDeleteCustomer = () => {
    if (!customerToDelete.value) return;
    isDeletingCustomer.value = true;
    router.delete(`/customers/${customerToDelete.value.id}`, {
        onSuccess: () => {
            success('Customer Removed', `${customerToDelete.value?.name} account deleted.`);
            deleteConfirmOpen.value = false;
        },
        onError: (errs) => error('Delete Failed', (Object.values(errs)[0] as string) || 'Could not remove customer.'),
        onFinish: () => (isDeletingCustomer.value = false),
    });
};

const paymentMethodBadgeVariant = (method: string) => {
    const m = method.toLowerCase();
    if (m.includes('mpesa') || m.includes('m-pesa') || m.includes('till') || m.includes('paybill')) return 'success';
    if (m.includes('cash')) return 'warning';
    if (m.includes('card') || m.includes('visa') || m.includes('master')) return 'info';
    return 'outline';
};
</script>

<template>
    <Head title="Customer Directory" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="w-full space-y-6 px-4 py-4 sm:px-6 sm:py-6 lg:py-8">
            <!-- Header -->
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="flex items-center gap-2 text-2xl font-bold text-foreground">
                        <Users class="size-6 text-primary" />
                        Customer Directory
                    </h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">
                        Customers are automatically captured from M-Pesa STK push and manual checkout entries. Click "Receipts" to view purchase
                        history.
                    </p>
                </div>
                <div class="scrollbar-none flex items-center gap-1.5 overflow-x-auto pb-0.5 sm:overflow-visible sm:pb-0">
                    <Button
                        size="sm"
                        class="h-8 shrink-0 gap-1.5 bg-primary px-2.5 text-[11px] sm:h-9 sm:px-3 sm:text-xs"
                        @click="newCustomerModal = true"
                        title="New Customer"
                    >
                        <Plus class="size-3.5" />
                        <span class="hidden sm:inline">New Customer</span>
                    </Button>
                    <StatsToggle v-model="showStats" />
                </div>
            </div>

            <!-- KPI Summary Row -->
            <CollapsibleStats :open="showStats" grid-class="grid-cols-2 gap-3 sm:grid-cols-4">
                <Card class="space-y-1 border border-border/80 bg-card p-2.5 sm:p-4">
                    <div class="flex items-center justify-between text-[10px] text-muted-foreground sm:text-xs">
                        <span>Total Customers</span>
                        <Users class="size-4 text-primary" />
                    </div>
                    <div class="font-mono text-lg font-black text-foreground sm:text-2xl">{{ totalCustomers }}</div>
                    <span class="hidden text-[10px] text-muted-foreground sm:block">{{ repeatCustomers }} repeat buyers</span>
                </Card>
                <Card class="space-y-1 border border-border/80 bg-card p-2.5 sm:p-4">
                    <div class="flex items-center justify-between text-[10px] text-muted-foreground sm:text-xs">
                        <span>Total Revenue</span>
                        <TrendingUp class="size-4 text-emerald-600" />
                    </div>
                    <div class="font-mono text-lg font-black text-emerald-600 dark:text-emerald-400 sm:text-2xl">
                        {{ formatCurrency(totalRevenue) }}
                    </div>
                    <span class="hidden text-[10px] text-muted-foreground sm:block">From named customers</span>
                </Card>
                <Card class="space-y-1 border border-border/80 bg-card p-2.5 sm:p-4">
                    <div class="flex items-center justify-between text-[10px] text-muted-foreground sm:text-xs">
                        <span>Avg. Spend</span>
                        <ShoppingBag class="size-4 text-sky-500" />
                    </div>
                    <div class="font-mono text-lg font-black text-foreground sm:text-2xl">
                        {{ totalCustomers > 0 ? formatCurrency(totalRevenue / totalCustomers) : formatCurrency(0) }}
                    </div>
                    <span class="hidden text-[10px] text-muted-foreground sm:block">Per customer</span>
                </Card>
                <Card class="space-y-1 border border-border/80 bg-card p-2.5 sm:p-4">
                    <div class="flex items-center justify-between text-[10px] text-muted-foreground sm:text-xs">
                        <span>Outstanding Credit</span>
                        <Wallet class="size-4 text-amber-500" />
                    </div>
                    <div class="font-mono text-lg font-black text-amber-600 dark:text-amber-400 sm:text-2xl">
                        {{ formatCurrency(totalOutstanding) }}
                    </div>
                    <span class="hidden text-[10px] text-muted-foreground sm:block">Unpaid balances</span>
                </Card>
            </CollapsibleStats>

            <!-- DataTable -->
            <DataTable
                :columns="columns"
                :data="customerList"
                search-placeholder="Search customer, phone, email..."
                :search-keys="['name', 'phone', 'email', 'group']"
            >
                <template #cell-name="{ row }">
                    <div>
                        <div class="font-bold text-foreground">{{ row.name }}</div>
                        <div class="text-[11px] text-muted-foreground">{{ row.email || '—' }}</div>
                    </div>
                </template>

                <template #cell-phone="{ row }">
                    <span class="flex items-center gap-1 font-mono text-xs">
                        <Phone class="size-3 text-muted-foreground" />
                        {{ row.phone }}
                    </span>
                </template>

                <template #cell-visits="{ row }">
                    <div class="flex flex-col items-center">
                        <span class="font-mono text-sm font-bold text-foreground">{{ row.salesCount }}</span>
                        <span class="text-[10px] text-muted-foreground">{{ row.lastVisit ? `Last: ${row.lastVisit}` : 'No visits yet' }}</span>
                    </div>
                </template>

                <template #cell-totalSpent="{ row }">
                    <span :class="['font-mono text-xs font-bold', row.totalSpent > 0 ? 'text-emerald-600' : 'text-muted-foreground']">
                        {{ formatCurrency(row.totalSpent) }}
                    </span>
                </template>

                <template #cell-group="{ row }">
                    <Badge :variant="row.group === 'Wholesale' ? 'info' : row.group === 'VIP' ? 'warning' : 'outline'" class="text-[10px]">
                        {{ row.group }}
                    </Badge>
                </template>

                <template #cell-currentBalance="{ row }">
                    <span :class="['font-mono text-xs font-bold', row.currentBalance > 0 ? 'text-amber-600' : 'text-muted-foreground']">
                        {{ formatCurrency(row.currentBalance) }}
                    </span>
                </template>

                <template #cell-actions="{ row }">
                    <div class="flex items-center justify-end gap-1.5">
                        <!-- View Receipts -->
                        <Button
                            variant="outline"
                            size="sm"
                            class="h-7 gap-1.5 border-sky-500/30 px-2.5 text-xs text-sky-700 hover:bg-sky-500/10 dark:text-sky-300"
                            @click="openReceiptsModal(row)"
                        >
                            <Receipt class="size-3.5" />
                            Receipts
                            <Badge v-if="row.salesCount > 0" variant="outline" class="ml-0.5 px-1 py-0 font-mono text-[9px]">
                                {{ row.salesCount }}
                            </Badge>
                        </Button>

                        <!-- Collect Credit Payment -->
                        <Button
                            v-if="row.currentBalance > 0"
                            size="sm"
                            class="h-7 bg-primary px-2.5 text-xs text-primary-foreground hover:bg-primary/90"
                            @click="openPayModal(row)"
                        >
                            Collect
                        </Button>

                        <!-- Delete -->
                        <Button
                            variant="ghost"
                            size="sm"
                            class="h-7 gap-1.5 px-2 text-muted-foreground hover:text-destructive"
                            @click="openDeleteCustomer(row)"
                        >
                            <Trash2 class="size-3.5" />
                            <span class="inline text-xs sm:hidden">Delete</span>
                        </Button>
                    </div>
                </template>
            </DataTable>
        </div>

        <!-- ── New Customer Modal ───────────────────────────────────────── -->
        <Dialog :open="newCustomerModal" @update:open="(v) => (newCustomerModal = v)">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle class="text-base font-bold">Register Customer Account</DialogTitle>
                </DialogHeader>
                <div class="space-y-3 py-2 text-xs">
                    <div>
                        <Label class="text-xs">Full Name / Company Name</Label>
                        <Input v-model="newCust.name" placeholder="e.g. Ochieng Supermarket" class="mt-1 text-xs" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <Label class="text-xs">Phone Number</Label>
                            <Input v-model="newCust.phone" placeholder="+254 7XX XXX XXX" class="mt-1 font-mono text-xs" />
                        </div>
                        <div>
                            <Label class="text-xs">Email Address</Label>
                            <Input v-model="newCust.email" type="email" placeholder="client@example.com" class="mt-1 text-xs" />
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <Label class="text-xs">Tier Group</Label>
                            <select v-model="newCust.group" class="mt-1 h-9 w-full rounded-md border border-input bg-background px-3 text-xs">
                                <option value="Retail">Retail</option>
                                <option value="Wholesale">Wholesale</option>
                                <option value="VIP">VIP</option>
                                <option value="Corporate">Corporate</option>
                            </select>
                        </div>
                        <div>
                            <Label class="text-xs">Credit Limit (KES)</Label>
                            <Input v-model.number="newCust.credit_limit" type="number" class="mt-1 font-mono text-xs font-bold" />
                        </div>
                    </div>
                    <div>
                        <Label class="text-xs">Internal Notes</Label>
                        <Input v-model="newCust.notes" placeholder="e.g. Delivery terms or payment schedule" class="mt-1 text-xs" />
                    </div>
                </div>
                <DialogFooter class="gap-2">
                    <Button variant="ghost" size="sm" @click="newCustomerModal = false">Cancel</Button>
                    <Button size="sm" class="bg-primary" @click="handleCreateCustomer">Save Customer</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- ── Collect Credit Payment Modal ────────────────────────────── -->
        <Dialog :open="payCreditModal" @update:open="(v) => (payCreditModal = v)">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle class="text-base font-bold">Collect Customer Credit Payment</DialogTitle>
                </DialogHeader>
                <div class="space-y-3 py-2 text-xs">
                    <p class="font-semibold text-foreground">{{ selectedCust?.name }}</p>
                    <p class="text-muted-foreground">Outstanding Balance: {{ formatCurrency(selectedCust?.currentBalance || 0) }}</p>
                    <div>
                        <Label class="text-xs">Amount Collected (KES)</Label>
                        <Input v-model.number="paymentReceived" type="number" class="mt-1 font-mono font-bold" />
                    </div>
                </div>
                <DialogFooter class="gap-2">
                    <Button variant="ghost" size="sm" @click="payCreditModal = false">Cancel</Button>
                    <Button size="sm" class="bg-primary" @click="handleRecordCustomerPayment">Record Receipt</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- ── Receipts History Modal ───────────────────────────────────── -->
        <Dialog :open="receiptsModalOpen" @update:open="(v) => (receiptsModalOpen = v)">
            <DialogContent class="w-[96vw] sm:max-w-4xl">
                <DialogHeader>
                    <DialogTitle class="flex items-center gap-2 text-base font-bold">
                        <Receipt class="size-4 text-primary" />
                        Purchase History — {{ receiptsTarget?.name }}
                    </DialogTitle>
                </DialogHeader>

                <!-- Customer Stats Banner -->
                <div class="grid grid-cols-3 gap-3 text-xs">
                    <div class="rounded-xl border border-border/80 bg-muted/30 p-3">
                        <span class="flex items-center gap-1 text-muted-foreground"> <ShoppingBag class="size-3 text-sky-500" /> Total Visits </span>
                        <p class="mt-0.5 font-mono text-base font-bold text-foreground">{{ receiptsTarget?.salesCount ?? 0 }}</p>
                    </div>
                    <div class="rounded-xl border border-border/80 bg-muted/30 p-3">
                        <span class="flex items-center gap-1 text-muted-foreground">
                            <TrendingUp class="size-3 text-emerald-500" /> Total Spent
                        </span>
                        <p class="mt-0.5 font-mono text-base font-bold text-emerald-600">{{ formatCurrency(receiptsTarget?.totalSpent ?? 0) }}</p>
                    </div>
                    <div class="rounded-xl border border-border/80 bg-muted/30 p-3">
                        <span class="flex items-center gap-1 text-muted-foreground"> <CalendarDays class="size-3 text-primary" /> Last Visit </span>
                        <p class="mt-0.5 text-xs font-bold text-foreground">{{ receiptsTarget?.lastVisit ?? 'No visits yet' }}</p>
                    </div>
                </div>

                <!-- Contact info -->
                <div class="flex items-center gap-4 px-1 text-xs text-muted-foreground">
                    <span class="flex items-center gap-1"> <Phone class="size-3" /> {{ receiptsTarget?.phone }} </span>
                    <span v-if="receiptsTarget?.email" class="flex items-center gap-1">
                        <ArrowUpRight class="size-3" /> {{ receiptsTarget.email }}
                    </span>
                    <Badge
                        :variant="receiptsTarget?.group === 'Wholesale' ? 'info' : receiptsTarget?.group === 'VIP' ? 'warning' : 'outline'"
                        class="text-[10px]"
                    >
                        {{ receiptsTarget?.group }}
                    </Badge>
                </div>

                <!-- Receipts Table -->
                <div class="overflow-x-auto rounded-xl border border-border/80">
                    <table class="w-full whitespace-nowrap text-left text-xs">
                        <thead class="border-b border-border/70 bg-muted/40 text-muted-foreground">
                            <tr>
                                <th class="px-4 py-2.5 font-semibold">Receipt #</th>
                                <th class="px-4 py-2.5 font-semibold">Date & Time</th>
                                <th class="px-4 py-2.5 font-semibold">Payment Method</th>
                                <th class="px-4 py-2.5 text-right font-semibold">Amount (KES)</th>
                                <th class="px-4 py-2.5 text-center font-semibold">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border/60">
                            <tr v-for="receipt in receiptsTarget?.recentReceipts" :key="receipt.id" class="hover:bg-muted/30">
                                <td class="px-4 py-3 font-mono font-bold text-foreground">{{ receipt.receipt_number }}</td>
                                <td class="px-4 py-3 font-mono text-muted-foreground">{{ receipt.created_at }}</td>
                                <td class="px-4 py-3">
                                    <div class="space-y-0.5">
                                        <Badge :variant="paymentMethodBadgeVariant(receipt.payment_method)" class="text-[10px]">
                                            {{ receipt.payment_method }}
                                        </Badge>
                                        <div v-if="receipt.mpesa_code" class="font-mono text-[10px] text-muted-foreground">
                                            Ref: {{ receipt.mpesa_code }}
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right font-mono font-bold text-emerald-600">
                                    {{ formatCurrency(receipt.total) }}
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <Badge variant="success" class="text-[10px]">{{ receipt.payment_status }}</Badge>
                                </td>
                            </tr>
                            <tr v-if="!receiptsTarget?.recentReceipts?.length">
                                <td colspan="5" class="px-4 py-10 text-center text-muted-foreground">
                                    <div class="flex flex-col items-center gap-2">
                                        <Receipt class="size-8 opacity-30" />
                                        <p class="text-xs">No receipts linked to this customer yet.</p>
                                        <p class="text-[11px] opacity-70">
                                            Receipts are captured automatically when a phone number is entered at checkout.
                                        </p>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <DialogFooter>
                    <Button variant="outline" size="sm" @click="receiptsModalOpen = false">Close</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- ── Delete Customer Confirm ─────────────────────────────────── -->
        <ConfirmDialog
            v-model:open="deleteConfirmOpen"
            title="Delete Customer Account"
            description="Are you sure you want to permanently delete this customer record? All linked contact information and historical ledger tags will be removed."
            :item-name="customerToDelete ? `${customerToDelete.name} (${customerToDelete.phone || 'No phone'})` : undefined"
            :warning-note="
                customerToDelete && customerToDelete.currentBalance > 0
                    ? `Caution: This customer has an active outstanding balance of ${formatCurrency(customerToDelete.currentBalance)}. Deleting the account will complicate ledger credit tracking.`
                    : undefined
            "
            confirm-text="Yes, Delete Customer"
            :loading="isDeletingCustomer"
            @confirm="confirmDeleteCustomer"
        />
    </AppLayout>
</template>
