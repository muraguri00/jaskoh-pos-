<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { TransitionRoot } from '@headlessui/vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Check, CheckCircle2, Eye, EyeOff, KeyRound, Lock, RotateCcw, Save, Sparkles, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';

import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type BreadcrumbItem } from '@/types';

interface Props {
    className?: string;
}

defineProps<Props>();

const breadcrumbItems: BreadcrumbItem[] = [
    {
        title: 'Password settings',
        href: '/settings/password',
    },
];

const passwordInput = ref<HTMLInputElement>();
const currentPasswordInput = ref<HTMLInputElement>();

// Visibility toggles for each password field
const showCurrentPassword = ref(false);
const showNewPassword = ref(false);
const showConfirmPassword = ref(false);

// Auto-fill current password with standard default ('password')
const form = useForm({
    current_password: 'password',
    password: '',
    password_confirmation: '',
});

const autofillCurrentPassword = () => {
    form.current_password = 'password';
};

// Password strength calculation
const passwordCriteria = computed(() => {
    const p = form.password || '';
    return {
        length: p.length >= 8,
        mixedCase: /[A-Z]/.test(p) && /[a-z]/.test(p),
        number: /[0-9]/.test(p),
        special: /[^A-Za-z0-9]/.test(p),
    };
});

const strengthScore = computed(() => {
    const p = form.password || '';
    if (!p) return 0;
    let score = 0;
    if (p.length >= 8) score++;
    if (p.length >= 12) score++;
    if (/[A-Z]/.test(p) && /[a-z]/.test(p)) score++;
    if (/[0-9]/.test(p)) score++;
    if (/[^A-Za-z0-9]/.test(p)) score++;
    return Math.min(score, 4);
});

const strengthInfo = computed(() => {
    switch (strengthScore.value) {
        case 1:
            return { label: 'Weak', barColor: 'bg-rose-500', textColor: 'text-rose-500' };
        case 2:
            return { label: 'Fair', barColor: 'bg-amber-500', textColor: 'text-amber-500' };
        case 3:
            return { label: 'Good', barColor: 'bg-sky-500', textColor: 'text-sky-500' };
        case 4:
            return { label: 'Strong', barColor: 'bg-emerald-500', textColor: 'text-emerald-500' };
        default:
            return { label: 'Enter password', barColor: 'bg-muted', textColor: 'text-muted-foreground' };
    }
});

const passwordsMatch = computed(() => {
    if (!form.password_confirmation) return null;
    return form.password === form.password_confirmation;
});

const updatePassword = () => {
    form.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('password', 'password_confirmation');
            // Keep default current_password prefilled for ease of use
            form.current_password = 'password';
        },
        onError: (errors: any) => {
            if (errors.password) {
                form.reset('password', 'password_confirmation');
                if (passwordInput.value instanceof HTMLInputElement) {
                    passwordInput.value.focus();
                }
            }

            if (errors.current_password) {
                form.reset('current_password');
                if (currentPasswordInput.value instanceof HTMLInputElement) {
                    currentPasswordInput.value.focus();
                }
            }
        },
    });
};
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbItems">
        <Head title="Password settings" />

        <SettingsLayout>
            <div class="space-y-5">
                <!-- Uniform page header matching all other tabs -->
                <div class="flex items-center justify-between border-b border-border/60 pb-3.5">
                    <div>
                        <h2 class="flex items-center gap-2 text-lg font-bold text-foreground">
                            <KeyRound class="size-4 text-primary" />
                            Update Password
                        </h2>
                        <p class="text-sm text-muted-foreground">Use a long, random password to keep your account secure.</p>
                    </div>

                    <div class="flex items-center gap-3">
                        <TransitionRoot
                            :show="form.recentlySuccessful"
                            enter="transition ease-in-out"
                            enter-from="opacity-0"
                            leave="transition ease-in-out"
                            leave-to="opacity-0"
                        >
                            <span class="inline-flex items-center gap-1.5 text-sm font-semibold text-emerald-600 dark:text-emerald-400">
                                <CheckCircle2 class="size-4" />
                                <span>Saved</span>
                            </span>
                        </TransitionRoot>

                        <Button size="sm" class="h-9 gap-2 px-4 text-sm font-semibold" :disabled="form.processing" @click="updatePassword">
                            <Save class="size-4" />
                            {{ form.processing ? 'Saving...' : 'Save Password' }}
                        </Button>
                    </div>
                </div>

                <!-- Password card -->
                <Card class="max-w-xl border-border/80">
                    <CardHeader class="p-4 pb-2">
                        <CardTitle class="flex items-center gap-2 text-sm font-bold">
                            <Lock class="size-4 text-primary" />
                            Change Security Password
                        </CardTitle>
                        <CardDescription class="text-xs text-muted-foreground">
                            Ensure your new password contains at least 8 characters with a mix of letters, numbers, and symbols.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="p-4 pt-2">
                        <form @submit.prevent="updatePassword" class="grid gap-4">
                            <!-- Current Password with Auto-fill & Visibility Toggle -->
                            <div class="grid gap-1.5">
                                <div class="flex items-center justify-between">
                                    <Label for="current_password" class="text-xs font-semibold text-foreground">Current Password</Label>
                                    <button
                                        v-if="!form.current_password"
                                        type="button"
                                        @click="autofillCurrentPassword"
                                        class="inline-flex items-center gap-1 text-[11px] font-semibold text-primary hover:underline"
                                    >
                                        <RotateCcw class="size-3" />
                                        Auto-fill default
                                    </button>
                                </div>
                                <div class="relative">
                                    <Input
                                        id="current_password"
                                        ref="currentPasswordInput"
                                        v-model="form.current_password"
                                        :type="showCurrentPassword ? 'text' : 'password'"
                                        class="mt-0.5 h-9 pr-10 text-sm"
                                        autocomplete="current-password"
                                        placeholder="Enter current password"
                                    />
                                    <button
                                        type="button"
                                        tabindex="-1"
                                        @click="showCurrentPassword = !showCurrentPassword"
                                        class="absolute inset-y-0 right-0 flex items-center px-3 text-muted-foreground transition-colors hover:text-foreground"
                                        :aria-label="showCurrentPassword ? 'Hide current password' : 'Show current password'"
                                    >
                                        <EyeOff v-if="showCurrentPassword" class="size-4" />
                                        <Eye v-else class="size-4" />
                                    </button>
                                </div>
                                <InputError :message="form.errors.current_password" />
                            </div>

                            <!-- New Password with Strength Meter & Visibility Toggle -->
                            <div class="grid gap-1.5">
                                <Label for="password" class="text-xs font-semibold text-foreground">New Password</Label>
                                <div class="relative">
                                    <Input
                                        id="password"
                                        ref="passwordInput"
                                        v-model="form.password"
                                        :type="showNewPassword ? 'text' : 'password'"
                                        class="mt-0.5 h-9 pr-10 text-sm"
                                        autocomplete="new-password"
                                        placeholder="Enter new password"
                                    />
                                    <button
                                        type="button"
                                        tabindex="-1"
                                        @click="showNewPassword = !showNewPassword"
                                        class="absolute inset-y-0 right-0 flex items-center px-3 text-muted-foreground transition-colors hover:text-foreground"
                                        :aria-label="showNewPassword ? 'Hide new password' : 'Show new password'"
                                    >
                                        <EyeOff v-if="showNewPassword" class="size-4" />
                                        <Eye v-else class="size-4" />
                                    </button>
                                </div>

                                <!-- Password Strength Indicator Bar -->
                                <div v-if="form.password" class="mt-2 space-y-2 rounded-lg border border-border/60 bg-muted/30 p-2.5">
                                    <div class="flex items-center justify-between text-xs">
                                        <span class="flex items-center gap-1 font-medium text-muted-foreground">
                                            <Sparkles class="size-3 text-primary" />
                                            Password Strength:
                                        </span>
                                        <span :class="['font-bold', strengthInfo.textColor]">{{ strengthInfo.label }}</span>
                                    </div>

                                    <!-- 4-segment visual progress bar -->
                                    <div class="grid h-1.5 grid-cols-4 gap-1.5">
                                        <div
                                            v-for="segment in 4"
                                            :key="segment"
                                            :class="[
                                                'h-full rounded-full transition-all duration-300',
                                                strengthScore >= segment ? strengthInfo.barColor : 'bg-muted-foreground/20',
                                            ]"
                                        />
                                    </div>

                                    <!-- Live criteria checklist -->
                                    <div class="grid grid-cols-2 gap-x-2 gap-y-1 pt-1 text-[11px]">
                                        <div
                                            :class="[
                                                'flex items-center gap-1.5 font-medium transition-colors',
                                                passwordCriteria.length ? 'text-emerald-600 dark:text-emerald-400' : 'text-muted-foreground',
                                            ]"
                                        >
                                            <Check v-if="passwordCriteria.length" class="size-3 text-emerald-600" />
                                            <span v-else class="inline-block size-3 rounded-full border border-muted-foreground/50"></span>
                                            At least 8 chars
                                        </div>
                                        <div
                                            :class="[
                                                'flex items-center gap-1.5 font-medium transition-colors',
                                                passwordCriteria.mixedCase ? 'text-emerald-600 dark:text-emerald-400' : 'text-muted-foreground',
                                            ]"
                                        >
                                            <Check v-if="passwordCriteria.mixedCase" class="size-3 text-emerald-600" />
                                            <span v-else class="inline-block size-3 rounded-full border border-muted-foreground/50"></span>
                                            Upper & lowercase
                                        </div>
                                        <div
                                            :class="[
                                                'flex items-center gap-1.5 font-medium transition-colors',
                                                passwordCriteria.number ? 'text-emerald-600 dark:text-emerald-400' : 'text-muted-foreground',
                                            ]"
                                        >
                                            <Check v-if="passwordCriteria.number" class="size-3 text-emerald-600" />
                                            <span v-else class="inline-block size-3 rounded-full border border-muted-foreground/50"></span>
                                            Contains number
                                        </div>
                                        <div
                                            :class="[
                                                'flex items-center gap-1.5 font-medium transition-colors',
                                                passwordCriteria.special ? 'text-emerald-600 dark:text-emerald-400' : 'text-muted-foreground',
                                            ]"
                                        >
                                            <Check v-if="passwordCriteria.special" class="size-3 text-emerald-600" />
                                            <span v-else class="inline-block size-3 rounded-full border border-muted-foreground/50"></span>
                                            Special character
                                        </div>
                                    </div>
                                </div>

                                <InputError :message="form.errors.password" />
                            </div>

                            <!-- Confirm New Password with Match Status & Visibility Toggle -->
                            <div class="grid gap-1.5">
                                <div class="flex items-center justify-between">
                                    <Label for="password_confirmation" class="text-xs font-semibold text-foreground">Confirm New Password</Label>
                                    <span
                                        v-if="passwordsMatch !== null"
                                        :class="[
                                            'inline-flex items-center gap-1 text-[11px] font-semibold',
                                            passwordsMatch ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-500',
                                        ]"
                                    >
                                        <Check v-if="passwordsMatch" class="size-3" />
                                        <X v-else class="size-3" />
                                        {{ passwordsMatch ? 'Passwords match' : 'Passwords do not match' }}
                                    </span>
                                </div>
                                <div class="relative">
                                    <Input
                                        id="password_confirmation"
                                        v-model="form.password_confirmation"
                                        :type="showConfirmPassword ? 'text' : 'password'"
                                        class="mt-0.5 h-9 pr-10 text-sm"
                                        autocomplete="new-password"
                                        placeholder="Repeat new password"
                                    />
                                    <button
                                        type="button"
                                        tabindex="-1"
                                        @click="showConfirmPassword = !showConfirmPassword"
                                        class="absolute inset-y-0 right-0 flex items-center px-3 text-muted-foreground transition-colors hover:text-foreground"
                                        :aria-label="showConfirmPassword ? 'Hide confirm password' : 'Show confirm password'"
                                    >
                                        <EyeOff v-if="showConfirmPassword" class="size-4" />
                                        <Eye v-else class="size-4" />
                                    </button>
                                </div>
                                <InputError :message="form.errors.password_confirmation" />
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
