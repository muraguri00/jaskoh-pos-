<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Customer, PaymentEntry } from '@/composables/useCart';
import { formatCurrency, generateMpesaCode } from '@/composables/useCurrency';
import { useFeatures } from '@/composables/useFeatures';
import { isInputFocused } from '@/composables/useKeyboardNavigation';
import { useTenant } from '@/composables/useTenant';
import { useToast } from '@/composables/useToast';
import axios from 'axios';
import {
    AlertCircle,
    Banknote,
    Building2,
    CheckCircle2,
    CreditCard,
    Loader2,
    Percent,
    Plus,
    Smartphone,
    Sparkles,
    Trash2,
    Wallet,
    Zap,
} from 'lucide-vue-next';
import { computed, onUnmounted, ref, watch } from 'vue';

const props = defineProps<{
    open: boolean;
    totalAmount: number;
    customer: Customer;
    preferredMethod?: 'cash' | 'mpesa' | null;
}>();

const emit = defineEmits<{
    (e: 'update:open', val: boolean): void;
    (e: 'complete', payload: { payments: PaymentEntry[]; tenderedAmount: number }): void;
}>();

const { currentTenant, isDemo, activePaymentMethods } = useTenant();
const { hasFeature } = useFeatures();
const { error, info, success } = useToast();

const availableMethods = computed(() => {
    return activePaymentMethods.value.filter((pm) => {
        if (pm.type === 'Credit' && !hasFeature('customer_credit')) return false;
        return true;
    });
});

const paymentType = ref<'single' | 'split'>('single');
const selectedMethod = ref<string>('Cash');
const cashTendered = ref<number>(0);
const mpesaPhone = ref<string>('');
const referenceCode = ref<string>('');
const mpesaPayerName = ref<string>('');
const mpesaConfirmedAt = ref<string>('');
const isConfirming = ref(false); // loading state while completing payment

const currentActiveMethod = computed(() => {
    return (
        availableMethods.value.find((m) => m.name === selectedMethod.value || m.type === selectedMethod.value || m.code === selectedMethod.value) ||
        availableMethods.value[0]
    );
});

const isCash = computed(() => currentActiveMethod.value?.type === 'Cash' || selectedMethod.value === 'Cash');
const isMpesa = computed(() => {
    const type = currentActiveMethod.value?.type;
    const name = selectedMethod.value?.toLowerCase() || '';
    return type === 'Mobile Money' || name.includes('mpesa') || name.includes('m-pesa') || name.includes('till') || name.includes('paybill');
});
const isCard = computed(() => currentActiveMethod.value?.type === 'Card' || selectedMethod.value === 'Card');
const isBank = computed(() => currentActiveMethod.value?.type === 'Bank' || selectedMethod.value === 'Bank');
const isCredit = computed(() => currentActiveMethod.value?.type === 'Credit' || selectedMethod.value === 'Credit');

const storeTillDetails = computed(() => {
    const details = currentActiveMethod.value?.details || {};
    return {
        tillNumber: details.till_number || currentTenant.value.settings?.mpesa_till_number || '',
        storeName: details.store_name || currentTenant.value.name || 'Store Till',
    };
});

const storePaybillDetails = computed(() => {
    const details = currentActiveMethod.value?.details || {};
    return {
        businessNumber: details.business_number || '',
        accountNumber: details.account_number || '',
    };
});

const getMethodIcon = (type: string) => {
    switch (type) {
        case 'Cash':
            return Banknote;
        case 'Mobile Money':
            return Smartphone;
        case 'Card':
            return CreditCard;
        case 'Bank':
            return Building2;
        case 'Credit':
            return Wallet;
        default:
            return Wallet;
    }
};

const getMethodActiveClass = (pm: any) => {
    switch (pm.type) {
        case 'Cash':
            return 'border-primary bg-primary/10 text-primary ring-2 ring-primary/20';
        case 'Mobile Money':
            return 'border-emerald-600 bg-emerald-500/10 text-emerald-600 ring-2 ring-emerald-500/20';
        case 'Card':
            return 'border-sky-600 bg-sky-500/10 text-sky-600 ring-2 ring-sky-500/20';
        case 'Bank':
            return 'border-indigo-600 bg-indigo-500/10 text-indigo-600 ring-2 ring-indigo-500/20';
        case 'Credit':
            return 'border-amber-600 bg-amber-500/10 text-amber-600 ring-2 ring-amber-500/20';
        default:
            return 'border-primary bg-primary/10 text-primary ring-2 ring-primary/20';
    }
};

// For split payments
const splitEntries = ref<PaymentEntry[]>([]);

// M-Pesa STK Push State
const stkModalOpen = ref(false);
const stkMode = ref<'single' | 'split'>('single');
const stkSplitIndex = ref<number>(0);
const stkAmount = ref<number>(0);
const stkTargetPhone = ref<string>('');
const stkStatus = ref<'idle' | 'sending' | 'waiting' | 'confirmed' | 'failed'>('idle');
const stkCheckoutId = ref<string | null>(null);
const stkErrorMessage = ref<string>('');
const stkPayerName = ref<string>('');
const stkConfirmedCode = ref<string>('');
let stkTimer: ReturnType<typeof setInterval> | null = null;
let stkPollTimer: ReturnType<typeof setInterval> | null = null;
let stkCountdownTimer: ReturnType<typeof setInterval> | null = null;
let stkPollAttempts = 0;
const c2bIntentId = ref<number | null>(null);
const c2bReference = ref('');
const c2bStatus = ref<'idle' | 'registering' | 'waiting' | 'failed'>('idle');
const c2bErrorMessage = ref('');
const c2bPaymentMethodCode = ref('');
const c2bAmount = ref(0);
let c2bPollTimer: ReturnType<typeof setInterval> | null = null;
let c2bPollAttempts = 0;
let c2bRequestSequence = 0;
const STK_TIMEOUT_SECONDS = 120; // 120 seconds (2 minutes) timeout for customer to enter PIN
const STK_POLL_INTERVAL_MS = 2500; // Poll Daraja every 2.5 seconds
const STK_POLL_MAX = Math.ceil((STK_TIMEOUT_SECONDS * 1000) / STK_POLL_INTERVAL_MS); // ~48 attempts
const C2B_TIMEOUT_SECONDS = 300;
const C2B_POLL_MAX = Math.ceil((C2B_TIMEOUT_SECONDS * 1000) / STK_POLL_INTERVAL_MS);
const stkCountdown = ref<number>(STK_TIMEOUT_SECONDS);

const c2bChannel = computed(() => (currentActiveMethod.value?.details?.till_number ? 'till' : 'paybill'));
const hasC2bMethod = computed(
    () =>
        currentActiveMethod.value?.type === 'Mobile Money' &&
        Boolean(currentActiveMethod.value?.details?.till_number || currentActiveMethod.value?.details?.business_number),
);
const isC2bBusy = computed(() => c2bStatus.value === 'registering' || c2bStatus.value === 'waiting');

const formatCountdown = (seconds: number) => {
    const mins = Math.floor(seconds / 60);
    const secs = seconds % 60;
    return `${mins.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`;
};

const playMpesaChime = () => {
    try {
        const AudioCtx = window.AudioContext || (window as any).webkitAudioContext;
        if (!AudioCtx) return;
        const ctx = new AudioCtx();
        const now = ctx.currentTime;

        const osc1 = ctx.createOscillator();
        const gain1 = ctx.createGain();
        osc1.type = 'sine';
        osc1.frequency.setValueAtTime(880, now);
        gain1.gain.setValueAtTime(0.15, now);
        gain1.gain.exponentialRampToValueAtTime(0.001, now + 0.18);
        osc1.connect(gain1);
        gain1.connect(ctx.destination);
        osc1.start(now);
        osc1.stop(now + 0.18);

        const osc2 = ctx.createOscillator();
        const gain2 = ctx.createGain();
        osc2.type = 'sine';
        osc2.frequency.setValueAtTime(1318.5, now + 0.12);
        gain2.gain.setValueAtTime(0.18, now + 0.12);
        gain2.gain.exponentialRampToValueAtTime(0.001, now + 0.35);
        osc2.connect(gain2);
        gain2.connect(ctx.destination);
        osc2.start(now + 0.12);
        osc2.stop(now + 0.35);
    } catch {}
};

// Demo Simulation (waits realistically then auto-captures)
const runDemoSimulation = () => {
    if (!isDemo.value) {
        error('Demo Simulation Unavailable', 'Simulated M-Pesa payments are only available in demo accounts.');
        return;
    }

    stkStatus.value = 'waiting';
    stkCountdown.value = 15;
    if (stkTimer) {
        clearInterval(stkTimer);
        stkTimer = null;
    }
    if (stkCountdownTimer) {
        clearInterval(stkCountdownTimer);
        stkCountdownTimer = null;
    }

    stkCountdownTimer = setInterval(() => {
        if (stkCountdown.value > 0) {
            stkCountdown.value--;
        }
    }, 1000);

    // In demo simulation, wait 12s for customer to enter PIN on mobile, then auto-capture!
    stkTimer = setTimeout(() => {
        if (stkStatus.value === 'waiting') {
            completeMpesaStk(`DEMO-${generateMpesaCode()}`);
        }
    }, 12000);
};

const completeMpesaStk = (realCode?: string, payerPhone?: string, paymentIntentId?: number, payerName?: string) => {
    if (stkTimer) {
        clearInterval(stkTimer);
        stkTimer = null;
    }
    if (stkPollTimer) {
        clearInterval(stkPollTimer);
        stkPollTimer = null;
    }
    if (stkCountdownTimer) {
        clearInterval(stkCountdownTimer);
        stkCountdownTimer = null;
    }

    const code = realCode || stkConfirmedCode.value || (isDemo.value ? generateMpesaCode() : '');
    if (!code) {
        stkStatus.value = 'failed';
        stkErrorMessage.value = 'Safaricom confirmed the payment without a receipt reference. Verify the transaction before completing checkout.';
        error('Receipt Reference Missing', stkErrorMessage.value);
        return;
    }
    const payer = payerName || stkPayerName.value.trim() || payerPhone || stkTargetPhone.value;
    const confirmedAt = new Date().toLocaleTimeString('en-KE', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    stkStatus.value = 'confirmed';

    if (stkMode.value === 'single') {
        referenceCode.value = code;
        mpesaPayerName.value = payer;
        mpesaConfirmedAt.value = confirmedAt;
        c2bIntentId.value = paymentIntentId ?? null;

        playMpesaChime();
        success('M-Pesa Confirmed!', `Received ${formatCurrency(stkAmount.value)} from ${payer}. Code: ${code}`);

        setTimeout(() => {
            stkModalOpen.value = false;
            stkStatus.value = 'idle';
            stkPayerName.value = '';
            stkConfirmedCode.value = '';
            handleConfirmPayment(); // Immediately complete transaction and dispatch receipt print
        }, 800);
        return;
    } else {
        const item = splitEntries.value[stkSplitIndex.value];
        if (item) {
            item.reference = code;
            item.payerName = payer;
            item.intentId = paymentIntentId;
        }

        playMpesaChime();
        success('M-Pesa Confirmed!', `Received ${formatCurrency(stkAmount.value)} from ${payer}. Code: ${code}`);

        setTimeout(() => {
            stkModalOpen.value = false;
            stkStatus.value = 'idle';
            stkPayerName.value = '';
            stkConfirmedCode.value = '';
            if (remainingToPay.value <= 0) {
                handleConfirmPayment(); // Immediately complete transaction if all split parts paid
            }
        }, 800);
    }
};

const cancelMpesaStk = () => {
    if (stkTimer) {
        clearInterval(stkTimer);
        stkTimer = null;
    }
    if (stkPollTimer) {
        clearInterval(stkPollTimer);
        stkPollTimer = null;
    }
    if (stkCountdownTimer) {
        clearInterval(stkCountdownTimer);
        stkCountdownTimer = null;
    }
    stkStatus.value = 'idle';
    error('STK Prompt Cancelled', 'M-Pesa prompt was cancelled.');
    stkModalOpen.value = false;
};

// Polling (Automatic capture of customer payment status)
const pollStkConfirmation = () => {
    stkPollAttempts = 0;
    stkCountdown.value = STK_TIMEOUT_SECONDS;
    if (stkPollTimer) clearInterval(stkPollTimer);
    if (c2bPollTimer) clearInterval(c2bPollTimer);
    if (stkCountdownTimer) clearInterval(stkCountdownTimer);

    stkCountdownTimer = setInterval(() => {
        if (stkCountdown.value > 0) {
            stkCountdown.value--;
        }
    }, 1000);

    stkPollTimer = setInterval(async () => {
        stkPollAttempts++;

        if (stkPollAttempts > STK_POLL_MAX || stkCountdown.value <= 0) {
            clearInterval(stkPollTimer!);
            if (stkCountdownTimer) clearInterval(stkCountdownTimer);
            stkPollTimer = null;
            stkCountdownTimer = null;
            stkStatus.value = 'failed';
            stkErrorMessage.value = 'Payment confirmation timed out (120s). Customer did not enter PIN on phone in time.';
            error('STK Timeout', 'Payment confirmation timed out after 120 seconds. Please ask customer to retry.');
            return;
        }

        try {
            const { data } = await axios.post('/mpesa/stk-query', {
                checkout_request_id: stkCheckoutId.value,
            });

            if (data.confirmed) {
                // Customer payment confirmed! Automatically capture status:
                clearInterval(stkPollTimer!);
                if (stkCountdownTimer) clearInterval(stkCountdownTimer);
                stkPollTimer = null;
                stkCountdownTimer = null;
                completeMpesaStk(data.code || undefined, data.phone || undefined);
            } else if (data.result_code !== null && data.result_code !== undefined && data.result_code != 0) {
                // Definitive failure reported by Safaricom
                clearInterval(stkPollTimer!);
                if (stkCountdownTimer) clearInterval(stkCountdownTimer);
                stkPollTimer = null;
                stkCountdownTimer = null;
                stkStatus.value = 'failed';
                stkErrorMessage.value = data.description ?? 'M-Pesa transaction was cancelled or failed on the customer phone.';
                error('Payment Failed', stkErrorMessage.value);
            }
        } catch {
            // Keep polling on transient network hiccups
        }
    }, STK_POLL_INTERVAL_MS);
};

// â”€â”€â”€ Main STK Push entry point â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
const startMpesaStk = async (mode: 'single' | 'split', splitIdx: number = 0, forceSimulation = false) => {
    if (c2bStatus.value === 'registering') {
        error('M-Pesa Setup In Progress', 'Wait for the automatic payment reference to finish preparing, then send the STK prompt.');
        return;
    }

    if (c2bStatus.value === 'waiting') {
        const canStartStk = await cancelC2bWait(false);
        if (!canStartStk) return;
    }

    stkMode.value = mode;
    stkSplitIndex.value = splitIdx;

    if (mode === 'single') {
        stkAmount.value = props.totalAmount;
        stkTargetPhone.value = mpesaPhone.value || props.customer?.phone || '0712 345 678';
        mpesaPhone.value = stkTargetPhone.value;
    } else {
        const item = splitEntries.value[splitIdx];
        stkAmount.value = Number(item?.amount) || 0;
        stkTargetPhone.value = item?.phone || mpesaPhone.value || props.customer?.phone || '0712 345 678';
        if (item) item.phone = stkTargetPhone.value;
    }

    if (stkAmount.value <= 0) {
        error('Invalid Amount', 'M-Pesa payment amount must be greater than zero.');
        return;
    }

    stkCheckoutId.value = null;
    stkErrorMessage.value = '';
    stkModalOpen.value = true;

    // Explicit Simulation Requested:
    if (forceSimulation) {
        if (!isDemo.value) {
            error('Demo Simulation Unavailable', 'Simulated M-Pesa payments are only available in demo accounts.');
            stkStatus.value = 'failed';
            stkErrorMessage.value = 'Use a verified Safaricom payment confirmation for this tenant.';
            return;
        }
        runDemoSimulation();
        return;
    }

    // Live API call to Safaricom Daraja STK Push:
    stkStatus.value = 'sending';
    try {
        const { data } = await axios.post('/mpesa/stk-push', {
            phone: stkTargetPhone.value,
            amount: stkAmount.value,
            ref: `POS-${Date.now()}`,
            payment_method_code: currentActiveMethod.value?.code || currentActiveMethod.value?.id,
        });

        if (data.success) {
            stkCheckoutId.value = data.checkout_request_id ?? null;
            stkStatus.value = 'waiting';
            info('STK Prompt Sent', `Awaiting PIN on ${stkTargetPhone.value}`);
            pollStkConfirmation();
        } else {
            stkStatus.value = 'failed';
            stkErrorMessage.value = data.message ?? 'Could not send M-Pesa prompt.';
            error('STK Failed', stkErrorMessage.value);
        }
    } catch (e: any) {
        stkStatus.value = 'failed';
        stkErrorMessage.value = e?.response?.data?.message ?? e?.message ?? 'Network error sending STK push.';
        error('STK Error', stkErrorMessage.value);
    }
};

const pollC2bConfirmation = () => {
    if (c2bPollTimer) clearInterval(c2bPollTimer);
    c2bPollAttempts = 0;

    c2bPollTimer = setInterval(async () => {
        c2bPollAttempts++;
        if (c2bPollAttempts > C2B_POLL_MAX || !c2bIntentId.value) {
            clearInterval(c2bPollTimer!);
            c2bPollTimer = null;
            c2bStatus.value = 'failed';
            c2bIntentId.value = null;
            c2bErrorMessage.value = 'No M-Pesa confirmation was received within five minutes. Verify the payment or start again.';
            error('M-Pesa Confirmation Timed Out', c2bErrorMessage.value);
            return;
        }

        try {
            const { data } = await axios.get(`/mpesa/c2b-intents/${c2bIntentId.value}`);
            if (data.status === 'confirmed') {
                clearInterval(c2bPollTimer!);
                c2bPollTimer = null;
                c2bStatus.value = 'idle';
                success('M-Pesa Confirmed', `Received ${formatCurrency(data.amount)}. Preparing the receipt.`);
                completeMpesaStk(data.code, data.phone, Number(data.intent_id), data.payer_name || undefined);
            } else if (data.status === 'expired') {
                clearInterval(c2bPollTimer!);
                c2bPollTimer = null;
                c2bStatus.value = 'failed';
                c2bIntentId.value = null;
                c2bErrorMessage.value = 'The M-Pesa reference expired. Create a new reference before accepting payment.';
                error('M-Pesa Reference Expired', c2bErrorMessage.value);
            }
        } catch (e: any) {
            if (e?.response?.status === 404) {
                clearInterval(c2bPollTimer!);
                c2bPollTimer = null;
                c2bStatus.value = 'failed';
                c2bErrorMessage.value = 'The M-Pesa payment session is no longer available. Start a new payment.';
                error('M-Pesa Session Missing', c2bErrorMessage.value);
            }
        }
    }, STK_POLL_INTERVAL_MS);
};

const startC2bPayment = async () => {
    if (
        !props.open ||
        paymentType.value !== 'single' ||
        !hasC2bMethod.value ||
        isDemo.value ||
        props.totalAmount <= 0 ||
        stkStatus.value === 'waiting' ||
        isC2bBusy.value
    ) {
        return;
    }

    const requestSequence = ++c2bRequestSequence;
    const paymentMethodCode = currentActiveMethod.value?.code || currentActiveMethod.value?.id || '';
    const amount = props.totalAmount;
    c2bStatus.value = 'registering';
    c2bErrorMessage.value = '';
    c2bReference.value = '';
    c2bIntentId.value = null;
    c2bPaymentMethodCode.value = paymentMethodCode;
    c2bAmount.value = amount;

    try {
        const { data } = await axios.post('/mpesa/c2b-intents', {
            amount,
            payment_method_code: paymentMethodCode,
        });

        if (
            requestSequence !== c2bRequestSequence ||
            !props.open ||
            paymentType.value !== 'single' ||
            !hasC2bMethod.value ||
            isDemo.value ||
            stkStatus.value === 'waiting'
        ) {
            try {
                await axios.post(`/mpesa/c2b-intents/${data.intent_id}/cancel`);
            } catch (error) {
                console.error('Unable to cancel an outdated automatic M-Pesa intent.', error);
            }

            if (
                props.open &&
                paymentType.value === 'single' &&
                hasC2bMethod.value &&
                !isDemo.value &&
                stkStatus.value !== 'waiting' &&
                ((currentActiveMethod.value?.code || currentActiveMethod.value?.id || '') !== paymentMethodCode || props.totalAmount !== amount)
            ) {
                void startC2bPayment();
            }

            return;
        }

        c2bIntentId.value = Number(data.intent_id);
        c2bReference.value = data.reference;
        c2bStatus.value = 'waiting';
        stkMode.value = 'single';
        stkAmount.value = Number(data.amount);
        pollC2bConfirmation();
    } catch (e: any) {
        if (requestSequence !== c2bRequestSequence) return;
        c2bStatus.value = 'failed';
        c2bErrorMessage.value = e?.response?.data?.message ?? e?.message ?? 'Could not prepare automatic M-Pesa confirmation.';
        error('M-Pesa Setup Failed', c2bErrorMessage.value);
    }
};

const cancelC2bWait = async (notify = true): Promise<boolean> => {
    c2bRequestSequence++;
    if (c2bPollTimer) clearInterval(c2bPollTimer);
    c2bPollTimer = null;

    if (c2bIntentId.value) {
        try {
            const { data } = await axios.post(`/mpesa/c2b-intents/${c2bIntentId.value}/cancel`);
            if (data.status === 'confirmed') {
                c2bStatus.value = 'idle';
                completeMpesaStk(data.code, data.phone, Number(data.intent_id), data.payer_name || undefined);
                return false;
            }
        } catch {
            c2bStatus.value = 'waiting';
            pollC2bConfirmation();
            if (notify) error('Could Not Cancel', 'The payment is still being monitored. Keep checkout open until it is confirmed or expires.');
            return false;
        }
    }

    c2bStatus.value = 'failed';
    c2bErrorMessage.value = 'Automatic confirmation stopped. Enter the M-Pesa receipt code after verifying the payment manually.';
    c2bIntentId.value = null;
    c2bReference.value = '';
    c2bPaymentMethodCode.value = '';
    c2bAmount.value = 0;
    if (notify) info('Manual Verification', c2bErrorMessage.value);

    return true;
};

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            const preferredMethod = props.preferredMethod
                ? availableMethods.value.find((method) =>
                      props.preferredMethod === 'cash'
                          ? method.type === 'Cash'
                          : method.type === 'Mobile Money' &&
                            (method.name.toLowerCase().includes('mpesa') ||
                                method.name.toLowerCase().includes('m-pesa') ||
                                method.code.toLowerCase().includes('mpesa')),
                  )
                : availableMethods.value.find((method) => method.type === 'Cash');
            selectedMethod.value = preferredMethod?.name ?? availableMethods.value[0]?.name ?? 'Cash';
            cashTendered.value = props.totalAmount;
            mpesaPhone.value = props.customer?.phone && props.customer.phone !== '+254 700 000 000' ? props.customer.phone : '0712 345 678';
            referenceCode.value = '';
            c2bIntentId.value = null;
            c2bReference.value = '';
            c2bStatus.value = 'idle';
            c2bErrorMessage.value = '';
            c2bPaymentMethodCode.value = '';
            c2bAmount.value = 0;
            splitEntries.value = [{ method: 'Cash', amount: props.totalAmount }];
        } else {
            // Dialog closed by parent — clear the confirming spinner
            isConfirming.value = false;
            if (c2bPollTimer) clearInterval(c2bPollTimer);
            c2bPollTimer = null;
        }
    },
);

watch(
    () => [props.open, selectedMethod.value, paymentType.value, props.totalAmount, currentActiveMethod.value?.code],
    async ([isOpen]) => {
        const shouldAutoMonitor =
            isOpen && paymentType.value === 'single' && hasC2bMethod.value && !isDemo.value && props.totalAmount > 0 && stkStatus.value !== 'waiting';

        if (shouldAutoMonitor) {
            const paymentMethodCode = currentActiveMethod.value?.code || currentActiveMethod.value?.id || '';
            const intentConfigurationChanged =
                (c2bPaymentMethodCode.value && c2bPaymentMethodCode.value !== paymentMethodCode) ||
                (c2bAmount.value > 0 && c2bAmount.value !== props.totalAmount);

            if (intentConfigurationChanged && (c2bIntentId.value || isC2bBusy.value)) {
                const canRestart = await cancelC2bWait(false);
                if (canRestart && props.open) void startC2bPayment();
                return;
            }

            if (!c2bIntentId.value && !isC2bBusy.value) void startC2bPayment();
            return;
        }

        if (c2bStatus.value === 'registering' || c2bStatus.value === 'waiting') {
            void cancelC2bWait(false);
        }
    },
    { flush: 'post' },
);

const singleTotalPaid = computed(() => {
    if (isCash.value) {
        return Number(cashTendered.value) || 0;
    }
    return props.totalAmount;
});

const splitTotalPaid = computed(() => {
    return splitEntries.value.reduce((sum, item) => sum + (Number(item.amount) || 0), 0);
});

const remainingToPay = computed(() => {
    const paid = paymentType.value === 'single' ? singleTotalPaid.value : splitTotalPaid.value;
    return Math.max(0, props.totalAmount - paid);
});

const changeToReturn = computed(() => {
    const paid = paymentType.value === 'single' ? singleTotalPaid.value : splitTotalPaid.value;
    return Math.max(0, paid - props.totalAmount);
});

const getMethodType = (methodName: string) => {
    const pm = availableMethods.value.find((m) => m.name === methodName);
    if (pm) return pm.type;
    const lower = (methodName || '').toLowerCase();
    if (lower.includes('cash')) return 'Cash';
    if (lower.includes('mpesa') || lower.includes('till') || lower.includes('paybill') || lower.includes('mobile')) return 'Mobile Money';
    if (lower.includes('card')) return 'Card';
    if (lower.includes('bank')) return 'Bank';
    if (lower.includes('credit')) return 'Credit';
    return 'Other';
};

const switchToSplitMode = () => {
    paymentType.value = 'split';
    if (splitEntries.value.length <= 1) {
        const method1 = availableMethods.value[0]?.name || 'Cash';
        const method2 = availableMethods.value.find((m) => m.name !== method1)?.name || 'M-Pesa';
        const half = Math.floor(props.totalAmount / 2);
        splitEntries.value = [
            {
                method: method1,
                amount: half,
                phone: mpesaPhone.value || props.customer?.phone || '0712 345 678',
                reference: '',
            },
            {
                method: method2,
                amount: Math.max(0, props.totalAmount - half),
                phone: mpesaPhone.value || props.customer?.phone || '0712 345 678',
                reference: '',
            },
        ];
    }
};

const switchToSingleMode = () => {
    paymentType.value = 'single';
};

const applySplitPreset = (preset: 'half' | 'cash_mpesa' | 'clear') => {
    const cashMethod = availableMethods.value.find((m) => m.type === 'Cash')?.name || 'Cash';
    const mpesaMethod = availableMethods.value.find((m) => m.type === 'Mobile Money')?.name || 'M-Pesa';

    if (preset === 'half') {
        const method1 = splitEntries.value[0]?.method || cashMethod;
        const method2 = splitEntries.value[1]?.method || mpesaMethod;
        const half = Math.floor(props.totalAmount / 2);
        splitEntries.value = [
            {
                method: method1,
                amount: half,
                phone: splitEntries.value[0]?.phone || mpesaPhone.value || props.customer?.phone || '0712 345 678',
                reference: splitEntries.value[0]?.reference || '',
            },
            {
                method: method2,
                amount: Math.max(0, props.totalAmount - half),
                phone: splitEntries.value[1]?.phone || mpesaPhone.value || props.customer?.phone || '0712 345 678',
                reference: splitEntries.value[1]?.reference || '',
            },
        ];
    } else if (preset === 'cash_mpesa') {
        const half = Math.floor(props.totalAmount / 2);
        splitEntries.value = [
            {
                method: cashMethod,
                amount: half,
            },
            {
                method: mpesaMethod,
                amount: Math.max(0, props.totalAmount - half),
                phone: mpesaPhone.value || props.customer?.phone || '0712 345 678',
                reference: '',
            },
        ];
    } else if (preset === 'clear') {
        splitEntries.value = [
            {
                method: cashMethod,
                amount: props.totalAmount,
            },
        ];
    }
};

const fillSplitRemaining = (idx: number) => {
    const otherSum = splitEntries.value.reduce((sum, item, i) => (i === idx ? sum : sum + (Number(item.amount) || 0)), 0);
    const remainder = Math.max(0, props.totalAmount - otherSum);
    splitEntries.value[idx].amount = remainder;
};

const isPaymentComplete = computed(() => {
    if (paymentType.value === 'single') {
        if (isCash.value) {
            return Number(cashTendered.value) >= props.totalAmount;
        }
        if (isCredit.value) {
            if (props.customer.id === 'walk-in') return false;
            return props.customer.creditLimit - props.customer.currentBalance >= props.totalAmount;
        }
        return true;
    } else {
        if (splitTotalPaid.value < props.totalAmount) {
            return false;
        }
        const creditSplit = splitEntries.value.find((e) => getMethodType(e.method) === 'Credit');
        if (creditSplit && Number(creditSplit.amount) > 0) {
            if (props.customer.id === 'walk-in') return false;
            const availableCredit = (props.customer.creditLimit || 0) - (props.customer.currentBalance || 0);
            if (Number(creditSplit.amount) > availableCredit) return false;
        }
        return true;
    }
});

const addSplitRow = () => {
    const usedMethods = new Set(splitEntries.value.map((e) => e.method));
    const nextUnusedMethod = availableMethods.value.find((m) => !usedMethods.has(m.name)) || availableMethods.value[0];
    const rem = remainingToPay.value;
    splitEntries.value.push({
        method: nextUnusedMethod?.name || 'Cash',
        amount: rem > 0 ? rem : 0,
        phone: mpesaPhone.value || props.customer?.phone || '0712 345 678',
        reference: '',
    });
};

const removeSplitRow = (idx: number) => {
    if (splitEntries.value.length > 1) {
        splitEntries.value.splice(idx, 1);
    }
};

const setQuickCash = (amount: number) => {
    cashTendered.value = amount;
};

const addQuickCash = (increment: number) => {
    cashTendered.value = (Number(cashTendered.value) || 0) + increment;
};

const handleConfirmPayment = () => {
    if (isC2bBusy.value) {
        error('M-Pesa Confirmation Pending', 'The receipt will be created automatically after Safaricom confirms this payment.');
        return;
    }

    if (!isPaymentComplete.value) {
        if (paymentType.value === 'single' && isCredit.value && props.customer.id === 'walk-in') {
            error('Invalid Customer', 'Credit sales require selecting a registered customer account.');
            return;
        }
        const creditSplit = splitEntries.value.find((e) => getMethodType(e.method) === 'Credit' && Number(e.amount) > 0);
        if (paymentType.value === 'split' && creditSplit) {
            if (props.customer.id === 'walk-in') {
                error('Invalid Customer', 'Credit split payments require selecting a registered customer account.');
                return;
            }
            const availableCredit = (props.customer.creditLimit || 0) - (props.customer.currentBalance || 0);
            if (Number(creditSplit.amount) > availableCredit) {
                error('Credit Limit Exceeded', `Customer only has ${formatCurrency(availableCredit)} credit available.`);
                return;
            }
        }
        error('Insufficient Amount', 'Total payment amount must cover the total bill.');
        return;
    }

    const isMpesaMethod = (method: string) => {
        const normalized = (method || '').toLowerCase().replace(/[^a-z]/g, '');
        return normalized.includes('mpesa') || normalized.includes('till') || normalized.includes('paybill');
    };

    const missingLiveMpesaReference =
        !isDemo.value &&
        (paymentType.value === 'single'
            ? isMpesa.value && !referenceCode.value.trim()
            : splitEntries.value.some((entry) => isMpesaMethod(entry.method) && Number(entry.amount) > 0 && !entry.reference?.trim()));
    if (missingLiveMpesaReference) {
        error('M-Pesa Reference Required', 'Enter the Safaricom receipt code or complete a verified STK payment before checkout.');
        return;
    }

    let finalPayments: PaymentEntry[] = [];
    let tendered = 0;

    if (paymentType.value === 'single') {
        if (isCash.value) {
            tendered = Number(cashTendered.value);
            finalPayments = [{ method: selectedMethod.value || 'Cash', amount: props.totalAmount }];
        } else if (isMpesa.value) {
            tendered = props.totalAmount;
            finalPayments = [
                {
                    method: selectedMethod.value || 'M-Pesa',
                    amount: props.totalAmount,
                    phone: mpesaPhone.value,
                    reference: referenceCode.value || (isDemo.value ? generateMpesaCode() : ''),
                    payerName: mpesaPayerName.value || undefined,
                    confirmedAt: mpesaConfirmedAt.value || undefined,
                    intentId: c2bIntentId.value ?? undefined,
                    paymentMethodCode: currentActiveMethod.value?.code || currentActiveMethod.value?.id,
                },
            ];
        } else {
            tendered = props.totalAmount;
            finalPayments = [{ method: selectedMethod.value, amount: props.totalAmount, reference: referenceCode.value }];
        }
    } else {
        const validSplit = splitEntries.value.filter((e) => Number(e.amount) > 0);
        tendered = validSplit.reduce((sum, e) => sum + Number(e.amount), 0);
        finalPayments = validSplit.map((e) => {
            const isRowMpesa = isMpesaMethod(e.method);
            return {
                ...e,
                amount: Number(e.amount),
                reference: isRowMpesa && !e.reference && isDemo.value ? generateMpesaCode() : e.reference,
            };
        });
    }

    emit('complete', {
        payments: finalPayments,
        tenderedAmount: tendered,
    });

    // Keep spinner active — cleared when the parent closes the dialog (props.open → false)
    isConfirming.value = true;
};

// Keyboard controls inside Payment Modal

const handleModalKeydown = (e: KeyboardEvent) => {
    if (!props.open) return;

    // Handle Escape or Cancel inside STK modal or Payment modal
    if (e.key === 'Escape') {
        if (stkModalOpen.value) {
            e.preventDefault();
            cancelMpesaStk();
        } else if (isC2bBusy.value) {
            e.preventDefault();
            error('M-Pesa Confirmation Pending', 'Keep checkout open until Safaricom confirms the payment or the reference expires.');
        } else {
            e.preventDefault();
            emit('update:open', false);
        }
        return;
    }

    // If STK modal is active, allow 'c' / 'C' key to cancel prompt
    if (stkModalOpen.value && e.key.toLowerCase() === 'c') {
        e.preventDefault();
        cancelMpesaStk();
        return;
    }

    if (isC2bBusy.value && e.key.toLowerCase() === 'c') {
        e.preventDefault();
        error('M-Pesa Confirmation Pending', 'Keep checkout open until Safaricom confirms the payment or the reference expires.');
        return;
    }

    if (isC2bBusy.value) return;

    // Enter or Ctrl+Enter: confirm payment if complete
    if (e.key === 'Enter') {
        if (isPaymentComplete.value && !stkModalOpen.value && !isConfirming.value && c2bStatus.value !== 'waiting') {
            e.preventDefault();
            handleConfirmPayment();
        }
        return;
    }

    // Single-key shortcuts when not typing inside an input
    if (!isInputFocused()) {
        const key = e.key.toLowerCase();

        // 'm' key: Automatically choose M-Pesa payment method
        if (key === 'm') {
            e.preventDefault();
            paymentType.value = 'single';
            selectedMethod.value = 'M-Pesa';
            return;
        }

        // 't' key: Toggle between Single and Split payment modes
        if (key === 't') {
            e.preventDefault();
            if (paymentType.value === 'single') {
                switchToSplitMode();
            } else {
                switchToSingleMode();
            }
            return;
        }

        // 's' key: Send STK Push prompt to phone
        if (key === 's') {
            e.preventDefault();
            if (!stkModalOpen.value) {
                if (paymentType.value === 'single') {
                    selectedMethod.value = 'M-Pesa';
                    startMpesaStk('single', 0, false);
                } else {
                    startMpesaStk('split', stkSplitIndex.value || 0, false);
                }
            } else if (stkStatus.value === 'failed') {
                startMpesaStk(stkMode.value, stkSplitIndex.value, false);
            }
            return;
        }

        // 'c' key: Cancel prompt / cancel payment modal
        if (key === 'c') {
            e.preventDefault();
            if (stkModalOpen.value) {
                cancelMpesaStk();
            } else {
                emit('update:open', false);
            }
            return;
        }

        // 'p' key: Complete & Print Receipt
        if (key === 'p') {
            if (isPaymentComplete.value && !stkModalOpen.value && !isConfirming.value && c2bStatus.value !== 'waiting') {
                e.preventDefault();
                handleConfirmPayment();
            }
            return;
        }

        // Number keys 1-9 dynamically bound to available payment methods
        const digit = parseInt(e.key, 10);
        if (!isNaN(digit) && digit >= 1 && digit <= availableMethods.value.length) {
            e.preventDefault();
            selectedMethod.value = availableMethods.value[digit - 1].name;
        } else if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
            e.preventDefault();
            const names = availableMethods.value.map((m) => m.name);
            const currentIndex = names.indexOf(selectedMethod.value);
            if (names.length > 0) {
                selectedMethod.value = names[(currentIndex + 1) % names.length];
            }
        } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
            e.preventDefault();
            const names = availableMethods.value.map((m) => m.name);
            const currentIndex = names.indexOf(selectedMethod.value);
            if (names.length > 0) {
                selectedMethod.value = names[(currentIndex - 1 + names.length) % names.length];
            }
        }
    }
};

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            window.addEventListener('keydown', handleModalKeydown);
            if (props.customer?.phone && !mpesaPhone.value) {
                mpesaPhone.value = props.customer.phone;
            }
        } else {
            window.removeEventListener('keydown', handleModalKeydown);
        }
    },
);

onUnmounted(() => {
    window.removeEventListener('keydown', handleModalKeydown);
    if (stkTimer) clearInterval(stkTimer);
    if (stkPollTimer) clearInterval(stkPollTimer);
});
</script>

<template>
    <Dialog
        :open="open"
        spinnerText="Opening Payment Checkout..."
        @update:open="
            (v) => {
                if (!v && isC2bBusy) {
                    error('M-Pesa Confirmation Pending', 'Keep checkout open until Safaricom confirms the payment or the reference expires.');
                    return;
                }
                emit('update:open', v);
            }
        "
    >
        <DialogContent class="flex max-h-[92vh] w-[95vw] flex-col overflow-hidden p-0 sm:max-w-2xl">
            <DialogHeader
                class="flex shrink-0 flex-row items-center justify-between border-b border-border/70 bg-muted/20 px-3.5 py-2.5 sm:px-6 sm:py-4"
            >
                <div class="min-w-0 pr-2">
                    <DialogTitle class="text-sm font-bold sm:text-lg">Process Payment</DialogTitle>
                    <DialogDescription class="truncate text-[11px] text-muted-foreground sm:text-xs"
                        >Customer: {{ customer.name }} ({{ customer.group }})</DialogDescription
                    >
                </div>
                <div class="shrink-0 text-right">
                    <span class="text-[10px] font-semibold uppercase text-muted-foreground sm:text-xs">Total Payable</span>
                    <div class="font-mono text-lg font-black text-primary sm:text-2xl">{{ formatCurrency(totalAmount) }}</div>
                </div>
            </DialogHeader>

            <div class="flex-1 space-y-3 overflow-y-auto p-3 sm:space-y-5 sm:p-6">
                <!-- Payment Mode Switcher -->
                <div class="flex rounded-lg border border-border/80 bg-muted/40 p-1 text-xs">
                    <button
                        type="button"
                        :class="[
                            'flex-1 rounded-md py-1.5 font-semibold transition-all',
                            paymentType === 'single' ? 'bg-background text-foreground shadow' : 'text-muted-foreground hover:text-foreground',
                        ]"
                        :disabled="isC2bBusy"
                        @click="switchToSingleMode"
                    >
                        Single Payment
                    </button>
                    <button
                        type="button"
                        :class="[
                            'flex-1 rounded-md py-1.5 font-semibold transition-all',
                            paymentType === 'split' ? 'bg-background text-foreground shadow' : 'text-muted-foreground hover:text-foreground',
                        ]"
                        :disabled="isC2bBusy"
                        @click="switchToSplitMode"
                    >
                        Split Payment (Multiple Methods)
                    </button>
                </div>

                <!-- Single Payment Mode -->
                <div v-if="paymentType === 'single'" class="space-y-4">
                    <!-- Method Selector Buttons -->
                    <div
                        class="grid gap-2"
                        :class="[
                            availableMethods.length <= 3
                                ? 'grid-cols-3'
                                : availableMethods.length === 4
                                  ? 'grid-cols-4'
                                  : availableMethods.length === 5
                                    ? 'grid-cols-5'
                                    : 'grid-cols-3 sm:grid-cols-6',
                        ]"
                    >
                        <button
                            v-for="(pm, idx) in availableMethods"
                            :key="pm.id || pm.name"
                            type="button"
                            :disabled="isC2bBusy"
                            :class="[
                                'relative flex flex-col items-center justify-center gap-1.5 rounded-xl border p-3 text-xs font-semibold transition-all',
                                selectedMethod === pm.name ? getMethodActiveClass(pm) : 'border-border/80 text-muted-foreground hover:bg-muted/40',
                            ]"
                            @click="selectedMethod = pm.name"
                        >
                            <span class="absolute right-1.5 top-1 font-mono text-[9px] font-semibold text-muted-foreground/60">
                                {{ idx + 1 }}
                            </span>
                            <component :is="getMethodIcon(pm.type)" class="size-5" />
                            <span class="max-w-full truncate px-1">{{ pm.name }}</span>
                        </button>
                    </div>

                    <!-- Cash Interface with Quick Tenders -->
                    <div v-if="isCash" class="space-y-3 rounded-xl border border-border/70 bg-muted/20 p-4">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <Label class="text-xs font-semibold">Cash Tendered (KES)</Label>
                                <Badge v-if="currentActiveMethod?.details?.drawer_label" variant="outline" class="text-[10px] font-normal">
                                    {{ currentActiveMethod.details.drawer_label }}
                                </Badge>
                            </div>
                            <span class="text-xs text-muted-foreground">Quick select denominations:</span>
                        </div>

                        <div class="flex items-center gap-2">
                            <Input
                                v-model.number="cashTendered"
                                type="number"
                                step="10"
                                class="h-12 bg-background font-mono text-xl font-bold text-primary"
                            />
                        </div>

                        <!-- Quick Cash Note Buttons (Kenyan Shillings Notes) -->
                        <div class="flex flex-wrap gap-2 pt-1">
                            <Button variant="outline" size="sm" class="h-8 font-mono text-xs" @click="setQuickCash(totalAmount)">
                                Exact ({{ formatCurrency(totalAmount) }})
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                class="h-8 font-mono text-xs"
                                @click="setQuickCash(Math.ceil(totalAmount / 500) * 500)"
                            >
                                {{ formatCurrency(Math.ceil(totalAmount / 500) * 500) }}
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                class="h-8 font-mono text-xs"
                                @click="setQuickCash(Math.ceil(totalAmount / 1000) * 1000)"
                            >
                                {{ formatCurrency(Math.ceil(totalAmount / 1000) * 1000) }}
                            </Button>
                            <Button variant="outline" size="sm" class="h-8 font-mono text-xs" @click="addQuickCash(500)"> + KES 500 </Button>
                            <Button variant="outline" size="sm" class="h-8 font-mono text-xs" @click="addQuickCash(1000)"> + KES 1,000 </Button>
                        </div>
                    </div>

                    <!-- M-Pesa STK Prompt Simulation & Till / Paybill Reference -->
                    <div v-if="isMpesa" class="space-y-3 rounded-xl border border-emerald-500/20 bg-emerald-500/5 p-4">
                        <!-- Store Till / Paybill Identification Strip -->
                        <div
                            v-if="currentActiveMethod?.details?.till_number"
                            class="flex items-center justify-between rounded-lg border border-emerald-500/25 bg-emerald-500/10 p-2.5 text-xs"
                        >
                            <div class="flex items-center gap-2">
                                <Smartphone class="size-4 shrink-0 text-emerald-600" />
                                <div>
                                    <span class="font-medium text-muted-foreground">Buy Goods Till: </span>
                                    <span class="font-mono text-sm font-black tracking-wide text-emerald-700 dark:text-emerald-300">{{
                                        currentActiveMethod.details.till_number
                                    }}</span>
                                </div>
                            </div>
                            <span
                                v-if="currentActiveMethod.details.store_name"
                                class="rounded border border-emerald-500/20 bg-background/80 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-400"
                            >
                                {{ currentActiveMethod.details.store_name }}
                            </span>
                        </div>
                        <div
                            v-else-if="currentActiveMethod?.details?.business_number"
                            class="flex items-center justify-between rounded-lg border border-emerald-500/25 bg-emerald-500/10 p-2.5 text-xs"
                        >
                            <div class="flex items-center gap-2">
                                <Smartphone class="size-4 shrink-0 text-emerald-600" />
                                <div>
                                    <span class="font-medium text-muted-foreground">Paybill: </span>
                                    <span class="font-mono text-sm font-black tracking-wide text-emerald-700 dark:text-emerald-300">{{
                                        currentActiveMethod.details.business_number
                                    }}</span>
                                    <span class="ml-2 font-medium text-muted-foreground">Account: </span>
                                    <span class="font-mono font-bold">{{
                                        c2bReference || currentActiveMethod.details.account_number || 'STORE'
                                    }}</span>
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="c2bReference && c2bStatus === 'waiting'"
                            class="space-y-1 rounded-lg border border-sky-500/25 bg-sky-500/5 p-3 text-xs"
                        >
                            <p class="font-semibold text-sky-900 dark:text-sky-200">
                                Pay {{ formatCurrency(Math.ceil(totalAmount)) }} to the configured M-Pesa
                                {{ c2bChannel === 'till' ? 'Till' : 'PayBill' }}
                                using account/reference
                                <span class="font-mono font-black">{{ c2bReference }}</span
                                >.
                            </p>
                            <p class="text-muted-foreground">
                                Automatic payment detection is active. Keep checkout open; the receipt will be created when Safaricom confirms this
                                exact payment.
                            </p>
                        </div>

                        <div v-if="c2bStatus === 'registering'" class="flex items-center gap-2 text-xs text-muted-foreground">
                            <Loader2 class="size-3.5 animate-spin text-sky-600" />
                            Preparing automatic payment detection…
                        </div>

                        <div
                            v-if="c2bStatus === 'failed' && c2bErrorMessage"
                            class="rounded-lg border border-destructive/30 bg-destructive/5 p-2 text-xs text-destructive"
                        >
                            {{ c2bErrorMessage }}
                        </div>

                        <div v-if="hasC2bMethod && !isDemo" class="flex flex-wrap items-center gap-2">
                            <Button v-if="c2bStatus === 'waiting'" type="button" variant="ghost" class="h-8 text-xs" @click="cancelC2bWait()">
                                Stop automatic detection
                            </Button>
                            <span v-if="c2bStatus === 'waiting'" class="text-[10px] text-muted-foreground">
                                You can also send an STK prompt to the customer.
                            </span>
                        </div>

                        <div class="flex items-center justify-between">
                            <Label class="text-xs font-semibold text-emerald-900 dark:text-emerald-300">Customer Phone (M-Pesa STK Push)</Label>
                            <Badge variant="success" class="gap-1 text-[10px]">
                                <Sparkles class="size-3" />
                                Express STK
                            </Badge>
                        </div>
                        <div class="flex gap-2">
                            <Input
                                v-model="mpesaPhone"
                                placeholder="07XX XXX XXX or 2547XX XXX XXX"
                                class="h-10 flex-1 bg-background font-mono text-sm"
                            />
                            <Button
                                type="button"
                                variant="default"
                                class="h-10 gap-1.5 bg-emerald-600 px-3.5 text-xs font-bold text-white shadow-sm hover:bg-emerald-700"
                                :disabled="!mpesaPhone || totalAmount <= 0 || c2bStatus === 'registering'"
                                title="Send live STK push prompt to customer phone via Safaricom Daraja (Shortcut: S)"
                                @click="startMpesaStk('single', 0, false)"
                            >
                                <Smartphone class="size-4" />
                                <span>Send STK Push (S)</span>
                            </Button>
                            <Button
                                v-if="isDemo"
                                type="button"
                                variant="outline"
                                class="h-10 gap-1 border-emerald-500/40 px-3 text-xs font-bold text-emerald-700 shadow-sm hover:bg-emerald-500/10 dark:text-emerald-300"
                                :disabled="!mpesaPhone || totalAmount <= 0"
                                title="Simulate payment approval without calling Daraja"
                                @click="startMpesaStk('single', 0, true)"
                            >
                                <Sparkles class="size-3.5 text-amber-500" />
                                <span>Simulate</span>
                            </Button>
                        </div>

                        <!-- Confirmed M-Pesa State -->
                        <div v-if="referenceCode" class="space-y-2 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-3">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <CheckCircle2 class="size-4 shrink-0 text-emerald-600" />
                                    <p class="text-xs font-bold text-emerald-950 dark:text-emerald-200">M-Pesa Confirmed</p>
                                </div>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    class="h-7 text-[10px] text-muted-foreground hover:text-foreground"
                                    @click="
                                        referenceCode = '';
                                        mpesaPayerName = '';
                                        mpesaConfirmedAt = '';
                                    "
                                >
                                    Re-prompt
                                </Button>
                            </div>
                            <div class="grid grid-cols-2 gap-2 text-[11px]">
                                <div class="rounded-lg border border-emerald-500/20 bg-background/70 p-2">
                                    <p class="mb-0.5 text-[10px] font-bold uppercase text-muted-foreground">Transaction Code</p>
                                    <p class="font-mono font-bold text-emerald-700 dark:text-emerald-400">{{ referenceCode }}</p>
                                </div>
                                <div class="rounded-lg border border-emerald-500/20 bg-background/70 p-2">
                                    <p class="mb-0.5 text-[10px] font-bold uppercase text-muted-foreground">Amount</p>
                                    <p class="font-mono font-bold text-foreground">{{ formatCurrency(totalAmount) }}</p>
                                </div>
                                <div class="rounded-lg border border-emerald-500/20 bg-background/70 p-2">
                                    <p class="mb-0.5 text-[10px] font-bold uppercase text-muted-foreground">Payer</p>
                                    <p class="truncate font-semibold text-foreground">{{ mpesaPayerName || mpesaPhone || '—' }}</p>
                                </div>
                                <div class="rounded-lg border border-emerald-500/20 bg-background/70 p-2">
                                    <p class="mb-0.5 text-[10px] font-bold uppercase text-muted-foreground">Time</p>
                                    <p class="font-mono text-foreground">{{ mpesaConfirmedAt || '—' }}</p>
                                </div>
                            </div>
                        </div>

                        <!-- Manual Reference input fallback -->
                        <div
                            v-else-if="!c2bReference || c2bStatus === 'failed'"
                            class="flex items-center gap-2 pt-1 text-[11px] text-muted-foreground"
                        >
                            <span>Or enter manual Till/Paybill code:</span>
                            <Input v-model="referenceCode" placeholder="e.g. QK8912..." class="h-7 w-32 bg-background font-mono text-xs uppercase" />
                        </div>
                    </div>

                    <!-- Card / Bank Reference -->
                    <div v-if="isCard || isBank" class="space-y-2 rounded-xl border border-border/70 bg-muted/20 p-4">
                        <div class="flex items-center justify-between">
                            <Label class="text-xs font-semibold">Transaction / Auth Code Reference</Label>
                            <span v-if="currentActiveMethod?.details?.terminal_id" class="font-mono text-[11px] text-muted-foreground">
                                Terminal: <strong class="text-foreground">{{ currentActiveMethod.details.terminal_id }}</strong>
                                <span v-if="currentActiveMethod?.details?.bank_name"> ({{ currentActiveMethod.details.bank_name }})</span>
                            </span>
                        </div>
                        <Input
                            v-model="referenceCode"
                            placeholder="Enter POS terminal auth code or bank ref"
                            class="h-10 bg-background font-mono text-sm"
                        />
                    </div>

                    <!-- Credit Account Info -->
                    <div v-if="isCredit" class="space-y-2 rounded-xl border border-amber-500/20 bg-amber-500/10 p-4">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-amber-900 dark:text-amber-300">Customer Credit Account</span>
                            <Badge variant="warning">{{ customer.group }}</Badge>
                        </div>
                        <div class="grid grid-cols-2 gap-2 pt-1 text-xs">
                            <div>
                                <span class="text-muted-foreground">Credit Limit:</span>
                                <p class="font-mono font-bold">{{ formatCurrency(customer.creditLimit) }}</p>
                            </div>
                            <div>
                                <span class="text-muted-foreground">Current Balance:</span>
                                <p class="font-mono font-bold text-rose-600">{{ formatCurrency(customer.currentBalance) }}</p>
                            </div>
                        </div>
                        <div v-if="customer.id === 'walk-in'" class="flex items-center gap-1.5 pt-1 text-xs font-semibold text-rose-600">
                            <Badge variant="destructive" class="px-1 py-0 text-[9px]">Required</Badge>
                            <span>Credit sales require a registered customer account.</span>
                        </div>
                    </div>
                </div>

                <!-- Split Payment Mode -->
                <div v-else class="space-y-3.5">
                    <!-- Quick Split Presets & Action Bar -->
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border/60 pb-2.5">
                        <div class="flex items-center gap-1.5">
                            <span class="text-xs font-semibold text-muted-foreground">Presets:</span>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                class="h-6 gap-1 px-2 text-[11px]"
                                @click="applySplitPreset('half')"
                                title="Split total 50/50 between methods"
                            >
                                <Percent class="size-3" />
                                <span>50 / 50</span>
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                class="h-6 gap-1 px-2 text-[11px]"
                                @click="applySplitPreset('cash_mpesa')"
                                title="Quick setup: Cash + M-Pesa"
                            >
                                <Zap class="size-3 text-amber-500" />
                                <span>Cash + M-Pesa</span>
                            </Button>
                        </div>

                        <Button type="button" variant="outline" size="sm" class="h-7 gap-1 text-xs font-semibold" @click="addSplitRow">
                            <Plus class="size-3" />
                            <span>Add Method</span>
                        </Button>
                    </div>

                    <!-- Split Entries Cards -->
                    <div class="max-h-[300px] space-y-2.5 overflow-y-auto pr-1">
                        <div
                            v-for="(item, idx) in splitEntries"
                            :key="idx"
                            class="space-y-2 rounded-xl border border-border/80 bg-muted/20 p-2.5 transition-all hover:border-border sm:p-3"
                        >
                            <!-- Top Row: Method Selector, Amount Input with Auto-Fill, Delete Button -->
                            <div class="flex items-center gap-2">
                                <span
                                    class="flex size-5 shrink-0 items-center justify-center rounded-full bg-muted font-mono text-[10px] font-bold text-muted-foreground"
                                >
                                    {{ idx + 1 }}
                                </span>

                                <select
                                    v-model="item.method"
                                    class="h-9 rounded-md border border-input bg-background px-2 text-xs font-bold text-foreground"
                                >
                                    <option v-for="pm in availableMethods" :key="pm.id || pm.name" :value="pm.name">
                                        {{ pm.name }} ({{ pm.type }})
                                    </option>
                                </select>

                                <div class="relative flex-1">
                                    <Input
                                        v-model.number="item.amount"
                                        type="number"
                                        min="0"
                                        step="1"
                                        placeholder="Amount (KES)"
                                        class="h-9 w-full bg-background pr-16 font-mono text-xs font-bold"
                                    />
                                    <button
                                        type="button"
                                        class="absolute right-1 top-1.5 rounded bg-muted/80 px-1.5 py-0.5 text-[9px] font-bold text-muted-foreground transition-colors hover:bg-primary hover:text-primary-foreground"
                                        title="Auto-fill the remaining unallocated balance into this row"
                                        @click="fillSplitRemaining(idx)"
                                    >
                                        Auto-Fill
                                    </button>
                                </div>

                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="size-8 shrink-0 p-0 text-muted-foreground hover:text-destructive"
                                    :disabled="splitEntries.length <= 1"
                                    title="Remove this split method"
                                    @click="removeSplitRow(idx)"
                                >
                                    <Trash2 class="size-4" />
                                </Button>
                            </div>

                            <!-- Contextual Section: M-Pesa / Mobile Money -->
                            <div
                                v-if="getMethodType(item.method) === 'Mobile Money'"
                                class="flex flex-wrap items-center gap-2 rounded-lg border border-emerald-500/20 bg-emerald-500/5 p-2 text-xs"
                            >
                                <Smartphone class="size-3.5 shrink-0 text-emerald-600" />

                                <Input
                                    v-model="item.phone"
                                    placeholder="07XX..."
                                    class="h-8 w-28 bg-background font-mono text-xs"
                                    title="Customer Safaricom phone number"
                                />

                                <Input
                                    v-model="item.reference"
                                    placeholder="Receipt Code (e.g. QKJ49X87KL)"
                                    class="h-8 min-w-[140px] flex-1 bg-background font-mono text-xs font-bold uppercase"
                                    title="Enter Safaricom receipt reference or send STK push"
                                />

                                <div class="flex shrink-0 items-center gap-1">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="default"
                                        class="h-8 gap-1 bg-emerald-600 px-2.5 text-[11px] font-bold text-white hover:bg-emerald-700"
                                        @click="startMpesaStk('split', idx, false)"
                                        title="Send live M-Pesa STK Push to phone"
                                    >
                                        <Smartphone class="size-3" />
                                        <span>Push</span>
                                    </Button>
                                    <Button
                                        v-if="isDemo"
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        class="h-8 border-emerald-500/40 px-2 text-[11px] font-bold text-emerald-700 hover:bg-emerald-500/10 dark:text-emerald-300"
                                        @click="startMpesaStk('split', idx, true)"
                                        title="Simulate split M-Pesa approval"
                                    >
                                        <Sparkles class="size-3 text-amber-500" />
                                        <span>Simulate</span>
                                    </Button>
                                </div>

                                <div
                                    v-if="item.reference"
                                    class="flex w-full items-center justify-between pt-0.5 font-mono text-[11px] font-semibold text-emerald-700 dark:text-emerald-400"
                                >
                                    <span class="flex items-center gap-1">
                                        <CheckCircle2 class="size-3 text-emerald-600" />
                                        Ref: {{ item.reference }}
                                    </span>
                                    <span v-if="item.payerName" class="font-sans text-[10px]"> Payer: {{ item.payerName }} </span>
                                </div>
                            </div>

                            <!-- Contextual Section: Card or Bank -->
                            <div
                                v-else-if="getMethodType(item.method) === 'Card' || getMethodType(item.method) === 'Bank'"
                                class="flex items-center gap-2 rounded-lg border border-sky-500/20 bg-sky-500/5 p-2 text-xs"
                            >
                                <CreditCard v-if="getMethodType(item.method) === 'Card'" class="size-3.5 shrink-0 text-sky-600" />
                                <Building2 v-else class="size-3.5 shrink-0 text-indigo-600" />

                                <Input
                                    v-model="item.reference"
                                    :placeholder="
                                        getMethodType(item.method) === 'Card' ? 'Card Auth / Slip Ref (Optional)' : 'Bank Transfer Ref (Optional)'
                                    "
                                    class="h-8 flex-1 bg-background font-mono text-xs uppercase"
                                />
                            </div>

                            <!-- Contextual Section: Credit -->
                            <div
                                v-else-if="getMethodType(item.method) === 'Credit'"
                                class="flex items-center justify-between rounded-lg border border-amber-500/20 bg-amber-500/5 p-2 text-xs"
                            >
                                <div class="flex items-center gap-1.5">
                                    <Wallet class="size-3.5 shrink-0 text-amber-600" />
                                    <span class="font-medium text-amber-800 dark:text-amber-300"> Customer: {{ customer.name }} </span>
                                </div>
                                <div class="font-mono text-[11px]">
                                    <span class="text-muted-foreground">Available Credit: </span>
                                    <strong
                                        :class="
                                            customer.creditLimit - customer.currentBalance >= (Number(item.amount) || 0)
                                                ? 'text-emerald-600'
                                                : 'text-rose-600'
                                        "
                                    >
                                        {{ formatCurrency(customer.creditLimit - customer.currentBalance) }}
                                    </strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Live Balance & Change Strip -->
                <div class="grid grid-cols-2 gap-3 rounded-xl border border-border/80 bg-muted/40 p-3.5 text-xs">
                    <div>
                        <span class="text-muted-foreground">Remaining to Pay:</span>
                        <div :class="['font-mono text-base font-bold', remainingToPay > 0 ? 'text-amber-600' : 'text-emerald-600']">
                            {{ formatCurrency(remainingToPay) }}
                        </div>
                    </div>
                    <div class="text-right">
                        <span class="text-muted-foreground">Change to Return:</span>
                        <div class="font-mono text-base font-bold text-primary">
                            {{ formatCurrency(changeToReturn) }}
                        </div>
                    </div>
                </div>
            </div>

            <DialogFooter class="flex items-center gap-2 border-t border-border/70 bg-muted/30 px-6 py-3.5 sm:justify-between">
                <Button variant="ghost" size="sm" :disabled="isConfirming" @click="isC2bBusy ? cancelC2bWait() : emit('update:open', false)">
                    {{ isC2bBusy ? 'Stop waiting' : 'Cancel (C)' }}
                </Button>

                <Button
                    size="sm"
                    class="h-9 gap-2 bg-primary px-6 text-xs font-bold"
                    :disabled="!isPaymentComplete || isConfirming || isC2bBusy"
                    @click="handleConfirmPayment"
                >
                    <Loader2 v-if="isConfirming" class="size-3.5 animate-spin" />
                    <span>
                        {{ isConfirming ? 'Processing…' : isC2bBusy ? 'Waiting for M-Pesa confirmation…' : 'Complete &amp; Print Receipt (P / F12)' }}
                    </span>
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <!-- M-Pesa STK Push Modal (Demo Simulation + Live Daraja) -->
    <Dialog :open="stkModalOpen" @update:open="(v) => (stkModalOpen = v)">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2 text-base font-bold">
                    <Smartphone class="size-4 text-emerald-600" />
                    <span>M-Pesa STK Push</span>
                    <Badge variant="outline" class="ml-auto mr-6 font-mono text-[10px]">
                        <span v-if="stkStatus === 'sending'">Sending…</span>
                        <span v-else-if="stkStatus === 'waiting'">Awaiting PIN</span>
                        <span v-else-if="stkStatus === 'confirmed'">Confirmed</span>
                        <span v-else-if="stkStatus === 'failed'">Failed</span>
                        <span v-else>Ready</span>
                    </Badge>
                </DialogTitle>
                <DialogDescription>
                    {{ isDemo ? 'Demo Simulator' : 'Safaricom Daraja' }} • Target:
                    <strong class="font-mono text-foreground">{{ stkTargetPhone }}</strong>
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-4 py-1 text-xs">
                <!-- Merchant & Amount Info Card -->
                <div class="space-y-1 rounded-lg border border-border/80 bg-muted/40 p-3 text-center">
                    <p class="text-[11px] text-muted-foreground">
                        Pay Merchant / Till: <strong class="text-foreground">{{ currentTenant.name }}</strong>
                    </p>
                    <p class="pt-0.5 font-mono text-2xl font-black text-primary">
                        {{ formatCurrency(stkAmount) }}
                    </p>
                </div>

                <!-- Sending -->
                <div v-if="stkStatus === 'sending'" class="space-y-2 py-4 text-center">
                    <Loader2 class="mx-auto size-6 animate-spin text-primary" />
                    <p class="text-xs font-medium text-foreground">Contacting Safaricom Daraja gateway…</p>
                </div>

                <!-- Waiting PIN / Customer Payment (Automatic Capture Active) -->
                <div v-else-if="stkStatus === 'waiting'" class="space-y-3 py-2 text-center">
                    <div class="flex items-center justify-center gap-2">
                        <Badge variant="outline" class="bg-muted px-2.5 py-1 font-mono text-xs font-bold">
                            {{ formatCurrency(stkAmount) }}
                        </Badge>
                        <Badge
                            variant="outline"
                            class="flex items-center gap-1.5 border-emerald-500/30 bg-emerald-500/10 px-2.5 py-1 font-mono text-xs font-bold text-emerald-700 dark:text-emerald-300"
                        >
                            <span class="size-1.5 animate-pulse rounded-full bg-emerald-500"></span>
                            <span>{{ formatCountdown(stkCountdown) }}</span>
                        </Badge>
                    </div>

                    <div class="space-y-1 rounded-lg border border-border/80 bg-muted/40 p-3 text-left">
                        <div class="flex items-center gap-1.5 font-bold text-foreground">
                            <span class="size-2 animate-pulse rounded-full bg-emerald-600"></span>
                            <span>Automatic Status Capture Active</span>
                        </div>
                        <p class="text-[11px] leading-relaxed text-muted-foreground">
                            STK prompt sent to <span class="font-mono font-bold text-foreground">{{ stkTargetPhone }}</span
                            >. Awaiting customer PIN on phone. Payment status and receipt code will capture automatically.
                        </p>
                    </div>
                </div>

                <!-- Confirmed -->
                <div v-else-if="stkStatus === 'confirmed'" class="space-y-2 py-3 text-center">
                    <CheckCircle2 class="mx-auto size-8 text-emerald-600" />
                    <p class="text-sm font-bold text-emerald-700 dark:text-emerald-400">Payment Confirmed!</p>
                </div>

                <!-- Failed -->
                <div v-else-if="stkStatus === 'failed'" class="space-y-2 py-2 text-center">
                    <AlertCircle class="mx-auto size-8 text-destructive" />
                    <p class="text-xs font-bold text-destructive">STK Push Not Sent / Failed</p>
                    <div
                        v-if="stkErrorMessage"
                        class="space-y-1 rounded-lg border border-destructive/20 bg-destructive/10 p-2.5 text-left text-[11px]"
                    >
                        <p class="font-bold text-destructive">Daraja Response:</p>
                        <p class="font-mono text-[10px] leading-relaxed text-destructive">{{ stkErrorMessage }}</p>
                    </div>
                </div>
            </div>

            <DialogFooter class="gap-2">
                <!-- Failed State Options -->
                <template v-if="stkStatus === 'failed'">
                    <Button
                        v-if="isDemo"
                        type="button"
                        variant="default"
                        size="sm"
                        class="gap-1.5 bg-emerald-600 text-white hover:bg-emerald-700"
                        @click="startMpesaStk(stkMode, stkSplitIndex, true)"
                    >
                        <Sparkles class="size-3.5" />
                        <span>Run Demo Simulation</span>
                    </Button>
                    <Button type="button" variant="outline" size="sm" @click="startMpesaStk(stkMode, stkSplitIndex, false)"> Retry Push </Button>
                    <Button type="button" variant="ghost" size="sm" @click="cancelMpesaStk"> Dismiss </Button>
                </template>

                <!-- Waiting State Button -->
                <template v-else-if="stkStatus === 'waiting'">
                    <Button type="button" variant="outline" size="sm" class="text-destructive hover:text-destructive" @click="cancelMpesaStk">
                        Cancel Prompt (C)
                    </Button>
                </template>

                <Button v-else-if="stkStatus === 'sending'" type="button" variant="outline" size="sm" @click="cancelMpesaStk"> Cancel (C) </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
