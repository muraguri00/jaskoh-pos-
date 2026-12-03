<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { router } from '@inertiajs/vue3';
import { AlertTriangle } from 'lucide-vue-next';

defineProps<{ open: boolean }>();
const emit = defineEmits<{ (e: 'update:open', value: boolean): void }>();

const logout = () => router.post(route('logout'));
</script>

<template>
    <Dialog :open="open" @update:open="(value) => emit('update:open', value)">
        <DialogContent class="w-[calc(100vw-1.25rem)] max-w-sm gap-3 p-3.5 sm:max-w-md sm:gap-4 sm:p-6">
            <DialogHeader>
                <div class="flex items-start gap-2.5 sm:gap-3">
                    <div
                        class="flex size-9 shrink-0 items-center justify-center rounded-xl border border-amber-500/30 bg-amber-500/10 text-amber-600 sm:size-10"
                    >
                        <AlertTriangle class="size-4 sm:size-5" />
                    </div>
                    <div class="min-w-0 space-y-0.5 pr-6 text-left sm:space-y-1 sm:pr-0">
                        <DialogTitle class="text-sm font-bold sm:text-base">Log out?</DialogTitle>
                        <DialogDescription class="text-[11px] sm:text-xs">Are you sure you want to log out of your account?</DialogDescription>
                    </div>
                </div>
            </DialogHeader>
            <DialogFooter class="flex flex-col-reverse gap-2 sm:flex-row">
                <Button variant="ghost" size="sm" class="h-8 w-full text-xs sm:w-auto" @click="emit('update:open', false)">Cancel</Button>
                <Button variant="destructive" size="sm" class="h-8 w-full text-xs font-semibold sm:w-auto" @click="logout">Log out</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
