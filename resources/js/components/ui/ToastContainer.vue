<script setup lang="ts">
import { computed, onUnmounted, watch } from 'vue';
import { useToast } from '@/composables/useToast';
import { AlertCircle, CheckCircle2, Info, X, XCircle } from 'lucide-vue-next';

const props = withDefaults(defineProps<{ compact?: boolean }>(), {
    compact: false,
});

const { toasts, removeToast } = useToast();
const visibleToasts = computed(() => toasts.slice(-1));
let dismissTimer: ReturnType<typeof setTimeout> | undefined;

watch(
    () => toasts[toasts.length - 1]?.id,
    (id) => {
        if (dismissTimer) clearTimeout(dismissTimer);
        dismissTimer = undefined;
        if (!id) return;
        toasts.filter((item) => item.id !== id).forEach((item) => removeToast(item.id));
        const toast = toasts.find((item) => item.id === id);
        const duration = toast?.type === 'error' || toast?.type === 'warning' ? 2800 : 1800;
        dismissTimer = setTimeout(() => removeToast(id), duration);
    },
    { flush: 'sync' },
);

onUnmounted(() => {
    if (dismissTimer) clearTimeout(dismissTimer);
});

const getIcon = (type?: string) => {
    switch (type) {
        case 'success': return CheckCircle2;
        case 'error':   return XCircle;
        case 'warning': return AlertCircle;
        default:        return Info;
    }
};

const getIconClass = (type?: string) => {
    switch (type) {
        case 'error':   return 'text-destructive';
        case 'warning': return 'text-amber-500';
        default:        return 'text-primary';
    }
};

const getPillClasses = (type?: string) => {
    switch (type) {
        case 'success':
            return 'border-primary/45 bg-card/95 shadow-md ring-1 ring-primary/20';
        case 'error':
            return 'border-destructive/45 bg-card/95 shadow-md ring-1 ring-destructive/20';
        case 'warning':
            return 'border-amber-500/45 bg-card/95 shadow-md ring-1 ring-amber-500/20';
        default:
            return 'border-primary/35 bg-card/95 shadow-md ring-1 ring-primary/20';
    }
};
</script>

<template>
    <Teleport to="body">
        <!-- Exact same size/position as the original POS compact pill -->
        <div class="pointer-events-none fixed z-[9999] left-1/2 top-3 flex w-full max-w-xs -translate-x-1/2 flex-col items-center px-4 print:hidden sm:top-4">
            <TransitionGroup
                enter-active-class="transition duration-150 ease-out"
                enter-from-class="-translate-y-2 opacity-0"
                enter-to-class="translate-y-0 opacity-100"
                leave-active-class="transition duration-150 ease-in"
                leave-from-class="translate-y-0 opacity-100"
                leave-to-class="-translate-y-2 opacity-0"
            >
                <div
                    v-for="t in visibleToasts"
                    :key="t.id"
                    :class="[
                        'pointer-events-auto flex items-center gap-2 rounded-full border px-3.5 py-2 backdrop-blur-md transition-all',
                        getPillClasses(t.type),
                    ]"
                >
                    <component
                        :is="getIcon(t.type)"
                        class="size-4 shrink-0"
                        :class="getIconClass(t.type)"
                    />
                    <span class="text-xs font-semibold text-foreground">{{ t.title }}</span>
                    <button
                        type="button"
                        class="ml-1 text-muted-foreground hover:text-foreground"
                        @click="removeToast(t.id)"
                    >
                        <X class="size-3.5" />
                    </button>
                </div>
            </TransitionGroup>
        </div>
    </Teleport>
</template>
