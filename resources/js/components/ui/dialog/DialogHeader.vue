<script setup lang="ts">
import { cn } from '@/lib/utils';
import type { HTMLAttributes } from 'vue';

const props = defineProps<{
    class?: HTMLAttributes['class'];
}>();
</script>

<template>
    <div :class="cn('flex flex-col gap-y-1 sm:gap-y-1.5 text-left pr-7 sm:pr-0', props.class)">
        <slot />
    </div>
</template>
