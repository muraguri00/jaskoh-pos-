<script setup lang="ts">
import LogoutConfirmDialog from '@/components/LogoutConfirmDialog.vue';
import { Badge } from '@/components/ui/badge';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useBranch } from '@/composables/useBranch';
import { useBusinessTerms } from '@/composables/useBusinessTerms';
import { useCart } from '@/composables/useCart';
import { useDemoCountdown } from '@/composables/useDemoCountdown';
import { useFeatures } from '@/composables/useFeatures';
import { usePermissions } from '@/composables/usePermissions';
import { useSidebarNotifications } from '@/composables/useSidebarNotifications';
import { useTenant } from '@/composables/useTenant';
import { Link, usePage } from '@inertiajs/vue3';
import {
    BarChart3,
    Boxes,
    Building,
    ChevronRight,
    CircleDollarSign,
    Clock,
    FileText,
    Layers,
    LayoutDashboard,
    LogOut,
    Package,
    Pill,
    Receipt,
    RotateCcw,
    Settings,
    ShieldCheck,
    ShoppingCart,
    Smartphone,
    Store,
    Truck,
    User,
    Users,
    Utensils,
    Wrench,
} from 'lucide-vue-next';
import { computed, nextTick, onMounted, ref, watch } from 'vue';

const page = usePage();
const { currentTenant, hasModule, isDemo } = useTenant();
const { isMultiBranch } = useFeatures();
const { terms } = useBusinessTerms();
const { currentBranch } = useBranch();
const { can, currentRole } = usePermissions();
const { countdownText, isUrgent } = useDemoCountdown();
const { heldSales } = useCart();
const { notificationCounts } = useSidebarNotifications(isDemo);

const currentPath = computed(() => page.url);
const isOwner = computed(() => currentRole.value === 'Owner' || (page.props.auth as any)?.user?.role === 'Owner');
const canAccessStoreSettings = computed(() => isOwner.value || (hasModule('settings') && can('settings', 'view')));
const setupNeedsAttention = computed(() => Boolean((page.props as any).initialSetupRequired) && !isDemo.value);
const logoutDialogOpen = ref(false);
const mobileNavRef = ref<HTMLElement | null>(null);

const badgeText = (count: number) => (count > 99 ? '99+' : String(count));

const getVerticalItemIcon = () => {
    if (terms.value.showPrescriptions) return Pill;
    if (terms.value.showDimensionsAndSite) return Wrench;
    if (terms.value.showTableManagement) return Utensils;
    if (terms.value.showSerialWarranty) return Smartphone;
    if (terms.value.businessType === 'Wholesale') return Truck;
    return Package;
};

// Filtered mobile navigation items tailored strictly to tenant user permissions and roles
const mobileNavLinks = computed(() => {
    const links: Array<{
        href: string;
        label: string;
        icon: any;
        badge?: number | string | null;
    }> = [];

    // 1. Dashboard: viewable by all authenticated tenant users
    links.push({
        href: '/dashboard',
        label: 'Home',
        icon: LayoutDashboard,
        badge: isOwner.value && !isDemo.value && notificationCounts.value.dashboard_activity > 0 ? notificationCounts.value.dashboard_activity : null,
    });

    // 2. POS: if module is active and user has view/create permission
    if (hasModule('pos') && (can('pos', 'view') || can('pos', 'create'))) {
        links.push({
            href: '/pos',
            label: terms.value.showPrescriptions ? 'Dispensary' : terms.value.showTableManagement ? 'Register' : 'POS',
            icon: ShoppingCart,
            badge:
                !isDemo.value && (isOwner.value ? notificationCounts.value.sales_today : heldSales.value.length) > 0
                    ? isOwner.value
                        ? notificationCounts.value.sales_today
                        : heldSales.value.length
                    : null,
        });
    }

    // 3. Products: if module active and user can view products
    if (hasModule('products') && can('products', 'view')) {
        links.push({
            href: '/products',
            label: terms.value.itemsPlural || 'Products',
            icon: getVerticalItemIcon(),
            badge:
                isOwner.value && !isDemo.value && notificationCounts.value.products_added_today > 0
                    ? notificationCounts.value.products_added_today
                    : null,
        });
    }

    // 4. Inventory: if module active and user can view inventory
    if (hasModule('inventory') && can('inventory', 'view')) {
        links.push({
            href: '/inventory',
            label: 'Inventory',
            icon: Boxes,
            badge:
                !isDemo.value && (notificationCounts.value.low_stock > 0 || notificationCounts.value.invoices_to_review > 0)
                    ? notificationCounts.value.low_stock + notificationCounts.value.invoices_to_review
                    : null,
        });
    }

    // 5. Sales & Orders: if module active and user can view sales
    if (hasModule('sales') && can('sales', 'view')) {
        links.push({
            href: '/sales',
            label: 'Sales',
            icon: Receipt,
            badge:
                !isDemo.value && (notificationCounts.value.pending_sales > 0 || notificationCounts.value.pending_returns > 0)
                    ? notificationCounts.value.pending_sales + notificationCounts.value.pending_returns
                    : null,
        });
    }

    // 6. Purchases & Suppliers: if module active and user can view purchases
    if (hasModule('purchases') && can('purchases', 'view')) {
        links.push({
            href: '/purchases',
            label: 'Purchases',
            icon: Truck,
            badge: !isDemo.value && notificationCounts.value.pending_purchases > 0 ? notificationCounts.value.pending_purchases : null,
        });
    }

    // 7. Customers / Clients: if module active and user can view customers
    if (hasModule('customers') && can('customers', 'view')) {
        links.push({
            href: '/customers',
            label: terms.value.clientPlural || 'Customers',
            icon: Users,
            badge: !isDemo.value && notificationCounts.value.customers_with_balance > 0 ? notificationCounts.value.customers_with_balance : null,
        });
    }

    // 8. Finance / Expenses: if module active and user can view expenses
    if (hasModule('expenses') && can('expenses', 'view')) {
        links.push({
            href: '/expenses',
            label: 'Expenses',
            icon: CircleDollarSign,
            badge: isOwner.value && !isDemo.value && notificationCounts.value.expenses_today > 0 ? notificationCounts.value.expenses_today : null,
        });
    }

    // 9. Analytics & Reports: if module active and user can view reports
    if (hasModule('reports') && can('reports', 'view')) {
        links.push({
            href: '/reports',
            label: 'Reports',
            icon: BarChart3,
            badge: null,
        });
    }

    // 10. Staff & Users: if module active and user can view users
    if (hasModule('users') && can('users', 'view')) {
        links.push({
            href: '/users',
            label: 'Users',
            icon: ShieldCheck,
            badge: !isDemo.value && notificationCounts.value.suspended_users > 0 ? notificationCounts.value.suspended_users : null,
        });
    }

    // 11. Multi-Branch Outlets: if enabled and user can view branches
    if (isMultiBranch.value && can('branches', 'view')) {
        links.push({
            href: '/branches',
            label: 'Branches',
            icon: Store,
            badge: !isDemo.value && notificationCounts.value.inactive_branches > 0 ? notificationCounts.value.inactive_branches : null,
        });
    }

    // 12. Settings icon: tailored for tenant user's permissions
    const settingsHref = canAccessStoreSettings.value ? '/settings' : '/settings/profile';
    links.push({
        href: settingsHref,
        label: 'Settings',
        icon: Settings,
        badge: setupNeedsAttention.value ? 1 : null,
    });

    return links;
});

const isPathActive = (href: string) => {
    const path = currentPath.value;
    if (href === '/dashboard') return path === '/dashboard' || path === '/';
    if (href === '/settings') {
        return path === '/settings' || (path.startsWith('/settings/') && !path.startsWith('/settings/profile'));
    }
    if (href === '/settings/profile') {
        return path.startsWith('/settings/profile');
    }
    if (href === '/sales') {
        return path === '/sales' || (path.startsWith('/sales') && !path.startsWith('/sales/returns'));
    }
    if (href === '/products') {
        return path === '/products' || (path.startsWith('/products') && !path.startsWith('/products/categories'));
    }
    if (href === '/inventory') {
        return path === '/inventory' || (path.startsWith('/inventory') && !path.startsWith('/inventory/invoices'));
    }
    return path.startsWith(href);
};

const isMobilePathActive = (href: string) => {
    const path = currentPath.value;
    if (href === '/dashboard') return path === '/dashboard' || path === '/';
    if (href === '/settings' || href === '/settings/profile') {
        return path.startsWith('/settings');
    }
    return path.startsWith(href);
};

const openSections = ref<Record<string, boolean>>({
    sales: true,
    products: true,
    inventory: true,
    purchasing: true,
    customers: true,
    expenses: true,
    reports: true,
    settings: true,
});

// Automatically ensure the section containing the highlighted/active link stays open
const ensureActiveSectionOpen = () => {
    const path = currentPath.value;
    if (path.startsWith('/sales') || path === '/pos') openSections.value.sales = true;
    if (path.startsWith('/products')) openSections.value.products = true;
    if (path.startsWith('/inventory')) openSections.value.inventory = true;
    if (path.startsWith('/purchases') || path.startsWith('/suppliers')) openSections.value.purchasing = true;
    if (path.startsWith('/customers')) openSections.value.customers = true;
    if (path.startsWith('/expenses')) openSections.value.expenses = true;
    if (path.startsWith('/reports')) openSections.value.reports = true;
    if (path.startsWith('/settings') || path.startsWith('/users') || path.startsWith('/branches')) openSections.value.settings = true;
};

const toggleSection = (section: string) => {
    openSections.value[section] = !openSections.value[section];
};

// Smoothly scroll the highlighted link in the mobile nav into view automatically
const scrollActiveMobileNavIntoView = () => {
    if (typeof window === 'undefined') return;
    nextTick(() => {
        setTimeout(() => {
            const activeEl = mobileNavRef.value?.querySelector('[aria-current="page"]');
            if (activeEl) {
                activeEl.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
            }
        }, 60);
    });
};

watch(
    currentPath,
    () => {
        ensureActiveSectionOpen();
        scrollActiveMobileNavIntoView();
    },
    { immediate: true },
);

onMounted(() => {
    ensureActiveSectionOpen();
    scrollActiveMobileNavIntoView();
});
</script>

<template>
    <Sidebar collapsible="icon" variant="inset" class="border-r border-border/70 bg-card">
        <!-- Brand / Tenant Header -->
        <SidebarHeader class="border-b border-border/60 p-4">
            <div class="flex items-center gap-3">
                <div
                    class="flex size-9 shrink-0 items-center justify-center overflow-hidden rounded-full bg-primary text-sm font-black text-primary-foreground shadow-md"
                >
                    <img
                        v-if="currentTenant.logo"
                        :src="currentTenant.logo"
                        :alt="`${currentTenant.name} logo`"
                        class="size-full rounded-full bg-white object-cover"
                    />
                    <component v-else :is="getVerticalItemIcon()" class="size-4 text-primary-foreground" />
                </div>
                <div class="flex flex-col overflow-hidden text-left leading-tight group-data-[collapsible=icon]:hidden">
                    <span class="truncate text-sm font-bold text-foreground">{{ currentTenant.name }}</span>
                    <div v-if="isMultiBranch" class="mt-0.5 flex items-center gap-1.5">
                        <span class="flex items-center gap-1 truncate text-[11px] font-medium text-muted-foreground">
                            <Store class="inline size-3 text-primary" />
                            {{ currentBranch.name }}
                        </span>
                    </div>
                    <div v-else class="mt-0.5 flex items-center gap-1.5">
                        <span class="flex items-center gap-1 truncate text-[11px] font-medium text-muted-foreground">
                            <Store class="inline size-3 text-primary" />
                            {{ currentTenant.businessType }}
                        </span>
                    </div>
                    <!-- Demo / Live indicator -->
                    <div
                        v-if="isDemo"
                        :class="[
                            'shadow-xs mt-1.5 inline-flex w-fit items-center gap-1.5 rounded-md border px-2 py-0.5 font-mono text-[10px] font-bold tracking-wide',
                            isUrgent
                                ? 'animate-pulse border-destructive/30 bg-destructive/15 text-destructive'
                                : 'border-amber-500/30 bg-amber-500/15 text-amber-600 dark:text-amber-400',
                        ]"
                        title="Active Sandbox Demo Duration"
                    >
                        <Clock class="size-2.5 animate-spin" style="animation-duration: 10s" />
                        <span>DEMO: {{ countdownText }}</span>
                    </div>
                    <div
                        v-else
                        class="shadow-xs mt-1.5 inline-flex w-fit items-center gap-1.5 rounded-md border border-emerald-500/30 bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold tracking-wide text-emerald-700 dark:text-emerald-400"
                        title="Live Production Workspace"
                    >
                        <span class="size-1.5 animate-pulse rounded-full bg-emerald-500"></span>
                        <span>LIVE ACCOUNT</span>
                    </div>
                </div>
            </div>
        </SidebarHeader>

        <SidebarContent class="py-2">
            <!-- Quick POS Launch -->
            <div v-if="hasModule('pos') && can('pos', 'create')" class="mb-2 px-3 group-data-[collapsible=icon]:hidden">
                <Link
                    href="/pos"
                    class="flex items-center justify-center gap-2 rounded-xl bg-primary px-3 py-2.5 text-xs font-bold text-primary-foreground shadow transition-all hover:bg-primary/90"
                >
                    <ShoppingCart class="size-4" />
                    <span>Launch {{ terms.badgeLabel.split(' ')[0] }} POS</span>
                </Link>
            </div>

            <!-- Dashboard -->
            <SidebarGroup class="px-2 py-0">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton as-child :is-active="isPathActive('/dashboard')" tooltip="Dashboard">
                            <Link href="/dashboard">
                                <LayoutDashboard class="size-4 text-primary" />
                                <span>Dashboard</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge
                            v-if="isOwner && !isDemo && notificationCounts.dashboard_activity > 0"
                            class="bg-emerald-600 text-white"
                            title="New business activity today"
                        >
                            {{ badgeText(notificationCounts.dashboard_activity) }}
                        </SidebarMenuBadge>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarGroup>

            <!-- Sales & Orders -->
            <SidebarGroup v-if="hasModule('sales') && can('sales', 'view')" class="px-2 py-1">
                <SidebarGroupLabel
                    class="flex cursor-pointer items-center justify-between text-[11px] font-bold uppercase tracking-wider text-muted-foreground hover:text-foreground"
                    @click="toggleSection('sales')"
                >
                    <span>{{
                        terms.showPrescriptions ? 'Dispensary & Orders' : terms.showTableManagement ? 'Dining & Tabs' : 'Sales & Orders'
                    }}</span>
                    <ChevronRight :class="['size-3.5 transition-transform', openSections.sales ? 'rotate-90' : '']" />
                </SidebarGroupLabel>
                <SidebarMenu v-show="openSections.sales">
                    <!-- POS Register -->
                    <SidebarMenuItem>
                        <SidebarMenuButton as-child :is-active="isPathActive('/pos')" tooltip="POS Register">
                            <Link href="/pos">
                                <ShoppingCart class="size-4 text-primary" />
                                <span>{{
                                    terms.showPrescriptions ? 'Dispensary POS' : terms.showTableManagement ? 'Table Register' : 'POS Register'
                                }}</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge
                            v-if="!isDemo && (isOwner ? notificationCounts.sales_today > 0 : heldSales.length > 0)"
                            class="bg-primary text-primary-foreground"
                            :title="isOwner ? 'Sales recorded today' : 'Held orders on this register'"
                        >
                            {{ badgeText(isOwner ? notificationCounts.sales_today : heldSales.length) }}
                        </SidebarMenuBadge>
                    </SidebarMenuItem>

                    <!-- Sales History -->
                    <SidebarMenuItem>
                        <SidebarMenuButton as-child :is-active="isPathActive('/sales') && !isPathActive('/sales/returns')" tooltip="Sales History">
                            <Link href="/sales">
                                <Receipt class="size-4" />
                                <span>{{
                                    terms.showPrescriptions
                                        ? 'Dispensation Log'
                                        : terms.showDimensionsAndSite
                                          ? 'Invoice & Delivery Notes'
                                          : 'Sales History'
                                }}</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge
                            v-if="!isDemo && notificationCounts.pending_sales > 0"
                            class="bg-amber-500 text-white"
                            title="Sales awaiting payment"
                        >
                            {{ badgeText(notificationCounts.pending_sales) }}
                        </SidebarMenuBadge>
                    </SidebarMenuItem>

                    <!-- Returns -->
                    <SidebarMenuItem>
                        <SidebarMenuButton as-child :is-active="isPathActive('/sales/returns')" tooltip="Returns & Refunds">
                            <Link href="/sales/returns">
                                <RotateCcw class="size-4 text-amber-600" />
                                <span>Returns & Refunds</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge
                            v-if="!isDemo && notificationCounts.pending_returns > 0"
                            class="bg-amber-500 text-white"
                            title="Returns awaiting review"
                        >
                            {{ badgeText(notificationCounts.pending_returns) }}
                        </SidebarMenuBadge>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarGroup>

            <!-- Products / Catalog -->
            <SidebarGroup v-if="hasModule('products') && can('products', 'view')" class="px-2 py-1">
                <SidebarGroupLabel
                    class="flex cursor-pointer items-center justify-between text-[11px] font-bold uppercase tracking-wider text-muted-foreground hover:text-foreground"
                    @click="toggleSection('products')"
                >
                    <span>{{ terms.itemsPlural }}</span>
                    <ChevronRight :class="['size-3.5 transition-transform', openSections.products ? 'rotate-90' : '']" />
                </SidebarGroupLabel>
                <SidebarMenu v-show="openSections.products">
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            as-child
                            :is-active="isPathActive('/products') && !isPathActive('/products/categories')"
                            tooltip="Product Catalog"
                        >
                            <Link href="/products">
                                <component :is="getVerticalItemIcon()" class="size-4 text-primary" />
                                <span>{{ terms.catalogTitle }}</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge
                            v-if="isOwner && !isDemo && notificationCounts.products_added_today > 0"
                            class="bg-primary text-primary-foreground"
                            title="Products added today"
                        >
                            {{ badgeText(notificationCounts.products_added_today) }}
                        </SidebarMenuBadge>
                    </SidebarMenuItem>

                    <SidebarMenuItem>
                        <SidebarMenuButton as-child :is-active="isPathActive('/products/categories')" tooltip="Categories">
                            <Link href="/products/categories">
                                <Layers class="size-4 text-primary/70" />
                                <span>{{ terms.categoryLabel }}s</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge
                            v-if="isOwner && !isDemo && notificationCounts.categories_added_today > 0"
                            class="bg-primary text-primary-foreground"
                            title="Categories added today"
                        >
                            {{ badgeText(notificationCounts.categories_added_today) }}
                        </SidebarMenuBadge>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarGroup>

            <!-- Inventory -->
            <SidebarGroup v-if="hasModule('inventory') && can('inventory', 'view')" class="px-2 py-1">
                <SidebarGroupLabel
                    class="flex cursor-pointer items-center justify-between text-[11px] font-bold uppercase tracking-wider text-muted-foreground hover:text-foreground"
                    @click="toggleSection('inventory')"
                >
                    <span>Inventory & Stock</span>
                    <ChevronRight :class="['size-3.5 transition-transform', openSections.inventory ? 'rotate-90' : '']" />
                </SidebarGroupLabel>
                <SidebarMenu v-show="openSections.inventory">
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            as-child
                            :is-active="isPathActive('/inventory') && !isPathActive('/inventory/invoices')"
                            tooltip="Stock Overview"
                        >
                            <Link href="/inventory">
                                <Boxes class="size-4" />
                                <span>{{
                                    terms.showPrescriptions
                                        ? 'Batch & Expiry Stock'
                                        : terms.showDimensionsAndSite
                                          ? 'Yard & Material Stock'
                                          : 'Stock Overview'
                                }}</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge
                            v-if="!isDemo && notificationCounts.low_stock > 0"
                            class="bg-red-600 text-white"
                            title="Active products at or below reorder level"
                        >
                            {{ badgeText(notificationCounts.low_stock) }}
                        </SidebarMenuBadge>
                    </SidebarMenuItem>

                    <SidebarMenuItem>
                        <SidebarMenuButton as-child :is-active="isPathActive('/inventory/invoices')" tooltip="Supplier Invoices">
                            <Link href="/inventory/invoices">
                                <FileText class="size-4 text-primary" />
                                <span>Supplier Invoices</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge
                            v-if="!isDemo && notificationCounts.invoices_to_review > 0"
                            class="bg-amber-500 text-white"
                            title="Supplier invoices needing reconciliation"
                        >
                            {{ badgeText(notificationCounts.invoices_to_review) }}
                        </SidebarMenuBadge>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarGroup>

            <!-- Purchases & Suppliers -->
            <SidebarGroup v-if="hasModule('purchases') && can('purchases', 'view')" class="px-2 py-1">
                <SidebarGroupLabel
                    class="flex cursor-pointer items-center justify-between text-[11px] font-bold uppercase tracking-wider text-muted-foreground hover:text-foreground"
                    @click="toggleSection('purchasing')"
                >
                    <span>Purchases & Suppliers</span>
                    <ChevronRight :class="['size-3.5 transition-transform', openSections.purchasing ? 'rotate-90' : '']" />
                </SidebarGroupLabel>
                <SidebarMenu v-show="openSections.purchasing">
                    <SidebarMenuItem>
                        <SidebarMenuButton as-child :is-active="isPathActive('/purchases')" tooltip="Purchase Orders">
                            <Link href="/purchases">
                                <Truck class="size-4" />
                                <span>Purchase Orders</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge
                            v-if="!isDemo && notificationCounts.pending_purchases > 0"
                            class="bg-amber-500 text-white"
                            title="Purchase orders awaiting receipt"
                        >
                            {{ badgeText(notificationCounts.pending_purchases) }}
                        </SidebarMenuBadge>
                    </SidebarMenuItem>

                    <SidebarMenuItem>
                        <SidebarMenuButton as-child :is-active="isPathActive('/suppliers')" tooltip="Suppliers">
                            <Link href="/suppliers">
                                <Building class="size-4" />
                                <span>{{ terms.showPrescriptions ? 'Pharmaceutical Vendors' : 'Suppliers Directory' }}</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge
                            v-if="!isDemo && notificationCounts.suppliers_with_balance > 0"
                            class="bg-red-600 text-white"
                            title="Suppliers with an outstanding balance"
                        >
                            {{ badgeText(notificationCounts.suppliers_with_balance) }}
                        </SidebarMenuBadge>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarGroup>

            <!-- Customers -->
            <SidebarGroup v-if="hasModule('customers') && can('customers', 'view')" class="px-2 py-1">
                <SidebarGroupLabel class="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
                    {{ terms.clientPlural }}
                </SidebarGroupLabel>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton as-child :is-active="isPathActive('/customers')" tooltip="Customer Directory">
                            <Link href="/customers">
                                <Users class="size-4" />
                                <span>{{ terms.clientLabel }} Directory</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge
                            v-if="!isDemo && notificationCounts.customers_with_balance > 0"
                            class="bg-red-600 text-white"
                            title="Customers with an outstanding credit balance"
                        >
                            {{ badgeText(notificationCounts.customers_with_balance) }}
                        </SidebarMenuBadge>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarGroup>

            <!-- Expenses -->
            <SidebarGroup v-if="hasModule('expenses') && can('expenses', 'view')" class="px-2 py-1">
                <SidebarGroupLabel class="text-[11px] font-bold uppercase tracking-wider text-muted-foreground"> Finance </SidebarGroupLabel>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton as-child :is-active="isPathActive('/expenses')" tooltip="Expenses">
                            <Link href="/expenses">
                                <CircleDollarSign class="size-4 text-rose-500" />
                                <span>Expenses & Petty Cash</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge
                            v-if="isOwner && !isDemo && notificationCounts.expenses_today > 0"
                            class="bg-primary text-primary-foreground"
                            title="Expenses recorded today"
                        >
                            {{ badgeText(notificationCounts.expenses_today) }}
                        </SidebarMenuBadge>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarGroup>

            <!-- Reports -->
            <SidebarGroup v-if="hasModule('reports') && can('reports', 'view')" class="px-2 py-1">
                <SidebarGroupLabel class="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
                    Analytics & Reports
                </SidebarGroupLabel>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton as-child :is-active="isPathActive('/reports')" tooltip="Reports">
                            <Link href="/reports">
                                <BarChart3 class="size-4 text-primary" />
                                <span>Reports & P&L</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge
                            v-if="isOwner && !isDemo && notificationCounts.sales_today > 0"
                            class="bg-primary text-primary-foreground"
                            title="Sales included in today's reports"
                        >
                            {{ badgeText(notificationCounts.sales_today) }}
                        </SidebarMenuBadge>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarGroup>

            <!-- Management / Admin -->
            <SidebarGroup class="px-2 py-1">
                <SidebarGroupLabel
                    class="flex cursor-pointer items-center justify-between text-[11px] font-bold uppercase tracking-wider text-muted-foreground hover:text-foreground"
                    @click="toggleSection('settings')"
                >
                    <span>Management</span>
                    <ChevronRight :class="['size-3.5 transition-transform', openSections.settings ? 'rotate-90' : '']" />
                </SidebarGroupLabel>
                <SidebarMenu v-show="openSections.settings">
                    <SidebarMenuItem v-if="hasModule('users') && can('users', 'view')">
                        <SidebarMenuButton as-child :is-active="isPathActive('/users')" tooltip="Users & Permissions">
                            <Link href="/users">
                                <ShieldCheck class="size-4 text-primary" />
                                <span>Users & Permissions</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge
                            v-if="!isDemo && notificationCounts.suspended_users > 0"
                            class="bg-red-600 text-white"
                            title="Suspended staff accounts"
                        >
                            {{ badgeText(notificationCounts.suspended_users) }}
                        </SidebarMenuBadge>
                    </SidebarMenuItem>

                    <SidebarMenuItem v-if="isMultiBranch && can('branches', 'view')">
                        <SidebarMenuButton as-child :is-active="isPathActive('/branches')" tooltip="Branch Outlets">
                            <Link href="/branches">
                                <Store class="size-4" />
                                <span>Branch Outlets</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge
                            v-if="!isDemo && notificationCounts.inactive_branches > 0"
                            class="bg-red-600 text-white"
                            title="Branches that are not active"
                        >
                            {{ badgeText(notificationCounts.inactive_branches) }}
                        </SidebarMenuBadge>
                    </SidebarMenuItem>

                    <!-- Store & Vertical Settings: Permitted for Owners or Users with settings permission -->
                    <SidebarMenuItem v-if="canAccessStoreSettings">
                        <SidebarMenuButton as-child :is-active="isPathActive('/settings')" tooltip="Store & Vertical Settings">
                            <Link href="/settings">
                                <Settings class="size-4 text-primary" />
                                <span>Store & Vertical Settings</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuBadge v-if="setupNeedsAttention" class="bg-amber-500 text-white" title="Complete your initial account setup">
                            1
                        </SidebarMenuBadge>
                    </SidebarMenuItem>

                    <!-- Profile Settings: For all staff users -->
                    <SidebarMenuItem>
                        <SidebarMenuButton as-child :is-active="isPathActive('/settings/profile')" tooltip="Profile Settings">
                            <Link href="/settings/profile">
                                <User class="size-4 text-primary" />
                                <span>Profile Settings</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarGroup>
        </SidebarContent>

        <!-- Footer -->
        <SidebarFooter class="space-y-2 border-t border-border/70 bg-muted/20 p-3">
            <div class="flex min-w-0 items-center gap-2 group-data-[collapsible=icon]:justify-center">
                <div
                    class="shadow-2xs relative flex size-7 shrink-0 items-center justify-center overflow-hidden rounded-full border border-border/60 bg-muted text-[10px] font-bold text-foreground"
                >
                    <img
                        v-if="(page.props.auth as any)?.user?.avatar"
                        :src="(page.props.auth as any)?.user?.avatar"
                        :alt="(page.props.auth as any)?.user?.name || 'User'"
                        class="size-full object-cover"
                    />
                    <span v-else class="font-bold text-primary">
                        {{
                            ((page.props.auth as any)?.user?.name || 'User')
                                .split(' ')
                                .map((n: string) => n[0])
                                .slice(0, 2)
                                .join('')
                                .toUpperCase()
                        }}
                    </span>
                </div>
                <div class="flex min-w-0 flex-1 items-center gap-2 whitespace-nowrap text-xs group-data-[collapsible=icon]:hidden">
                    <span class="min-w-0 max-w-[72px] truncate font-semibold text-foreground">
                        {{ (page.props.auth as any)?.user?.name }}
                    </span>
                    <span class="flex shrink-0 items-center gap-1.5">
                        <span class="size-2 animate-pulse rounded-full bg-emerald-500"></span>
                        <span class="font-medium text-muted-foreground">Role:</span>
                        <Badge variant="outline" class="px-2 py-0 font-bold">{{ currentRole }}</Badge>
                    </span>
                    <span class="ml-auto shrink-0 truncate font-mono text-[10px] uppercase text-muted-foreground">
                        {{ currentTenant.businessType }}
                    </span>
                </div>
            </div>

            <button
                type="button"
                class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-lg border border-rose-500/20 bg-rose-500/10 px-3 py-1.5 text-xs font-semibold text-rose-600 transition-all hover:bg-rose-500/20 group-data-[collapsible=icon]:p-2 dark:text-rose-400"
                title="Log out of business account"
                @click="logoutDialogOpen = true"
            >
                <LogOut class="size-3.5" />
                <span class="group-data-[collapsible=icon]:hidden">Log Out</span>
            </button>

            <div
                class="flex items-center justify-center gap-1.5 border-t border-border/60 pt-2 text-[10px] font-semibold tracking-wide text-muted-foreground"
            >
                <Store class="size-3 shrink-0 text-primary" />
                <span class="group-data-[collapsible=icon]:hidden">MDE POS</span>
            </div>
        </SidebarFooter>
    </Sidebar>
    <!-- Mobile essentials navigation: adapts width to number of links, sleek compact floating dock -->
    <nav
        ref="mobileNavRef"
        class="scrollbar-none fixed bottom-3 left-1/2 z-40 flex h-[3.85rem] w-max max-w-[calc(100vw-2rem)] -translate-x-1/2 items-center justify-start gap-1 overflow-x-auto rounded-2xl border border-border/85 bg-card/95 p-1.5 shadow-[0_10px_26px_rgba(0,0,0,0.16)] backdrop-blur-md sm:max-w-md sm:justify-center md:hidden"
        aria-label="Essential navigation"
    >
        <Link
            v-for="item in mobileNavLinks"
            :key="item.href"
            :href="item.href"
            class="relative flex h-full min-w-[3.85rem] shrink-0 flex-col items-center justify-center gap-1 rounded-xl px-2 text-[10px] font-semibold transition-all duration-200 active:scale-95"
            :class="
                isMobilePathActive(item.href)
                    ? 'shadow-xs bg-primary font-bold text-primary-foreground'
                    : 'text-muted-foreground hover:bg-muted/70 hover:text-foreground'
            "
            :aria-current="isMobilePathActive(item.href) ? 'page' : undefined"
        >
            <component
                :is="item.icon"
                class="size-4.5 shrink-0 transition-transform duration-200"
                :class="isMobilePathActive(item.href) ? 'scale-105' : ''"
            />
            <span class="max-w-[4rem] truncate text-[10px] leading-tight">{{ item.label }}</span>
            <span
                v-if="item.badge && Number(item.badge) > 0"
                class="ring-1.5 absolute right-1.5 top-1 flex size-2 items-center justify-center rounded-full bg-destructive ring-card"
            />
        </Link>
    </nav>
    <LogoutConfirmDialog v-model:open="logoutDialogOpen" />
    <slot />
</template>
