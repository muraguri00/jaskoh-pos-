<script setup lang="ts">
import { useAppearance } from '@/composables/useAppearance';
import { Monitor, Moon, Sun } from 'lucide-vue-next';

interface Props {
    class?: string;
}

const { class: containerClass = '' } = defineProps<Props>();

const { appearance, updateAppearance } = useAppearance();

const tabs = [
    { value: 'light', Icon: Sun, label: 'Light' },
    { value: 'dark', Icon: Moon, label: 'Dark' },
    { value: 'system', Icon: Monitor, label: 'System' },
] as const;
</script>

<template>
    <div :class="['scrollbar-none inline-flex max-w-full gap-1 overflow-x-auto rounded-lg border border-border/50 bg-muted/70 p-1', containerClass]">
        <button
            v-for="{ value, Icon, label } in tabs"
            :key="value"
            @click="updateAppearance(value)"
            :class="[
                'flex shrink-0 cursor-pointer items-center rounded-md px-2.5 py-1.5 text-xs font-medium transition-all sm:px-3.5',
                appearance === value
                    ? 'shadow-xs bg-card font-bold text-primary ring-1 ring-border'
                    : 'text-muted-foreground hover:bg-muted hover:text-foreground',
            ]"
        >
            <component :is="Icon" class="-ml-1 h-3.5 w-3.5" />
            <span class="ml-1.5">{{ label }}</span>
        </button>
    </div>
</template>
