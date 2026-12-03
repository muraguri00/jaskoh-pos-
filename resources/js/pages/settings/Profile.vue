<script setup lang="ts">
import { TransitionRoot } from '@headlessui/vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

import DeleteUser from '@/components/DeleteUser.vue';
import InputError from '@/components/InputError.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useInitials } from '@/composables/useInitials';
import { useTenant } from '@/composables/useTenant';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { type BreadcrumbItem, type SharedData, type User } from '@/types';
import {
    Building2,
    Camera,
    CheckCircle2,
    FileText,
    HeartPulse,
    IdCard,
    Mail,
    MapPin,
    Phone,
    Save,
    Shield,
    Store,
    Trash2,
    Upload,
    UserCheck,
    User as UserIcon,
    Users,
} from 'lucide-vue-next';

interface Props {
    mustVerifyEmail: boolean;
    status?: string;
    className?: string;
}

defineProps<Props>();

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Profile settings',
        href: '/settings/profile',
    },
];

const page = usePage<SharedData>();
const user = computed(() => page.props.auth.user as User);
const { currentTenant } = useTenant();
const { getInitials } = useInitials();
const { success, error } = useToast();

const avatarPreview = ref<string | null>(user.value?.avatar ?? null);
const selectedAvatarFile = ref<File | null>(null);
const isUploadingAvatar = ref(false);

watch(
    () => user.value?.avatar,
    (newAvatar) => {
        if (!selectedAvatarFile.value) {
            avatarPreview.value = newAvatar ?? null;
        }
    },
);

const handleAvatarSelection = (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    if (!file) return;

    selectedAvatarFile.value = file;
    if (avatarPreview.value?.startsWith('blob:')) {
        URL.revokeObjectURL(avatarPreview.value);
    }
    avatarPreview.value = URL.createObjectURL(file);
};

const uploadAvatarNow = () => {
    if (!selectedAvatarFile.value) return;

    isUploadingAvatar.value = true;
    router.post(
        route('profile.avatar.update'),
        { avatar: selectedAvatarFile.value },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                selectedAvatarFile.value = null;
                isUploadingAvatar.value = false;
                success('Photo Saved', 'Your profile picture has been updated.');
            },
            onError: (errs) => {
                isUploadingAvatar.value = false;
                error('Upload Failed', (Object.values(errs)[0] as string) || 'Could not upload profile picture.');
            },
        },
    );
};

const removeAvatarNow = () => {
    if (selectedAvatarFile.value && !user.value?.avatar) {
        selectedAvatarFile.value = null;
        avatarPreview.value = null;
        return;
    }

    isUploadingAvatar.value = true;
    router.delete(route('profile.avatar.destroy'), {
        preserveScroll: true,
        onSuccess: () => {
            selectedAvatarFile.value = null;
            avatarPreview.value = null;
            isUploadingAvatar.value = false;
            success('Photo Removed', 'Your profile picture has been removed.');
        },
        onError: () => {
            isUploadingAvatar.value = false;
            error('Error', 'Failed to remove profile picture.');
        },
    });
};

const form = useForm({
    name: user.value?.name ?? '',
    email: user.value?.email ?? '',
    phone: user.value?.phone ?? '',
    national_id: user.value?.national_id ?? '',
    address: user.value?.address ?? '',
    city: user.value?.city ?? '',
    bio: user.value?.bio ?? '',
    emergency_contact_name: user.value?.emergency_contact_name ?? '',
    emergency_contact_phone: user.value?.emergency_contact_phone ?? '',
});

// Keep form synchronized when updated from server props
watch(
    () => user.value,
    (updatedUser) => {
        if (updatedUser) {
            form.name = updatedUser.name ?? '';
            form.email = updatedUser.email ?? '';
            form.phone = updatedUser.phone ?? '';
            form.national_id = updatedUser.national_id ?? '';
            form.address = updatedUser.address ?? '';
            form.city = updatedUser.city ?? '';
            form.bio = updatedUser.bio ?? '';
            form.emergency_contact_name = updatedUser.emergency_contact_name ?? '';
            form.emergency_contact_phone = updatedUser.emergency_contact_phone ?? '';
        }
    },
    { deep: true },
);

const submit = () => {
    form.patch(route('profile.update'), {
        preserveScroll: true,
        onSuccess: () => {
            success('Profile Saved', 'Personal information has been updated successfully.');
        },
        onError: (errs) => {
            error('Save Failed', (Object.values(errs)[0] as string) || 'Could not save profile details.');
        },
    });
};
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Profile settings" />

        <SettingsLayout>
            <div class="space-y-5">
                <!-- Clean Page Header with Single Save Button -->
                <div class="flex items-center justify-between border-b border-border/60 pb-3.5">
                    <div>
                        <h2 class="text-lg font-bold text-foreground">Personal Profile</h2>
                        <p class="text-sm text-muted-foreground">Manage your identity and staff credentials.</p>
                    </div>

                    <div class="flex items-center gap-3">
                        <TransitionRoot
                            :show="form.recentlySuccessful"
                            enter="transition ease-in-out"
                            enter-from="opacity-0 translate-y-0.5"
                            leave="transition ease-in-out"
                            leave-to="opacity-0"
                        >
                            <span class="inline-flex items-center gap-1.5 text-sm font-semibold text-emerald-600 dark:text-emerald-400">
                                <CheckCircle2 class="size-4" />
                                <span>Saved</span>
                            </span>
                        </TransitionRoot>

                        <Button type="button" size="sm" class="h-9 gap-2 px-4 text-sm font-semibold" :disabled="form.processing" @click="submit">
                            <Save class="size-4" />
                            <span>{{ form.processing ? 'Saving...' : 'Save Changes' }}</span>
                        </Button>
                    </div>
                </div>

                <!-- 2-Column Responsive Layout -->
                <form @submit.prevent="submit" class="grid gap-5 lg:grid-cols-12">
                    <!-- Left Column: Photo & Next of Kin (col-span-12 lg:col-span-4 space-y-4) -->
                    <div class="space-y-4 lg:col-span-4">
                        <!-- Profile Photo Card -->
                        <Card class="border-border/80">
                            <CardHeader class="p-4 pb-2">
                                <CardTitle class="text-sm font-bold">Profile Photo</CardTitle>
                            </CardHeader>
                            <CardContent class="flex flex-col items-center space-y-3.5 p-4 pt-1 text-center">
                                <div
                                    class="relative flex size-24 shrink-0 items-center justify-center overflow-hidden rounded-full border-2 border-primary/20 bg-muted shadow-sm"
                                >
                                    <img v-if="avatarPreview" :src="avatarPreview" :alt="user?.name || 'User'" class="size-full object-cover" />
                                    <Avatar v-else class="size-full">
                                        <AvatarFallback class="bg-primary/10 text-2xl font-bold text-primary">
                                            {{ getInitials(user?.name) }}
                                        </AvatarFallback>
                                    </Avatar>
                                </div>

                                <div class="flex items-center gap-2">
                                    <Badge variant="outline" class="border-primary/30 bg-primary/10 text-xs font-bold text-primary">
                                        <Shield class="mr-1 size-3.5" />
                                        {{ user?.role || 'Staff' }}
                                    </Badge>
                                    <span
                                        v-if="currentTenant?.name"
                                        class="inline-flex items-center gap-1.5 text-xs font-medium text-muted-foreground"
                                    >
                                        <Store class="size-3.5 text-primary" />
                                        <span class="max-w-[140px] truncate">{{ currentTenant.name }}</span>
                                    </span>
                                </div>

                                <div class="flex w-full flex-wrap items-center justify-center gap-2 pt-1">
                                    <Label
                                        for="profile-avatar-input"
                                        class="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-md border border-border bg-background px-3 text-xs font-semibold hover:bg-muted"
                                    >
                                        <Camera class="size-3.5 text-primary" />
                                        <span>{{ avatarPreview ? 'Change' : 'Choose' }}</span>
                                    </Label>
                                    <input
                                        id="profile-avatar-input"
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp"
                                        class="sr-only"
                                        @change="handleAvatarSelection"
                                    />

                                    <Button
                                        v-if="selectedAvatarFile"
                                        type="button"
                                        size="sm"
                                        class="h-8 gap-1.5 px-3 text-xs font-semibold"
                                        :disabled="isUploadingAvatar"
                                        @click="uploadAvatarNow"
                                    >
                                        <Upload class="size-3.5" />
                                        <span>Save</span>
                                    </Button>

                                    <Button
                                        v-if="avatarPreview || selectedAvatarFile"
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        class="h-8 gap-1.5 px-2.5 text-xs text-destructive hover:bg-destructive/10 hover:text-destructive"
                                        :disabled="isUploadingAvatar"
                                        @click="removeAvatarNow"
                                    >
                                        <Trash2 class="size-3.5" />
                                        <span>Remove</span>
                                    </Button>
                                </div>

                                <span v-if="selectedAvatarFile" class="block w-full truncate font-mono text-xs text-muted-foreground">
                                    {{ selectedAvatarFile.name }}
                                </span>
                            </CardContent>
                        </Card>

                        <!-- Next of Kin / Emergency Contact Card -->
                        <Card class="border-border/80">
                            <CardHeader class="p-4 pb-2">
                                <CardTitle class="flex items-center gap-2 text-sm font-bold">
                                    <HeartPulse class="size-4 text-rose-500" />
                                    <span>Emergency Contact</span>
                                </CardTitle>
                            </CardHeader>
                            <CardContent class="space-y-3 p-4 pt-1">
                                <div>
                                    <Label for="emergency_name" class="flex items-center gap-1.5 text-xs font-semibold text-foreground">
                                        <Users class="size-3.5 text-muted-foreground" />
                                        <span>Contact Person</span>
                                    </Label>
                                    <Input
                                        id="emergency_name"
                                        v-model="form.emergency_contact_name"
                                        placeholder="e.g. Mary Kamau"
                                        class="mt-1.5 h-9 text-sm"
                                    />
                                    <InputError :message="form.errors.emergency_contact_name" class="mt-1" />
                                </div>

                                <div>
                                    <Label for="emergency_phone" class="flex items-center gap-1.5 text-xs font-semibold text-foreground">
                                        <Phone class="size-3.5 text-muted-foreground" />
                                        <span>Contact Phone</span>
                                    </Label>
                                    <Input
                                        id="emergency_phone"
                                        type="tel"
                                        v-model="form.emergency_contact_phone"
                                        placeholder="e.g. +254 722 000 000"
                                        class="mt-1.5 h-9 text-sm"
                                    />
                                    <InputError :message="form.errors.emergency_contact_phone" class="mt-1" />
                                </div>
                            </CardContent>
                        </Card>
                    </div>

                    <!-- Right Column: Personal & Location Details (col-span-12 lg:col-span-8 space-y-4) -->
                    <div class="space-y-4 lg:col-span-8">
                        <Card class="border-border/80">
                            <CardHeader class="p-4 pb-2">
                                <CardTitle class="flex items-center gap-2 text-sm font-bold">
                                    <UserIcon class="size-4 text-primary" />
                                    <span>Identity & Contact Details</span>
                                </CardTitle>
                            </CardHeader>
                            <CardContent class="space-y-3.5 p-4 pt-1">
                                <div class="grid gap-3.5 sm:grid-cols-2">
                                    <!-- Full Name -->
                                    <div>
                                        <Label for="name" class="flex items-center gap-1.5 text-xs font-semibold text-foreground">
                                            <UserCheck class="size-3.5 text-muted-foreground" />
                                            <span>Full Name <span class="text-rose-500">*</span></span>
                                        </Label>
                                        <Input
                                            id="name"
                                            v-model="form.name"
                                            required
                                            autocomplete="name"
                                            placeholder="Full Name"
                                            class="mt-1.5 h-9 text-sm"
                                        />
                                        <InputError :message="form.errors.name" class="mt-1" />
                                    </div>

                                    <!-- Email Address -->
                                    <div>
                                        <Label for="email" class="flex items-center gap-1.5 text-xs font-semibold text-foreground">
                                            <Mail class="size-3.5 text-muted-foreground" />
                                            <span>Email Address <span class="text-rose-500">*</span></span>
                                        </Label>
                                        <Input
                                            id="email"
                                            type="email"
                                            v-model="form.email"
                                            required
                                            autocomplete="email"
                                            placeholder="Email Address"
                                            class="mt-1.5 h-9 text-sm"
                                        />
                                        <InputError :message="form.errors.email" class="mt-1" />
                                    </div>

                                    <!-- Phone Number -->
                                    <div>
                                        <Label for="phone" class="flex items-center gap-1.5 text-xs font-semibold text-foreground">
                                            <Phone class="size-3.5 text-muted-foreground" />
                                            <span>Phone Number (M-Pesa)</span>
                                        </Label>
                                        <Input
                                            id="phone"
                                            type="tel"
                                            v-model="form.phone"
                                            placeholder="e.g. +254 712 345 678"
                                            class="mt-1.5 h-9 text-sm"
                                        />
                                        <InputError :message="form.errors.phone" class="mt-1" />
                                    </div>

                                    <!-- National ID / Staff ID -->
                                    <div>
                                        <Label for="national_id" class="flex items-center gap-1.5 text-xs font-semibold text-foreground">
                                            <IdCard class="size-3.5 text-muted-foreground" />
                                            <span>National ID / Staff Number</span>
                                        </Label>
                                        <Input
                                            id="national_id"
                                            v-model="form.national_id"
                                            placeholder="e.g. 12345678 or EMP-0042"
                                            class="mt-1.5 h-9 text-sm"
                                        />
                                        <InputError :message="form.errors.national_id" class="mt-1" />
                                    </div>

                                    <!-- Physical Address -->
                                    <div>
                                        <Label for="address" class="flex items-center gap-1.5 text-xs font-semibold text-foreground">
                                            <MapPin class="size-3.5 text-muted-foreground" />
                                            <span>Physical Address</span>
                                        </Label>
                                        <Input id="address" v-model="form.address" placeholder="Street / Office Address" class="mt-1.5 h-9 text-sm" />
                                        <InputError :message="form.errors.address" class="mt-1" />
                                    </div>

                                    <!-- City / Town -->
                                    <div>
                                        <Label for="city" class="flex items-center gap-1.5 text-xs font-semibold text-foreground">
                                            <Building2 class="size-3.5 text-muted-foreground" />
                                            <span>City / Town</span>
                                        </Label>
                                        <Input id="city" v-model="form.city" placeholder="e.g. Nairobi" class="mt-1.5 h-9 text-sm" />
                                        <InputError :message="form.errors.city" class="mt-1" />
                                    </div>
                                </div>

                                <!-- Bio / Notes -->
                                <div class="pt-1">
                                    <Label for="bio" class="flex items-center gap-1.5 text-xs font-semibold text-foreground">
                                        <FileText class="size-3.5 text-muted-foreground" />
                                        <span>Bio & Operational Notes</span>
                                    </Label>
                                    <textarea
                                        id="bio"
                                        v-model="form.bio"
                                        rows="2"
                                        placeholder="Brief background or shift notes..."
                                        class="focus:outline-hidden mt-1.5 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm placeholder:text-muted-foreground focus:ring-1 focus:ring-primary"
                                    ></textarea>
                                    <InputError :message="form.errors.bio" class="mt-1" />
                                </div>

                                <!-- Email verification notice if needed -->
                                <div
                                    v-if="mustVerifyEmail && !user?.email_verified_at"
                                    class="rounded-lg border border-amber-500/30 bg-amber-500/10 p-2.5 text-xs"
                                >
                                    <p class="font-medium text-amber-800 dark:text-amber-300">
                                        Your email is unverified.
                                        <Link :href="route('verification.send')" method="post" as="button" class="ml-1 font-semibold underline">
                                            Resend verification email.
                                        </Link>
                                    </p>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                </form>

                <!-- Clean Danger Zone at Bottom -->
                <div class="border-t border-border/60 pt-4">
                    <DeleteUser />
                </div>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
