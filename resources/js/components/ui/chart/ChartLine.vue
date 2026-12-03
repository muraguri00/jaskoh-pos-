<script setup lang="ts">
import type { ChartData, ChartOptions } from 'chart.js';
import { Line } from 'vue-chartjs';
import './register';

withDefaults(
    defineProps<{
        data: ChartData<'line'>;
        ariaLabel: string;
        options?: ChartOptions<'line'>;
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
            elements: { line: { tension: 0.3 }, point: { radius: 2, hoverRadius: 5 } },
        }),
    },
);
</script>

<template>
    <div class="relative h-56 w-full touch-pan-y" role="img" :aria-label="ariaLabel">
        <Line :data="data" :options="options" />
    </div>
</template>
