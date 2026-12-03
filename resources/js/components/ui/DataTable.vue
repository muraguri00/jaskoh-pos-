<script setup lang="ts" generic="T extends Record<string, any>">
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight, MoreVertical, Search } from 'lucide-vue-next';
import { computed, onMounted, ref, watch } from 'vue';

interface Column {
    key: string;
    label: string;
    class?: string;
    align?: 'left' | 'center' | 'right';
}

const props = withDefaults(
    defineProps<{
        columns: Column[];
        data: T[];
        searchable?: boolean;
        searchPlaceholder?: string;
        searchKeys?: string[];
        pageSize?: number;
        title?: string;
        description?: string;
        maxHeight?: string;
        stickyHeader?: boolean;
        searchId?: string;
        loading?: boolean;
    }>(),
    {
        searchable: true,
        searchPlaceholder: 'Search records...',
        pageSize: 10,
        stickyHeader: false,
        loading: false,
    },
);

const searchQuery = ref('');
const currentPage = ref(1);
const localPageSize = ref(props.pageSize);
const pageSizeOptions = [5, 10, 20, 50, 100];

// Fast mobile skeleton loader state (active briefly on mount or page turns for instant visual feedback)
const isFastLoading = ref(true);

onMounted(() => {
    const timer = setTimeout(() => {
        isFastLoading.value = false;
    }, 200);
    return () => clearTimeout(timer);
});

// Mobile Compact List Columns & Actions Logic
const isActionColumn = (key: string) => key === 'actions' || key === 'action';
const nonActionColumns = computed(() => props.columns.filter((col) => !isActionColumn(col.key)));
const actionColumn = computed(() => props.columns.find((col) => isActionColumn(col.key)));
const primaryColumn = computed(() => nonActionColumns.value[0] || null);
const nonPrimaryDataColumns = computed(() => nonActionColumns.value.slice(1));

// Mobile Detail Dialog State
const detailDialogOpen = ref(false);
const selectedRow = ref<T | null>(null);

const openRowDetail = (row: T) => {
    selectedRow.value = row;
    detailDialogOpen.value = true;
};

// Mobile 3-dot dropdown menu open row index
const activeActionsRowIdx = ref<number | null>(null);

watch(
    () => props.pageSize,
    (val) => {
        if (val) localPageSize.value = val;
    },
);

const filteredData = computed(() => {
    if (!searchQuery.value.trim()) {
        return props.data;
    }
    const q = searchQuery.value.toLowerCase().trim();
    return props.data.filter((item) => {
        if (props.searchKeys && props.searchKeys.length > 0) {
            return props.searchKeys.some((k) => {
                const val = item[k];
                return val !== undefined && val !== null && String(val).toLowerCase().includes(q);
            });
        }
        return Object.values(item).some((val) => {
            return val !== undefined && val !== null && String(val).toLowerCase().includes(q);
        });
    });
});

const totalPages = computed(() => {
    return Math.ceil(filteredData.value.length / localPageSize.value) || 1;
});

const paginatedData = computed(() => {
    const start = (currentPage.value - 1) * localPageSize.value;
    return filteredData.value.slice(start, start + localPageSize.value);
});

const goToPage = (page: number) => {
    if (page >= 1 && page <= totalPages.value) {
        currentPage.value = page;
        isFastLoading.value = true;
        setTimeout(() => {
            isFastLoading.value = false;
        }, 150);
    }
};

const visiblePages = computed(() => {
    const total = totalPages.value;
    const curr = currentPage.value;
    if (total <= 5) {
        return Array.from({ length: total }, (_, i) => i + 1);
    }
    const pages: (number | string)[] = [];
    if (curr <= 3) {
        pages.push(1, 2, 3, 4, '...', total);
    } else if (curr >= total - 2) {
        pages.push(1, '...', total - 3, total - 2, total - 1, total);
    } else {
        pages.push(1, '...', curr - 1, curr, curr + 1, '...', total);
    }
    return pages;
});

watch([searchQuery, localPageSize], () => {
    currentPage.value = 1;
});
</script>

<template>
    <div class="min-w-0 max-w-full space-y-3 sm:space-y-4">
        <!-- Header & Search Toolbar -->
        <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
            <div v-if="title || description">
                <h3 v-if="title" class="text-sm sm:text-base font-semibold text-foreground">{{ title }}</h3>
                <p v-if="description" class="text-[11px] sm:text-xs text-muted-foreground">{{ description }}</p>
            </div>

            <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                <div v-if="searchable" :id="searchId || 'data-table-search-box'" class="relative w-full sm:w-auto sm:min-w-[220px]">
                    <Search class="absolute left-2.5 top-2.5 size-4 text-muted-foreground" />
                    <Input
                        v-model="searchQuery"
                        :placeholder="searchPlaceholder"
                        class="h-9 pl-8 text-xs bg-background w-full"
                        @input="currentPage = 1"
                    />
                </div>
                <slot name="filters" />
                <slot name="actions" />
            </div>
        </div>

        <!-- Table Container with Horizontal & Optional Vertical Scroll -->
        <div class="min-w-0 max-w-full overflow-hidden rounded-xl border border-border/80 bg-card shadow-sm">
            <!-- Compact list view on phones; the full table remains unchanged from the sm breakpoint upward. -->
            <div class="space-y-2.5 bg-muted/20 p-2 sm:hidden">
                <!-- Fast skeleton loader for mobile mode only -->
                <template v-if="isFastLoading || loading">
                    <div
                        v-for="i in 3"
                        :key="`mobile-skeleton-${i}`"
                        class="animate-[pulse_0.75s_ease-in-out_infinite] space-y-2 rounded-xl border border-border/60 bg-card p-3 shadow-xs"
                    >
                        <div class="flex items-center justify-between gap-2 border-b border-border/40 pb-2">
                            <div class="flex items-center gap-2 min-w-0 flex-1">
                                <div class="size-6 shrink-0 rounded-md bg-muted/80"></div>
                                <div class="h-4 w-32 rounded bg-muted/80"></div>
                            </div>
                            <div class="h-4 w-12 rounded bg-muted/50"></div>
                        </div>
                        <div class="space-y-2 pt-0.5">
                            <div class="flex items-center justify-between gap-3">
                                <div class="h-3 w-16 rounded bg-muted/60"></div>
                                <div class="h-3 w-28 rounded bg-muted/80"></div>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <div class="h-3 w-20 rounded bg-muted/60"></div>
                                <div class="h-3 w-20 rounded bg-muted/80"></div>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <div class="h-3 w-14 rounded bg-muted/60"></div>
                                <div class="h-3 w-24 rounded bg-muted/80"></div>
                            </div>
                        </div>
                    </div>
                </template>

                <template v-else>
                    <div
                        v-for="(row, idx) in paginatedData"
                        :key="idx"
                    class="group relative space-y-2 rounded-xl border border-border/70 bg-card p-3 shadow-xs transition-all active:scale-[0.99] hover:border-primary/40 hover:bg-muted/20 cursor-pointer"
                    @click="openRowDetail(row)"
                >
                    <!-- Card Header: 3-dot vertical actions on top left + Primary column data -->
                    <div class="flex items-center justify-between gap-2 border-b border-border/50 pb-2">
                        <div class="flex items-center gap-1.5 min-w-0 flex-1">
                            <!-- Three-dot vertical icon on the top left to display the other actions on mobile mode only -->
                            <DropdownMenu
                                v-if="actionColumn"
                                :open="activeActionsRowIdx === idx"
                                @update:open="(val: boolean) => activeActionsRowIdx = val ? idx : null"
                            >
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        class="size-7 shrink-0 -ml-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                                        title="Actions"
                                        aria-label="Row actions"
                                        @click.stop
                                    >
                                        <MoreVertical class="size-4" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="start"
                                    side="bottom"
                                    class="w-36 p-1 shadow-lg border-border/80"
                                    @click.stop
                                >
                                    <DropdownMenuLabel class="px-2 py-1 text-[10px] font-semibold uppercase tracking-wider text-muted-foreground">
                                        Actions
                                    </DropdownMenuLabel>
                                    <DropdownMenuSeparator />
                                    <div
                                        class="flex flex-col gap-1 [&>div]:flex-col [&>div]:items-stretch [&>div]:gap-1 [&_button]:w-full [&_button]:justify-start [&_button]:h-8 [&_button]:px-2.5 [&_button]:text-xs [&_button]:font-medium [&_button]:rounded-md [&_button]:gap-2.5 [&_span]:!inline [&_span]:text-xs"
                                        @click="activeActionsRowIdx = null"
                                    >
                                        <slot :name="`cell-${actionColumn.key}`" :row="row" :value="row[actionColumn.key]" />
                                    </div>
                                </DropdownMenuContent>
                            </DropdownMenu>

                            <!-- Primary Column Data (e.g. Name, PO#, Receipt#) -->
                            <div v-if="primaryColumn" class="min-w-0 flex-1">
                                <div class="text-xs font-bold text-foreground truncate">
                                    <slot :name="`cell-${primaryColumn.key}`" :row="row" :value="row[primaryColumn.key]">
                                        {{ row[primaryColumn.key] }}
                                    </slot>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Card Body: Key Data Fields (no action buttons cluttering the card) -->
                    <div class="space-y-1.5 pt-0.5">
                        <div
                            v-for="col in nonPrimaryDataColumns"
                            :key="col.key"
                            class="flex min-w-0 items-start justify-between gap-3 text-xs"
                        >
                            <span class="shrink-0 text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">
                                {{ col.label }}
                            </span>
                            <span
                                :class="[
                                    'min-w-0 text-right text-xs font-medium [overflow-wrap:anywhere]',
                                    col.align === 'center' ? 'text-center' : col.align === 'left' ? 'text-left' : 'text-foreground',
                                    col.class,
                                ]"
                            >
                                <slot :name="`cell-${col.key}`" :row="row" :value="row[col.key]">
                                    {{ row[col.key] }}
                                </slot>
                            </span>
                        </div>
                    </div>
                </div>

                <div v-if="paginatedData.length === 0" class="px-4 py-10 text-center text-muted-foreground">
                    <slot name="empty">
                        <div class="flex flex-col items-center justify-center gap-1">
                            <p class="text-sm font-medium">No matching records found</p>
                            <p class="text-xs text-muted-foreground">Try adjusting your search query or filters</p>
                        </div>
                    </slot>
                </div>
                </template>
            </div>

            <div :class="['hidden min-w-0 max-w-full overflow-x-auto scrollbar-thin sm:block', maxHeight ? `${maxHeight} overflow-y-auto` : '']">
                <table class="w-full text-left text-xs whitespace-nowrap [overflow-wrap:anywhere] sm:whitespace-normal">
                    <thead :class="['border-b border-border/70 bg-muted/40 text-muted-foreground', (stickyHeader || maxHeight) ? 'sticky top-0 z-10 bg-muted/95 backdrop-blur-xs shadow-xs' : '']">
                        <tr>
                            <th
                                v-for="col in columns"
                                :key="col.key"
                                :class="[
                                    'px-3 sm:px-4 py-3 font-semibold uppercase tracking-wider text-[11px]',
                                    col.align === 'right' ? 'text-right' : col.align === 'center' ? 'text-center' : 'text-left',
                                    col.class,
                                ]"
                            >
                                {{ col.label }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/60">
                        <tr
                            v-for="(row, idx) in paginatedData"
                            :key="idx"
                            class="transition-colors hover:bg-muted/30"
                        >
                            <td
                                v-for="col in columns"
                                :key="col.key"
                                :class="[
                                    'px-3 sm:px-4 py-3',
                                    col.align === 'right' ? 'text-right' : col.align === 'center' ? 'text-center' : 'text-left',
                                    col.class,
                                ]"
                            >
                                <slot :name="`cell-${col.key}`" :row="row" :value="row[col.key]">
                                    {{ row[col.key] }}
                                </slot>
                            </td>
                        </tr>

                        <tr v-if="paginatedData.length === 0">
                            <td :colspan="columns.length" class="px-4 py-12 text-center text-muted-foreground">
                                <slot name="empty">
                                    <div class="flex flex-col items-center justify-center gap-1">
                                        <p class="text-sm font-medium">No matching records found</p>
                                        <p class="text-xs text-muted-foreground">Try adjusting your search query or filters</p>
                                    </div>
                                </slot>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Unified Pagination Bar -->
            <div
                v-if="filteredData.length > 0"
                class="flex flex-col sm:flex-row items-center justify-between border-t border-border/70 bg-muted/20 px-3 sm:px-4 py-2.5 text-xs text-muted-foreground gap-3 sm:gap-0"
            >
                <!-- Left: Range Summary & Per-Page Selector -->
                <div class="flex items-center gap-3 flex-wrap justify-between w-full sm:w-auto">
                    <div class="text-[11px] sm:text-xs">
                        Showing <span class="font-bold text-foreground">{{ filteredData.length === 0 ? 0 : (currentPage - 1) * localPageSize + 1 }}</span> to
                        <span class="font-bold text-foreground">{{ Math.min(currentPage * localPageSize, filteredData.length) }}</span> of
                        <span class="font-bold text-foreground">{{ filteredData.length }}</span> entries
                    </div>

                    <div class="flex items-center gap-1.5 text-xs text-muted-foreground">
                        <span>Per page:</span>
                        <select
                            v-model.number="localPageSize"
                            class="h-7 rounded-md border border-input bg-background px-2 text-xs font-semibold text-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring"
                        >
                            <option v-for="size in pageSizeOptions" :key="size" :value="size">
                                {{ size }}
                            </option>
                        </select>
                    </div>
                </div>

                <!-- Right: Navigation Controls -->
                <div v-if="totalPages > 1" class="flex items-center gap-1">
                    <Button
                        variant="outline"
                        size="sm"
                        class="h-8 w-8 p-0"
                        :disabled="currentPage === 1"
                        title="First page"
                        @click="goToPage(1)"
                    >
                        <ChevronsLeft class="size-3.5" />
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        class="h-8 w-8 p-0"
                        :disabled="currentPage === 1"
                        title="Previous page"
                        @click="goToPage(currentPage - 1)"
                    >
                        <ChevronLeft class="size-3.5" />
                    </Button>

                    <!-- Page Pills -->
                    <template v-for="(p, i) in visiblePages" :key="i">
                        <span
                            v-if="p === '...'"
                            class="px-2 py-1 text-xs text-muted-foreground select-none"
                        >
                            …
                        </span>
                        <Button
                            v-else
                            :variant="currentPage === p ? 'default' : 'outline'"
                            size="sm"
                            :class="[
                                'h-8 min-w-8 px-2 text-xs font-semibold',
                                currentPage === p ? 'bg-primary text-primary-foreground font-bold shadow-xs' : 'hover:bg-muted/60 text-muted-foreground hover:text-foreground'
                            ]"
                            @click="goToPage(p as number)"
                        >
                            {{ p }}
                        </Button>
                    </template>

                    <Button
                        variant="outline"
                        size="sm"
                        class="h-8 w-8 p-0"
                        :disabled="currentPage === totalPages"
                        title="Next page"
                        @click="goToPage(currentPage + 1)"
                    >
                        <ChevronRight class="size-3.5" />
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        class="h-8 w-8 p-0"
                        :disabled="currentPage === totalPages"
                        title="Last page"
                        @click="goToPage(totalPages)"
                    >
                        <ChevronsRight class="size-3.5" />
                    </Button>
                </div>
            </div>
        </div>

        <!-- Mobile Record Details Dialog (opened by tapping on data card in mobile mode) -->
        <Dialog v-model:open="detailDialogOpen" :show-spinner="false">
            <DialogContent class="max-w-md max-h-[88vh] overflow-hidden flex flex-col p-0">
                <DialogHeader class="p-4 border-b border-border/70 pr-10">
                    <DialogTitle class="text-base font-bold">
                        {{ title || 'Record Details' }}
                    </DialogTitle>
                    <DialogDescription v-if="primaryColumn && selectedRow" class="text-xs text-muted-foreground">
                        {{ primaryColumn.label }}: <span class="font-bold text-foreground">{{ selectedRow[primaryColumn.key] }}</span>
                    </DialogDescription>
                </DialogHeader>

                <div v-if="selectedRow" class="overflow-y-auto p-4 space-y-3">
                    <div class="divide-y divide-border/60 rounded-xl border border-border/70 bg-card overflow-hidden">
                        <div
                            v-for="col in nonActionColumns"
                            :key="col.key"
                            class="flex items-start justify-between gap-3 p-3 text-xs"
                        >
                            <span class="shrink-0 text-[10px] font-semibold uppercase tracking-wider text-muted-foreground pt-0.5">
                                {{ col.label }}
                            </span>
                            <span
                                :class="[
                                    'min-w-0 text-right text-xs font-medium [overflow-wrap:anywhere]',
                                    col.align === 'center' ? 'text-center' : col.align === 'left' ? 'text-left' : 'text-foreground',
                                    col.class,
                                ]"
                            >
                                <slot :name="`cell-${col.key}`" :row="(selectedRow as T)" :value="selectedRow ? selectedRow[col.key] : ''">
                                    {{ selectedRow ? selectedRow[col.key] : '' }}
                                </slot>
                            </span>
                        </div>
                    </div>
                </div>

                <DialogFooter class="p-3 border-t border-border/70 bg-muted/20">
                    <Button variant="outline" size="sm" class="w-full text-xs" @click="detailDialogOpen = false">
                        Close
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
