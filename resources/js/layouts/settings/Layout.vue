<script setup lang="ts">
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { KeyRound, Palette, Store, User } from 'lucide-vue-next';
import { computed } from 'vue';

const page = usePage();
const currentPath = computed(() => page.url);
const authUser = computed(() => (page.props.auth as any)?.user);
const isOwner = computed(() => authUser.value?.role === 'Owner');

const sidebarNavItems = computed<(NavItem & { icon: unknown })[]>(() => {
    const items: (NavItem & { icon: unknown })[] = [];

    // Only business owners have access to store profile & system settings
    if (isOwner.value) {
        items.push({
            title: 'Store Profile',
            href: '/settings',
            icon: Store,
        });
    }

    items.push(
        {
            title: 'My Profile',
            href: '/settings/profile',
            icon: User,
        },
        {
            title: 'Password',
            href: '/settings/password',
            icon: KeyRound,
        },
        {
            title: 'Appearance',
            href: '/settings/appearance',
            icon: Palette,
        },
    );

    return items;
});

// Active state: exact match for /settings (to avoid matching /settings/*)
const isActive = (href: string) => {
    if (href === '/settings') {
        return currentPath.value === '/settings' || currentPath.value === '/settings/';
    }
    return currentPath.value.startsWith(href);
};
</script>

<template>
    <!-- Uniform wrapper: exact same margins and padding as Dashboard, Products, Users, Sales, etc. -->
    <div class="w-full space-y-6 px-4 py-4 sm:px-6 sm:py-6 lg:py-8">
        <!-- Page Header -->
        <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-foreground">Settings & Profile</h1>
                <p class="mt-0.5 text-xs text-muted-foreground">
                    Manage your store profile, personal credentials, security, and appearance preferences.
                </p>
            </div>
        </div>

        <!-- Horizontal Tab Bar -->
        <div class="flex items-center gap-1 overflow-x-auto border-b border-border/70">
            <Link
                v-for="item in sidebarNavItems"
                :key="item.href"
                :href="item.href"
                :class="[
                    '-mb-px inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-semibold transition-all',
                    isActive(item.href)
                        ? 'border-primary text-primary'
                        : 'border-transparent text-muted-foreground hover:border-border/60 hover:text-foreground',
                ]"
            >
                <component :is="item.icon" class="h-4 w-4" />
                {{ item.title }}
            </Link>
        </div>

        <!-- Page Content: full width, inherits identical px-4 sm:px-6 padding -->
        <main class="w-full">
            <slot />
        </main>
    </div>
</template>
