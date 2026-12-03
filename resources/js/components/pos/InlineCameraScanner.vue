<script setup lang="ts">
import { Check } from 'lucide-vue-next';
import { nextTick, onUnmounted, ref, watch } from 'vue';

const props = defineProps<{ open: boolean }>();

const emit = defineEmits<{
    (e: 'update:open', val: boolean): void;
    (e: 'scan', barcode: string): void;
}>();

const videoRef = ref<HTMLVideoElement | null>(null);
const stream = ref<MediaStream | null>(null);
const cameraActive = ref(false);
const lastScanned = ref<string | null>(null);
const isScanning = ref(false);

let scanInterval: any = null;
let barcodeDetector: any = null;

const playBeep = () => {
    try {
        const ctx = new (window.AudioContext || (window as any).webkitAudioContext)();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = 'sine';
        osc.frequency.setValueAtTime(1760, ctx.currentTime);
        gain.gain.setValueAtTime(0.2, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.12);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + 0.12);
    } catch {}
};

const handleBarcodeDetected = (code: string) => {
    if (!code || isScanning.value) return;
    isScanning.value = true;
    lastScanned.value = code;
    playBeep();
    if (navigator.vibrate)
        try {
            navigator.vibrate([70]);
        } catch {}
    emit('scan', code);
    setTimeout(() => {
        isScanning.value = false;
    }, 1200);
};

const startBarcodeLoop = () => {
    const BarcodeDetectorClass = (window as any).BarcodeDetector;
    if (!BarcodeDetectorClass) return;
    barcodeDetector = new BarcodeDetectorClass({
        formats: ['ean_13', 'ean_8', 'code_128', 'code_39', 'qr_code', 'upc_a', 'upc_e'],
    });
    scanInterval = setInterval(async () => {
        if (!videoRef.value || !cameraActive.value) return;
        try {
            const barcodes = await barcodeDetector.detect(videoRef.value);
            if (barcodes?.length > 0) {
                const code = barcodes[0].rawValue?.trim();
                if (code) handleBarcodeDetected(code);
            }
        } catch {}
    }, 350);
};

const stopCamera = () => {
    if (scanInterval) {
        clearInterval(scanInterval);
        scanInterval = null;
    }
    if (stream.value) {
        stream.value.getTracks().forEach((t) => t.stop());
        stream.value = null;
    }
    cameraActive.value = false;
};

const startCamera = async () => {
    if (!navigator.mediaDevices?.getUserMedia) return;
    try {
        stopCamera();
        const mediaStream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 720 } },
            audio: false,
        });
        stream.value = mediaStream;
        await nextTick();
        if (videoRef.value) {
            videoRef.value.srcObject = mediaStream;
            await videoRef.value.play();
            cameraActive.value = true;
            startBarcodeLoop();
        }
    } catch {}
};

watch(
    () => props.open,
    (val) => {
        if (val) nextTick(() => startCamera());
        else stopCamera();
    },
    { immediate: true },
);

onUnmounted(() => stopCamera());
</script>

<template>
    <!-- Full-width compact scanner — mobile only, fully theme-aware -->
    <div
        v-if="open"
        class="w-full overflow-hidden rounded-lg border border-border bg-zinc-950 shadow-sm lg:hidden"
        style="height: 130px; position: relative"
    >
        <!-- Live camera feed — black letterbox behind video is intentional for contrast -->
        <video ref="videoRef" autoplay muted playsinline class="h-full w-full object-cover" style="background: hsl(var(--card))" />

        <!-- Theme-aware top/bottom gradient vignette -->
        <div class="pointer-events-none absolute inset-0 bg-gradient-to-b from-black/30 via-transparent to-black/40" />

        <!-- Corner-bracket aim overlay — uses --primary colour so it matches the theme -->
        <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
            <div class="relative h-16 w-52">
                <div class="absolute left-0 top-0 h-4 w-4 rounded-tl border-l-2 border-t-2 border-primary/80"></div>
                <div class="absolute right-0 top-0 h-4 w-4 rounded-tr border-r-2 border-t-2 border-primary/80"></div>
                <div class="absolute bottom-0 left-0 h-4 w-4 rounded-bl border-b-2 border-l-2 border-primary/80"></div>
                <div class="absolute bottom-0 right-0 h-4 w-4 rounded-br border-b-2 border-r-2 border-primary/80"></div>
                <!-- Animated laser line using --primary -->
                <div
                    class="animate-laser-scan absolute left-0 right-0 h-px bg-gradient-to-r from-transparent via-primary to-transparent opacity-90"
                ></div>
            </div>
        </div>

        <!-- Hint label — uses theme muted tokens -->
        <div class="pointer-events-none absolute bottom-1.5 left-1/2 -translate-x-1/2">
            <span
                class="whitespace-nowrap rounded-full border border-primary/30 bg-black/60 px-2.5 py-0.5 text-[10px] font-medium tracking-wide text-primary/80 backdrop-blur-sm"
            >
                Align barcode within frame
            </span>
        </div>

        <!-- Scan success flash — primary colour badge -->
        <div v-if="isScanning" class="absolute inset-0 z-10 flex items-center justify-center bg-primary/15 backdrop-blur-[1px]">
            <div
                class="flex animate-bounce items-center gap-1.5 rounded-full bg-primary px-3 py-1 text-xs font-bold text-primary-foreground shadow-xl"
            >
                <Check class="size-3.5" />
                <span class="max-w-[240px] truncate font-mono">{{ lastScanned }}</span>
            </div>
        </div>
    </div>
</template>

<style scoped>
@keyframes laserScan {
    0% {
        top: 8%;
    }
    50% {
        top: 85%;
    }
    100% {
        top: 8%;
    }
}
.animate-laser-scan {
    animation: laserScan 1.6s ease-in-out infinite;
}
</style>
