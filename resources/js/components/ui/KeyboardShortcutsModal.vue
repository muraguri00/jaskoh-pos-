<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    ACTION_SHORTCUTS,
    NAVIGATION_SHORTCUTS,
    POS_SHORTCUTS,
    useKeyboardNavigation,
} from '@/composables/useKeyboardNavigation';
import { Command, Compass, Keyboard, Navigation, ShoppingBag, Sparkles, X } from 'lucide-vue-next';
import { ref } from 'vue';

const { shortcutsDialogOpen, closeShortcuts } = useKeyboardNavigation();
const activeTab = ref<'navigation' | 'actions' | 'pos'>('navigation');
</script>

<template>
    <Dialog :open="shortcutsDialogOpen" spinnerText="Loading Keyboard Shortcuts..." @update:open="(v) => (shortcutsDialogOpen = v)">
        <DialogContent class="w-[calc(100vw-1.25rem)] max-w-sm sm:w-[95vw] sm:max-w-2xl p-0 overflow-hidden border border-border/80 shadow-2xl bg-card rounded-xl sm:rounded-2xl">
            <DialogHeader class="px-3.5 py-3 sm:px-5 sm:py-4 border-b border-border/70 bg-muted/20 flex flex-row items-center justify-between">
                <div class="flex items-center gap-2 sm:gap-2.5 pr-6 sm:pr-0">
                    <div class="flex size-8 sm:size-9 items-center justify-center rounded-xl bg-primary/10 border border-primary/20 text-primary">
                        <Keyboard class="size-4 sm:size-5" />
                    </div>
                    <div>
                        <DialogTitle class="text-sm sm:text-base font-bold text-foreground flex items-center gap-1.5 sm:gap-2">
                            Keyboard Shortcuts
                            <Badge variant="outline" class="text-[9px] sm:text-[10px] font-mono py-0 font-normal">Global</Badge>
                        </DialogTitle>
                        <DialogDescription class="text-[11px] sm:text-xs text-muted-foreground">
                            Operate POS & backoffice with keys
                        </DialogDescription>
                    </div>
                </div>
            </DialogHeader>

            <!-- Category Switcher Tabs -->
            <div class="flex border-b border-border/70 bg-background/50 px-2.5 sm:px-4 pt-1.5 sm:pt-2 gap-1 text-[11px] sm:text-xs overflow-x-auto scrollbar-none">
                <button
                    type="button"
                    :class="[
                        'flex items-center gap-1 sm:gap-1.5 px-2.5 sm:px-3 py-1.5 sm:py-2 border-b-2 font-semibold transition-all cursor-pointer whitespace-nowrap',
                        activeTab === 'navigation'
                            ? 'border-primary text-primary'
                            : 'border-transparent text-muted-foreground hover:text-foreground',
                    ]"
                    @click="activeTab = 'navigation'"
                >
                    <Navigation class="size-3 sm:size-3.5" />
                    <span>Navigation</span>
                    <span class="text-[9px] sm:text-[10px] px-1 sm:px-1.5 py-0.2 rounded-full bg-muted font-mono font-normal">13</span>
                </button>
                <button
                    type="button"
                    :class="[
                        'flex items-center gap-1 sm:gap-1.5 px-2.5 sm:px-3 py-1.5 sm:py-2 border-b-2 font-semibold transition-all cursor-pointer whitespace-nowrap',
                        activeTab === 'actions'
                            ? 'border-primary text-primary'
                            : 'border-transparent text-muted-foreground hover:text-foreground',
                    ]"
                    @click="activeTab = 'actions'"
                >
                    <Command class="size-3 sm:size-3.5" />
                    <span>Actions</span>
                    <span class="text-[9px] sm:text-[10px] px-1 sm:px-1.5 py-0.2 rounded-full bg-muted font-mono font-normal">8</span>
                </button>
                <button
                    type="button"
                    :class="[
                        'flex items-center gap-1 sm:gap-1.5 px-2.5 sm:px-3 py-1.5 sm:py-2 border-b-2 font-semibold transition-all cursor-pointer whitespace-nowrap',
                        activeTab === 'pos'
                            ? 'border-primary text-primary'
                            : 'border-transparent text-muted-foreground hover:text-foreground',
                    ]"
                    @click="activeTab = 'pos'"
                >
                    <ShoppingBag class="size-3 sm:size-3.5" />
                    <span>POS Keys</span>
                    <span class="text-[9px] sm:text-[10px] px-1 sm:px-1.5 py-0.2 rounded-full bg-muted font-mono font-normal">8</span>
                </button>
            </div>

            <!-- Tab Content -->
            <div class="p-3 sm:p-5 max-h-[50vh] sm:max-h-[60vh] overflow-y-auto">
                <!-- Navigation Shortcuts List -->
                <div v-if="activeTab === 'navigation'" class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 sm:gap-2">
                    <div
                        v-for="s in NAVIGATION_SHORTCUTS"
                        :key="s.label"
                        class="flex items-center justify-between p-2 sm:p-2.5 rounded-lg sm:rounded-xl border border-border/70 bg-card hover:bg-muted/30 transition-all text-[11px] sm:text-xs"
                    >
                        <span class="text-foreground font-medium truncate pr-2">{{ s.description }}</span>
                        <kbd class="shrink-0 px-1.5 sm:px-2 py-0.5 sm:py-1 rounded-md border border-border/80 bg-background font-mono text-[10px] sm:text-[11px] font-bold text-foreground shadow-2xs">
                            {{ s.label }}
                        </kbd>
                    </div>
                </div>

                <!-- Page Actions List -->
                <div v-else-if="activeTab === 'actions'" class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 sm:gap-2">
                    <div
                        v-for="s in ACTION_SHORTCUTS"
                        :key="s.label"
                        class="flex items-center justify-between p-2 sm:p-2.5 rounded-lg sm:rounded-xl border border-border/70 bg-card hover:bg-muted/30 transition-all text-[11px] sm:text-xs"
                    >
                        <span class="text-foreground font-medium truncate pr-2">{{ s.description }}</span>
                        <kbd class="shrink-0 px-1.5 sm:px-2 py-0.5 sm:py-1 rounded-md border border-border/80 bg-background font-mono text-[10px] sm:text-[11px] font-bold text-foreground shadow-2xs">
                            {{ s.label }}
                        </kbd>
                    </div>
                </div>

                <!-- POS Keys List -->
                <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 sm:gap-2">
                    <div
                        v-for="s in POS_SHORTCUTS"
                        :key="s.label"
                        class="flex items-center justify-between p-2 sm:p-2.5 rounded-lg sm:rounded-xl border border-border/70 bg-card hover:bg-muted/30 transition-all text-[11px] sm:text-xs"
                    >
                        <span class="text-foreground font-medium truncate pr-2">{{ s.description }}</span>
                        <kbd class="shrink-0 px-1.5 sm:px-2 py-0.5 sm:py-1 rounded-md border border-emerald-500/30 bg-emerald-500/10 font-mono text-[10px] sm:text-[11px] font-bold text-emerald-700 dark:text-emerald-400 shadow-2xs">
                            {{ s.label }}
                        </kbd>
                    </div>
                </div>
            </div>

            <div class="px-3.5 py-2.5 sm:px-5 sm:py-3 border-t border-border/70 bg-muted/20 flex items-center justify-between text-[11px] sm:text-xs text-muted-foreground">
                <span class="flex items-center gap-1.5 truncate pr-2">
                    <Sparkles class="size-3 sm:size-3.5 text-primary shrink-0" />
                    <span>Press <kbd class="px-1 py-0.2 rounded bg-background border font-mono text-[9px]">?</kbd> for help</span>
                </span>
                <Button variant="outline" size="sm" class="h-6 sm:h-7 px-2 text-[11px] sm:text-xs shrink-0" @click="closeShortcuts">
                    Close
                </Button>
            </div>
        </DialogContent>
    </Dialog>
</template>
