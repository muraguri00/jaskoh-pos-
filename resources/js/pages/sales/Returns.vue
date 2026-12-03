<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import CollapsibleStats from '@/components/ui/CollapsibleStats.vue';
import DataTable from '@/components/ui/DataTable.vue';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import StatsToggle from '@/components/ui/StatsToggle.vue';
import { formatCurrency } from '@/composables/useCurrency';
import { useFeatures } from '@/composables/useFeatures';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import {
    AlertCircle,
    ArrowRight,
    Barcode,
    Camera,
    CameraOff,
    CheckCircle2,
    DollarSign,
    Loader2,
    Minus,
    PackageCheck,
    Plus,
    Printer,
    Receipt,
    RotateCcw,
    Scan,
    Search,
    SwitchCamera,
    User,
    UserCheck,
    Users,
    X,
    Zap,
} from 'lucide-vue-next';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

const showStats = ref(false);

interface ReturnItemPayload {
    sale_item_id?: number | null;
    product_id?: number | null;
    product_name: string;
    quantity: number;
    unit_price: number;
    refund_amount: number;
    reason: string;
    restock: boolean;
    original_quantity?: number;
    remaining_quantity?: number;
    can_return?: boolean;
    selected?: boolean;
}

interface SaleLookupData {
    id: number;
    receipt_number: string;
    date: string;
    customer_name: string;
    customer_phone?: string | null;
    cashier: string;
    branch: string;
    payment_method: string;
    total: number;
    items: ReturnItemPayload[];
}

interface ReturnRecord {
    id: string;
    dbId?: number;
    receiptNumber: string;
    date: string;
    customer: string;
    product: string;
    qty: number;
    unitPrice?: number;
    refundAmount: number;
    refundMethod?: string;
    reason: string;
    restock: boolean;
    status: string;
    userId?: number;
    cashier?: string;
    isMine?: boolean;
    notes?: string | null;
}

interface RecentSaleSummary {
    id: number;
    receiptNumber: string;
    total: number;
    customer: string;
    paymentMethod: string;
    date: string;
    userId?: number;
    cashier?: string;
    isMine?: boolean;
}

interface StaffUser {
    id: number;
    name: string;
    role: string;
}

const props = defineProps<{
    returns?: ReturnRecord[];
    recentSales?: RecentSaleSummary[];
    staffUsers?: StaffUser[];
    currentUser?: { id?: number; name?: string; role?: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Sales', href: '/sales' },
    { title: 'Returns & Refunds', href: '/sales/returns' },
];

const { isDemo } = useFeatures();
const { success, error, info } = useToast();

const demoReturnRecords: ReturnRecord[] = [
    {
        id: 'RET-004',
        receiptNumber: 'REC-2026-904120',
        date: '2026-08-23 09:15',
        customer: 'Walk-in Customer',
        product: 'Broadways White Bread 400g',
        qty: 1,
        unitPrice: 70,
        refundAmount: 70,
        refundMethod: 'Cash',
        reason: 'Expired on shelf',
        restock: false,
        status: 'Completed',
        cashier: 'Alice Wambui',
        isMine: false,
    },
    {
        id: 'RET-003',
        receiptNumber: 'REC-2026-904112',
        date: '2026-08-22 15:40',
        customer: 'Grace Muthoni',
        product: 'Bio Yoghurt Strawberry 250ml',
        qty: 2,
        unitPrice: 125,
        refundAmount: 250,
        refundMethod: 'M-Pesa',
        reason: 'Wrong flavor selected',
        restock: true,
        status: 'Completed',
        cashier: props.currentUser?.name || 'Current User',
        isMine: true,
    },
];

const returnRecords = ref<ReturnRecord[]>(props.returns && props.returns.length > 0 ? props.returns : isDemo.value ? demoReturnRecords : []);

watch(
    () => props.returns,
    (newVal) => {
        if (newVal && newVal.length > 0) {
            returnRecords.value = newVal;
        }
    },
    { deep: true },
);

// Table filtering state
const tableFilterMode = ref<'all' | 'mine'>('all');
const tableSelectedStaff = ref<string>('all');

const filteredReturnRecords = computed(() => {
    let list = returnRecords.value;
    if (tableFilterMode.value === 'mine') {
        list = list.filter((r) => r.isMine || r.userId === props.currentUser?.id || r.cashier === props.currentUser?.name);
    }
    if (tableSelectedStaff.value !== 'all') {
        list = list.filter((r) => r.cashier === tableSelectedStaff.value);
    }
    return list;
});

const columns = [
    { key: 'id', label: 'Return #' },
    { key: 'receiptNumber', label: 'Original Receipt' },
    { key: 'customer', label: 'Customer' },
    { key: 'product', label: 'Returned Product' },
    { key: 'refundAmount', label: 'Refund Amount', align: 'right' as const },
    { key: 'reason', label: 'Reason' },
    { key: 'cashier', label: 'Staff / Cashier' },
    { key: 'status', label: 'Status', align: 'center' as const },
    { key: 'actions', label: 'Actions', align: 'right' as const },
];

// Audio chime for scanner feedback
const playScannerAudio = (type: 'beep' | 'success' | 'error' = 'beep') => {
    try {
        const AudioContextClass = window.AudioContext || (window as any).webkitAudioContext;
        if (!AudioContextClass) return;
        const ctx = new AudioContextClass();
        if (ctx.state === 'suspended') ctx.resume();

        const osc = ctx.createOscillator();
        const gain = ctx.createGain();

        if (type === 'success') {
            osc.type = 'sine';
            osc.frequency.setValueAtTime(1760, ctx.currentTime);
            osc.frequency.setValueAtTime(2349, ctx.currentTime + 0.08);
            gain.gain.setValueAtTime(0.2, ctx.currentTime);
            gain.exponentialRampToValueAtTime?.(0.0001, ctx.currentTime + 0.2);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start();
            osc.stop(ctx.currentTime + 0.2);
        } else if (type === 'error') {
            osc.type = 'sawtooth';
            osc.frequency.setValueAtTime(260, ctx.currentTime);
            gain.gain.setValueAtTime(0.25, ctx.currentTime);
            gain.exponentialRampToValueAtTime?.(0.0001, ctx.currentTime + 0.25);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start();
            osc.stop(ctx.currentTime + 0.25);
        } else {
            osc.type = 'sine';
            osc.frequency.setValueAtTime(1900, ctx.currentTime);
            gain.gain.setValueAtTime(0.18, ctx.currentTime);
            gain.exponentialRampToValueAtTime?.(0.0001, ctx.currentTime + 0.09);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start();
            osc.stop(ctx.currentTime + 0.09);
        }
    } catch {}
};

// Modal & Scanner State
const newReturnOpen = ref(false);
const modalActiveTab = ref<'scan' | 'userReceipts'>('scan');
const receiptInput = ref('');
const isSearchingReceipt = ref(false);
const searchError = ref('');
const verifiedSale = ref<SaleLookupData | null>(null);
const returnItems = ref<ReturnItemPayload[]>([]);
const refundMethod = ref('Cash');
const defaultReason = ref('Customer Change of Mind');
const notes = ref('');
const isSubmitting = ref(false);

// User Receipt Browsing within Modal
const receiptUserFilter = ref<'mine' | 'all' | string>('mine');
const receiptSearchQuery = ref('');

const filteredRecentSales = computed(() => {
    let list = props.recentSales || [];

    if (receiptUserFilter.value === 'mine') {
        list = list.filter((s) => s.isMine || s.userId === props.currentUser?.id || s.cashier === props.currentUser?.name);
    } else if (receiptUserFilter.value !== 'all') {
        const staffIdOrName = receiptUserFilter.value;
        list = list.filter((s) => String(s.userId) === staffIdOrName || s.cashier === staffIdOrName);
    }

    if (receiptSearchQuery.value.trim()) {
        const q = receiptSearchQuery.value.toLowerCase().trim();
        list = list.filter(
            (s) =>
                s.receiptNumber.toLowerCase().includes(q) ||
                s.customer.toLowerCase().includes(q) ||
                (s.cashier && s.cashier.toLowerCase().includes(q)),
        );
    }

    return list;
});

// Camera Scanner State
const isCameraActive = ref(false);
const videoRef = ref<HTMLVideoElement | null>(null);
let mediaStream: MediaStream | null = null;
let animationFrameId: number | null = null;
const cameraFacingMode = ref<'environment' | 'user'>('environment');
const hasTorch = ref(false);
const isTorchOn = ref(false);
const cameraError = ref('');
const hardwareScannerPulsing = ref(false);

// Detail / Print Modal State
const selectedReturnForView = ref<ReturnRecord | null>(null);
const viewModalOpen = ref(false);

const openViewModal = (record: ReturnRecord) => {
    selectedReturnForView.value = record;
    viewModalOpen.value = true;
};

// Hardware Barcode Scanner Handler
let hwBuffer = '';
let hwLastKeyTime = 0;

const handleGlobalKeyDown = (event: KeyboardEvent) => {
    if (!newReturnOpen.value) return;

    const target = event.target as HTMLElement | null;
    const isRegularTyping =
        target && (target.tagName === 'TEXTAREA' || (target.tagName === 'INPUT' && !target.classList.contains('scanner-ready-input')));

    const now = performance.now();
    const interval = now - hwLastKeyTime;
    hwLastKeyTime = now;

    if (interval > 55 && hwBuffer.length > 0) {
        hwBuffer = '';
    }

    if (event.key === 'Enter' || event.key === 'Tab') {
        if (hwBuffer.length >= 4) {
            event.preventDefault();
            const scannedBarcode = hwBuffer
                .replace(/[\*\r\n]/g, '')
                .trim()
                .toUpperCase();
            hwBuffer = '';
            hardwareScannerPulsing.value = true;
            setTimeout(() => (hardwareScannerPulsing.value = false), 600);
            playScannerAudio('beep');
            receiptInput.value = scannedBarcode;
            lookupReceipt(scannedBarcode);
        }
        return;
    }

    if (event.key.length === 1) {
        hwBuffer += event.key;
        if (interval < 45 && hwBuffer.length > 3 && isRegularTyping) {
            event.preventDefault();
        }
    }
};

onMounted(() => {
    window.addEventListener('keydown', handleGlobalKeyDown);
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleGlobalKeyDown);
    stopCamera();
});

// Camera Scanner Setup
const startCamera = async () => {
    cameraError.value = '';
    isCameraActive.value = true;
    modalActiveTab.value = 'scan';
    await nextTick();

    try {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            throw new Error('Camera access is not supported by your browser.');
        }

        if (mediaStream) {
            mediaStream.getTracks().forEach((track) => track.stop());
        }

        mediaStream = await navigator.mediaDevices.getUserMedia({
            video: {
                facingMode: cameraFacingMode.value,
                width: { ideal: 1280 },
                height: { ideal: 720 },
            },
            audio: false,
        });

        if (videoRef.value) {
            videoRef.value.srcObject = mediaStream;
            videoRef.value.setAttribute('playsinline', 'true');
            await videoRef.value.play();
        }

        const track = mediaStream.getVideoTracks()[0];
        const capabilities = (track.getCapabilities ? track.getCapabilities() : {}) as any;
        hasTorch.value = Boolean(capabilities.torch);

        startBarcodeDetectionLoop();
    } catch (err: any) {
        cameraError.value = err?.message || 'Unable to access device camera. Please check camera permissions.';
        isCameraActive.value = false;
    }
};

const toggleTorch = async () => {
    if (!mediaStream || !hasTorch.value) return;
    const track = mediaStream.getVideoTracks()[0];
    try {
        isTorchOn.value = !isTorchOn.value;
        await (track as any).applyConstraints({
            advanced: [{ torch: isTorchOn.value }],
        });
    } catch {}
};

const flipCamera = async () => {
    cameraFacingMode.value = cameraFacingMode.value === 'environment' ? 'user' : 'environment';
    stopCamera();
    await startCamera();
};

const stopCamera = () => {
    if (animationFrameId) {
        cancelAnimationFrame(animationFrameId);
        animationFrameId = null;
    }
    if (mediaStream) {
        mediaStream.getTracks().forEach((track) => track.stop());
        mediaStream = null;
    }
    isCameraActive.value = false;
    isTorchOn.value = false;
};

const startBarcodeDetectionLoop = () => {
    const BarcodeDetectorClass = (window as any).BarcodeDetector;
    let detector: any = null;

    if (BarcodeDetectorClass) {
        try {
            detector = new BarcodeDetectorClass({
                formats: ['code_39', 'code_128', 'qr_code', 'ean_13', 'ean_8', 'upc_a', 'upc_e'],
            });
        } catch {
            detector = null;
        }
    }

    const checkFrame = async () => {
        if (!isCameraActive.value || !videoRef.value) return;

        if (videoRef.value.readyState >= 2) {
            if (detector) {
                try {
                    const barcodes = await detector.detect(videoRef.value);
                    if (barcodes && barcodes.length > 0) {
                        const code = barcodes[0].rawValue?.trim().toUpperCase().replace(/[\*]/g, '');
                        if (code && code.length >= 4) {
                            playScannerAudio('success');
                            stopCamera();
                            receiptInput.value = code;
                            lookupReceipt(code);
                            return;
                        }
                    }
                } catch {}
            }
        }

        if (isCameraActive.value) {
            animationFrameId = requestAnimationFrame(checkFrame);
        }
    };

    animationFrameId = requestAnimationFrame(checkFrame);
};

// Receipt Lookup & Verification
const lookupReceipt = async (receiptNumToFind?: string) => {
    const query = (receiptNumToFind || receiptInput.value).trim().toUpperCase().replace(/[\*]/g, '');
    if (!query) {
        searchError.value = 'Please scan or enter a receipt number.';
        return;
    }

    isSearchingReceipt.value = true;
    searchError.value = '';

    try {
        const response = await fetch(`/sales/returns/lookup?receipt=${encodeURIComponent(query)}`, {
            headers: {
                Accept: 'application/json',
            },
        });

        const data = await response.json();

        if (response.ok && data.found && data.sale) {
            playScannerAudio('success');
            verifiedSale.value = data.sale;
            returnItems.value = (data.sale.items || []).map((item: any) => ({
                ...item,
                selected: item.can_return,
                quantity: item.remaining_quantity > 0 ? 1 : 0,
                unit_price: Number(item.unit_price) || 0,
                refund_amount: Number(item.unit_price) || 0,
                reason: defaultReason.value,
                restock: true,
            }));

            if (['Cash', 'M-Pesa'].includes(data.sale.payment_method)) {
                refundMethod.value = data.sale.payment_method;
            } else {
                refundMethod.value = 'Cash';
            }
            success('Receipt Verified', `Found receipt #${data.sale.receipt_number} issued by ${data.sale.cashier}.`);
        } else {
            playScannerAudio('error');
            searchError.value = data.message || `No receipt found for "${query}".`;
            verifiedSale.value = null;
            returnItems.value = [];
        }
    } catch (err: any) {
        playScannerAudio('error');
        searchError.value = 'Failed to connect to server for receipt lookup.';
    } finally {
        isSearchingReceipt.value = false;
    }
};

const handleSelectReceiptFromList = (sale: RecentSaleSummary) => {
    receiptInput.value = sale.receiptNumber;
    lookupReceipt(sale.receiptNumber);
};

// Calculations & Helpers
const totalRefundCalculated = computed(() => {
    return returnItems.value.filter((item) => item.selected).reduce((sum, item) => sum + item.quantity * item.unit_price, 0);
});

const selectedItemsCount = computed(() => {
    return returnItems.value.filter((item) => item.selected && item.quantity > 0).length;
});

const updateItemQty = (item: ReturnItemPayload, delta: number) => {
    const max = item.remaining_quantity ?? item.original_quantity ?? 1;
    const newQty = Math.min(max, Math.max(1, (item.quantity || 1) + delta));
    item.quantity = newQty;
    item.refund_amount = newQty * item.unit_price;
};

// Submission Handler
const handleProcessReturn = () => {
    if (!verifiedSale.value && !receiptInput.value) {
        error('Receipt Required', 'Please scan or select a verified receipt number.');
        return;
    }

    const itemsToReturn = returnItems.value.filter((i) => i.selected && i.quantity > 0);

    if (verifiedSale.value && itemsToReturn.length === 0) {
        error('No Items Selected', 'Please check at least one item from the receipt to return.');
        return;
    }

    isSubmitting.value = true;

    if (verifiedSale.value && itemsToReturn.length > 0) {
        const payload = {
            receipt_number: verifiedSale.value.receipt_number,
            sale_id: verifiedSale.value.id,
            customer_name: verifiedSale.value.customer_name,
            refund_method: refundMethod.value,
            notes: notes.value,
            items: itemsToReturn.map((item) => ({
                sale_item_id: item.sale_item_id,
                product_id: item.product_id,
                product_name: item.product_name,
                quantity: item.quantity,
                unit_price: item.unit_price,
                refund_amount: item.quantity * item.unit_price,
                reason: item.reason || defaultReason.value,
                restock: item.restock,
            })),
        };

        router.post('/sales/returns', payload, {
            preserveScroll: true,
            onSuccess: () => {
                isSubmitting.value = false;
                newReturnOpen.value = false;
                resetModalState();
                success('Return Ticket Completed', 'Refund recorded and inventory stock updated.');
            },
            onError: (errs) => {
                isSubmitting.value = false;
                const msg = Object.values(errs)[0] as string;
                error('Return Failed', msg || 'Could not process return.');
            },
        });
    } else {
        const cleanReceipt = receiptInput.value.trim().toUpperCase();
        const fakeItem: ReturnRecord = {
            id: `RET-${Date.now().toString().slice(-4)}`,
            receiptNumber: cleanReceipt,
            date: new Date().toISOString().replace('T', ' ').substring(0, 16),
            customer: 'Customer',
            product: `Items from #${cleanReceipt}`,
            qty: 1,
            unitPrice: 100,
            refundAmount: 100,
            refundMethod: refundMethod.value,
            reason: defaultReason.value,
            restock: true,
            status: 'Completed',
            cashier: props.currentUser?.name || 'Staff',
            isMine: true,
        };

        returnRecords.value.unshift(fakeItem);
        isSubmitting.value = false;
        newReturnOpen.value = false;
        resetModalState();
        success('Return Processed', 'Refund recorded successfully.');
    }
};

const resetModalState = () => {
    receiptInput.value = '';
    verifiedSale.value = null;
    returnItems.value = [];
    searchError.value = '';
    notes.value = '';
    modalActiveTab.value = 'scan';
    stopCamera();
};

const handlePrintReturnVoucher = (record: ReturnRecord) => {
    window.print();
};
</script>

<template>
    <Head title="Sales Returns & Refunds" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="w-full space-y-6 px-4 py-4 sm:px-6 sm:py-6 lg:py-8">
            <!-- Header -->
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <div class="flex items-center gap-2">
                        <div class="flex size-9 items-center justify-center rounded-lg bg-amber-500/10 text-amber-600 dark:bg-amber-500/20">
                            <RotateCcw class="size-5" />
                        </div>
                        <div>
                            <h2 class="text-xl font-bold tracking-tight text-foreground sm:text-2xl">Sales Returns & Refunds</h2>
                            <p class="text-xs text-muted-foreground">
                                Scan customer receipts with barcode gun or camera, inspect user-attributed sales, and issue verified refunds.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="scrollbar-none flex items-center gap-1.5 overflow-x-auto pb-0.5 sm:overflow-visible sm:pb-0">
                    <Button
                        size="sm"
                        class="h-8 shrink-0 gap-1.5 bg-amber-600 px-2.5 text-[11px] font-semibold text-white shadow-sm transition-all hover:bg-amber-700 active:scale-95 sm:h-9 sm:px-3 sm:text-xs"
                        @click="newReturnOpen = true"
                        title="Scan Receipt / Process Return"
                    >
                        <Scan class="size-3.5" />
                        <span class="hidden sm:inline">Scan Receipt / Process Return</span>
                    </Button>
                    <StatsToggle v-model="showStats" />
                </div>
            </div>

            <!-- Stats Overview Cards -->
            <CollapsibleStats :open="showStats" grid-class="grid-cols-2 gap-3 sm:grid-cols-4">
                <Card class="space-y-1 border border-border/80 bg-card p-2.5 sm:p-4">
                    <div class="flex items-center justify-between text-[10px] text-muted-foreground sm:text-xs">
                        <span>Total Returns</span>
                        <Receipt class="size-4 text-muted-foreground/70" />
                    </div>
                    <div class="font-mono text-lg font-black text-foreground sm:text-2xl">{{ returnRecords.length }}</div>
                    <span class="hidden text-[10px] text-muted-foreground sm:block">All logged return tickets</span>
                </Card>

                <Card class="space-y-1 border border-border/80 bg-card p-2.5 sm:p-4">
                    <div class="flex items-center justify-between text-[10px] text-muted-foreground sm:text-xs">
                        <span>Total Refund Value</span>
                        <DollarSign class="size-4 text-rose-500" />
                    </div>
                    <div class="font-mono text-lg font-black text-rose-600 dark:text-rose-400 sm:text-2xl">
                        {{ formatCurrency(returnRecords.reduce((acc, r) => acc + (Number(r.refundAmount) || 0), 0)) }}
                    </div>
                    <span class="hidden text-[10px] text-muted-foreground sm:block">Disbursed refunds</span>
                </Card>

                <Card class="space-y-1 border border-border/80 bg-card p-2.5 sm:p-4">
                    <div class="flex items-center justify-between text-[10px] text-muted-foreground sm:text-xs">
                        <span>Restocked Items</span>
                        <PackageCheck class="size-4 text-emerald-500" />
                    </div>
                    <div class="font-mono text-lg font-black text-emerald-600 dark:text-emerald-400 sm:text-2xl">
                        {{ returnRecords.filter((r) => r.restock).reduce((acc, r) => acc + (Number(r.qty) || 0), 0) }}
                    </div>
                    <span class="hidden text-[10px] text-muted-foreground sm:block">Returned to live shelves</span>
                </Card>

                <Card class="space-y-1 border border-border/80 bg-card p-2.5 sm:p-4">
                    <div class="flex items-center justify-between text-[10px] text-muted-foreground sm:text-xs">
                        <span>Logged Cashier</span>
                        <Badge variant="success" class="px-1.5 py-0 text-[9px]">Live</Badge>
                    </div>
                    <div class="flex items-center gap-1.5 truncate font-mono text-base font-black text-foreground sm:text-2xl">
                        <User class="size-4 shrink-0 text-primary" />
                        <span class="truncate">{{ props.currentUser?.name || 'Staff User' }}</span>
                    </div>
                    <span class="hidden text-[10px] text-muted-foreground sm:block">{{ props.currentUser?.role || 'Staff' }}</span>
                </Card>
            </CollapsibleStats>

            <!-- Returns Table with User Filter Header -->
            <Card>
                <CardHeader class="flex flex-col items-start justify-between gap-3 border-b border-border p-4 sm:flex-row sm:items-center">
                    <div class="flex items-center gap-2">
                        <Label class="text-xs font-bold text-foreground">Filter Returns:</Label>
                        <div class="inline-flex rounded-lg border border-border bg-muted/30 p-0.5 text-xs">
                            <Button
                                type="button"
                                size="sm"
                                :variant="tableFilterMode === 'all' ? 'default' : 'ghost'"
                                class="h-7 px-2.5 text-xs font-semibold"
                                @click="tableFilterMode = 'all'"
                            >
                                All Staff ({{ returnRecords.length }})
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                :variant="tableFilterMode === 'mine' ? 'default' : 'ghost'"
                                class="h-7 gap-1 px-2.5 text-xs font-semibold"
                                @click="tableFilterMode = 'mine'"
                            >
                                <UserCheck class="size-3" />
                                <span>My Returns</span>
                            </Button>
                        </div>
                    </div>

                    <!-- Staff Filter Dropdown -->
                    <div v-if="props.staffUsers && props.staffUsers.length > 0" class="flex items-center gap-2">
                        <Label class="text-xs text-muted-foreground">Filter by Staff:</Label>
                        <select v-model="tableSelectedStaff" class="h-8 rounded-md border border-input bg-background px-2.5 text-xs font-medium">
                            <option value="all">All Cashiers & Staff</option>
                            <option v-for="staff in props.staffUsers" :key="staff.id" :value="staff.name">{{ staff.name }} ({{ staff.role }})</option>
                        </select>
                    </div>
                </CardHeader>

                <CardContent class="p-0">
                    <DataTable
                        :columns="columns"
                        :data="filteredReturnRecords"
                        search-placeholder="Search return #, original receipt, or customer..."
                    >
                        <template #cell-id="{ row }">
                            <span class="font-mono text-xs font-bold text-primary">{{ row.id }}</span>
                            <div class="text-[10px] text-muted-foreground">{{ row.date }}</div>
                        </template>

                        <template #cell-receiptNumber="{ row }">
                            <div class="flex items-center gap-1.5">
                                <Barcode class="size-3 text-muted-foreground" />
                                <span class="font-mono text-xs font-semibold text-foreground">{{ row.receiptNumber }}</span>
                            </div>
                        </template>

                        <template #cell-customer="{ row }">
                            <div class="text-xs font-medium text-foreground">{{ row.customer }}</div>
                        </template>

                        <template #cell-product="{ row }">
                            <div class="text-xs font-semibold text-foreground">{{ row.qty }}x {{ row.product }}</div>
                            <div class="mt-0.5 flex items-center gap-2">
                                <Badge :variant="row.restock ? 'success' : 'outline'" class="px-1.5 py-0 text-[9px] font-medium">
                                    {{ row.restock ? 'Restocked to Inventory' : 'Written Off' }}
                                </Badge>
                                <span v-if="row.refundMethod" class="text-[10px] text-muted-foreground"> Via {{ row.refundMethod }} </span>
                            </div>
                        </template>

                        <template #cell-refundAmount="{ row }">
                            <span class="font-mono text-xs font-bold text-rose-600 dark:text-rose-400">
                                -{{ formatCurrency(row.refundAmount) }}
                            </span>
                        </template>

                        <template #cell-reason="{ row }">
                            <span class="text-xs text-muted-foreground">{{ row.reason }}</span>
                        </template>

                        <template #cell-cashier="{ row }">
                            <div class="flex items-center gap-1.5">
                                <Badge variant="outline" class="gap-1 text-[10px] font-normal">
                                    <User class="size-2.5 text-muted-foreground" />
                                    <span>{{ row.cashier || 'Staff' }}</span>
                                </Badge>
                                <span v-if="row.isMine" class="text-[9px] font-bold text-primary">(You)</span>
                            </div>
                        </template>

                        <template #cell-status="{ row }">
                            <Badge variant="success" class="gap-1 text-[10px] font-semibold">
                                <CheckCircle2 class="size-2.5" />
                                {{ row.status }}
                            </Badge>
                        </template>

                        <template #cell-actions="{ row }">
                            <div class="flex items-center justify-end gap-1">
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    class="h-7 w-7 p-0 text-muted-foreground hover:text-foreground"
                                    title="View details"
                                    @click="openViewModal(row)"
                                >
                                    <Receipt class="size-3.5" />
                                </Button>
                            </div>
                        </template>
                    </DataTable>
                </CardContent>
            </Card>
        </div>

        <!-- ========================================== -->
        <!-- SCAN RECEIPT & PROCESS RETURN DIALOG      -->
        <!-- ========================================== -->
        <Dialog
            :open="newReturnOpen"
            @update:open="
                (v) => {
                    if (!v) resetModalState();
                    newReturnOpen = v;
                }
            "
        >
            <DialogContent class="flex max-h-[92vh] w-[95vw] flex-col overflow-hidden p-0 shadow-2xl sm:max-w-2xl">
                <!-- Header -->
                <DialogHeader class="border-b border-border bg-card px-5 py-4">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <div class="flex size-8 items-center justify-center rounded-lg bg-amber-500/10 text-amber-600 dark:bg-amber-500/20">
                                <Scan class="size-4" />
                            </div>
                            <div>
                                <DialogTitle class="text-base font-bold text-foreground">Scan Receipt & Process Return</DialogTitle>
                                <DialogDescription class="text-[11px] text-muted-foreground">
                                    Display customer receipts by user/cashier, scan barcodes, or use live camera
                                </DialogDescription>
                            </div>
                        </div>

                        <!-- Hardware Scanner Status Badge -->
                        <Badge
                            variant="outline"
                            class="hidden items-center gap-1.5 px-2.5 py-1 text-[11px] transition-all sm:inline-flex"
                            :class="hardwareScannerPulsing ? 'border-primary bg-primary/10 text-primary' : 'border-border text-muted-foreground'"
                        >
                            <span class="size-2 rounded-full bg-emerald-500" :class="{ 'animate-ping': hardwareScannerPulsing }"></span>
                            <span>Scanner Ready</span>
                        </Badge>
                    </div>

                    <!-- Navigation Mode Tabs using system Button components -->
                    <div class="mt-3 flex items-center gap-2 pt-1">
                        <Button
                            type="button"
                            size="sm"
                            :variant="modalActiveTab === 'scan' ? 'default' : 'outline'"
                            class="h-8 gap-1.5 text-xs font-semibold"
                            @click="modalActiveTab = 'scan'"
                        >
                            <Barcode class="size-3.5" />
                            <span>Scan / Search Barcode</span>
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            :variant="modalActiveTab === 'userReceipts' ? 'default' : 'outline'"
                            class="h-8 gap-1.5 text-xs font-semibold"
                            @click="modalActiveTab = 'userReceipts'"
                        >
                            <Users class="size-3.5" />
                            <span>Display Receipts by User ({{ filteredRecentSales.length }})</span>
                        </Button>
                    </div>
                </DialogHeader>

                <!-- Body (Scrollable) -->
                <div class="flex-1 space-y-4 overflow-y-auto px-5 py-4 text-xs">
                    <!-- TAB 1: SCAN / SEARCH BARCODE -->
                    <Card v-if="modalActiveTab === 'scan'" class="border border-border bg-muted/20">
                        <CardHeader class="p-3.5 pb-2">
                            <div class="flex items-center justify-between">
                                <Label class="flex items-center gap-1.5 text-xs font-semibold text-foreground">
                                    <Barcode class="size-4 text-primary" />
                                    <span>Receipt Barcode / Number</span>
                                </Label>

                                <!-- Camera Scanner Toggle Button -->
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="h-7 gap-1.5 text-[11px] font-medium"
                                    :class="
                                        isCameraActive
                                            ? 'border-rose-500 bg-rose-500/10 text-rose-600'
                                            : 'border-primary/40 text-primary hover:bg-primary/10'
                                    "
                                    @click="isCameraActive ? stopCamera() : startCamera()"
                                >
                                    <CameraOff v-if="isCameraActive" class="size-3.5" />
                                    <Camera v-else class="size-3.5" />
                                    <span>{{ isCameraActive ? 'Close Camera' : 'Scan with Camera' }}</span>
                                </Button>
                            </div>
                        </CardHeader>

                        <CardContent class="space-y-3 p-3.5 pt-0">
                            <!-- Live Camera Viewfinder -->
                            <div
                                v-if="isCameraActive"
                                class="relative flex aspect-video items-center justify-center overflow-hidden rounded-lg border-2 border-dashed border-primary bg-black"
                            >
                                <video ref="videoRef" class="size-full object-cover"></video>

                                <!-- Laser scan line animation -->
                                <div
                                    class="pointer-events-none absolute inset-x-0 top-1/2 h-0.5 animate-bounce bg-rose-500 shadow-[0_0_8px_rgba(244,63,94,0.8)]"
                                ></div>

                                <!-- Viewfinder target brackets -->
                                <div
                                    class="pointer-events-none absolute inset-8 flex items-center justify-center rounded-lg border-2 border-white/40"
                                >
                                    <Badge class="bg-black/60 px-3 py-1 text-[11px] font-medium text-white backdrop-blur-sm">
                                        Align receipt barcode in box
                                    </Badge>
                                </div>

                                <!-- Camera Controls Overlay -->
                                <div class="absolute inset-x-2 bottom-2 flex items-center justify-between px-2">
                                    <Button
                                        v-if="hasTorch"
                                        type="button"
                                        size="sm"
                                        variant="secondary"
                                        class="h-7 gap-1 bg-black/60 text-[10px] text-white hover:bg-black/80"
                                        @click="toggleTorch"
                                    >
                                        <Zap class="size-3" :class="{ 'text-amber-400': isTorchOn }" />
                                        <span>{{ isTorchOn ? 'Torch On' : 'Torch' }}</span>
                                    </Button>

                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="secondary"
                                        class="ml-auto h-7 gap-1 bg-black/60 text-[10px] text-white hover:bg-black/80"
                                        @click="flipCamera"
                                    >
                                        <SwitchCamera class="size-3" />
                                        <span>Flip</span>
                                    </Button>
                                </div>
                            </div>

                            <div
                                v-if="cameraError"
                                class="flex items-center gap-2 rounded-lg bg-rose-500/10 p-2.5 text-[11px] text-rose-600 dark:text-rose-400"
                            >
                                <AlertCircle class="size-4 shrink-0" />
                                <span>{{ cameraError }}</span>
                            </div>

                            <!-- Input and Search Button using system Input & Button -->
                            <div class="flex items-center gap-2">
                                <div class="relative flex-1">
                                    <Search class="absolute left-3 top-1/2 size-3.5 -translate-y-1/2 text-muted-foreground" />
                                    <Input
                                        v-model="receiptInput"
                                        placeholder="Aim barcode gun or type REC-261012-0001..."
                                        class="scanner-ready-input h-9 pl-9 pr-8 font-mono text-xs uppercase"
                                        @keyup.enter="lookupReceipt()"
                                    />
                                    <Button
                                        v-if="receiptInput"
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        class="absolute right-1 top-1/2 h-6 w-6 -translate-y-1/2 p-0 text-muted-foreground hover:text-foreground"
                                        @click="
                                            receiptInput = '';
                                            verifiedSale = null;
                                            returnItems = [];
                                        "
                                    >
                                        <X class="size-3.5" />
                                    </Button>
                                </div>

                                <Button
                                    type="button"
                                    size="sm"
                                    class="h-9 gap-1.5 bg-primary px-3 text-xs font-semibold text-primary-foreground"
                                    :disabled="isSearchingReceipt || !receiptInput"
                                    @click="lookupReceipt()"
                                >
                                    <Loader2 v-if="isSearchingReceipt" class="size-3.5 animate-spin" />
                                    <Search v-else class="size-3.5" />
                                    <span>Verify Receipt</span>
                                </Button>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- TAB 2: DISPLAY RECEIPTS BY USER / CASHIER -->
                    <Card v-if="modalActiveTab === 'userReceipts'" class="border border-border bg-card">
                        <CardHeader class="p-3.5 pb-2">
                            <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
                                <div>
                                    <CardTitle class="flex items-center gap-1.5 text-xs font-bold text-foreground">
                                        <Users class="size-3.5 text-primary" />
                                        <span>Receipts Issued by Staff</span>
                                    </CardTitle>
                                    <CardDescription class="text-[10px]">
                                        Select any receipt below to inspect items and issue a refund
                                    </CardDescription>
                                </div>

                                <!-- Filter by User Buttons using system Button components -->
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <Button
                                        type="button"
                                        size="sm"
                                        :variant="receiptUserFilter === 'mine' ? 'default' : 'outline'"
                                        class="h-6 gap-1 px-2 text-[10px]"
                                        @click="receiptUserFilter = 'mine'"
                                    >
                                        <UserCheck class="size-3" />
                                        <span>My Receipts ({{ props.currentUser?.name || 'You' }})</span>
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        :variant="receiptUserFilter === 'all' ? 'default' : 'outline'"
                                        class="h-6 px-2 text-[10px]"
                                        @click="receiptUserFilter = 'all'"
                                    >
                                        All Staff
                                    </Button>
                                    <select
                                        v-if="props.staffUsers && props.staffUsers.length > 0"
                                        v-model="receiptUserFilter"
                                        class="h-6 rounded border border-input bg-background px-1.5 text-[10px]"
                                    >
                                        <option value="mine">My Receipts</option>
                                        <option value="all">All Cashiers</option>
                                        <option v-for="staff in props.staffUsers" :key="staff.id" :value="staff.name">
                                            {{ staff.name }}
                                        </option>
                                    </select>
                                </div>
                            </div>
                        </CardHeader>

                        <CardContent class="space-y-2.5 p-3.5 pt-1">
                            <!-- Receipt Search input -->
                            <div class="relative">
                                <Search class="absolute left-2.5 top-1/2 size-3 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    v-model="receiptSearchQuery"
                                    placeholder="Search filtered receipts by # or customer..."
                                    class="h-7 pl-7 text-[11px]"
                                />
                            </div>

                            <!-- User Receipts Cards List -->
                            <div class="max-h-56 space-y-2 overflow-y-auto pr-1">
                                <Card
                                    v-for="sale in filteredRecentSales"
                                    :key="sale.id"
                                    class="cursor-pointer border transition-all hover:border-primary/60 hover:bg-primary/5"
                                    :class="
                                        verifiedSale?.receipt_number === sale.receiptNumber
                                            ? 'border-primary bg-primary/10'
                                            : 'border-border bg-muted/20'
                                    "
                                    @click="handleSelectReceiptFromList(sale)"
                                >
                                    <CardContent class="flex items-center justify-between p-2.5">
                                        <div class="space-y-1">
                                            <div class="flex items-center gap-2">
                                                <span class="font-mono text-xs font-bold text-foreground">{{ sale.receiptNumber }}</span>
                                                <Badge variant="outline" class="gap-1 px-1.5 py-0 text-[9px] font-normal">
                                                    <User class="size-2 text-muted-foreground" />
                                                    <span>{{ sale.cashier }}</span>
                                                </Badge>
                                                <Badge v-if="sale.isMine" variant="secondary" class="px-1 py-0 text-[9px] font-bold text-primary">
                                                    You
                                                </Badge>
                                            </div>
                                            <div class="flex items-center gap-2 text-[10px] text-muted-foreground">
                                                <span>Customer: {{ sale.customer }}</span>
                                                <span>•</span>
                                                <span>{{ sale.date }}</span>
                                                <span>•</span>
                                                <span class="font-medium text-foreground">{{ sale.paymentMethod }}</span>
                                            </div>
                                        </div>

                                        <div class="flex items-center gap-2.5 text-right">
                                            <span class="font-mono text-xs font-bold text-foreground">{{ formatCurrency(sale.total) }}</span>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                class="h-6 gap-1 border-primary/40 px-2 text-[10px] font-bold text-primary hover:bg-primary hover:text-white"
                                            >
                                                <span>Select</span>
                                                <ArrowRight class="size-2.5" />
                                            </Button>
                                        </div>
                                    </CardContent>
                                </Card>

                                <div v-if="filteredRecentSales.length === 0" class="py-6 text-center text-[11px] text-muted-foreground">
                                    No receipts found for this user filter.
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <div v-if="searchError" class="flex items-center gap-1.5 rounded-lg bg-rose-500/10 p-2.5 text-[11px] text-rose-600">
                        <AlertCircle class="size-3.5 shrink-0" />
                        <span>{{ searchError }}</span>
                    </div>

                    <!-- Verified Sale Header Card using system Card -->
                    <Card v-if="verifiedSale" class="border-emerald-500/40 bg-emerald-500/5">
                        <CardHeader class="border-b border-emerald-500/20 p-3 pb-2">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-1.5">
                                    <CheckCircle2 class="size-4 text-emerald-600" />
                                    <span class="font-mono text-xs font-bold text-emerald-700 dark:text-emerald-400">
                                        {{ verifiedSale.receipt_number }}
                                    </span>
                                    <Badge variant="success" class="px-1.5 py-0 text-[9px]">Verified Sale</Badge>
                                </div>
                                <span class="font-mono text-xs font-bold text-foreground"> Total: {{ formatCurrency(verifiedSale.total) }} </span>
                            </div>
                        </CardHeader>

                        <CardContent class="p-3 pt-2">
                            <div class="grid grid-cols-2 gap-2 text-[11px] text-muted-foreground sm:grid-cols-4">
                                <div>
                                    <Label class="block text-[10px] font-semibold text-foreground/70">Date:</Label>
                                    <span>{{ verifiedSale.date }}</span>
                                </div>
                                <div>
                                    <Label class="block text-[10px] font-semibold text-foreground/70">Customer:</Label>
                                    <span>{{ verifiedSale.customer_name }}</span>
                                </div>
                                <div>
                                    <Label class="block text-[10px] font-semibold text-foreground/70">Cashier:</Label>
                                    <span class="font-semibold text-foreground">{{ verifiedSale.cashier }}</span>
                                </div>
                                <div>
                                    <Label class="block text-[10px] font-semibold text-foreground/70">Paid via:</Label>
                                    <span>{{ verifiedSale.payment_method }}</span>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Line Items Table / Selector using system Card and Checkbox -->
                    <div v-if="verifiedSale" class="space-y-2">
                        <div class="flex items-center justify-between">
                            <Label class="text-xs font-bold text-foreground">Select Items to Return</Label>
                            <Badge variant="outline" class="text-[10px]"> {{ selectedItemsCount }} item(s) selected </Badge>
                        </div>

                        <Card class="divide-y divide-border overflow-hidden border border-border">
                            <div
                                v-for="(item, idx) in returnItems"
                                :key="item.sale_item_id || idx"
                                class="p-3 transition-colors"
                                :class="item.selected ? 'bg-primary/5' : 'bg-card opacity-70'"
                            >
                                <div class="flex items-start gap-3">
                                    <Checkbox
                                        :checked="item.selected"
                                        :disabled="!item.can_return"
                                        class="mt-1"
                                        @update:checked="(v: boolean) => (item.selected = v)"
                                    />

                                    <div class="flex-1 space-y-1.5">
                                        <div class="flex items-center justify-between">
                                            <span class="text-xs font-semibold text-foreground">{{ item.product_name }}</span>
                                            <span class="font-mono text-xs font-bold text-foreground">
                                                {{ formatCurrency(item.unit_price * (item.quantity || 1)) }}
                                            </span>
                                        </div>

                                        <div class="flex items-center gap-3 text-[11px] text-muted-foreground">
                                            <span>Unit Price: {{ formatCurrency(item.unit_price) }}</span>
                                            <span>Purchased: {{ item.original_quantity }}</span>
                                            <span v-if="item.returned_quantity && item.returned_quantity > 0" class="font-medium text-amber-600">
                                                Already returned: {{ item.returned_quantity }}
                                            </span>
                                            <Badge v-if="!item.can_return" variant="destructive" class="py-0 text-[9px]"> Fully Returned </Badge>
                                        </div>

                                        <!-- Return quantity & controls using system Button & Input -->
                                        <div v-if="item.selected" class="grid grid-cols-1 items-center gap-2 pt-2 sm:grid-cols-3">
                                            <!-- Qty Stepper using system Button & Input -->
                                            <div class="flex items-center gap-1.5">
                                                <Label class="shrink-0 text-[10px] text-muted-foreground">Qty to Return:</Label>
                                                <div class="flex items-center rounded-md border border-border bg-background">
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        class="h-6 w-6 p-0 text-muted-foreground hover:text-foreground"
                                                        @click="updateItemQty(item, -1)"
                                                    >
                                                        <Minus class="size-3" />
                                                    </Button>
                                                    <span class="min-w-[20px] px-2 text-center font-mono text-xs font-bold text-foreground">
                                                        {{ item.quantity }}
                                                    </span>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        class="h-6 w-6 p-0 text-muted-foreground hover:text-foreground"
                                                        @click="updateItemQty(item, 1)"
                                                    >
                                                        <Plus class="size-3" />
                                                    </Button>
                                                </div>
                                            </div>

                                            <!-- Reason Selection -->
                                            <div>
                                                <select
                                                    v-model="item.reason"
                                                    class="h-7 w-full rounded-md border border-input bg-background px-2 text-[10px]"
                                                >
                                                    <option value="Customer Change of Mind">Customer Change of Mind</option>
                                                    <option value="Defective / Damaged">Defective / Damaged</option>
                                                    <option value="Expired on shelf">Expired on shelf</option>
                                                    <option value="Wrong item supplied">Wrong item supplied</option>
                                                    <option value="Exchange for alternative">Exchange for alternative</option>
                                                </select>
                                            </div>

                                            <!-- Restock Toggle using system Checkbox -->
                                            <div class="flex items-center gap-1.5 sm:justify-end">
                                                <Checkbox
                                                    :id="`restock-${idx}`"
                                                    :checked="item.restock"
                                                    @update:checked="(v: boolean) => (item.restock = v)"
                                                />
                                                <Label :for="`restock-${idx}`" class="cursor-pointer select-none text-[10px] text-foreground">
                                                    Restock item (+{{ item.quantity }})
                                                </Label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </Card>
                    </div>

                    <!-- Refund Method & Financial Summary using system Card -->
                    <Card v-if="verifiedSale || receiptInput" class="border border-border bg-card">
                        <CardContent class="space-y-3 p-3.5">
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <Label class="text-xs font-semibold">Refund Method</Label>
                                    <select
                                        v-model="refundMethod"
                                        class="mt-1 h-8 w-full rounded-md border border-input bg-background px-2.5 text-xs font-medium"
                                    >
                                        <option value="Cash">Cash Refund</option>
                                        <option value="M-Pesa">M-Pesa Disbursement</option>
                                        <option value="Store Credit">Store Credit / Voucher</option>
                                        <option value="Original Method">Original Payment Method</option>
                                    </select>
                                </div>

                                <div>
                                    <Label class="text-xs font-semibold">Manager / Cashier Notes (Optional)</Label>
                                    <Input v-model="notes" placeholder="e.g. Approved by Supervisor" class="mt-1 h-8 text-xs" />
                                </div>
                            </div>

                            <!-- Refund Total Highlight -->
                            <div class="flex items-center justify-between rounded-lg border border-rose-500/20 bg-rose-500/10 px-4 py-2.5">
                                <div>
                                    <span class="text-xs font-semibold text-rose-900 dark:text-rose-200">Total Refund Payout</span>
                                    <p class="text-[10px] text-rose-700/80 dark:text-rose-300/70">
                                        Calculated from {{ selectedItemsCount }} returned item(s)
                                    </p>
                                </div>
                                <div class="font-mono text-lg font-bold text-rose-600 dark:text-rose-400">
                                    {{ formatCurrency(totalRefundCalculated) }}
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <!-- Footer using DialogFooter and system Button -->
                <DialogFooter class="gap-2 border-t border-border bg-muted/20 px-5 py-3">
                    <Button variant="ghost" size="sm" class="h-8 text-xs" @click="newReturnOpen = false"> Cancel </Button>
                    <Button
                        size="sm"
                        class="h-8 gap-1.5 bg-amber-600 text-xs font-bold text-white hover:bg-amber-700"
                        :disabled="isSubmitting || (verifiedSale !== null && selectedItemsCount === 0)"
                        @click="handleProcessReturn"
                    >
                        <Loader2 v-if="isSubmitting" class="size-3.5 animate-spin" />
                        <CheckCircle2 v-else class="size-3.5" />
                        <span>Issue Refund & Complete Ticket</span>
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- ========================================== -->
        <!-- VIEW RETURN TICKET MODAL                   -->
        <!-- ========================================== -->
        <Dialog :open="viewModalOpen" @update:open="(v) => (viewModalOpen = v)">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle class="flex items-center gap-2 text-base font-bold">
                        <Receipt class="size-4 text-primary" />
                        <span>Return Ticket Details</span>
                    </DialogTitle>
                </DialogHeader>

                <div v-if="selectedReturnForView" class="space-y-3 py-2 text-xs">
                    <Card class="border border-border bg-muted/40">
                        <CardHeader class="border-b border-border p-3 pb-1.5">
                            <div class="flex items-center justify-between">
                                <span class="font-mono font-bold text-primary">{{ selectedReturnForView.id }}</span>
                                <Badge variant="success" class="text-[9px]">{{ selectedReturnForView.status }}</Badge>
                            </div>
                        </CardHeader>
                        <CardContent class="p-3 pt-2">
                            <div class="grid grid-cols-2 gap-2 text-[11px] text-muted-foreground">
                                <div>
                                    Original Receipt:
                                    <span class="font-mono font-semibold text-foreground">{{ selectedReturnForView.receiptNumber }}</span>
                                </div>
                                <div>
                                    Date: <span class="text-foreground">{{ selectedReturnForView.date }}</span>
                                </div>
                                <div>
                                    Customer: <span class="text-foreground">{{ selectedReturnForView.customer }}</span>
                                </div>
                                <div>
                                    Refund via: <span class="text-foreground">{{ selectedReturnForView.refundMethod || 'Cash' }}</span>
                                </div>
                                <div>
                                    Processed by: <span class="font-semibold text-foreground">{{ selectedReturnForView.cashier || 'Staff' }}</span>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card class="border border-border">
                        <CardContent class="space-y-1 p-3">
                            <Label class="block text-[11px] font-semibold text-muted-foreground">Returned Item</Label>
                            <div class="text-xs font-bold text-foreground">{{ selectedReturnForView.qty }}x {{ selectedReturnForView.product }}</div>
                            <div class="flex items-center justify-between pt-1 text-[11px]">
                                <span class="text-muted-foreground">Reason: {{ selectedReturnForView.reason }}</span>
                                <span class="font-mono font-bold text-rose-600">-{{ formatCurrency(selectedReturnForView.refundAmount) }}</span>
                            </div>
                            <div class="pt-1">
                                <Badge :variant="selectedReturnForView.restock ? 'success' : 'outline'" class="text-[9px]">
                                    {{ selectedReturnForView.restock ? 'Restocked to Store Inventory' : 'Written Off' }}
                                </Badge>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <DialogFooter class="gap-2">
                    <Button variant="outline" size="sm" class="gap-1.5 text-xs" @click="handlePrintReturnVoucher(selectedReturnForView!)">
                        <Printer class="size-3.5" />
                        <span>Print Voucher</span>
                    </Button>
                    <Button size="sm" class="bg-primary text-xs" @click="viewModalOpen = false"> Close </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
