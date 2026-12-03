<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Check, Palette, Save, Sparkles } from 'lucide-vue-next';
import { computed, ref } from 'vue';

import AppearanceTabs from '@/components/AppearanceTabs.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useAppearance, type FontFamily, type VisualStyle } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { type BreadcrumbItem } from '@/types';
import { Type } from 'lucide-vue-next';

const breadcrumbItems: BreadcrumbItem[] = [{ title: 'Appearance settings', href: '/settings/appearance' }];

const {
    colorTheme,
    setColorTheme,
    visualStyle,
    setVisualStyle,
    fontFamily,
    setFontFamily,
    customGradient,
    applyCustomGradient,
    syncLiveCustomGradient,
} = useAppearance();

// ── 5 Official Shadcn Visual Styles (ui.shadcn.com/create) ────────────────────
const visualStyles = [
    {
        id: 'lyra' as const,
        name: 'Lyra',
        tag: 'buFywKm',
        badge: 'Boxy & Sharp',
        radius: '0px',
        description: 'Sharp, flat corners with architectural geometry.',
    },
    {
        id: 'mira' as const,
        name: 'Mira',
        tag: 'Compact',
        badge: 'Micro 4px',
        radius: '4px',
        description: 'Engineered for high-density dashboards & tools.',
    },
    {
        id: 'nova' as const,
        name: 'Nova',
        tag: 'Modern',
        badge: 'Sleek 6px',
        radius: '6px',
        description: 'Crisp geometry with slightly tighter modern corners.',
    },
    {
        id: 'vega' as const,
        name: 'Vega',
        tag: 'Default',
        badge: 'Balanced 8px',
        radius: '8px',
        description: 'The classic, balanced original shadcn/ui aesthetic.',
    },
    {
        id: 'maia' as const,
        name: 'Maia',
        tag: 'Organic',
        badge: 'Rounded 12px',
        radius: '12px',
        description: 'Soft, friendly feel with generous rounded curves.',
    },
];

const pendingStyle = ref<VisualStyle>(visualStyle.value);
const styleSaved = ref(false);

function selectStyle(style: VisualStyle) {
    pendingStyle.value = style;
    setVisualStyle(style);
}

function saveStyle() {
    setVisualStyle(pendingStyle.value);
    styleSaved.value = true;
    setTimeout(() => {
        styleSaved.value = false;
    }, 2000);
}

// ── 10 Creative & Stylistic Fonts ─────────────────────────────────────────────
const fontsList = [
    {
        id: 'instrument-sans' as const,
        name: 'Instrument Sans',
        category: 'Neo-Grotesque',
        badge: 'Default',
        fontFamily: "'Instrument Sans', sans-serif",
        sample: 'Aa Gg 123',
        description: 'Clean modern neo-grotesque, balanced for interfaces.',
    },
    {
        id: 'space-grotesk' as const,
        name: 'Space Grotesk',
        category: 'Cyber Tech',
        badge: 'Stylistic',
        fontFamily: "'Space Grotesk', sans-serif",
        sample: 'Aa Gg 123',
        description: 'Quirky geometric tech grotesque, pairs boldly with Lyra.',
    },
    {
        id: 'syne' as const,
        name: 'Syne',
        category: 'Avant-Garde',
        badge: 'Creative',
        fontFamily: "'Syne', sans-serif",
        sample: 'Aa Gg 123',
        description: 'High-fashion, expressive and striking avant-garde curves.',
    },
    {
        id: 'plus-jakarta-sans' as const,
        name: 'Plus Jakarta',
        category: 'Geometric',
        badge: 'Modern',
        fontFamily: "'Plus Jakarta Sans', sans-serif",
        sample: 'Aa Gg 123',
        description: 'Sophisticated contemporary geometric sans with clean rhythm.',
    },
    {
        id: 'urbanist' as const,
        name: 'Urbanist',
        category: 'Architectural',
        badge: 'Minimal',
        fontFamily: "'Urbanist', sans-serif",
        sample: 'Aa Gg 123',
        description: 'Low-contrast geometric grotesque inspired by modern architecture.',
    },
    {
        id: 'outfit' as const,
        name: 'Outfit',
        category: 'Futuristic',
        badge: 'Digital',
        fontFamily: "'Outfit', sans-serif",
        sample: 'Aa Gg 123',
        description: 'Crisp digital sans engineered for brand identity & readability.',
    },
    {
        id: 'sora' as const,
        name: 'Sora',
        category: 'Space Age',
        badge: 'High-Tech',
        fontFamily: "'Sora', sans-serif",
        sample: 'Aa Gg 123',
        description: 'Designed for UI clarity with distinctive cues and tech aesthetics.',
    },
    {
        id: 'manrope' as const,
        name: 'Manrope',
        category: 'Semi-Geometric',
        badge: 'Refined',
        fontFamily: "'Manrope', sans-serif",
        sample: 'Aa Gg 123',
        description: 'Ultra-legible crossover modern font with crisp open counters.',
    },
    {
        id: 'dm-sans' as const,
        name: 'DM Sans',
        category: 'Editorial',
        badge: 'Executive',
        fontFamily: "'DM Sans', sans-serif",
        sample: 'Aa Gg 123',
        description: 'Low-contrast geometric sans crafted for clear corporate publishing.',
    },
    {
        id: 'inter' as const,
        name: 'Inter',
        category: 'Precision UI',
        badge: 'Standard',
        fontFamily: "'Inter', sans-serif",
        sample: 'Aa Gg 123',
        description: 'The world-standard computer interface typeface with micro-tuned glyphs.',
    },
];

const pendingFont = ref<FontFamily>(fontFamily.value);
const fontSaved = ref(false);

function selectFont(font: FontFamily) {
    pendingFont.value = font;
    setFontFamily(font);
}

function saveFont() {
    setFontFamily(pendingFont.value);
    fontSaved.value = true;
    setTimeout(() => {
        fontSaved.value = false;
    }, 2000);
}

// ── Solid Colors ─────────────────────────────────────────────────────────────
const solidThemes = [
    { value: 'default' as const, label: 'Default', color: '#18181b' },
    { value: 'pink' as const, label: 'Rose Pink', color: '#e11d48' },
    { value: 'green' as const, label: 'Emerald', color: '#16a34a' },
    { value: 'blue' as const, label: 'Ocean Blue', color: '#2563eb' },
];

/** The solid swatch that is highlighted (just UI selection, not yet saved) */
const pendingSolid = ref<string>(colorTheme.value);
const solidSaved = ref(false);

function selectSolid(value: string) {
    pendingSolid.value = value;
}

function saveSolid() {
    setColorTheme(pendingSolid.value as any);
    solidSaved.value = true;
    setTimeout(() => {
        solidSaved.value = false;
    }, 2000);
}

// ── Gradient Presets ─────────────────────────────────────────────────────────
const baseGradientThemes = [
    { value: 'violet' as const, label: 'Violet', gradient: 'linear-gradient(135deg,#7c3aed,#9333ea)' },
    { value: 'sunset' as const, label: 'Sunset', gradient: 'linear-gradient(135deg,#f59e0b,#ef4444)' },
    { value: 'aurora' as const, label: 'Aurora', gradient: 'linear-gradient(135deg,#0d9488,#3b82f6,#7c3aed)' },
    { value: 'galaxy' as const, label: 'Galaxy', gradient: 'linear-gradient(135deg,#3730a3,#7c3aed,#c026d3)' },
    { value: 'forest' as const, label: 'Forest', gradient: 'linear-gradient(135deg,#166534,#16a34a,#0d9488)' },
    { value: 'fire' as const, label: 'Fire', gradient: 'linear-gradient(135deg,#dc2626,#f97316,#eab308)' },
];

const pendingGradient = ref<string>(['violet', 'sunset', 'aurora', 'galaxy', 'forest', 'fire'].includes(colorTheme.value) ? colorTheme.value : '');
const gradientSaved = ref(false);

function selectGradient(value: string) {
    pendingGradient.value = value;
}

function saveGradient() {
    if (!pendingGradient.value) return;
    setColorTheme(pendingGradient.value as any);
    gradientSaved.value = true;
    setTimeout(() => {
        gradientSaved.value = false;
    }, 2000);
}

// ── Custom Gradient Builder ───────────────────────────────────────────────────
const directions = [
    { label: '→', value: '90deg' },
    { label: '↘', value: '135deg' },
    { label: '↓', value: '180deg' },
    { label: '↗', value: '45deg' },
    { label: '↖', value: '315deg' },
    { label: '←', value: '270deg' },
];

const customPreview = computed(
    () => `linear-gradient(${customGradient.direction}, ${customGradient.c1} 0%, ${customGradient.c2} 50%, ${customGradient.c3} 100%)`,
);

const isJustApplied = ref(false);

function isActive(v: string) {
    return colorTheme.value === v;
}

function handleCustomInput() {
    syncLiveCustomGradient();
}

function handleDirectionChange(dir: string) {
    customGradient.direction = dir;
    syncLiveCustomGradient();
}

function handleApplyCustom() {
    applyCustomGradient();
    isJustApplied.value = true;
    setTimeout(() => {
        isJustApplied.value = false;
    }, 2000);
}
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbItems">
        <Head title="Appearance settings" />

        <SettingsLayout>
            <div class="space-y-4">
                <!-- ── Page Header ──────────────────────────────────────────── -->
                <div class="flex items-center gap-2 border-b border-border/60 pb-3.5">
                    <Palette class="size-4 shrink-0 text-primary" />
                    <div>
                        <h2 class="text-base font-bold leading-tight text-foreground">Appearance</h2>
                        <p class="text-xs text-muted-foreground">
                            Select your personal theme palette, display mode, or custom gradient. Applied individually to your account.
                        </p>
                    </div>
                </div>

                <!-- ── Row 1: Display Mode + Solid Colors ──────────────────── -->
                <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    <!-- Display Mode -->
                    <Card class="border-border/70">
                        <CardHeader class="p-4 pb-3">
                            <CardTitle class="text-sm font-semibold">Display Mode</CardTitle>
                            <CardDescription class="text-xs"> Light, dark, or automatic system theme. </CardDescription>
                        </CardHeader>
                        <CardContent class="p-4 pt-0">
                            <AppearanceTabs />
                        </CardContent>
                    </Card>

                    <!-- Solid Accent Colors -->
                    <Card class="border-border/70">
                        <CardHeader class="p-4 pb-3">
                            <div class="flex items-center justify-between">
                                <div>
                                    <CardTitle class="text-sm font-semibold">Solid Accent Color</CardTitle>
                                    <CardDescription class="text-xs"> Single brand color applied across the entire application. </CardDescription>
                                </div>
                                <!-- Save button for solid theme -->
                                <Button
                                    size="sm"
                                    :variant="solidSaved ? 'default' : 'outline'"
                                    class="h-8 gap-1.5 text-xs"
                                    :disabled="pendingSolid === colorTheme && !solidSaved"
                                    @click="saveSolid"
                                >
                                    <Check v-if="solidSaved" class="size-3.5" />
                                    <Save v-else class="size-3.5" />
                                    {{ solidSaved ? 'Saved!' : 'Save' }}
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent class="p-4 pt-0">
                            <div class="grid grid-cols-4 gap-2">
                                <button
                                    v-for="t in solidThemes"
                                    :key="t.value"
                                    type="button"
                                    @click="selectSolid(t.value)"
                                    :class="[
                                        'group relative flex flex-col items-center gap-2 rounded-xl border px-2 py-3 text-xs font-medium transition-all duration-150',
                                        pendingSolid === t.value
                                            ? 'border-primary bg-primary/5 shadow-sm ring-2 ring-primary/25'
                                            : 'border-border/60 text-muted-foreground hover:border-border hover:bg-muted/40 hover:text-foreground',
                                    ]"
                                >
                                    <span
                                        class="size-7 rounded-full shadow-sm transition-transform duration-150 group-hover:scale-110"
                                        :style="{ background: t.color }"
                                    />
                                    <span class="text-[10px] font-semibold leading-none">{{ t.label }}</span>
                                    <!-- Checkmark: saved/active vs just selected -->
                                    <Check v-if="isActive(t.value)" class="absolute right-1.5 top-1.5 size-3 text-primary" />
                                    <span
                                        v-else-if="pendingSolid === t.value"
                                        class="absolute right-1.5 top-1.5 size-2 rounded-full bg-amber-400"
                                        title="Unsaved selection"
                                    />
                                </button>
                            </div>
                            <p v-if="pendingSolid !== colorTheme" class="mt-2 text-[10px] font-medium text-amber-600">
                                Click <strong>Save</strong> to apply this color theme.
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <!-- ── 5 Visual Styles (shadcn/ui preset buFywKm) ─────────────── -->
                <Card class="border-border/70">
                    <CardHeader class="p-4 pb-3">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <div class="flex items-center gap-2">
                                    <CardTitle class="text-sm font-semibold">Visual Design Style</CardTitle>
                                    <Badge variant="outline" class="border-primary/30 py-0 font-mono text-[10px] text-primary">
                                        shadcn/ui create
                                    </Badge>
                                </div>
                                <CardDescription class="mt-0.5 text-xs">
                                    Five distinct structural styles controlling corner radiuses, density, and layout geometry.
                                </CardDescription>
                            </div>
                            <div class="flex items-center gap-2">
                                <Button
                                    size="sm"
                                    :variant="styleSaved ? 'default' : 'outline'"
                                    class="h-8 gap-1.5 text-xs"
                                    :disabled="pendingStyle === visualStyle && !styleSaved"
                                    @click="saveStyle"
                                >
                                    <Check v-if="styleSaved" class="size-3.5" />
                                    <Save v-else class="size-3.5" />
                                    {{ styleSaved ? 'Saved!' : 'Save Style' }}
                                </Button>
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent class="p-4 pt-0">
                        <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-5">
                            <button
                                v-for="s in visualStyles"
                                :key="s.id"
                                type="button"
                                @click="selectStyle(s.id)"
                                :class="[
                                    'group relative flex flex-col items-start gap-2 rounded-xl border p-3 text-left transition-all duration-150',
                                    pendingStyle === s.id
                                        ? 'border-primary bg-primary/5 shadow-sm ring-2 ring-primary/25'
                                        : 'border-border/60 text-muted-foreground hover:border-border hover:bg-muted/40 hover:text-foreground',
                                ]"
                            >
                                <!-- Mini preview showing corner curvature -->
                                <div class="flex w-full items-center justify-between">
                                    <div class="flex items-center gap-1.5">
                                        <!-- Shape demo block reflecting the radius -->
                                        <div
                                            class="size-6 border-2 border-primary/70 bg-primary/20 transition-all duration-150"
                                            :style="{
                                                borderRadius:
                                                    s.id === 'lyra'
                                                        ? '0px'
                                                        : s.id === 'mira'
                                                          ? '3px'
                                                          : s.id === 'nova'
                                                            ? '5px'
                                                            : s.id === 'vega'
                                                              ? '8px'
                                                              : '12px',
                                            }"
                                        />
                                        <span class="text-xs font-bold text-foreground">{{ s.name }}</span>
                                    </div>
                                    <span class="font-mono text-[10px] font-semibold text-muted-foreground">{{ s.radius }}</span>
                                </div>

                                <div class="flex items-center gap-1.5">
                                    <Badge variant="secondary" class="px-1.5 py-0 text-[9px] font-semibold">
                                        {{ s.badge }}
                                    </Badge>
                                    <span v-if="s.id === 'lyra'" class="font-mono text-[9px] font-bold text-primary"> #buFywKm </span>
                                </div>

                                <p class="text-[11px] leading-snug text-muted-foreground">
                                    {{ s.description }}
                                </p>

                                <!-- Active or unsaved indicator -->
                                <Check v-if="visualStyle === s.id" class="absolute right-2 top-2 size-3.5 text-primary" />
                                <span
                                    v-else-if="pendingStyle === s.id"
                                    class="absolute right-2 top-2 size-2 rounded-full bg-amber-400"
                                    title="Unsaved selection"
                                />
                            </button>
                        </div>
                        <p v-if="pendingStyle !== visualStyle" class="mt-2.5 text-[10px] font-medium text-amber-600">
                            Click <strong>Save Style</strong> to apply the {{ visualStyles.find((s) => s.id === pendingStyle)?.name }} style across
                            all pages.
                        </p>
                    </CardContent>
                </Card>

                <!-- ── 10 Creative & Stylistic Fonts ────────────────────────── -->
                <Card class="border-border/70">
                    <CardHeader class="p-4 pb-3">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <div class="flex items-center gap-2">
                                    <Type class="size-4 text-primary" />
                                    <CardTitle class="text-sm font-semibold">Creative Typography</CardTitle>
                                    <Badge variant="outline" class="border-primary/30 py-0 font-mono text-[10px] text-primary">
                                        10 Stylistic Fonts
                                    </Badge>
                                </div>
                                <CardDescription class="mt-0.5 text-xs">
                                    Choose from ten distinctive typography styles ranging from clean neo-grotesque to cyber-tech and avant-garde.
                                </CardDescription>
                            </div>
                            <div class="flex items-center gap-2">
                                <Button
                                    size="sm"
                                    :variant="fontSaved ? 'default' : 'outline'"
                                    class="h-8 gap-1.5 text-xs"
                                    :disabled="pendingFont === fontFamily && !fontSaved"
                                    @click="saveFont"
                                >
                                    <Check v-if="fontSaved" class="size-3.5" />
                                    <Save v-else class="size-3.5" />
                                    {{ fontSaved ? 'Saved!' : 'Save Font' }}
                                </Button>
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent class="p-4 pt-0">
                        <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-5">
                            <button
                                v-for="f in fontsList"
                                :key="f.id"
                                type="button"
                                @click="selectFont(f.id)"
                                :class="[
                                    'group relative flex flex-col items-start gap-2 rounded-xl border p-3 text-left transition-all duration-150',
                                    pendingFont === f.id
                                        ? 'border-primary bg-primary/5 shadow-sm ring-2 ring-primary/25'
                                        : 'border-border/60 text-muted-foreground hover:border-border hover:bg-muted/40 hover:text-foreground',
                                ]"
                            >
                                <!-- Font sample preview rendered in its actual font-family -->
                                <div class="flex w-full items-center justify-between border-b border-border/50 pb-2">
                                    <span class="text-xl font-bold tracking-tight text-foreground" :style="{ fontFamily: f.fontFamily }">
                                        {{ f.sample }}
                                    </span>
                                    <Badge variant="secondary" class="px-1 py-0 text-[9px] font-semibold">
                                        {{ f.category }}
                                    </Badge>
                                </div>

                                <div class="w-full">
                                    <div class="text-xs font-bold text-foreground" :style="{ fontFamily: f.fontFamily }">
                                        {{ f.name }}
                                    </div>
                                    <p class="mt-1 text-[11px] leading-snug text-muted-foreground">
                                        {{ f.description }}
                                    </p>
                                </div>

                                <!-- Active or unsaved indicator -->
                                <Check v-if="fontFamily === f.id" class="absolute right-2 top-2 size-3.5 text-primary" />
                                <span
                                    v-else-if="pendingFont === f.id"
                                    class="absolute right-2 top-2 size-2 rounded-full bg-amber-400"
                                    title="Unsaved selection"
                                />
                            </button>
                        </div>
                        <p v-if="pendingFont !== fontFamily" class="mt-2.5 text-[10px] font-medium text-amber-600">
                            Click <strong>Save Font</strong> to apply the {{ fontsList.find((f) => f.id === pendingFont)?.name }} font across the
                            entire application.
                        </p>
                    </CardContent>
                </Card>

                <!-- ── Row 3: Gradient Themes (Presets) ────────────────────── -->
                <Card class="border-border/70">
                    <CardHeader class="p-4 pb-3">
                        <div class="flex items-center justify-between">
                            <div>
                                <CardTitle class="text-sm font-semibold">Gradient Themes</CardTitle>
                                <CardDescription class="text-xs">
                                    Multi-stop gradient palettes applied to buttons, active navigation, badges, and accents.
                                </CardDescription>
                            </div>
                            <div class="flex items-center gap-2">
                                <span
                                    v-if="isActive('custom')"
                                    class="inline-flex items-center gap-1 rounded-full border border-primary/20 bg-primary/10 px-2 py-0.5 text-[10px] font-bold text-primary"
                                >
                                    <Sparkles class="size-3" />
                                    Custom Active
                                </span>
                                <!-- Save button for gradient preset -->
                                <Button
                                    size="sm"
                                    :variant="gradientSaved ? 'default' : 'outline'"
                                    class="h-8 gap-1.5 text-xs"
                                    :disabled="!pendingGradient || (pendingGradient === colorTheme && !gradientSaved)"
                                    @click="saveGradient"
                                >
                                    <Check v-if="gradientSaved" class="size-3.5" />
                                    <Save v-else class="size-3.5" />
                                    {{ gradientSaved ? 'Saved!' : 'Save' }}
                                </Button>
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent class="p-4 pt-0">
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
                            <button
                                v-for="t in baseGradientThemes"
                                :key="t.value"
                                type="button"
                                @click="selectGradient(t.value)"
                                :class="[
                                    'group relative flex flex-col items-center gap-2 rounded-xl border px-2 py-3 text-xs font-medium transition-all duration-150',
                                    pendingGradient === t.value
                                        ? 'border-primary bg-primary/5 shadow-sm ring-2 ring-primary/25'
                                        : 'border-border/60 text-muted-foreground hover:border-border hover:bg-muted/40 hover:text-foreground',
                                ]"
                            >
                                <!-- Gradient swatch + shine overlay -->
                                <span
                                    class="relative size-7 overflow-hidden rounded-full shadow-sm transition-transform duration-150 group-hover:scale-110"
                                >
                                    <span class="absolute inset-0" :style="{ background: t.gradient }" />
                                    <span
                                        class="absolute inset-0 rounded-full"
                                        style="background: linear-gradient(135deg, rgba(255, 255, 255, 0.25) 0%, transparent 60%)"
                                    />
                                </span>
                                <span class="text-[10px] font-semibold leading-none">{{ t.label }}</span>
                                <!-- Saved/active tick vs unsaved dot -->
                                <Check v-if="isActive(t.value)" class="absolute right-1.5 top-1.5 size-3 text-primary" />
                                <span
                                    v-else-if="pendingGradient === t.value"
                                    class="absolute right-1.5 top-1.5 size-2 rounded-full bg-amber-400"
                                    title="Unsaved selection"
                                />
                            </button>
                        </div>
                        <p v-if="pendingGradient && pendingGradient !== colorTheme" class="mt-2 text-[10px] font-medium text-amber-600">
                            Click <strong>Save</strong> to apply this gradient theme.
                        </p>
                    </CardContent>
                </Card>

                <!-- ── Row 3: Custom Gradient Builder ─────────────────────── -->
                <Card class="border-border/70">
                    <CardHeader class="p-4 pb-3">
                        <div class="flex items-center justify-between">
                            <div>
                                <CardTitle class="flex items-center gap-1.5 text-sm font-semibold">
                                    Custom Gradient Builder
                                    <span
                                        v-if="isActive('custom')"
                                        class="rounded-full bg-primary px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wide text-primary-foreground"
                                        >Active</span
                                    >
                                </CardTitle>
                                <CardDescription class="mt-0.5 text-xs">
                                    Configure 3 blend stops and angle. The tweakcn engine dynamically generates matching light and dark palettes.
                                </CardDescription>
                            </div>
                        </div>
                    </CardHeader>

                    <CardContent class="p-4 pt-0">
                        <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
                            <!-- Left: Pickers + Direction Controls -->
                            <div class="space-y-4">
                                <!-- Color stops -->
                                <div class="flex items-end gap-3">
                                    <!-- Stop 1 (Start) -->
                                    <div class="flex flex-1 flex-col items-center gap-1.5">
                                        <span class="text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">Start</span>
                                        <label
                                            class="relative size-11 cursor-pointer overflow-hidden rounded-full border-2 border-border/60 shadow-sm transition-transform focus-within:ring-2 focus-within:ring-primary hover:scale-105"
                                            :style="{ background: customGradient.c1 }"
                                        >
                                            <input
                                                v-model="customGradient.c1"
                                                type="color"
                                                class="absolute inset-0 size-full cursor-pointer opacity-0"
                                                @input="handleCustomInput"
                                            />
                                        </label>
                                        <span class="font-mono text-[9px] text-muted-foreground">{{ customGradient.c1 }}</span>
                                    </div>

                                    <!-- Connector line 1 -->
                                    <div
                                        class="mb-6 h-px flex-1 rounded"
                                        :style="{ background: `linear-gradient(90deg,${customGradient.c1},${customGradient.c2})` }"
                                    />

                                    <!-- Stop 2 (Mid) -->
                                    <div class="flex flex-1 flex-col items-center gap-1.5">
                                        <span class="text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">Mid</span>
                                        <label
                                            class="relative size-11 cursor-pointer overflow-hidden rounded-full border-2 border-border/60 shadow-sm transition-transform focus-within:ring-2 focus-within:ring-primary hover:scale-105"
                                            :style="{ background: customGradient.c2 }"
                                        >
                                            <input
                                                v-model="customGradient.c2"
                                                type="color"
                                                class="absolute inset-0 size-full cursor-pointer opacity-0"
                                                @input="handleCustomInput"
                                            />
                                        </label>
                                        <span class="font-mono text-[9px] text-muted-foreground">{{ customGradient.c2 }}</span>
                                    </div>

                                    <!-- Connector line 2 -->
                                    <div
                                        class="mb-6 h-px flex-1 rounded"
                                        :style="{ background: `linear-gradient(90deg,${customGradient.c2},${customGradient.c3})` }"
                                    />

                                    <!-- Stop 3 (End) -->
                                    <div class="flex flex-1 flex-col items-center gap-1.5">
                                        <span class="text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">End</span>
                                        <label
                                            class="relative size-11 cursor-pointer overflow-hidden rounded-full border-2 border-border/60 shadow-sm transition-transform focus-within:ring-2 focus-within:ring-primary hover:scale-105"
                                            :style="{ background: customGradient.c3 }"
                                        >
                                            <input
                                                v-model="customGradient.c3"
                                                type="color"
                                                class="absolute inset-0 size-full cursor-pointer opacity-0"
                                                @input="handleCustomInput"
                                            />
                                        </label>
                                        <span class="font-mono text-[9px] text-muted-foreground">{{ customGradient.c3 }}</span>
                                    </div>
                                </div>

                                <!-- Direction buttons -->
                                <div class="space-y-1.5">
                                    <span class="text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">Gradient Direction</span>
                                    <div class="flex gap-1.5">
                                        <button
                                            v-for="d in directions"
                                            :key="d.value"
                                            type="button"
                                            @click="handleDirectionChange(d.value)"
                                            :class="[
                                                'flex h-8 flex-1 items-center justify-center rounded-lg border text-sm font-bold transition-all',
                                                customGradient.direction === d.value
                                                    ? 'border-primary bg-primary text-primary-foreground shadow-sm ring-1 ring-primary'
                                                    : 'border-border/60 text-muted-foreground hover:border-border hover:bg-muted/50 hover:text-foreground',
                                            ]"
                                        >
                                            {{ d.label }}
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- Right: Live Preview + Apply (Save) Action -->
                            <div class="flex flex-col gap-3">
                                <!-- Full gradient bar preview -->
                                <div class="space-y-1.5">
                                    <div class="flex items-center justify-between">
                                        <span class="text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">Live Gradient Bar</span>
                                        <span class="font-mono text-[10px] text-muted-foreground">{{ customGradient.direction }}</span>
                                    </div>
                                    <div
                                        class="h-20 w-full rounded-xl border border-border/40 shadow-sm transition-all duration-300"
                                        :style="{ background: customPreview }"
                                    />
                                </div>

                                <!-- Interactive button preview -->
                                <div class="space-y-1.5">
                                    <span class="text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">Button Preview</span>
                                    <button
                                        type="button"
                                        class="w-full rounded-md px-4 py-2 text-sm font-semibold text-white shadow-sm transition-opacity hover:opacity-90"
                                        :style="{ background: customPreview }"
                                    >
                                        Primary Action Preview
                                    </button>
                                </div>

                                <!-- Save / Apply Custom Theme Button -->
                                <Button class="mt-auto w-full" :variant="isActive('custom') ? 'default' : 'outline'" @click="handleApplyCustom">
                                    <Check v-if="isJustApplied || isActive('custom')" class="mr-1.5 size-4" />
                                    <Save v-else class="mr-1.5 size-4" />
                                    {{ isJustApplied ? 'Theme Saved!' : isActive('custom') ? 'Custom Theme Active' : 'Save Custom Theme' }}
                                </Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
