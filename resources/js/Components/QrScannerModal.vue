<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import {
    X,
    Camera,
    Upload,
    QrCode,
    AlertCircle,
    ArrowRight,
    RefreshCw,
} from 'lucide-vue-next';

const props = defineProps({
    show: { type: Boolean, default: false },
});

const emit = defineEmits(['close']);

const videoRef = ref(null);
const canvasRef = ref(null);
const fileInputRef = ref(null);

const cameraState = ref('idle'); // idle | starting | active | error
const cameraError = ref('');
const detectedCode = ref('');
const manualCode = ref('');
const manualError = ref('');

let mediaStream = null;
let rafId = null;
let jsQrDecoder = null;

const loadJsQr = async () => {
    if (!jsQrDecoder) {
        const mod = await import('jsqr');
        jsQrDecoder = mod.default || mod;
    }
    return jsQrDecoder;
};

const extractQrCode = (rawText) => {
    if (!rawText) return null;
    const text = String(rawText).trim();

    // Match URL patterns like /q/KK-XXXXXX or /activate/KK-XXXXXX
    const urlMatch = text.match(/\/(?:q|activate)\/([A-Za-z0-9-]{4,32})/i);
    if (urlMatch && urlMatch[1]) {
        return urlMatch[1].toUpperCase();
    }

    // Match direct KK-XXXXXX code
    const directMatch = text.match(/\b(KK-[A-Za-z0-9]{4,16})\b/i);
    if (directMatch && directMatch[1]) {
        return directMatch[1].toUpperCase();
    }

    return null;
};

const navigateToCard = (code) => {
    const clean = code.trim().toUpperCase();
    if (!clean) return;
    detectedCode.value = clean;
    stopCamera();
    window.location.href = `/q/${encodeURIComponent(clean)}`;
};

const stopCamera = () => {
    if (rafId) {
        cancelAnimationFrame(rafId);
        rafId = null;
    }
    if (mediaStream) {
        mediaStream.getTracks().forEach((track) => track.stop());
        mediaStream = null;
    }
    if (videoRef.value) {
        videoRef.value.srcObject = null;
    }
    if (cameraState.value === 'active' || cameraState.value === 'starting') {
        cameraState.value = 'idle';
    }
};

const scanLoop = () => {
    const video = videoRef.value;
    const canvas = canvasRef.value;

    if (!video || !canvas || cameraState.value !== 'active') {
        return;
    }

    if (video.readyState === video.HAVE_ENOUGH_DATA && video.videoWidth > 0 && jsQrDecoder) {
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        if (ctx) {
            ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
            const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
            const decoded = jsQrDecoder(imageData.data, imageData.width, imageData.height, {
                inversionAttempts: 'dontInvert',
            });

            if (decoded && decoded.data) {
                const code = extractQrCode(decoded.data);
                if (code) {
                    navigateToCard(code);
                    return;
                }
            }
        }
    }

    rafId = requestAnimationFrame(scanLoop);
};

const startCamera = async () => {
    stopCamera();
    cameraError.value = '';
    detectedCode.value = '';

    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        cameraState.value = 'error';
        cameraError.value =
            'Browser tidak mendukung akses kamera langsung (atau akses butuh HTTPS). Gunakan unggah foto QR atau ketik kode di bawah.';
        return;
    }

    cameraState.value = 'starting';

    try {
        await loadJsQr();
        mediaStream = await navigator.mediaDevices.getUserMedia({
            video: {
                facingMode: { ideal: 'environment' },
                width: { ideal: 1280 },
                height: { ideal: 720 },
            },
            audio: false,
        });

        await nextTick();
        if (videoRef.value) {
            videoRef.value.srcObject = mediaStream;
            await videoRef.value.play();
            cameraState.value = 'active';
            rafId = requestAnimationFrame(scanLoop);
        }
    } catch {
        cameraState.value = 'error';
        cameraError.value =
            'Kamera tidak dapat diakses. Izinkan akses kamera di browser, atau unggah foto QR / ketik kode KK-XXXXXX di bawah.';
    }
};

const handleImageUpload = async (event) => {
    const file = event.target.files?.[0];
    if (!file) return;
    manualError.value = '';

    const decoder = await loadJsQr();
    const reader = new FileReader();
    reader.onload = () => {
        const img = new Image();
        img.onload = () => {
            const canvas = canvasRef.value || document.createElement('canvas');
            canvas.width = img.width;
            canvas.height = img.height;
            const ctx = canvas.getContext('2d', { willReadFrequently: true });
            if (!ctx) return;
            ctx.drawImage(img, 0, 0);
            const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
            const decoded = decoder(imageData.data, imageData.width, imageData.height);

            if (decoded && decoded.data) {
                const code = extractQrCode(decoded.data);
                if (code) {
                    navigateToCard(code);
                    return;
                }
            }
            manualError.value = 'QR Smart Card Keluh Kesah tidak terbaca pada gambar tersebut. Coba foto lebih jelas.';
        };
        img.src = String(reader.result || '');
    };
    reader.readAsDataURL(file);
    event.target.value = '';
};

const submitManual = () => {
    manualError.value = '';
    const extracted = extractQrCode(manualCode.value) || manualCode.value.trim().toUpperCase();
    if (!extracted || extracted.length < 4) {
        manualError.value = 'Masukkan kode Smart QR (contoh: KK-M5GWLH).';
        return;
    }
    navigateToCard(extracted);
};

const closeModal = () => {
    stopCamera();
    emit('close');
};

watch(
    () => props.show,
    (isOpen) => {
        if (isOpen) {
            manualCode.value = '';
            manualError.value = '';
            startCamera();
        } else {
            stopCamera();
        }
    },
);

onBeforeUnmount(() => {
    stopCamera();
});
</script>

<template>
    <div
        v-if="show"
        class="fixed inset-0 z-50 flex items-end justify-center bg-stone-950/70 p-0 backdrop-blur-xs sm:items-center sm:p-4"
        @click.self="closeModal"
    >
        <div
            class="max-h-[92vh] w-full max-w-md overflow-y-auto rounded-t-3xl border border-stone-200 bg-white p-5 shadow-2xl sm:rounded-3xl sm:p-6"
        >
            <!-- Header -->
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-700 text-white">
                        <QrCode class="h-5 w-5" />
                    </div>
                    <div>
                        <h3 class="text-base font-extrabold text-stone-950">Scan Barcode / QR Aktivasi</h3>
                        <p class="text-xs text-stone-500">
                            Arahkan kamera ke kartu QR fisik yang dibawa ke customer.
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    @click="closeModal"
                    class="rounded-lg p-1.5 text-stone-400 hover:bg-stone-100 hover:text-stone-700"
                    aria-label="Tutup scanner"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <!-- Camera Viewport -->
            <div class="relative mt-4 aspect-square w-full overflow-hidden rounded-2xl bg-stone-950">
                <video
                    ref="videoRef"
                    playsinline
                    muted
                    class="h-full w-full object-cover"
                    :class="cameraState === 'active' ? 'opacity-100' : 'opacity-0'"
                />
                <canvas ref="canvasRef" class="hidden" />

                <!-- Viewfinder Overlay -->
                <div
                    v-if="cameraState === 'active'"
                    class="pointer-events-none absolute inset-0 flex items-center justify-center"
                >
                    <div class="h-56 w-56 rounded-2xl border-2 border-emerald-400 shadow-[0_0_0_9999px_rgba(0,0,0,0.45)]">
                        <div class="flex h-full items-end justify-center pb-3">
                            <span class="rounded-full bg-stone-950/75 px-3 py-1 text-[11px] font-semibold text-white">
                                Posisikan QR di dalam kotak
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Starting State -->
                <div
                    v-if="cameraState === 'starting'"
                    class="absolute inset-0 flex flex-col items-center justify-center gap-2 p-6 text-center text-white"
                >
                    <Camera class="h-8 w-8 animate-pulse text-emerald-400" />
                    <p class="text-xs font-semibold text-stone-200">Membuka kamera HP / perangkat...</p>
                </div>

                <!-- Detected State -->
                <div
                    v-if="detectedCode"
                    class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-emerald-950/90 p-6 text-center text-white"
                >
                    <QrCode class="h-10 w-10 text-emerald-400" />
                    <p class="font-mono text-base font-extrabold">{{ detectedCode }}</p>
                    <p class="text-xs text-emerald-200">Membuka halaman aktivasi...</p>
                </div>

                <!-- Error / Fallback State -->
                <div
                    v-if="cameraState === 'error'"
                    class="absolute inset-0 flex flex-col items-center justify-center gap-3 p-6 text-center"
                >
                    <AlertCircle class="h-8 w-8 text-amber-400" />
                    <p class="text-xs leading-relaxed text-stone-200">{{ cameraError }}</p>
                    <button
                        type="button"
                        @click="startCamera"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-white/15 px-3.5 py-2 text-xs font-bold text-white hover:bg-white/25"
                    >
                        <RefreshCw class="h-3.5 w-3.5" />
                        Coba Buka Kamera Lagi
                    </button>
                </div>
            </div>

            <!-- Upload Photo QR Fallback -->
            <div class="mt-3">
                <input
                    ref="fileInputRef"
                    type="file"
                    accept="image/*"
                    capture="environment"
                    class="hidden"
                    @change="handleImageUpload"
                />
                <button
                    type="button"
                    @click="fileInputRef?.click()"
                    class="inline-flex h-10 w-full items-center justify-center gap-2 rounded-xl border border-stone-200 bg-stone-50 px-3 text-xs font-bold text-stone-700 transition-colors hover:bg-stone-100"
                >
                    <Upload class="h-4 w-4 text-emerald-700" />
                    <span>Atau Ambil / Unggah Foto QR</span>
                </button>
            </div>

            <!-- Manual Code Fallback -->
            <form @submit.prevent="submitManual" class="mt-4 border-t border-stone-100 pt-4">
                <label class="mb-1.5 block text-[11px] font-bold tracking-wide text-stone-500 uppercase">
                    Atau Ketik Kode di Bawah Barcode
                </label>
                <div class="flex items-center gap-2">
                    <input
                        v-model="manualCode"
                        type="text"
                        placeholder="Contoh: KK-M5GWLH"
                        class="h-10 min-w-0 flex-1 rounded-xl border border-stone-200 bg-white px-3 font-mono text-xs font-bold text-stone-900 uppercase placeholder:font-sans placeholder:font-normal placeholder:normal-case placeholder:text-stone-400 focus:border-emerald-600 focus:outline-none"
                    />
                    <button
                        type="submit"
                        class="inline-flex h-10 shrink-0 items-center gap-1.5 rounded-xl bg-emerald-700 px-4 text-xs font-bold text-white hover:bg-emerald-800"
                    >
                        <span>Buka</span>
                        <ArrowRight class="h-3.5 w-3.5" />
                    </button>
                </div>
                <p v-if="manualError" class="mt-1.5 text-xs font-semibold text-rose-600">
                    {{ manualError }}
                </p>
            </form>
        </div>
    </div>
</template>
