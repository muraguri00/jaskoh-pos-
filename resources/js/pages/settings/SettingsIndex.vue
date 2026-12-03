<script setup lang="ts">
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useBusinessTerms } from '@/composables/useBusinessTerms';
import { updateTabFavicon } from '@/composables/useFavicon';
import type { BusinessType } from '@/types/tenant';
import { useTenant } from '@/composables/useTenant';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    Banknote,
    Building2,
    CheckCircle2,
    CreditCard,
    ImagePlus,
    Pencil,
    Plus,
    Save,
    Smartphone,
    Store,
    Trash2,
    Wallet,
} from 'lucide-vue-next';
import { ref, watch } from 'vue';

const props = defineProps<{
    tenant?: any;
    initialSetupRequired?: boolean;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Settings', href: '/settings' },
];

const { currentTenant, isDemo, setTenantBusinessType } = useTenant();
const { terms } = useBusinessTerms();
const { success, error } = useToast();

const activeTab = ref<'business' | 'payments' | 'pos' | 'inventory'>('business');
const selectedBusinessType = ref<BusinessType>(currentTenant.value.businessType);
type CashierMode = 'scanner' | 'manual';
const availableCashierModes: CashierMode[] = ['scanner', 'manual'];
const configuredCashierModes = props.tenant?.settings?.pos_cashier_modes;
const initialCashierModes = Array.isArray(configuredCashierModes)
    ? availableCashierModes.filter((mode) => configuredCashierModes.includes(mode))
    : availableCashierModes;
const cashierModes = ref<CashierMode[]>(initialCashierModes.length > 0 ? initialCashierModes : availableCashierModes);
const isSupermarket = () => selectedBusinessType.value === 'Supermarket';
const setupWizardVisible = ref(Boolean(props.initialSetupRequired));
const setupStep = ref(0);
const setupSteps = [
    { title: 'Business setup', description: 'Store details, business type, and logo' },
    { title: 'Password', description: 'Secure your personal account' },
    { title: 'Payment methods', description: 'Choose and configure payment channels' },
    { title: 'Display settings', description: 'Select light, dark, or system appearance' },
];
const selectedLogo = ref<File | null>(null);
const logoPreview = ref<string | null>(props.tenant?.logo_url ?? null);
const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const availableBusinessTypes: { type: BusinessType; label: string; desc: string }[] = [
    { type: 'Supermarket', label: 'Supermarket & Grocery', desc: 'Fast barcode scanning, multi-tier pricing, KRA eTIMS, wholesale/retail switcher' },
    { type: 'Pharmacy', label: 'Pharmacy & Chemist', desc: 'Drug generic/brand, batch & expiry alerts, Rx prescription numbers, patient dosage' },
    {
        type: 'Hardware',
        label: 'Hardware & Building Supplies',
        desc: 'Material specs, gauge/dimensions, contractor accounts, delivery site dispatches',
    },
    { type: 'Restaurant', label: 'Restaurant, Cafe & Lounge', desc: 'Table management, KOT kitchen tickets, dish modifiers, split billing' },
    { type: 'Electronics', label: 'Electronics & Mobiles', desc: 'IMEI/Serial number tracking, manufacturer warranty periods, repair job tracking' },
    { type: 'Wholesale', label: 'Wholesale & Distribution', desc: 'B2B bulk cartons & bales, credit accounts, parked purchase orders' },
    { type: 'Clothing & Apparel', label: 'Clothing & Apparel', desc: 'Size/color variants, garment barcodes, loyalty reward points' },
    { type: 'Bakery', label: 'Bakery & Confectionery', desc: 'Freshness batches, daily production sheets, custom celebration cakes' },
    { type: 'Petrol Station', label: 'Petrol Station', desc: 'Pump & nozzle selectors, start/end meter tracking, fuel grades, fleet cards' },
    { type: 'General Trade', label: 'General Trade & Retail', desc: 'Cash-and-carry general goods, standard VAT, rapid checkout' },
];

// Tenant Configurable Payment Methods
const defaultPaymentMethods = [
    { id: '1', code: 'cash', name: 'Cash', type: 'Cash', enabled: true, feePercent: 0, accountRef: 'Store Till Drawer' },
    {
        id: '2',
        code: 'mpesa_till',
        name: 'M-Pesa Buy Goods Till',
        type: 'Mobile Money',
        enabled: isDemo.value,
        feePercent: 0,
        accountRef: isDemo.value ? 'Till # 523910' : '',
        details: { till_number: isDemo.value ? '523910' : '', enable_stk: true },
    },
    {
        id: '3',
        code: 'mpesa_paybill',
        name: 'M-Pesa Paybill Express',
        type: 'Mobile Money',
        enabled: isDemo.value,
        feePercent: 0,
        accountRef: isDemo.value ? 'Paybill # 247247 Acc # 01102938' : '',
        details: {
            business_number: isDemo.value ? '247247' : '',
            account_number: isDemo.value ? '01102938' : '',
        },
    },
    {
        id: '4',
        code: 'card',
        name: 'Visa & Mastercard Debit/Credit',
        type: 'Card',
        enabled: isDemo.value,
        feePercent: 1.5,
        accountRef: isDemo.value ? 'PDQ Terminal # 8901' : '',
    },
    {
        id: '5',
        code: 'bank',
        name: 'Bank Wire / RTGS / Pesalink',
        type: 'Bank',
        enabled: isDemo.value,
        feePercent: 0,
        accountRef: isDemo.value ? 'KCB Bank Acc 1122334455' : '',
    },
    {
        id: '6',
        code: 'credit',
        name: 'Customer Credit Account',
        type: 'Credit',
        enabled: isDemo.value,
        feePercent: 0,
        accountRef: isDemo.value ? 'Ledger 102' : '',
    },
];

const paymentMethods = ref<any[]>(
    props.tenant?.settings?.payment_methods && props.tenant.settings.payment_methods.length > 0
        ? JSON.parse(JSON.stringify(props.tenant.settings.payment_methods))
        : JSON.parse(JSON.stringify(defaultPaymentMethods)),
);

watch(
    () => props.tenant?.settings?.payment_methods,
    (newVal) => {
        if (Array.isArray(newVal) && newVal.length > 0) {
            paymentMethods.value = JSON.parse(JSON.stringify(newVal));
        }
    },
    { deep: true },
);

const newMethodModal = ref(false);
const newMethod = ref({
    name: '',
    type: 'Mobile Money',
    accountRef: '',
    feePercent: 0,
});

const editingMethodModal = ref(false);
const editingMethod = ref<any>(null);

const getMethodDetailsSummary = (pm: any) => {
    if (pm.details?.till_number) return `Till # ${pm.details.till_number} (${pm.details.store_name || currentTenant.value?.name || 'Store'})`;
    if (pm.details?.business_number) return `Paybill # ${pm.details.business_number} Acc # ${pm.details.account_number || 'STORE'}`;
    if (pm.details?.terminal_id) return `PDQ ${pm.details.terminal_id} (${pm.details.bank_name || 'Bank'})`;
    if (pm.details?.bank_name) return `${pm.details.bank_name} Acc # ${pm.details.account_number || ''}`;
    if (pm.accountRef) return pm.accountRef;
    if (pm.type === 'Cash') return pm.details?.drawer_label || 'Store Cash Drawer';
    return 'Active Channel';
};

const openEditMethod = (pm: any) => {
    editingMethod.value = JSON.parse(JSON.stringify(pm));
    if (!editingMethod.value.details) {
        editingMethod.value.details = {};
    }
    editingMethodModal.value = true;
};

const handleSaveEditedMethod = () => {
    if (!editingMethod.value) return;
    const index = paymentMethods.value.findIndex((p) => p.id === editingMethod.value.id);
    if (index !== -1) {
        paymentMethods.value[index] = { ...editingMethod.value };
    }
    editingMethodModal.value = false;
    editingMethod.value = null;
    success('Channel Updated', 'Payment method updated. Click "Save Changes" to save to store database.');
};

const methodToDelete = ref<any | null>(null);
const isDeletingMethod = ref(false);

const promptDeleteMethod = (pm: any) => {
    if (paymentMethods.value.length <= 1) {
        error('Cannot Remove', 'You must maintain at least one payment method.');
        return;
    }
    methodToDelete.value = pm;
};

const handleDeleteMethod = (pmId: string) => {
    const method = paymentMethods.value.find((p) => p.id === pmId);
    if (!method) return;
    promptDeleteMethod(method);
};

const confirmDeleteMethod = () => {
    if (!methodToDelete.value) return;
    const target = methodToDelete.value;
    const remainingMethods = paymentMethods.value.filter((p) => p.id !== target.id);

    isDeletingMethod.value = true;
    router.patch(
        '/settings',
        {
            name: currentTenant.value.name,
            kra_pin: currentTenant.value.kraPin || null,
            email: currentTenant.value.email,
            phone: currentTenant.value.phone || null,
            address: currentTenant.value.address || null,
            business_type: selectedBusinessType.value,
            settings: {
                ...(props.tenant?.settings || {}),
                payment_methods: remainingMethods,
                pos_cashier_modes: cashierModes.value,
                slogan: currentTenant.value.slogan || null,
                website: currentTenant.value.website || null,
            },
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                paymentMethods.value = remainingMethods;
                methodToDelete.value = null;
                isDeletingMethod.value = false;
                success('Payment Method Deleted', `"${target.name}" has been permanently removed.`);
            },
            onError: (errs) => {
                isDeletingMethod.value = false;
                const msg = Object.values(errs)[0] || 'Failed to delete payment method.';
                error('Delete Failed', String(msg));
            },
        },
    );
};

const handleAddMethod = () => {
    if (!newMethod.value.name) return;
    paymentMethods.value.push({
        id: `pm-${Date.now()}`,
        code: newMethod.value.name.toLowerCase().replace(/[^a-z0-9]/g, '_'),
        name: newMethod.value.name,
        type: newMethod.value.type,
        accountRef: newMethod.value.accountRef,
        details: {
            account_number: newMethod.value.accountRef,
        },
        feePercent: newMethod.value.feePercent,
        enabled: true,
    });
    newMethodModal.value = false;
    newMethod.value = { name: '', type: 'Mobile Money', accountRef: '', feePercent: 0 };
    success('Payment Method Added', 'New payment channel added. Click "Save Changes" to persist.');
};

const handleSelectBusinessType = (type: BusinessType) => {
    selectedBusinessType.value = type;
    setTenantBusinessType(type);
    success('Business Vertical Updated', `Store adapted to ${type} configuration and vocabulary.`);
};

const isSaving = ref(false);

const handleSaveSettings = (onSaved?: () => void) => {
    isSaving.value = true;
    router.patch(
        '/settings',
        {
            name: currentTenant.value.name,
            kra_pin: currentTenant.value.kraPin || null,
            email: currentTenant.value.email,
            phone: currentTenant.value.phone || null,
            address: currentTenant.value.address || null,
            business_type: selectedBusinessType.value,
            settings: {
                ...(props.tenant?.settings || {}),
                payment_methods: paymentMethods.value,
                pos_cashier_modes: cashierModes.value,
                slogan: currentTenant.value.slogan || null,
                website: currentTenant.value.website || null,
            },
        },
        {
            onSuccess: () => {
                isSaving.value = false;
                success('Settings Saved', 'Store configuration and payment preferences persisted to database.');
                onSaved?.();
            },
            onError: (errs) => {
                isSaving.value = false;
                error('Save Failed', Object.values(errs)[0] as string);
            },
        },
    );
};

const uploadSelectedLogo = (onUploaded?: () => void) => {
    if (!selectedLogo.value) {
        onUploaded?.();
        return;
    }

    router.post(
        '/settings/logo',
        { logo: selectedLogo.value },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                selectedLogo.value = null;
                updateTabFavicon(props.tenant?.logo_url ?? logoPreview.value);
                onUploaded?.();
            },
            onError: (errs) => error('Logo Upload Failed', Object.values(errs)[0] as string),
        },
    );
};

const handleLogoSelection = (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    selectedLogo.value = file;
    if (logoPreview.value?.startsWith('blob:')) URL.revokeObjectURL(logoPreview.value);
    logoPreview.value = file ? URL.createObjectURL(file) : (props.tenant?.logo_url ?? null);
    if (logoPreview.value) {
        updateTabFavicon(logoPreview.value);
    }
};

const continueBusinessSetup = () => {
    handleSaveSettings(() => uploadSelectedLogo(() => (setupStep.value = 1)));
};

const continuePasswordSetup = (skip = false) => {
    if (skip) {
        passwordForm.reset();
        setupStep.value = 2;
        return;
    }

    passwordForm.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => {
            passwordForm.reset();
            success('Password Updated', 'Your account password has been changed.');
            setupStep.value = 2;
        },
        onError: (errors) => {
            if (errors.current_password) passwordForm.reset('current_password');
            if (errors.password) passwordForm.reset('password', 'password_confirmation');
        },
    });
};

const continuePaymentSetup = () => handleSaveSettings(() => (setupStep.value = 3));
const saveSettingsPage = () => handleSaveSettings(() => uploadSelectedLogo());

const finishInitialSetup = () => {
    handleSaveSettings(() => {
        router.post(
            '/settings/setup/complete',
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    setupWizardVisible.value = false;
                    success('Setup Complete', 'Your personal and store settings are ready.');
                },
                onError: (errs) => error('Setup Failed', Object.values(errs)[0] as string),
            },
        );
    });
};

const toggleCashierMode = (mode: CashierMode, enabled: boolean) => {
    if (enabled) {
        if (!cashierModes.value.includes(mode)) cashierModes.value.push(mode);
        return;
    }

    if (cashierModes.value.length === 1) {
        error('At Least One Mode Required', 'Enable scanner mode, manual mode, or both for the POS terminal.');
        return;
    }

    cashierModes.value = cashierModes.value.filter((enabledMode) => enabledMode !== mode);
};
</script>

<template>
    <Head title="System Settings" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div v-if="setupWizardVisible" class="w-full space-y-6 px-4 py-4 sm:px-6 sm:py-6 lg:py-8">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div class="space-y-2">
                    <Badge variant="outline" class="border-primary/30 bg-primary/10 text-primary">First-time setup</Badge>
                    <h1 class="text-2xl font-bold text-foreground">Set up your MDE POS account</h1>
                    <p class="text-sm text-muted-foreground">
                        Choose any step in any order. You can continue using the rest of the app and return to setup later.
                    </p>
                </div>
                <Link
                    href="/dashboard"
                    class="inline-flex h-9 shrink-0 items-center justify-center rounded-md border border-border bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted"
                >
                    Go to Dashboard
                </Link>
            </div>

            <div class="grid grid-cols-2 gap-2 md:grid-cols-4">
                <button
                    v-for="(step, index) in setupSteps"
                    :key="step.title"
                    type="button"
                    :class="[
                        'rounded-lg border p-3 text-left transition-colors hover:border-primary/50',
                        setupStep === index ? 'border-primary bg-primary/5' : 'border-border/80 bg-card',
                    ]"
                    :aria-current="setupStep === index ? 'step' : undefined"
                    @click="setupStep = index"
                >
                    <div class="flex items-center gap-2">
                        <span
                            :class="[
                                'flex size-5 items-center justify-center rounded-full text-[10px] font-bold',
                                setupStep === index ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground',
                            ]"
                        >
                            {{ index + 1 }}
                        </span>
                        <span class="text-xs font-semibold text-foreground">{{ step.title }}</span>
                    </div>
                    <p class="mt-1 hidden text-[11px] text-muted-foreground sm:block">{{ step.description }}</p>
                </button>
            </div>

            <Card v-if="setupStep === 0" class="border-border/80">
                <CardHeader>
                    <CardTitle class="text-lg">Business setup</CardTitle>
                    <CardDescription>Set your store identity, business type, and optional logo.</CardDescription>
                </CardHeader>
                <CardContent class="space-y-5">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <Label for="setup-store-name">Business name</Label>
                            <Input id="setup-store-name" v-model="currentTenant.name" class="mt-1" />
                        </div>
                        <div>
                            <Label for="setup-business-type">Business type</Label>
                            <select
                                id="setup-business-type"
                                :value="selectedBusinessType"
                                class="mt-1 h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                                @change="handleSelectBusinessType(($event.target as HTMLSelectElement).value as BusinessType)"
                            >
                                <option v-for="business in availableBusinessTypes" :key="business.type" :value="business.type">
                                    {{ business.label }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <Label for="setup-business-email">Business email</Label>
                            <Input id="setup-business-email" v-model="currentTenant.email" type="email" class="mt-1" />
                        </div>
                        <div>
                            <Label for="setup-business-phone">Phone</Label>
                            <Input id="setup-business-phone" v-model="currentTenant.phone" class="mt-1" />
                        </div>
                        <div>
                            <Label for="setup-business-slogan">Business slogan / tagline</Label>
                            <Input
                                id="setup-business-slogan"
                                v-model="currentTenant.slogan"
                                placeholder="e.g. Fresh Quality Everyday • Best Prices in Town"
                                class="mt-1"
                            />
                        </div>
                        <div>
                            <Label for="setup-business-website">Official website</Label>
                            <Input
                                id="setup-business-website"
                                v-model="currentTenant.website"
                                placeholder="e.g. www.nairobifreshmart.co.ke"
                                class="mt-1 font-mono"
                            />
                        </div>
                        <div class="sm:col-span-2">
                            <Label for="setup-business-address">Business address</Label>
                            <Input id="setup-business-address" v-model="currentTenant.address" class="mt-1" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <!-- Store Logo -->
                        <div class="flex flex-col gap-4 rounded-xl border border-border/80 bg-muted/20 p-4 sm:flex-row sm:items-center">
                            <div
                                class="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-border bg-background"
                            >
                                <img v-if="logoPreview" :src="logoPreview" alt="Store logo preview" class="size-full object-contain" />
                                <Store v-else class="size-7 text-muted-foreground" />
                            </div>
                            <div class="flex-1 space-y-1.5">
                                <div>
                                    <p class="text-sm font-semibold">Store logo</p>
                                    <p class="text-[11px] text-muted-foreground">Brand image for receipts & tab.</p>
                                </div>
                                <Label
                                    for="setup-store-logo"
                                    class="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-md border border-border bg-card px-2.5 text-xs font-semibold hover:bg-muted"
                                >
                                    <ImagePlus class="size-3.5" />
                                    Choose logo
                                </Label>
                                <input
                                    id="setup-store-logo"
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp"
                                    class="sr-only"
                                    @change="handleLogoSelection"
                                />
                                <span v-if="selectedLogo" class="block font-mono text-[10px] text-muted-foreground">{{ selectedLogo.name }}</span>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Card v-else-if="setupStep === 1" class="border-border/80">
                <CardHeader>
                    <CardTitle class="text-lg">Secure your account</CardTitle>
                    <CardDescription>Change your password now, or skip this step and do it later from Password settings.</CardDescription>
                </CardHeader>
                <CardContent class="max-w-xl space-y-4">
                    <div class="grid gap-2">
                        <Label for="setup-current-password">Current password</Label>
                        <Input id="setup-current-password" v-model="passwordForm.current_password" type="password" autocomplete="current-password" />
                        <InputError :message="passwordForm.errors.current_password" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="setup-new-password">New password</Label>
                        <Input id="setup-new-password" v-model="passwordForm.password" type="password" autocomplete="new-password" />
                        <InputError :message="passwordForm.errors.password" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="setup-confirm-password">Confirm new password</Label>
                        <Input id="setup-confirm-password" v-model="passwordForm.password_confirmation" type="password" autocomplete="new-password" />
                        <InputError :message="passwordForm.errors.password_confirmation" />
                    </div>
                    <div class="rounded-lg border border-border/70 bg-muted/30 p-3 text-xs text-muted-foreground">
                        If you do not know your current password, sign out and choose <strong>Forgot password</strong> on the sign-in page.
                        <Link
                            href="/logout"
                            method="post"
                            as="button"
                            class="ml-1 font-semibold text-primary hover:underline"
                            @click="(event) => window.confirm('Are you sure you want to log out?') || event.preventDefault()"
                        >
                            Sign out to reset it
                        </Link>
                    </div>
                </CardContent>
            </Card>

            <Card v-else-if="setupStep === 2" class="border-border/80">
                <CardHeader>
                    <CardTitle class="text-lg">Payment methods</CardTitle>
                    <CardDescription>Enable the channels you accept and set their account references.</CardDescription>
                </CardHeader>
                <CardContent class="space-y-3">
                    <div
                        v-for="method in paymentMethods"
                        :key="method.id"
                        class="grid gap-3 rounded-lg border border-border/80 p-3 sm:grid-cols-[1fr_1.5fr_auto]"
                    >
                        <div class="flex items-center gap-3">
                            <Checkbox
                                :id="`setup-payment-${method.id}`"
                                :checked="method.enabled"
                                @update:checked="(enabled: boolean) => (method.enabled = enabled)"
                            />
                            <Label :for="`setup-payment-${method.id}`" class="cursor-pointer">
                                <span class="block text-sm font-semibold">{{ method.name }}</span>
                                <span class="text-xs text-muted-foreground">{{ method.type }}</span>
                            </Label>
                        </div>
                        <Input v-model="method.accountRef" aria-label="Payment account reference" placeholder="Account or till reference" />
                        <div class="flex items-center gap-2 self-center">
                            <span class="text-xs text-muted-foreground">{{ method.feePercent ?? method.fee_percent ?? 0 }}% fee</span>
                            <Button
                                v-if="method.type !== 'Cash'"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-7 w-7 p-0 text-muted-foreground hover:text-rose-600"
                                title="Delete Method"
                                @click="promptDeleteMethod(method)"
                            >
                                <Trash2 class="size-3.5" />
                            </Button>
                        </div>
                    </div>
                    <Button type="button" variant="outline" size="sm" class="gap-1.5" @click="newMethodModal = true">
                        <Plus class="size-3.5" />
                        Add payment method
                    </Button>
                </CardContent>
            </Card>

            <Card v-else class="border-border/80">
                <CardHeader>
                    <CardTitle class="text-lg">Display settings</CardTitle>
                    <CardDescription>Choose how MDE POS looks on this device. System follows your device preference by default.</CardDescription>
                </CardHeader>
                <CardContent>
                    <AppearanceTabs />
                </CardContent>
            </Card>
            <Card v-if="setupStep === 3 && isSupermarket()" class="border-border/80">
                <CardHeader>
                    <CardTitle class="text-base">Supermarket POS entry modes</CardTitle>
                    <CardDescription>Choose which checkout modes cashiers can use in the POS terminal.</CardDescription>
                </CardHeader>
                <CardContent class="grid gap-3 sm:grid-cols-2">
                    <label
                        v-for="mode in availableCashierModes"
                        :key="mode"
                        class="flex cursor-pointer items-start gap-3 rounded-lg border border-border/80 p-3"
                    >
                        <Checkbox :checked="cashierModes.includes(mode)" @update:checked="(enabled: boolean) => toggleCashierMode(mode, enabled)" />
                        <span>
                            <span class="block text-sm font-semibold">{{ mode === 'scanner' ? 'Scanner mode' : 'Manual mode' }}</span>
                            <span class="text-xs text-muted-foreground">
                                {{ mode === 'scanner' ? 'Fast barcode scanning checkout.' : 'Browse and search products manually.' }}
                            </span>
                        </span>
                    </label>
                </CardContent>
            </Card>

            <div class="flex flex-col-reverse justify-between gap-3 sm:flex-row">
                <Button v-if="setupStep > 0" type="button" variant="outline" class="gap-2" @click="setupStep--">
                    <ArrowLeft class="size-4" />
                    Back
                </Button>
                <span v-else></span>

                <div class="flex flex-wrap justify-end gap-2">
                    <Button v-if="setupStep === 1" type="button" variant="ghost" @click="continuePasswordSetup(true)">Skip password change</Button>
                    <Button v-if="setupStep === 0" type="button" class="gap-2" :disabled="isSaving" @click="continueBusinessSetup">
                        Save & continue
                        <ArrowRight class="size-4" />
                    </Button>
                    <Button
                        v-else-if="setupStep === 1"
                        type="button"
                        class="gap-2"
                        :disabled="passwordForm.processing"
                        @click="continuePasswordSetup()"
                    >
                        Save password & continue
                        <ArrowRight class="size-4" />
                    </Button>
                    <Button v-else-if="setupStep === 2" type="button" class="gap-2" :disabled="isSaving" @click="continuePaymentSetup">
                        Save & continue
                        <ArrowRight class="size-4" />
                    </Button>
                    <Button v-else type="button" class="gap-2" @click="finishInitialSetup">
                        Finish setup
                        <CheckCircle2 class="size-4" />
                    </Button>
                </div>
            </div>
        </div>

        <div v-else>
            <SettingsLayout>
                <div class="w-full space-y-6">
                    <!-- Sub-header row with badge + save button -->
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex items-center gap-2">
                            <Badge variant="outline" class="border-primary/20 bg-primary/10 text-xs font-bold uppercase text-primary">
                                {{ terms.badgeLabel }}
                            </Badge>
                            <p class="text-sm text-muted-foreground">Configure business vertical, payment channels, and POS terminal rules.</p>
                        </div>

                        <Button size="sm" class="h-9 shrink-0 gap-2 bg-primary px-4 text-sm font-semibold" @click="saveSettingsPage">
                            <Save class="size-4" />
                            Save Changes
                        </Button>
                    </div>

                    <!-- Tab Buttons -->
                    <div
                        class="scrollbar-none flex max-w-full overflow-x-auto rounded-xl border border-border/80 bg-card p-1 text-xs font-semibold sm:text-sm"
                    >
                        <button
                            type="button"
                            :class="[
                                'shrink-0 whitespace-nowrap rounded-lg px-2.5 py-1.5 transition-all sm:px-4 sm:py-2',
                                activeTab === 'business'
                                    ? 'bg-primary text-primary-foreground shadow'
                                    : 'text-muted-foreground hover:text-foreground',
                            ]"
                            @click="activeTab = 'business'"
                        >
                            Business Profile & Vertical
                        </button>
                        <button
                            type="button"
                            :class="[
                                'shrink-0 whitespace-nowrap rounded-lg px-2.5 py-1.5 transition-all sm:px-4 sm:py-2',
                                activeTab === 'payments'
                                    ? 'bg-primary text-primary-foreground shadow'
                                    : 'text-muted-foreground hover:text-foreground',
                            ]"
                            @click="activeTab = 'payments'"
                        >
                            Payment Methods ({{ paymentMethods.length }})
                        </button>
                        <button
                            type="button"
                            :class="[
                                'shrink-0 whitespace-nowrap rounded-lg px-2.5 py-1.5 transition-all sm:px-4 sm:py-2',
                                activeTab === 'pos' ? 'bg-primary text-primary-foreground shadow' : 'text-muted-foreground hover:text-foreground',
                            ]"
                            @click="activeTab = 'pos'"
                        >
                            POS & Receipts
                        </button>
                        <button
                            type="button"
                            :class="[
                                'shrink-0 whitespace-nowrap rounded-lg px-2.5 py-1.5 transition-all sm:px-4 sm:py-2',
                                activeTab === 'inventory'
                                    ? 'bg-primary text-primary-foreground shadow'
                                    : 'text-muted-foreground hover:text-foreground',
                            ]"
                            @click="activeTab = 'inventory'"
                        >
                            Inventory Rules
                        </button>
                    </div>

                    <!-- Tab 1: Business Profile -->
                    <div v-if="activeTab === 'business'" class="space-y-6">
                        <!-- Store Logo Card -->
                        <Card class="border-border/80">
                            <CardHeader class="pb-3">
                                <CardTitle class="text-base font-bold">Store Logo</CardTitle>
                                <CardDescription class="text-xs"
                                    >Business branding on receipts & browser tab. PNG, JPG, or WebP up to 2 MB.</CardDescription
                                >
                            </CardHeader>
                            <CardContent class="flex flex-col gap-4 sm:flex-row sm:items-center">
                                <div
                                    class="flex size-20 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-border bg-muted/20"
                                >
                                    <img v-if="logoPreview" :src="logoPreview" alt="Store logo preview" class="size-full object-contain" />
                                    <Store v-else class="size-8 text-muted-foreground" />
                                </div>
                                <div class="flex-1 space-y-1.5">
                                    <Label
                                        for="settings-store-logo"
                                        class="inline-flex h-9 cursor-pointer items-center gap-2 rounded-md border border-border bg-card px-3 text-xs font-semibold hover:bg-muted"
                                    >
                                        <ImagePlus class="size-4" />
                                        Choose logo
                                    </Label>
                                    <input
                                        id="settings-store-logo"
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp"
                                        class="sr-only"
                                        @change="handleLogoSelection"
                                    />
                                    <span v-if="selectedLogo" class="block font-mono text-[11px] text-muted-foreground"
                                        >Ready to save: {{ selectedLogo.name }}</span
                                    >
                                </div>
                            </CardContent>
                        </Card>

                        <!-- Organization & Tax Credentials -->
                        <Card class="border-border/80">
                            <CardHeader class="pb-3">
                                <CardTitle class="text-base font-bold">Organization & Tax Profile</CardTitle>
                                <CardDescription class="text-xs"
                                    >Official credentials for receipts, invoices, and KRA eTIMS tax compliance.</CardDescription
                                >
                            </CardHeader>
                            <CardContent class="space-y-4 text-xs">
                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div>
                                        <Label class="text-xs">Business Legal Name</Label>
                                        <Input v-model="currentTenant.name" class="mt-1 text-xs font-semibold" />
                                    </div>
                                    <div>
                                        <Label class="text-xs">KRA Tax PIN</Label>
                                        <Input v-model="currentTenant.kraPin" class="mt-1 font-mono text-xs" />
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div>
                                        <Label class="text-xs">Primary Telephone</Label>
                                        <Input v-model="currentTenant.phone" class="mt-1 text-xs" />
                                    </div>
                                    <div>
                                        <Label class="text-xs">Official Email</Label>
                                        <Input v-model="currentTenant.email" class="mt-1 text-xs" />
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div>
                                        <Label class="text-xs">Business Slogan / Tagline</Label>
                                        <Input
                                            v-model="currentTenant.slogan"
                                            placeholder="e.g. Fresh Quality Everyday • Best Prices in Town"
                                            class="mt-1 text-xs"
                                        />
                                    </div>
                                    <div>
                                        <Label class="text-xs">Official Website URL</Label>
                                        <Input
                                            v-model="currentTenant.website"
                                            placeholder="e.g. www.nairobifreshmart.co.ke"
                                            class="mt-1 font-mono text-xs"
                                        />
                                    </div>
                                </div>

                                <div>
                                    <Label class="text-xs">Physical Address / Headquarters</Label>
                                    <Input v-model="currentTenant.address" class="mt-1 text-xs" />
                                </div>

                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div>
                                        <Label class="text-xs">Operating Currency</Label>
                                        <Input v-model="currentTenant.currency" disabled class="mt-1 bg-muted font-mono text-xs font-bold" />
                                    </div>
                                    <div>
                                        <Label class="text-xs">Standard VAT Tax Rate (%)</Label>
                                        <Input value="16" type="number" class="mt-1 font-mono text-xs" />
                                    </div>
                                </div>
                            </CardContent>
                        </Card>
                    </div>

                    <!-- Tab 2: Tenant-Configurable Payment Methods -->
                    <div v-if="activeTab === 'payments'" class="space-y-4">
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="text-base font-bold text-foreground">Configurable Payment Methods</h3>
                                <p class="text-xs text-muted-foreground">Enable, disable, or add custom merchant payment channels.</p>
                            </div>
                            <Button size="sm" class="h-8 gap-1.5 bg-primary text-xs" @click="newMethodModal = true">
                                <Plus class="size-3.5" />
                                Add Payment Method
                            </Button>
                        </div>

                        <div class="grid grid-cols-1 gap-3">
                            <div
                                v-for="pm in paymentMethods"
                                :key="pm.id"
                                class="flex items-center justify-between rounded-xl border border-border/80 bg-card p-4 text-xs transition-all hover:border-primary/50"
                            >
                                <div class="flex items-center gap-3">
                                    <div class="flex size-9 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                        <component
                                            :is="
                                                pm.type === 'Cash'
                                                    ? Banknote
                                                    : pm.type === 'Mobile Money'
                                                      ? Smartphone
                                                      : pm.type === 'Card'
                                                        ? CreditCard
                                                        : pm.type === 'Bank'
                                                          ? Building2
                                                          : Wallet
                                            "
                                            class="size-4"
                                        />
                                    </div>
                                    <div>
                                        <div class="flex items-center gap-2">
                                            <span class="font-bold text-foreground">{{ pm.name }}</span>
                                            <Badge variant="outline" class="text-[10px]">{{ pm.type }}</Badge>
                                        </div>
                                        <p class="mt-0.5 text-[11px] text-muted-foreground">{{ getMethodDetailsSummary(pm) }}</p>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2.5">
                                    <div
                                        v-if="pm.feePercent > 0 || pm.fee_percent > 0"
                                        class="mr-1 text-right font-mono text-[11px] text-muted-foreground"
                                    >
                                        Fee: {{ pm.feePercent || pm.fee_percent }}%
                                    </div>
                                    <Button variant="outline" size="sm" class="h-7 gap-1 border-border/80 px-2.5 text-xs" @click="openEditMethod(pm)">
                                        <Pencil class="size-3" />
                                        Edit
                                    </Button>
                                    <button
                                        type="button"
                                        :class="[
                                            'rounded-full border px-3 py-1 text-xs font-semibold transition-all',
                                            pm.enabled
                                                ? 'border-emerald-500/30 bg-emerald-500/15 text-emerald-700'
                                                : 'bg-muted text-muted-foreground',
                                        ]"
                                        @click="pm.enabled = !pm.enabled"
                                    >
                                        {{ pm.enabled ? 'Enabled' : 'Disabled' }}
                                    </button>
                                    <Button
                                        v-if="pm.type !== 'Cash'"
                                        variant="ghost"
                                        size="sm"
                                        class="h-7 w-7 p-0 text-muted-foreground hover:text-rose-600"
                                        title="Delete Method"
                                        @click="promptDeleteMethod(pm)"
                                    >
                                        <Trash2 class="size-3.5" />
                                    </Button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab 3: POS & Thermal Receipts -->
                    <div v-if="activeTab === 'pos'" class="space-y-4">
                        <Card v-if="isSupermarket()" class="border-border/80">
                            <CardHeader class="pb-3">
                                <CardTitle class="text-base font-bold">Supermarket POS entry modes</CardTitle>
                                <CardDescription class="text-xs">Choose which checkout modes cashiers can use in the POS terminal.</CardDescription>
                            </CardHeader>
                            <CardContent class="grid gap-3 sm:grid-cols-2">
                                <label
                                    v-for="mode in availableCashierModes"
                                    :key="mode"
                                    class="flex cursor-pointer items-start gap-3 rounded-lg border border-border/80 p-3"
                                >
                                    <Checkbox
                                        :checked="cashierModes.includes(mode)"
                                        @update:checked="(enabled: boolean) => toggleCashierMode(mode, enabled)"
                                    />
                                    <span>
                                        <span class="block text-sm font-semibold">{{ mode === 'scanner' ? 'Scanner mode' : 'Manual mode' }}</span>
                                        <span class="text-xs text-muted-foreground">
                                            {{ mode === 'scanner' ? 'Fast barcode scanning checkout.' : 'Browse and search products manually.' }}
                                        </span>
                                    </span>
                                </label>
                            </CardContent>
                        </Card>
                        <Card class="border-border/80">
                            <CardHeader class="pb-3">
                                <CardTitle class="text-base font-bold">POS Terminal & Receipt Preferences</CardTitle>
                                <CardDescription class="text-xs"
                                    >Thermal receipt headers, footers, barcode printing, and audio triggers.</CardDescription
                                >
                            </CardHeader>
                            <CardContent class="space-y-4 text-xs">
                                <div class="space-y-3">
                                    <div class="flex items-center justify-between rounded-lg border bg-muted/20 p-3">
                                        <div>
                                            <span class="font-bold text-foreground">Play Sound on Barcode Scan</span>
                                            <p class="text-[11px] text-muted-foreground">Audio confirmation beep on valid item scan</p>
                                        </div>
                                        <Checkbox :checked="true" />
                                    </div>

                                    <div class="flex items-center justify-between rounded-lg border bg-muted/20 p-3">
                                        <div>
                                            <span class="font-bold text-foreground">KRA eTIMS QR Code Auto-Print</span>
                                            <p class="text-[11px] text-muted-foreground">Attach fiscal signature QR code on thermal receipts</p>
                                        </div>
                                        <Checkbox :checked="true" />
                                    </div>

                                    <div class="flex items-center justify-between rounded-lg border bg-muted/20 p-3">
                                        <div>
                                            <span class="font-bold text-foreground">Auto-Open Cash Drawer on Cash Tender</span>
                                            <p class="text-[11px] text-muted-foreground">Trigger ESC/POS pulse to connected RJ11 cash till</p>
                                        </div>
                                        <Checkbox :checked="true" />
                                    </div>
                                </div>
                            </CardContent>
                        </Card>
                    </div>

                    <!-- Tab 4: Inventory Rules -->
                    <div v-if="activeTab === 'inventory'" class="space-y-4">
                        <Card class="border-border/80">
                            <CardHeader class="pb-3">
                                <CardTitle class="text-base font-bold">Stock Policies & Low Stock Thresholds</CardTitle>
                                <CardDescription class="text-xs">Configure negative stock prevention and automatic reorder alerts.</CardDescription>
                            </CardHeader>
                            <CardContent class="space-y-4 text-xs">
                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div>
                                        <Label class="text-xs">Default Low Stock Alert Threshold (Units)</Label>
                                        <Input value="10" type="number" class="mt-1 font-mono text-xs font-bold" />
                                    </div>
                                    <div>
                                        <Label class="text-xs">Allow Sale When Stock is Zero (Negative Stock)</Label>
                                        <select class="mt-1 h-9 w-full rounded-md border border-input bg-background px-3 text-xs">
                                            <option value="allow">Allow with Warning Badge</option>
                                            <option value="block">Strict Block (Prevent Ring-up)</option>
                                        </select>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </SettingsLayout>
        </div>

        <!-- Add Payment Method Modal -->
        <Dialog :open="newMethodModal" @update:open="(v) => (newMethodModal = v)">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle class="text-base font-bold">Add Payment Channel</DialogTitle>
                </DialogHeader>
                <div class="space-y-3 py-2 text-xs">
                    <div>
                        <Label class="text-xs">Payment Method Name</Label>
                        <Input v-model="newMethod.name" placeholder="e.g. Stanbic Paybill, Pesalink" class="mt-1 text-xs" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <Label class="text-xs">Channel Type</Label>
                            <select v-model="newMethod.type" class="mt-1 h-9 w-full rounded-md border border-input bg-background px-3 text-xs">
                                <option value="Mobile Money">Mobile Money (M-Pesa/Airtel)</option>
                                <option value="Card">Credit/Debit Card (PDQ)</option>
                                <option value="Bank">Bank Wire / EFT</option>
                                <option value="Credit">Store Credit</option>
                                <option value="Cash">Cash Drawer</option>
                            </select>
                        </div>
                        <div>
                            <Label class="text-xs">Surcharge Fee (%)</Label>
                            <Input v-model.number="newMethod.feePercent" type="number" step="0.1" class="mt-1 font-mono text-xs" />
                        </div>
                    </div>
                    <div>
                        <Label class="text-xs">Account / Till / Paybill Reference</Label>
                        <Input v-model="newMethod.accountRef" placeholder="e.g. Paybill # 123456 Acc # 001" class="mt-1 font-mono text-xs" />
                    </div>
                </div>
                <DialogFooter class="gap-2">
                    <Button variant="ghost" size="sm" @click="newMethodModal = false">Cancel</Button>
                    <Button size="sm" class="bg-primary" @click="handleAddMethod">Add Channel</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Edit Payment Method Modal -->
        <Dialog :open="editingMethodModal" @update:open="(v) => (editingMethodModal = v)">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle class="text-base font-bold">Edit Payment Channel: {{ editingMethod?.name }}</DialogTitle>
                </DialogHeader>
                <div v-if="editingMethod" class="space-y-3 py-2 text-xs">
                    <div>
                        <Label class="text-xs">Channel Display Name</Label>
                        <Input v-model="editingMethod.name" class="mt-1 text-xs font-semibold" />
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <Label class="text-xs">Channel Type</Label>
                            <Input :value="editingMethod.type" disabled class="mt-1 bg-muted text-xs" />
                        </div>
                        <div>
                            <Label class="text-xs">Surcharge Fee (%)</Label>
                            <Input v-model.number="editingMethod.feePercent" type="number" step="0.1" class="mt-1 font-mono text-xs" />
                        </div>
                    </div>

                    <!-- M-Pesa Buy Goods Till specific fields -->
                    <template
                        v-if="
                            editingMethod.type === 'Mobile Money' &&
                            (editingMethod.code === 'mpesa_till' || editingMethod.name?.toLowerCase().includes('till'))
                        "
                    >
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <Label class="text-xs">Safaricom Till Number</Label>
                                <Input v-model="editingMethod.details.till_number" placeholder="523910" class="mt-1 font-mono text-xs font-bold" />
                            </div>
                            <div>
                                <Label class="text-xs">Store Name on Phone</Label>
                                <Input v-model="editingMethod.details.store_name" placeholder="Store Name" class="mt-1 text-xs" />
                            </div>
                        </div>
                    </template>

                    <!-- M-Pesa Paybill specific fields -->
                    <template
                        v-else-if="
                            editingMethod.type === 'Mobile Money' &&
                            (editingMethod.code === 'mpesa_paybill' || editingMethod.name?.toLowerCase().includes('paybill'))
                        "
                    >
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <Label class="text-xs">Business Number (Paybill)</Label>
                                <Input
                                    v-model="editingMethod.details.business_number"
                                    placeholder="247247"
                                    class="mt-1 font-mono text-xs font-bold"
                                />
                            </div>
                            <div>
                                <Label class="text-xs">Account Number</Label>
                                <Input v-model="editingMethod.details.account_number" placeholder="STORE" class="mt-1 font-mono text-xs" />
                            </div>
                        </div>
                    </template>

                    <!-- Card specific fields -->
                    <template v-else-if="editingMethod.type === 'Card'">
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <Label class="text-xs">PDQ Terminal ID</Label>
                                <Input v-model="editingMethod.details.terminal_id" placeholder="EQ-PDQ-8901" class="mt-1 font-mono text-xs" />
                            </div>
                            <div>
                                <Label class="text-xs">Acquiring Bank</Label>
                                <Input v-model="editingMethod.details.bank_name" placeholder="Equity Bank / KCB" class="mt-1 text-xs" />
                            </div>
                        </div>
                    </template>

                    <!-- Bank Transfer specific fields -->
                    <template v-else-if="editingMethod.type === 'Bank'">
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <Label class="text-xs">Bank Name</Label>
                                <Input v-model="editingMethod.details.bank_name" placeholder="KCB Bank" class="mt-1 text-xs" />
                            </div>
                            <div>
                                <Label class="text-xs">Bank Account Number</Label>
                                <Input v-model="editingMethod.details.account_number" placeholder="1122334455" class="mt-1 font-mono text-xs" />
                            </div>
                        </div>
                    </template>

                    <!-- Cash drawer specific field -->
                    <template v-else-if="editingMethod.type === 'Cash'">
                        <div>
                            <Label class="text-xs">Cash Drawer Reference</Label>
                            <Input v-model="editingMethod.details.drawer_label" placeholder="Store Cash Drawer" class="mt-1 text-xs" />
                        </div>
                    </template>

                    <!-- Generic Account Reference fallback -->
                    <div>
                        <Label class="text-xs">Summary Reference Code</Label>
                        <Input v-model="editingMethod.accountRef" placeholder="e.g. Till # 523910" class="mt-1 font-mono text-xs" />
                    </div>
                </div>
                <DialogFooter class="gap-2">
                    <Button variant="ghost" size="sm" @click="editingMethodModal = false">Cancel</Button>
                    <Button size="sm" class="bg-primary" @click="handleSaveEditedMethod">Save Channel</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Delete Payment Method Confirmation Dialog -->
        <ConfirmDialog
            :open="Boolean(methodToDelete)"
            title="Delete Payment Method?"
            description="Are you sure you want to remove this payment channel from your store? Cashiers will no longer be able to select it at checkout."
            :item-name="methodToDelete?.name"
            confirm-text="Yes, Delete Method"
            cancel-text="Cancel"
            variant="destructive"
            :loading="isDeletingMethod"
            @update:open="
                (val) => {
                    if (!val && !isDeletingMethod) methodToDelete = null;
                }
            "
            @confirm="confirmDeleteMethod"
            @cancel="
                () => {
                    if (!isDeletingMethod) methodToDelete = null;
                }
            "
        />
    </AppLayout>
</template>
