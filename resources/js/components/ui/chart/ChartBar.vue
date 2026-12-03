<script setup lang="ts">
import type { ChartData, ChartOptions } from 'chart.js';
import { Bar } from 'vue-chartjs';
import './register';

withDefaults(
    defineProps<{
        data: ChartData<'bar'>;
        ariaLabel: string;
        options?: ChartOptions<'bar'>;
        compact?: boolean;
    }>(),
    {
        options: () => ({
            responsive: true,
            maintainAspectRatio: false,
            animation: { duration: 800, easing: 'easeOutQuart' },
            plugins: { legend: { display: false } },
            scales: {
                x: { grid: { display: false } },
                y: { beginAtZero: true },
            },
        }),
    },
);
</script>

<template>
    <div :class="['relative w-full touch-pan-y', compact ? 'h-40 sm:h-56' : 'h-56']" role="img" :aria-label="ariaLabel">
        <Bar :data="data" :options="options" />
    </div>
</template>
