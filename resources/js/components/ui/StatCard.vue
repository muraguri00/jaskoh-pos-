<script setup lang="ts">
import { Card } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { computed, type Component } from 'vue';

interface Props {
    title: string;
    value: string | number;
    subValue?: string;
    description?: string;
    change?: number;
    changeText?: string;
    icon?: Component;
    iconColor?: string;
    iconBg?: string;
    compact?: boolean;
    class?: string;
    variant?: 'primary' | 'success' | 'warning' | 'info' | 'danger' | string;
    valueClass?: string;
}

const props = withDefaults(defineProps<Props>(), {
    iconColor: '',
    iconBg: '',
});

const resolvedIconColor = computed(() => {
    if (props.iconColor) return props.iconColor;
    switch (props.variant) {
        case 'success':
            return 'text-emerald-600 dark:text-emerald-400';
        case 'warning':
            return 'text-amber-500';
        case 'danger':
            return 'text-rose-600 dark:text-rose-400';
        case 'info':
            return 'text-sky-500';
        case 'primary':
        default:
            return 'text-primary';
    }
});
</script>

<template>
    <Card :class="cn('space-y-1 border border-border/80 bg-card p-2.5 sm:p-4 overflow-hidden transition-all duration-200 hover:shadow-md', props.class)">
        <div class="flex items-center justify-between text-[10px] text-muted-foreground sm:text-xs">
            <span class="truncate font-medium">{{ title }}</span>
            <component
                v-if="icon"
                :is="icon"
                :class="cn('size-4 shrink-0', resolvedIconColor)"
            />
        </div>

        <div :class="cn('font-mono text-lg font-black text-foreground sm:text-2xl truncate', props.valueClass)">
            {{ value }}
            <span v-if="subValue" class="hidden text-xs font-normal text-muted-foreground sm:inline ml-1.5">{{ subValue }}</span>
        </div>

        <div
            v-if="change !== undefined || changeText || description"
            class="hidden text-[10px] text-muted-foreground sm:flex sm:items-center sm:gap-1.5 truncate"
        >
            <span
                v-if="change !== undefined"
                :class="[
                    'inline-flex items-center font-medium',
                    change > 0
                        ? 'text-emerald-600 dark:text-emerald-400'
                        : change < 0
                          ? 'text-rose-600 dark:text-rose-400'
                          : 'text-muted-foreground',
                ]"
            >
                <span v-if="change > 0">↑ +{{ change }}%</span>
                <span v-else-if="change < 0">↓ {{ change }}%</span>
                <span v-else>— 0%</span>
            </span>
            <span v-if="changeText" class="truncate">{{ changeText }}</span>
            <span v-else-if="description" class="truncate">{{ description }}</span>
        </div>
    </Card>
</template>
