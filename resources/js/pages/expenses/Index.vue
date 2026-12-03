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
import { useFeatures } from '@/composables/useFeatures';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { CalendarDays, Pencil, Plus, Receipt, Trash2, TrendingDown } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const showStats = ref(false);

interface ExpenseRecord {
    id: number;
    title: string;
    category: string;
    amount: number;
    date: string;
    payment_method: string;
    description: string | null;
    branch_id: number | null;
    branch: string | null;
    logged_by: string;
}

const props = defineProps<{
    expenses: ExpenseRecord[];
    branches: { id: number; name: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Expenses', href: '/expenses' },
];

const { isMultiBranch } = useFeatures();
const { success, error } = useToast();
const categories = ['Rent', 'Electricity / Utilities', 'Transport & Logistics', 'Salaries & Wages', 'Maintenance', 'Marketing', 'Other Overheads'];
const localDate = (date = new Date()) => {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
};
const monthStart = localDate(new Date(new Date().getFullYear(), new Date().getMonth(), 1));
const today = localDate();

const expensesList = computed(() => {
    return props.expenses.map((expense) => ({
        ...expense,
        reference: `EXP-${expense.id}`,
        description: expense.description || expense.title,
        paymentMethod: expense.payment_method,
        recordedBy: expense.logged_by,
    }));
});

const columns = computed(() => [
    { key: 'reference', label: 'Expense #' },
    { key: 'date', label: 'Date' },
    { key: 'category', label: 'Category' },
    { key: 'description', label: 'Description' },
    { key: 'amount', label: 'Amount (KES)', align: 'right' as const },
    { key: 'paymentMethod', label: 'Payment Method' },
    ...(isMultiBranch.value ? [{ key: 'branch', label: 'Branch' }] : []),
    { key: 'recordedBy', label: 'Recorded By' },
    { key: 'actions', label: 'Actions', align: 'right' as const },
]);

const newExpenseModal = ref(false);
const expenseForm = ref({
    id: null as number | null,
    title: '',
    category: 'Other Overheads',
    description: '',
    amount: null as number | null,
    date: today,
    payment_method: 'Cash',
    branch_id: null as number | null,
});
const isSubmitting = ref(false);
const expenseToDelete = ref<ExpenseRecord | null>(null);
const isDeleting = ref(false);
const startDate = ref(monthStart);
const endDate = ref(today);
const selectedCategory = ref('all');

const filteredExpenses = computed(() => {
    return expensesList.value.filter((expense) => {
        if (startDate.value && expense.date < startDate.value) return false;
        if (endDate.value && expense.date > endDate.value) return false;
        if (selectedCategory.value !== 'all' && expense.category !== selectedCategory.value) return false;
        return true;
    });
});
const filteredTotal = computed(() => filteredExpenses.value.reduce((sum, expense) => sum + Number(expense.amount), 0));
const monthTotal = computed(() =>
    expensesList.value
        .filter((expense) => expense.date >= monthStart && expense.date <= today)
        .reduce((sum, expense) => sum + Number(expense.amount), 0),
);
const categoryOptions = computed(() => [...new Set(expensesList.value.map((expense) => expense.category))].sort());

const resetExpenseForm = () => {
    expenseForm.value = {
        id: null,
        title: '',
        category: 'Other Overheads',
        description: '',
        amount: null,
        date: today,
        payment_method: 'Cash',
        branch_id: null,
    };
};

const openNewExpense = () => {
    resetExpenseForm();
    newExpenseModal.value = true;
};

const openEditExpense = (expense: ExpenseRecord) => {
    expenseForm.value = {
        id: expense.id,
        title: expense.title,
        category: expense.category,
        description: expense.description ?? '',
        amount: expense.amount,
        date: expense.date,
        payment_method: expense.payment_method,
        branch_id: expense.branch_id,
    };
    newExpenseModal.value = true;
};

const handleRecordExpense = () => {
    const payload = {
        title: expenseForm.value.title.trim() || expenseForm.value.description.trim() || expenseForm.value.category,
        category: expenseForm.value.category,
        amount: expenseForm.value.amount,
        date: expenseForm.value.date,
        payment_method: expenseForm.value.payment_method,
        branch_id: expenseForm.value.branch_id,
        description: expenseForm.value.description.trim() || null,
    };
    isSubmitting.value = true;

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            newExpenseModal.value = false;
            success(expenseForm.value.id ? 'Expense Updated' : 'Expense Recorded', `${formatCurrency(expenseForm.value.amount ?? 0)} saved.`);
            resetExpenseForm();
        },
        onError: (errs: Record<string, string>) => error('Failed', Object.values(errs)[0] || 'Could not save the expense.'),
        onFinish: () => (isSubmitting.value = false),
    };

    if (expenseForm.value.id) {
        router.patch(`/expenses/${expenseForm.value.id}`, payload, options);
    } else {
        router.post('/expenses', payload, options);
    }
};

const confirmDeleteExpense = () => {
    if (!expenseToDelete.value) return;
    isDeleting.value = true;

    router.delete(`/expenses/${expenseToDelete.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            success('Expense Deleted', `${expenseToDelete.value?.title ?? 'Expense'} was removed.`);
            expenseToDelete.value = null;
        },
        onError: (errs) => error('Delete Failed', (Object.values(errs)[0] as string) || 'Could not delete the expense.'),
        onFinish: () => (isDeleting.value = false),
    });
};
</script>

<template>
    <Head title="Expense Tracking" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="w-full space-y-6 px-4 py-4 sm:px-6 sm:py-6 lg:py-8">
            <!-- Header -->
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-2xl font-bold text-foreground">Expenses & Petty Cash</h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">
                        Record branch operating overheads (rent, electricity, salaries, transport, maintenance).
                    </p>
                </div>

                <div class="scrollbar-none flex items-center gap-1.5 overflow-x-auto pb-0.5 sm:overflow-visible sm:pb-0">
                    <Button
                        size="sm"
                        class="h-8 shrink-0 gap-1.5 bg-primary px-2.5 text-[11px] sm:h-9 sm:px-3 sm:text-xs"
                        @click="openNewExpense"
                        title="Record Expense"
                    >
                        <Plus class="size-3.5" />
                        <span class="hidden sm:inline">Record Expense</span>
                    </Button>
                    <StatsToggle v-model="showStats" />
                </div>
            </div>

            <CollapsibleStats :open="showStats" grid-class="grid-cols-2 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <Card class="space-y-1 border border-border/80 bg-card p-2.5 sm:p-4">
                    <div class="flex items-center justify-between text-[10px] text-muted-foreground sm:text-xs">
                        <span class="truncate">Period Expenses</span>
                        <TrendingDown class="size-4 shrink-0 text-rose-500" />
                    </div>
                    <div class="truncate font-mono text-lg font-black text-foreground sm:text-2xl">{{ formatCurrency(filteredTotal) }}</div>
                    <span class="hidden text-[10px] text-muted-foreground sm:block">{{ filteredExpenses.length }} records</span>
                </Card>
                <Card class="space-y-1 border border-border/80 bg-card p-2.5 sm:p-4">
                    <div class="flex items-center justify-between text-[10px] text-muted-foreground sm:text-xs">
                        <span class="truncate">Month to Date</span>
                        <CalendarDays class="size-4 shrink-0 text-primary" />
                    </div>
                    <div class="truncate font-mono text-lg font-black text-foreground sm:text-2xl">{{ formatCurrency(monthTotal) }}</div>
                    <span class="hidden text-[10px] text-muted-foreground sm:block">{{ monthStart }} to {{ today }}</span>
                </Card>
                <Card class="col-span-2 space-y-1 border border-border/80 bg-card p-2.5 sm:col-span-1 sm:p-4">
                    <div class="flex items-center justify-between text-[10px] text-muted-foreground sm:text-xs">
                        <span class="truncate">Recorded Expenses</span>
                        <Receipt class="size-4 shrink-0 text-sky-600" />
                    </div>
                    <div class="truncate font-mono text-lg font-black text-foreground sm:text-2xl">{{ expensesList.length }}</div>
                    <span class="hidden text-[10px] text-muted-foreground sm:block">Across all recorded dates</span>
                </Card>
            </CollapsibleStats>

            <!-- DataTable -->
            <DataTable
                :columns="columns"
                :data="filteredExpenses"
                search-placeholder="Search expense, category, description..."
                :search-keys="['reference', 'title', 'category', 'description', 'paymentMethod', 'recordedBy', 'branch']"
            >
                <template #filters>
                    <div class="flex flex-wrap items-center gap-2">
                        <Input v-model="startDate" type="date" aria-label="Filter expenses from date" class="h-9 w-36 text-xs" />
                        <Input v-model="endDate" type="date" aria-label="Filter expenses through date" class="h-9 w-36 text-xs" />
                        <select
                            v-model="selectedCategory"
                            aria-label="Filter expenses by category"
                            class="h-9 rounded-md border border-input bg-background px-2 text-xs"
                        >
                            <option value="all">All categories</option>
                            <option v-for="category in categoryOptions" :key="category" :value="category">{{ category }}</option>
                        </select>
                        <Button
                            v-if="startDate !== monthStart || endDate !== today || selectedCategory !== 'all'"
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-9 text-xs"
                            @click="
                                startDate = '';
                                endDate = '';
                                selectedCategory = 'all';
                            "
                        >
                            Clear filters
                        </Button>
                    </div>
                </template>

                <template #cell-reference="{ row }">
                    <span class="font-mono font-bold text-primary">{{ row.reference }}</span>
                </template>

                <template #cell-date="{ row }">
                    <span class="whitespace-nowrap">{{ row.date }}</span>
                </template>

                <template #cell-category="{ row }">
                    <span class="font-semibold">{{ row.category }}</span>
                </template>

                <template #cell-amount="{ row }">
                    <span class="font-mono font-bold text-rose-600">{{ formatCurrency(Number(row.amount)) }}</span>
                </template>

                <template #cell-paymentMethod="{ row }">
                    <Badge variant="outline">{{ row.paymentMethod }}</Badge>
                </template>

                <template #cell-actions="{ row }">
                    <div class="flex justify-end gap-1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="size-8 sm:size-8"
                            :aria-label="`Edit ${row.reference}`"
                            @click="openEditExpense(row)"
                        >
                            <Pencil class="size-3.5" />
                            <span class="inline sm:hidden">Edit Expense</span>
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="size-8 text-destructive hover:text-destructive sm:size-8"
                            :aria-label="`Delete ${row.reference}`"
                            @click="expenseToDelete = row"
                        >
                            <Trash2 class="size-3.5" />
                            <span class="inline sm:hidden">Delete Expense</span>
                        </Button>
                    </div>
                </template>
            </DataTable>
        </div>

        <!-- New Expense Modal -->
        <Dialog :open="newExpenseModal" @update:open="(v) => (newExpenseModal = v)">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle class="text-base font-bold">{{ expenseForm.id ? 'Edit Store Expense' : 'Record Store Expense' }}</DialogTitle>
                </DialogHeader>
                <div class="grid gap-3 py-2 text-xs sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <Label for="expense-title" class="text-xs">Expense title</Label>
                        <Input id="expense-title" v-model="expenseForm.title" placeholder="e.g. Shop rent for October" class="mt-1 text-xs" />
                    </div>
                    <div>
                        <Label for="expense-category" class="text-xs">Expense category</Label>
                        <select
                            id="expense-category"
                            v-model="expenseForm.category"
                            class="mt-1 h-9 w-full rounded-md border border-input bg-background px-3 text-xs"
                        >
                            <option v-for="category in categories" :key="category" :value="category">{{ category }}</option>
                        </select>
                    </div>
                    <div>
                        <Label for="expense-date" class="text-xs">Date</Label>
                        <Input id="expense-date" v-model="expenseForm.date" type="date" class="mt-1 text-xs" />
                    </div>
                    <div>
                        <Label for="expense-amount" class="text-xs">Amount (KES)</Label>
                        <Input
                            id="expense-amount"
                            v-model.number="expenseForm.amount"
                            type="number"
                            min="0.01"
                            step="0.01"
                            class="mt-1 font-mono text-xs font-bold"
                        />
                    </div>
                    <div>
                        <Label for="expense-payment-method" class="text-xs">Payment method</Label>
                        <select
                            id="expense-payment-method"
                            v-model="expenseForm.payment_method"
                            class="mt-1 h-9 w-full rounded-md border border-input bg-background px-3 text-xs"
                        >
                            <option value="Petty Cash">Petty Cash</option>
                            <option value="M-Pesa Till">M-Pesa Till</option>
                            <option value="Bank Transfer">Bank Transfer</option>
                            <option value="Cash">Cash</option>
                        </select>
                    </div>
                    <div v-if="isMultiBranch && branches.length">
                        <Label for="expense-branch" class="text-xs">Branch</Label>
                        <select
                            id="expense-branch"
                            v-model="expenseForm.branch_id"
                            class="mt-1 h-9 w-full rounded-md border border-input bg-background px-3 text-xs"
                        >
                            <option :value="null">Not branch-specific</option>
                            <option v-for="branch in branches" :key="branch.id" :value="branch.id">{{ branch.name }}</option>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <Label for="expense-description" class="text-xs">Description / reason</Label>
                        <textarea
                            id="expense-description"
                            v-model="expenseForm.description"
                            rows="3"
                            maxlength="5000"
                            placeholder="Add notes or a reason for this expense"
                            class="mt-1 w-full rounded-md border border-input bg-background px-3 py-2 text-xs"
                        ></textarea>
                    </div>
                </div>
                <DialogFooter class="gap-2">
                    <Button type="button" variant="ghost" size="sm" :disabled="isSubmitting" @click="newExpenseModal = false">Cancel</Button>
                    <Button
                        type="button"
                        size="sm"
                        class="bg-primary"
                        :disabled="isSubmitting || !expenseForm.amount || expenseForm.amount <= 0 || !expenseForm.date"
                        @click="handleRecordExpense"
                    >
                        {{ expenseForm.id ? 'Save Changes' : 'Record Expense' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            :open="Boolean(expenseToDelete)"
            title="Delete this expense?"
            description="This expense record will be permanently removed from the tenant ledger."
            :item-name="expenseToDelete?.title"
            :loading="isDeleting"
            @update:open="
                (open) => {
                    if (!open && !isDeleting) expenseToDelete = null;
                }
            "
            @confirm="confirmDeleteExpense"
        />
    </AppLayout>
</template>
