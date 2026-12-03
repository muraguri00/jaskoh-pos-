<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { AlertTriangle, Trash2 } from 'lucide-vue-next';

interface Props {
    open: boolean;
    title: string;
    description: string;
    itemName?: string;
    warningNote?: string;
    confirmText?: string;
    cancelText?: string;
    variant?: 'destructive' | 'default';
    loading?: boolean;
    disabled?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    confirmText: 'Yes, Delete',
    cancelText: 'Cancel',
    variant: 'destructive',
    loading: false,
    disabled: false,
});

const emit = defineEmits<{
    (e: 'update:open', val: boolean): void;
    (e: 'confirm'): void;
    (e: 'cancel'): void;
}>();

const handleCancel = () => {
    emit('update:open', false);
    emit('cancel');
};

const handleConfirm = () => {
    emit('confirm');
};
</script>

<template>
    <Dialog :open="open" spinnerText="Preparing Confirmation..." @update:open="(v) => emit('update:open', v)">
        <DialogContent class="w-[calc(100vw-1.25rem)] max-w-sm sm:max-w-md p-3.5 sm:p-6 gap-3 sm:gap-4">
            <DialogHeader class="gap-2 sm:gap-3">
                <div class="flex items-start gap-2.5 sm:gap-3.5">
                    <div
                        :class="[
                            'flex size-9 sm:size-11 shrink-0 items-center justify-center rounded-xl shadow-xs',
                            variant === 'destructive'
                                ? 'bg-rose-500/15 text-rose-600 dark:text-rose-400 border border-rose-500/30'
                                : 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/30',
                        ]"
                    >
                        <AlertTriangle class="size-4 sm:size-5" />
                    </div>
                    <div class="space-y-0.5 sm:space-y-1 text-left min-w-0 pr-6 sm:pr-0">
                        <DialogTitle class="text-sm sm:text-base font-bold text-foreground">
                            {{ title }}
                        </DialogTitle>
                        <DialogDescription class="text-[11px] sm:text-xs text-muted-foreground leading-relaxed">
                            {{ description }}
                        </DialogDescription>
                    </div>
                </div>
            </DialogHeader>

            <!-- Target Item Highlight if provided -->
            <div v-if="itemName" class="rounded-xl border border-border/80 bg-muted/40 p-2.5 sm:p-3 text-[11px] sm:text-xs flex items-center justify-between">
                <span class="text-muted-foreground">Target Record:</span>
                <span class="font-bold text-foreground truncate max-w-[180px] sm:max-w-[240px] font-mono">{{ itemName }}</span>
            </div>

            <!-- Caution Note (e.g. blockers or unrecoverable warnings) -->
            <div
                v-if="warningNote"
                class="rounded-xl border border-amber-500/40 bg-amber-500/10 p-2.5 sm:p-3 text-[11px] sm:text-xs text-amber-800 dark:text-amber-300 flex items-start gap-2"
            >
                <AlertTriangle class="size-3.5 sm:size-4 shrink-0 mt-0.5 text-amber-600 dark:text-amber-400" />
                <span class="leading-relaxed">{{ warningNote }}</span>
            </div>

            <slot />

            <DialogFooter class="mt-1 sm:mt-2 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2">
                <Button variant="ghost" size="sm" class="h-8 text-xs w-full sm:w-auto" :disabled="loading" @click="handleCancel">
                    {{ cancelText }}
                </Button>
                <Button
                    :variant="variant === 'destructive' ? 'destructive' : 'default'"
                    size="sm"
                    :class="[
                        'h-8 text-xs font-bold gap-1.5 shadow-xs w-full sm:w-auto',
                        variant === 'destructive' ? 'bg-rose-600 hover:bg-rose-700 text-white' : ''
                    ]"
                    :disabled="disabled || loading"
                    :loading="loading"
                    @click="handleConfirm"
                >
                    <Trash2 v-if="variant === 'destructive' && !loading" class="size-3.5" />
                    <span>{{ confirmText }}</span>
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
