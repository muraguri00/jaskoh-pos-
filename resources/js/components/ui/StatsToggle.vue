<script setup lang="ts">
import { BarChart2 } from 'lucide-vue-next';
import type { Component } from 'vue';

interface Props {
    modelValue: boolean;
    icon?: Component;
    title?: string;
    class?: string;
}

const props = withDefaults(defineProps<Props>(), {
    title: 'Toggle Analytics',
    class: '',
});

const emit = defineEmits<{
    (e: 'update:modelValue', value: boolean): void;
}>();
</script>

<template>
    <button
        type="button"
        @click="emit('update:modelValue', !modelValue)"
        :class="[
            'inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-border/50 bg-background text-muted-foreground/60 transition-all hover:bg-muted/50 hover:text-foreground active:scale-95 sm:hidden',
            modelValue ? 'border-primary/40 bg-primary/10 text-primary shadow-xs' : '',
            props.class,
        ]"
        :title="title"
        :aria-label="title"
    >
        <component :is="icon || BarChart2" class="size-3.5 shrink-0" />
        <span class="sr-only">Analytics</span>
    </button>
</template>