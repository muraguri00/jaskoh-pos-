<script setup lang="ts">
import { ref, computed, type Component } from 'vue';
import { BarChart2 } from 'lucide-vue-next';

interface Props {
    open?: boolean;
    gridClass?: string;
    id?: string;
    class?: string;
    icon?: Component;
    align?: 'right' | 'left' | 'center';
    title?: string;
    defaultOpenMobile?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    open: undefined,
    gridClass: 'grid-cols-2 gap-3 md:grid-cols-4',
    id: undefined,
    class: '',
    align: 'right',
    title: 'Toggle analytics',
    defaultOpenMobile: false,
});

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();

const internalOpen = ref(props.defaultOpenMobile);

const isToggled = computed({
    get: () => (props.open !== undefined ? props.open : internalOpen.value),
    set: (val: boolean) => {
        internalOpen.value = val;
        emit('update:open', val);
    },
});
</script>

<template>
    <div :class="props.class">
        <!-- Discreet standalone mobile toggle icon only if open prop is NOT passed from an external inline toggler -->
        <div
            v-if="open === undefined"
            class="flex items-center sm:hidden -my-1 mb-1"
            :class="align === 'left' ? 'justify-start' : align === 'center' ? 'justify-center' : 'justify-end'"
        >
            <button
                type="button"
                @click="isToggled = !isToggled"
                class="inline-flex size-6 items-center justify-center rounded text-muted-foreground/35 transition-colors hover:text-muted-foreground focus:outline-none"
                :class="isToggled ? 'bg-primary/10 text-primary' : ''"
                :title="title"
                :aria-label="title"
            >
                <component :is="icon || BarChart2" class="size-3.5" />
            </button>
        </div>

        <!-- Analytical Cards Grid: untoggled (hidden) on mobile until toggled; always grid on desktop (sm+) -->
        <div :id="id" :class="[isToggled ? 'grid' : 'hidden sm:grid', 'grid', gridClass]">
            <slot />
        </div>
    </div>
</template>
