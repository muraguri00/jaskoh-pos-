<script setup lang="ts">
import type { ChartData, ChartOptions } from 'chart.js';
import { Pie } from 'vue-chartjs';
import './register';

withDefaults(
    defineProps<{
        data: ChartData<'pie'>;
        ariaLabel: string;
        options?: ChartOptions<'pie'>;
    }>(),
    {
        options: () => ({
            responsive: true,
            maintainAspectRatio: false,
            animation: { duration: 800, easing: 'easeOutQuart' },
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { boxWidth: 12, padding: 14 },
                },
            },
        }),
    },
);
</script>

<template>
    <div class="relative mx-auto h-56 w-full max-w-sm touch-pan-y" role="img" :aria-label="ariaLabel">
        <Pie :data="data" :options="options" />
    </div>
</template>
