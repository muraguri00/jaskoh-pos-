<script setup lang="ts">
import LogoutConfirmDialog from '@/components/LogoutConfirmDialog.vue';
import { Badge } from '@/components/ui/badge';
import { Breadcrumb, BreadcrumbItem, BreadcrumbLink, BreadcrumbList, BreadcrumbPage, BreadcrumbSeparator } from '@/components/ui/breadcrumb';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import KeyboardShortcutsModal from '@/components/ui/KeyboardShortcutsModal.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import ToastContainer from '@/components/ui/ToastContainer.vue';
import { useAppearance } from '@/composables/useAppearance';
import { useBranch } from '@/composables/useBranch';
import { useDemoCountdown } from '@/composables/useDemoCountdown';
import { useFeatures } from '@/composables/useFeatures';
import { useKeyboardNavigation } from '@/composables/useKeyboardNavigation';
import { usePermissions } from '@/composables/usePermissions';
import { useSidebarNotifications } from '@/composables/useSidebarNotifications';
import { useTenant } from '@/composables/useTenant';
import { useToast } from '@/composables/useToast';
import type { BreadcrumbItemType } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import {
    Bell,
    Building2,
    Check,
    ChevronDown,
    Clock,
    Crown,
    Keyboard,
    Maximize2,
    Minimize2,
    Moon,
    Palette,
    Settings,
    ShoppingCart,
    Store,
    Sun,
    User,
    Zap,
} from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

defineProps<{
    breadcrumbs?: BreadcrumbItemType[];
}>();

const page = usePage();
const { currentTenant, hasModule, isDemo } = useTenant();
const { isMultiBranch } = useFeatures();
const { currentBranch, branchesForCurrentTenant, setBranch } = useBranch();
const { currentRole, can } = usePermissions();
const { appearance, updateAppearance } = useAppearance();
const { info } = useToast();
const { countdownText, isUrgent } = useDemoCountdown();
const { notificationCounts } = useSidebarNotifications(isDemo);

const authUser = computed(() => page?.props?.auth?.user as any);
const isOwner = computed(() => currentRole.value === 'Owner' || authUser.value?.role === 'Owner');
const activeNotifications = computed(() => {
    const definitions = [
        { key: 'low_stock', title: 'Low stock', href: '/inventory', description: 'products need restocking' },
        { key: 'invoices_to_review', title: 'Supplier invoices', href: '/inventory/invoices', description: 'invoices need review' },
        { key: 'pending_purchases', title: 'Purchase orders', href: '/purchases', description: 'orders are awaiting action' },
        { key: 'pending_sales', title: 'Unpaid sales', href: '/sales', description: 'sales are awaiting payment' },
        { key: 'pending_returns', title: 'Returns', href: '/sales/returns', description: 'returns are awaiting review' },
        { key: 'suppliers_with_balance', title: 'Supplier balances', href: '/suppliers', description: 'suppliers have an outstanding balance' },
        { key: 'customers_with_balance', title: 'Customer balances', href: '/customers', description: 'customers have an outstanding balance' },
        { key: 'suspended_users', title: 'Suspended users', href: '/users', description: 'staff accounts are suspended' },
        { key: 'inactive_branches', title: 'Inactive branches', href: '/branches', description: 'branches need attention' },
    ];

    return definitions.flatMap((item) => {
        const count = Number(notificationCounts.value[item.key] ?? 0);
        return count > 0 ? [{ ...item, count }] : [];
    });
});
const notificationTotal = computed(() => activeNotifications.value.reduce((total, item) => total + item.count, 0));

const notificationBadgeText = computed(() => (notificationTotal.value > 99 ? '99+' : String(notificationTotal.value)));

const authInitials = computed(() => {
    const name = authUser.value?.name || currentTenant.value.name || 'User';
    return name
        .split(' ')
        .map((n: string) => n[0])
        .slice(0, 2)
        .join('')
        .toUpperCase();
});

const headerAvatarError = ref(false);
watch(
    () => authUser.value?.avatar,
    () => {
        headerAvatarError.value = false;
    },
);

const headerLogoError = ref(false);
watch(
    () => currentTenant.value?.logo,
    () => {
        headerLogoError.value = false;
    },
);

const handleSwitchBranch = (branchId: string) => {
    setBranch(branchId);
    info('Branch Switched', `Active outlet set to ${currentBranch.value.name}`);
};

const toggleDarkMode = () => {
    const next = appearance.value === 'dark' ? 'light' : 'dark';
    updateAppearance(next);
};

const logoutDialogOpen = ref(false);

// Global Keyboard Navigation & Shortcuts
const { openShortcuts, handleGlobalKeydown } = useKeyboardNavigation();

const isFullscreen = ref(false);

const updateFullscreenState = () => {
    if (typeof document !== 'undefined') {
        const inFs = !!document.fullscreenElement;
        isFullscreen.value = inFs;
        if (inFs && 'keyboard' in navigator && typeof (navigator as any).keyboard?.lock === 'function') {
            (navigator as any).keyboard.lock(['Escape']).catch(() => {});
        } else if (!inFs && 'keyboard' in navigator && typeof (navigator as any).keyboard?.unlock === 'function') {
            (navigator as any).keyboard.unlock();
        }
    }
};

const handleFullscreenEsc = (e: KeyboardEvent) => {
    if (typeof document !== 'undefined' && document.fullscreenElement && (e.key === 'Escape' || e.key === 'Esc')) {
        e.preventDefault();
        e.stopPropagation();
    }
};

const toggleFullscreen = () => {
    if (typeof document === 'undefined') return;
    if (!document.fullscreenElement) {
        const docEl = document.documentElement as any;
        const reqFs = docEl.requestFullscreen || docEl.webkitRequestFullscreen || docEl.msRequestFullscreen;
        if (reqFs) {
            Promise.resolve(reqFs.call(docEl))
                .then(() => {
                    isFullscreen.value = true;
                    if ('keyboard' in navigator && typeof (navigator as any).keyboard?.lock === 'function') {
                        (navigator as any).keyboard.lock(['Escape']).catch(() => {});
                    }
                })
                .catch(() => {});
        }
    } else {
        const doc = document as any;
        const exitFs = doc.exitFullscreen || doc.webkitExitFullscreen || doc.msExitFullscreen;
        if (exitFs) {
            Promise.resolve(exitFs.call(doc)).catch(() => {});
        }
        isFullscreen.value = false;
        if ('keyboard' in navigator && typeof (navigator as any).keyboard?.unlock === 'function') {
            (navigator as any).keyboard.unlock();
        }
    }
};

onMounted(() => {
    window.addEventListener('keydown', handleGlobalKeydown);
    window.addEventListener('keydown', handleFullscreenEsc, true);
    document.addEventListener('fullscreenchange', updateFullscreenState);
    document.addEventListener('webkitfullscreenchange', updateFullscreenState);
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleGlobalKeydown);
    window.removeEventListener('keydown', handleFullscreenEsc, true);
    document.removeEventListener('fullscreenchange', updateFullscreenState);
    document.removeEventListener('webkitfullscreenchange', updateFullscreenState);
});
</script>

<template>
    <header class="flex h-16 shrink-0 items-center justify-between border-b border-border/70 bg-card px-2.5 sm:px-4 md:px-6">
        <!-- Left: Sidebar Toggle + Tenant/Branch Context + Breadcrumbs -->
        <div class="flex min-w-0 items-center gap-1.5 sm:gap-3">
            <SidebarTrigger class="-ml-1 hidden shrink-0 sm:inline-flex" />

            <!-- Isolated Business Scope Display -->
            <div
                class="flex min-w-0 items-center gap-1.5 rounded-lg border border-border/80 bg-background px-2 py-1.5 text-xs font-bold shadow-sm sm:gap-2 sm:px-3"
            >
                <img
                    v-if="currentTenant.logo && !headerLogoError"
                    :src="currentTenant.logo"
                    :alt="`${currentTenant.name} logo`"
                    class="rounded-xs size-4 shrink-0 object-contain"
                    @error="headerLogoError = true"
                />
                <Building2 v-else class="size-3.5 shrink-0 text-primary" />
                <span class="max-w-[120px] truncate text-xs text-foreground sm:max-w-[180px] md:max-w-[240px]">{{ currentTenant.name }}</span>
                <Badge variant="outline" class="hidden shrink-0 px-1 py-0 text-[8px] font-semibold uppercase sm:inline-flex sm:text-[9px]">
                    {{ currentTenant.businessType }}
                </Badge>
            </div>

            <!-- Demo Countdown Indicator -->
            <div
                v-if="isDemo"
                :class="[
                    'shadow-xs flex shrink-0 items-center gap-1.5 rounded-lg border px-2.5 py-1 font-mono text-xs font-bold',
                    isUrgent
                        ? 'animate-pulse border-destructive/40 bg-destructive/10 text-destructive'
                        : 'border-amber-500/40 bg-amber-500/10 text-amber-600 dark:text-amber-400',
                ]"
                title="Active Sandbox Demo Remaining Time"
            >
                <Clock class="size-3.5 animate-spin" style="animation-duration: 10s" />
                <span class="hidden text-[10px] font-extrabold uppercase tracking-wide md:inline">DEMO:</span>
                <span class="text-xs">{{ countdownText }}</span>
            </div>

            <!-- Live Production Account Indicator -->
            <div
                v-else
                class="shadow-xs hidden shrink-0 items-center gap-1.5 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-1 text-xs font-semibold text-emerald-700 dark:text-emerald-400 sm:flex"
                title="Live Enterprise Production Workspace"
            >
                <span class="size-2 animate-pulse rounded-full bg-emerald-500"></span>
                <span class="text-[10px] font-bold uppercase tracking-wider">LIVE</span>
            </div>

            <!-- Multi-Branch Switcher: Only displayed if business operates multiple branches -->
            <DropdownMenu v-if="isMultiBranch">
                <DropdownMenuTrigger as-child>
                    <Button variant="ghost" size="sm" class="hidden h-9 shrink-0 gap-1.5 text-xs text-muted-foreground hover:text-foreground md:flex">
                        <Store class="size-3.5 text-emerald-600" />
                        <span class="max-w-[110px] truncate">{{ currentBranch.name }}</span>
                        <ChevronDown class="size-3 opacity-60" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" class="w-56">
                    <DropdownMenuLabel class="text-xs text-muted-foreground">Select Operating Branch</DropdownMenuLabel>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem
                        v-for="branch in branchesForCurrentTenant(currentTenant.id)"
                        :key="branch.id"
                        class="flex cursor-pointer items-center justify-between text-xs"
                        @click="handleSwitchBranch(branch.id)"
                    >
                        <div>
                            <p class="font-medium">{{ branch.name }}</p>
                            <p class="text-[10px] text-muted-foreground">{{ branch.location }}</p>
                        </div>
                        <Check v-if="branch.id === currentBranch.id" class="size-4 text-emerald-600" />
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>

            <div v-if="breadcrumbs && breadcrumbs.length > 0" class="hidden items-center border-l border-border/70 pl-2 xl:flex">
                <Breadcrumb>
                    <BreadcrumbList>
                        <template v-for="(item, index) in breadcrumbs" :key="index">
                            <BreadcrumbItem>
                                <template v-if="index === breadcrumbs.length - 1">
                                    <BreadcrumbPage class="text-xs font-semibold">{{ item.title }}</BreadcrumbPage>
                                </template>
                                <template v-else>
                                    <BreadcrumbLink :href="item.href" class="text-xs">
                                        {{ item.title }}
                                    </BreadcrumbLink>
                                </template>
                            </BreadcrumbItem>
                            <BreadcrumbSeparator v-if="index !== breadcrumbs.length - 1" />
                        </template>
                    </BreadcrumbList>
                </Breadcrumb>
            </div>
        </div>

        <!-- Right: Role Badge, Theme, Notifications, POS Quick Launch -->
        <div class="flex shrink-0 items-center gap-1.5 sm:gap-2">
            <!-- Role Indicator Badge -->
            <div
                class="hidden items-center gap-1.5 rounded-lg border border-border/80 bg-background px-2.5 py-1 text-xs font-semibold text-foreground lg:flex"
            >
                <Crown class="size-3.5 text-amber-500" />
                <span
                    >Role: <strong>{{ authUser?.role || currentRole }}</strong></span
                >
            </div>

            <!-- Quick POS Button -->
            <Link v-if="hasModule('pos') && can('pos', 'create')" href="/pos">
                <Button size="sm" class="h-8 gap-1.5 bg-emerald-600 px-2.5 text-xs font-bold text-white shadow-sm hover:bg-emerald-700 sm:px-3">
                    <ShoppingCart class="size-3.5" />
                    <span class="hidden sm:inline">POS</span>
                </Button>
            </Link>

            <!-- Keyboard Shortcuts Trigger -->
            <Button
                variant="ghost"
                size="icon"
                class="hidden size-8 text-muted-foreground hover:text-foreground sm:inline-flex"
                @click="openShortcuts"
                title="Keyboard Shortcuts & Navigation (?)"
            >
                <Keyboard class="size-4" />
            </Button>

            <!-- Dark / Light Toggle -->
            <Button variant="ghost" size="icon" class="size-8" @click="toggleDarkMode" title="Toggle theme">
                <Sun v-if="appearance === 'dark'" class="size-4" />
                <Moon v-else class="size-4" />
            </Button>

            <!-- Notifications Popover -->
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button
                        variant="ghost"
                        size="icon"
                        class="relative size-8"
                        title="Notifications"
                        :aria-label="`Notifications, ${notificationTotal} active items`"
                    >
                        <Bell class="size-4" />
                        <span
                            v-if="notificationTotal > 0"
                            class="absolute -right-1 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-600 px-1 text-[9px] font-bold leading-none text-white ring-2 ring-background"
                        >
                            {{ notificationBadgeText }}
                        </span>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="w-[calc(100vw-32px)] p-2 sm:w-80">
                    <div class="flex items-center justify-between px-2 py-1.5">
                        <span class="text-xs font-bold">Notifications</span>
                        <Badge v-if="notificationTotal > 0" variant="destructive" class="text-[10px]"> {{ notificationTotal }} active </Badge>
                    </div>
                    <DropdownMenuSeparator />
                    <div v-if="activeNotifications.length" class="max-h-80 space-y-1 overflow-y-auto">
                        <DropdownMenuItem v-for="item in activeNotifications" :key="item.key" as-child>
                            <Link :href="item.href" class="flex cursor-pointer items-start justify-between gap-3 whitespace-normal rounded-lg p-2.5">
                                <span class="min-w-0">
                                    <span class="block text-xs font-semibold">{{ item.title }}</span>
                                    <span class="mt-0.5 block text-[11px] leading-snug text-muted-foreground">
                                        {{ item.count }} {{ item.description }}
                                    </span>
                                </span>
                                <span class="shrink-0 rounded-full bg-muted px-2 py-0.5 text-[10px] font-bold text-foreground">
                                    {{ item.count > 99 ? '99+' : item.count }}
                                </span>
                            </Link>
                        </DropdownMenuItem>
                    </div>
                    <p v-else class="px-2 py-4 text-center text-xs text-muted-foreground">
                        {{ isDemo ? 'Notifications are disabled in demo accounts.' : "You're all caught up." }}
                    </p>
                </DropdownMenuContent>
            </DropdownMenu>

            <!-- User Menu -->
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button variant="ghost" size="sm" class="h-8 gap-1.5 pl-1 pr-1.5">
                        <div
                            class="shadow-2xs relative flex size-7 shrink-0 items-center justify-center overflow-hidden rounded-full border border-border/60 bg-muted text-[10px] font-bold text-foreground"
                        >
                            <img
                                v-if="authUser?.avatar && !headerAvatarError"
                                :src="authUser.avatar"
                                :alt="authUser?.name || 'User'"
                                class="size-full object-cover"
                                @error="headerAvatarError = true"
                            />
                            <span v-else class="font-bold text-primary">{{ authInitials }}</span>
                        </div>
                        <ChevronDown class="size-3 text-muted-foreground" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="w-56">
                    <DropdownMenuLabel class="text-xs font-normal">
                        <div class="flex items-center gap-2">
                            <div
                                class="shadow-2xs relative flex size-8 shrink-0 items-center justify-center overflow-hidden rounded-full border border-border/60 bg-muted text-xs font-bold text-foreground"
                            >
                                <img
                                    v-if="authUser?.avatar && !headerAvatarError"
                                    :src="authUser.avatar"
                                    :alt="authUser?.name || 'User'"
                                    class="size-full object-cover"
                                    @error="headerAvatarError = true"
                                />
                                <span v-else class="font-bold text-primary">{{ authInitials }}</span>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="truncate font-bold">{{ authUser?.name || 'Account User' }}</div>
                                <div class="truncate text-[10px] text-muted-foreground">{{ authUser?.email || currentTenant.email }}</div>
                            </div>
                        </div>
                    </DropdownMenuLabel>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem as-child>
                        <Link href="/settings/appearance" class="flex cursor-pointer items-center gap-2 text-xs">
                            <Palette class="size-3.5 text-primary" />
                            <span>Appearance</span>
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuItem as-child>
                        <Link v-if="isOwner" href="/settings" class="flex cursor-pointer items-center gap-2 text-xs">
                            <Settings class="size-3.5 text-muted-foreground" />
                            <span>Store & Vertical Settings</span>
                        </Link>
                        <Link v-else href="/settings/profile" class="flex cursor-pointer items-center gap-2 text-xs">
                            <User class="size-3.5 text-muted-foreground" />
                            <span>Profile Settings</span>
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem as-child>
                        <button type="button" class="w-full text-left text-xs text-rose-600" @click="logoutDialogOpen = true">Log out</button>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>

            <!-- Fullscreen Toggle (Far End) -->
            <Button
                variant="ghost"
                size="icon"
                class="hidden size-8 text-muted-foreground hover:text-foreground sm:inline-flex"
                @click="toggleFullscreen"
                :title="isFullscreen ? 'Exit Fullscreen' : 'Toggle Fullscreen'"
            >
                <Minimize2 v-if="isFullscreen" class="size-4" />
                <Maximize2 v-else class="size-4" />
            </Button>
        </div>
    </header>

    <!-- Demo Account Banner -->
    <div
        v-if="isDemo"
        class="flex items-center justify-center gap-2 border-b border-amber-500/30 bg-amber-500/15 px-4 py-1.5 text-[11px] font-bold tracking-wider text-amber-700 dark:text-amber-300"
    >
        <Zap class="size-3.5 shrink-0 animate-pulse" />
        <span>DEMO ACCOUNT — Data resets periodically. Changes will not be saved.</span>
        <Zap class="size-3.5 shrink-0 animate-pulse" />
    </div>

    <!-- Global Toast Container -->
    <ToastContainer />

    <!-- Global Keyboard Shortcuts Cheatsheet -->
    <KeyboardShortcutsModal />
    <LogoutConfirmDialog v-model:open="logoutDialogOpen" />
</template>
