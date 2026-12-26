<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import GoogleIcon from '@/Components/GoogleIcon.vue';
import { renderStandCardToPng, renderStandCardToPdf } from '@/Utils/standCardRenderer';
import {
    ArrowLeft,
    ArrowRight,
    Download,
    Printer,
    Copy,
    Check,
    ExternalLink,
    Pencil,
    Star,
    ScanLine,
    Smartphone,
    Palette,
    ImageDown,
    ImagePlus,
    Trash2,
    SlidersHorizontal,
    Lock,
    CreditCard,
    Sparkles,
    Clock,
    QrCode,
    FileDown,
    Truck,
    Package,
    CheckCircle2,
    Receipt,
    RefreshCw,
    Wifi,
    AlertTriangle,
    MessageCircle,
    Plus,
    ShieldCheck,
} from 'lucide-vue-next';

const props = defineProps({
    business: { type: Object, required: true },
    qrSvg: { type: String, required: true },
    qrSvgBranded: { type: String, required: true },
    pngAvailable: { type: Boolean, default: true },
    recentFeedbacks: { type: Array, default: () => [] },
    salesPlans: { type: Array, default: () => [] },
    paymentDriver: { type: String, default: 'manual' },
    dokuPaymentScope: { type: String, default: 'all' },
    paymentReturnState: { type: String, default: null },
    manualPayment: { type: Object, default: () => ({}) },
    latestOrder: { type: Object, default: null },
    physicalOrder: { type: Object, default: null },
});

const page = usePage();
const isStaff = computed(() => Boolean(page.props.auth?.user?.is_staff));
const isDemo = computed(() => Boolean(page.props.auth?.user?.is_demo));
const remainingQuota = computed(() => Number(page.props.auth?.user?.digital_qr_quota || 0));

const isOnboardingFlow = computed(
    () => !props.business.is_unlocked && !isStaff.value && !isDemo.value,
);

const shouldStartAtPaymentStep =
    ['return', 'pending', 'failed'].includes(props.paymentReturnState || '') ||
    props.latestOrder?.status === 'waiting_verification' ||
    Boolean(props.latestOrder?.payment_url) ||
    Boolean(page.props.flash?.error);

const onboardingStep = ref(shouldStartAtPaymentStep ? 2 : 1);

const goToOnboardingStep = (step) => {
    onboardingStep.value = step;
    window.scrollTo({ top: 0, behavior: 'smooth' });
};

const formatRupiah = (amount) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));

const defaultPlanCode = () => {
    const validCodes = (props.salesPlans || []).map((p) => p.code);
    if (props.latestOrder?.plan_code && validCodes.includes(props.latestOrder.plan_code)) {
        return props.latestOrder.plan_code;
    }
    return props.salesPlans?.[0]?.code || 'digital_pdf';
};

const checkoutForm = useForm({
    plan_code: defaultPlanCode(),
    shipping_name: props.latestOrder?.shipping_name || page.props.auth?.user?.name || '',
    shipping_phone: props.latestOrder?.shipping_phone || page.props.auth?.user?.phone || props.business.phone || '',
    shipping_address: props.latestOrder?.shipping_address || props.business.address || '',
    shipping_city: props.latestOrder?.shipping_city || '',
    shipping_postal_code: props.latestOrder?.shipping_postal_code || '',
    shipping_notes: props.latestOrder?.shipping_notes || '',
});

const selectedPlanObj = computed(() =>
    (props.salesPlans || []).find((p) => p.code === checkoutForm.plan_code) || null,
);
const isPhysicalSelected = computed(
    () => selectedPlanObj.value?.fulfillment_type === 'physical_nfc',
);
const cheapestPhysicalPlan = computed(() => {
    const physicals = (props.salesPlans || []).filter((p) => p.fulfillment_type === 'physical_nfc');
    if (!physicals.length) return null;
    return [...physicals].sort((a, b) => Number(a.price || 0) - Number(b.price || 0))[0];
});
const showPhysicalUpsellForm = ref(false);

const openPhysicalUpsell = () => {
    if (cheapestPhysicalPlan.value) {
        checkoutForm.plan_code = cheapestPhysicalPlan.value.code;
    }
    showPhysicalUpsellForm.value = true;
};

watch(showPhysicalUpsellForm, (open) => {
    if (open && !isPhysicalSelected.value && cheapestPhysicalPlan.value) {
        checkoutForm.plan_code = cheapestPhysicalPlan.value.code;
    }
});

const manualConfirmForm = useForm({
    payment_proof_note: props.latestOrder?.payment_proof_note || '',
    payment_proof: null,
});

const proofPreviewUrl = ref(null);

const handleManualProofChange = (event) => {
    const file = event.target?.files?.[0] || null;
    manualConfirmForm.payment_proof = file;

    if (proofPreviewUrl.value) {
        URL.revokeObjectURL(proofPreviewUrl.value);
        proofPreviewUrl.value = null;
    }

    if (file) {
        proofPreviewUrl.value = URL.createObjectURL(file);
    }
};

const exitingDemo = ref(false);
const activatingQuota = ref(false);
const checkingPayment = ref(false);
const copiedResi = ref(false);

// Auto-polling DOKU status right after returning from DOKU Checkout page
const autoPolling = ref(false);
const pollAttempts = ref(0);
const pollStatusMessage = ref('');
const maxPollAttempts = 15;
let pollTimer = null;

const stopAutoPolling = () => {
    autoPolling.value = false;
    if (pollTimer) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
};

const runStatusPollOnce = async () => {
    if (!props.latestOrder || props.latestOrder.status === 'paid') {
        stopAutoPolling();
        return;
    }
    pollAttempts.value += 1;
    try {
        const res = await fetch(`/orders/${props.latestOrder.id}/status-json`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });
        if (!res.ok) {
            if (pollAttempts.value >= maxPollAttempts) {
                stopAutoPolling();
            }
            return;
        }
        const data = await res.json();
        pollStatusMessage.value = data.message || '';
        if (data.is_paid) {
            stopAutoPolling();
            router.visit(
                data.redirect_url ||
                    `/businesses/${props.business.id}/qr?payment=success&order=${encodeURIComponent(props.latestOrder.order_number)}`,
            );
            return;
        }
    } catch {
        // Ignore transient network errors and retry on next interval
    }

    if (pollAttempts.value >= maxPollAttempts) {
        stopAutoPolling();
    }
};

onMounted(() => {
    const shouldAutoPoll =
        !isDemo.value &&
        props.latestOrder &&
        props.latestOrder.status !== 'paid' &&
        props.latestOrder.payment_method === 'doku' &&
        (props.paymentReturnState === 'return' || props.paymentReturnState === 'pending');

    if (shouldAutoPoll) {
        autoPolling.value = true;
        pollStatusMessage.value = 'Menunggu konfirmasi pembayaran...';
        runStatusPollOnce();
        pollTimer = setInterval(runStatusPollOnce, 4000);
    }
});

onUnmounted(() => {
    stopAutoPolling();
});

const whatsappAdminUrl = (orderNumber = '') => {
    const raw = String(props.manualPayment?.whatsapp_admin || '').replace(/\D+/g, '');
    if (!raw) return null;
    const brand = page.props.site?.brand_name || page.props.appName || 'Admin';
    const msg = orderNumber
        ? `Halo Admin ${brand}, saya ingin menanyakan pesanan ${orderNumber} untuk usaha "${props.business.name}".`
        : `Halo Admin ${brand}, saya butuh bantuan untuk usaha "${props.business.name}".`;
    return `https://wa.me/${raw}?text=${encodeURIComponent(msg)}`;
};

const activePaidOrder = computed(() => {
    if (props.physicalOrder?.status === 'paid') return props.physicalOrder;
    if (props.latestOrder?.status === 'paid') return props.latestOrder;
    return null;
});

const pdfLayout = ref('a4_2up');
const exportingPdf = ref(false);

const pdfLayouts = [
    { id: 'a4_2up', label: '2× A6 (1 Lembar A4)', desc: 'Hemat kertas, siap potong & tempel' },
    { id: 'a4_4up', label: '4× Stiker (1 Lembar A4)', desc: 'Cocok tempel di meja, kasir & kaca' },
    { id: 'a5_single', label: '1× Poster A5', desc: 'Ukuran besar untuk kasir / dinding' },
];

const scrollToCheckout = () => {
    if (isOnboardingFlow.value) {
        goToOnboardingStep(2);
        return;
    }
    const el = document.getElementById('checkout-section');
    if (el) {
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
};

const scrollToPdfSection = () => {
    const el = document.getElementById('pdf-download-section');
    if (el) {
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
};

const exitDemoToRegister = () => {
    if (exitingDemo.value) return;
    exitingDemo.value = true;
    router.post(
        '/demo/exit-to-register',
        {},
        {
            onFinish: () => {
                exitingDemo.value = false;
            },
        },
    );
};

const submitCheckout = () => {
    if (isDemo.value) {
        exitDemoToRegister();
        return;
    }
    checkoutForm.post(`/businesses/${props.business.id}/checkout`, {
        preserveScroll: true,
    });
};

const activateWithQuota = () => {
    if (isDemo.value || activatingQuota.value) return;
    activatingQuota.value = true;
    router.post(
        `/businesses/${props.business.id}/activate-with-quota`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                activatingQuota.value = false;
            },
        },
    );
};

const checkOrderStatus = () => {
    if (!props.latestOrder || checkingPayment.value) return;
    checkingPayment.value = true;
    router.post(
        `/orders/${props.latestOrder.id}/check-status`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                checkingPayment.value = false;
            },
        },
    );
};

const submitManualConfirm = () => {
    if (!props.latestOrder) return;
    manualConfirmForm.post(`/orders/${props.latestOrder.id}/confirm-manual`, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            manualConfirmForm.payment_proof = null;
            if (proofPreviewUrl.value) {
                URL.revokeObjectURL(proofPreviewUrl.value);
                proofPreviewUrl.value = null;
            }
        },
    });
};

const copyResi = async () => {
    if (!props.physicalOrder?.shipping_tracking_number) return;
    try {
        await navigator.clipboard.writeText(props.physicalOrder.shipping_tracking_number);
        copiedResi.value = true;
        setTimeout(() => {
            copiedResi.value = false;
        }, 1800);
    } catch {
        // Ignore clipboard errors
    }
};

const fulfillmentStepIndex = computed(() => {
    const st = props.physicalOrder?.fulfillment_status;
    if (st === 'delivered') return 3;
    if (st === 'shipped') return 2;
    if (st === 'printing_and_nfc') return 1;
    return 0;
});

const templates = [
    {
        id: 'google',
        name: 'Google Classic',
        desc: 'Putih bersih + garis 4 warna',
        swatchBg: '#FFFFFF',
        swatchAccent: '#4285F4',
    },
    {
        id: 'minimal',
        name: 'Minimalis',
        desc: 'Modern ala akrilik cafe',
        swatchBg: '#FAFAF9',
        swatchAccent: '#1C1917',
    },
    {
        id: 'dark',
        name: 'Dark Elegan',
        desc: 'Hitam mewah aksen emas',
        swatchBg: '#111113',
        swatchAccent: '#FBBF24',
    },
    {
        id: 'brand',
        name: 'Brand Full',
        desc: 'Header warna brand usaha',
        swatchBg: props.business.brand_color || '#0F766E',
        swatchAccent: '#FFFFFF',
    },
];

const overlayLevels = [
    { label: '0%', value: 0 },
    { label: '30%', value: 0.3 },
    { label: '55%', value: 0.55 },
    { label: '75%', value: 0.75 },
];

const localBackgroundPreview = ref(null);
const activeBackgroundUrl = computed(
    () => localBackgroundPreview.value || props.business.background_url || null,
);

const selectedTemplate = ref(props.business.background_url ? 'custom' : 'google');
const overlayTheme = ref('dark'); // 'dark' | 'light'
const overlayOpacity = ref(0.55);

const qrColorMode = ref('dark'); // 'dark' | 'brand'
const headline = ref('Beri Kami Ulasan di Google');
const ctaTitle = ref('Scan QR dengan Kamera HP Anda');
const ctaSubtitle = ref('Ulasan jujur Anda sangat berarti untuk meningkatkan kualitas layanan kami.');
const showUrl = ref(true);
const showTextEditor = ref(false);

const copied = ref(false);
const exportingStand = ref(false);
const uploadingBg = ref(false);

watch(
    () => props.business.background_url,
    (newUrl) => {
        if (newUrl) {
            localBackgroundPreview.value = null;
            selectedTemplate.value = 'custom';
        }
    },
);

const activeQrSvg = computed(() =>
    qrColorMode.value === 'brand' ? props.qrSvgBranded : props.qrSvg,
);

const cleanDisplayUrl = computed(() =>
    props.business.is_unlocked && props.business.public_review_url
        ? props.business.public_review_url.replace(/^https?:\/\//, '')
        : `${page.props.site?.domain_display || ''}/r/•••••• (terkunci)`,
);

const customOverlayStyle = computed(() => {
    const a = overlayOpacity.value;
    if (a <= 0) return {};
    if (overlayTheme.value === 'dark') {
        return {
            background: `linear-gradient(180deg, rgba(10,10,12,${Math.min(0.92, a + 0.12)}) 0%, rgba(10,10,12,${a}) 50%, rgba(10,10,12,${Math.min(0.92, a + 0.16)}) 100%)`,
        };
    }
    return {
        background: `linear-gradient(180deg, rgba(255,255,255,${Math.min(0.94, a + 0.14)}) 0%, rgba(255,255,255,${a}) 50%, rgba(255,255,255,${Math.min(0.94, a + 0.16)}) 100%)`,
    };
});

const downloadUrl = (format) =>
    `/businesses/${props.business.id}/qr/download?format=${format}&color=${qrColorMode.value}`;

const onBackgroundSelected = (event) => {
    const file = event.target.files?.[0];
    if (!file) return;

    localBackgroundPreview.value = URL.createObjectURL(file);
    selectedTemplate.value = 'custom';
    uploadingBg.value = true;

    router.post(
        `/businesses/${props.business.id}/background`,
        { background: file },
        {
            forceFormData: true,
            preserveScroll: true,
            onFinish: () => {
                uploadingBg.value = false;
                event.target.value = '';
            },
        },
    );
};

const removeBackground = () => {
    uploadingBg.value = true;
    router.post(
        `/businesses/${props.business.id}/background`,
        { remove_background: true },
        {
            preserveScroll: true,
            onSuccess: () => {
                localBackgroundPreview.value = null;
                if (selectedTemplate.value === 'custom') {
                    selectedTemplate.value = 'google';
                }
            },
            onFinish: () => {
                uploadingBg.value = false;
            },
        },
    );
};

const copyPublicUrl = async () => {
    if (!props.business.is_unlocked || !props.business.public_review_url) {
        scrollToCheckout();
        return;
    }
    try {
        await navigator.clipboard.writeText(props.business.public_review_url);
        copied.value = true;
        setTimeout(() => {
            copied.value = false;
        }, 1800);
    } catch {
        // Ignore clipboard errors
    }
};

const downloadStandPng = async () => {
    if (!props.business.is_unlocked) {
        scrollToCheckout();
        return;
    }
    if (exportingStand.value) return;
    exportingStand.value = true;

    try {
        const dataUrl = await renderStandCardToPng({
            template: selectedTemplate.value,
            business: props.business,
            qrSvg: activeQrSvg.value,
            qrColorHex: qrColorMode.value === 'brand' ? props.business.brand_color : '#1C1917',
            backgroundUrl: activeBackgroundUrl.value,
            overlayTheme: overlayTheme.value,
            overlayOpacity: overlayOpacity.value,
            headline: headline.value,
            ctaTitle: ctaTitle.value,
            ctaSubtitle: ctaSubtitle.value,
            showUrl: showUrl.value,
        });

        const link = document.createElement('a');
        link.href = dataUrl;
        link.download = `stand-qr-${props.business.slug}-${selectedTemplate.value}.png`;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    } finally {
        exportingStand.value = false;
    }
};

const downloadStandPdf = async () => {
    if (!props.business.is_unlocked) {
        scrollToCheckout();
        return;
    }
    if (exportingPdf.value) return;
    exportingPdf.value = true;

    try {
        const pdfBlob = await renderStandCardToPdf(
            {
                template: selectedTemplate.value,
                business: props.business,
                qrSvg: activeQrSvg.value,
                qrColorHex: qrColorMode.value === 'brand' ? props.business.brand_color : '#1C1917',
                backgroundUrl: activeBackgroundUrl.value,
                overlayTheme: overlayTheme.value,
                overlayOpacity: overlayOpacity.value,
                headline: headline.value,
                ctaTitle: ctaTitle.value,
                ctaSubtitle: ctaSubtitle.value,
                showUrl: showUrl.value,
            },
            pdfLayout.value,
        );

        const url = URL.createObjectURL(pdfBlob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `keluhkesah-print-${props.business.slug}-${pdfLayout.value}.pdf`;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        setTimeout(() => URL.revokeObjectURL(url), 4000);
    } finally {
        exportingPdf.value = false;
    }
};

const printStand = () => {
    if (!props.business.is_unlocked) {
        scrollToCheckout();
        return;
    }
    window.print();
};
</script>

<template>
    <Head :title="`QR & Stand — ${business.name}`" />

    <AppLayout>
        <!-- Header Bar (hidden on print) -->
        <div class="no-print mb-7 flex flex-wrap items-end justify-between gap-4">
            <div>
                <Link
                    :href="isStaff ? '/admin/businesses' : '/businesses'"
                    class="mb-2.5 inline-flex items-center gap-1.5 text-xs font-semibold text-stone-500 hover:text-stone-900"
                >
                    <ArrowLeft class="h-3.5 w-3.5" />
                    {{ isStaff ? 'Kembali ke Usaha Terinput' : 'Daftar Usaha' }}
                </Link>
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="text-2xl font-extrabold tracking-tight text-stone-950 sm:text-3xl">
                        {{ business.name }}
                    </h1>
                    <span
                        v-if="!business.is_unlocked"
                        class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-bold"
                        :class="
                            isDemo
                                ? 'bg-amber-100 text-amber-900'
                                : business.payment_status === 'pending_verification'
                                  ? 'bg-sky-50 text-sky-700'
                                  : 'bg-amber-100 text-amber-800'
                        "
                    >
                        <Lock class="h-3 w-3" />
                        {{
                            isDemo
                                ? 'Mode Demo (QR Terkunci)'
                                : business.payment_status === 'pending_verification'
                                  ? 'Menunggu Verifikasi'
                                  : 'Belum Diaktifkan'
                        }}
                    </span>
                    <span
                        v-else
                        class="rounded-full px-2.5 py-0.5 text-xs font-bold"
                        :class="
                            business.is_active
                                ? 'bg-emerald-50 text-emerald-700'
                                : 'bg-stone-200 text-stone-600'
                        "
                    >
                        {{ business.is_active ? 'Aktif' : 'Nonaktif' }}
                    </span>
                    <span
                        v-if="business.smart_qr_code"
                        class="inline-flex items-center gap-1 rounded-full bg-stone-900 px-2.5 py-0.5 font-mono text-[11px] font-bold text-white"
                    >
                        <QrCode class="h-3 w-3 text-emerald-400" />
                        {{ business.smart_qr_code }}
                    </span>
                </div>
                <p class="mt-1 text-sm text-stone-600">
                    Upload background foto/desain usaha Anda atau pilih template bawaan, lalu unduh kartu Stand PNG HD siap cetak.
                </p>
            </div>

            <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                <Link
                    :href="isStaff ? `/admin/businesses/${business.id}/edit` : `/businesses/${business.id}/edit`"
                    class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-xs font-semibold text-stone-700 hover:bg-stone-50 sm:flex-none"
                >
                    <Pencil class="h-3.5 w-3.5" />
                    Edit Usaha
                </Link>
                <a
                    :href="business.is_unlocked ? business.public_review_url : business.preview_review_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2 text-xs font-bold text-emerald-800 hover:bg-emerald-100 sm:flex-none"
                >
                    <Smartphone class="h-3.5 w-3.5 shrink-0" />
                    <span class="truncate">{{ business.is_unlocked ? 'Buka Halaman Review' : 'Preview Halaman Review' }}</span>
                    <ExternalLink class="h-3 w-3 shrink-0" />
                </a>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-8 lg:grid-cols-12">
            <!-- Left: Live Printable Tabletop QR Stand Preview -->
            <div class="lg:col-span-5" :class="{ 'no-print': !business.is_unlocked }">
                <div class="relative lg:sticky lg:top-24">
                    <!-- CUSTOM FULL-BLEED BACKGROUND TEMPLATE -->
                    <div
                        v-if="selectedTemplate === 'custom' && activeBackgroundUrl"
                        class="print-only-card relative mx-auto max-w-[390px] overflow-hidden rounded-[2rem] border border-stone-200 shadow-2xl shadow-stone-900/20"
                    >
                        <img
                            :src="activeBackgroundUrl"
                            alt="Background Stand"
                            class="absolute inset-0 h-full w-full object-cover"
                        />
                        <div class="absolute inset-0 transition-all" :style="customOverlayStyle" />

                        <div
                            class="relative z-10 px-5 pt-8 pb-7 text-center sm:px-7 sm:pt-9"
                            :class="overlayTheme === 'dark' ? 'text-white' : 'text-stone-950'"
                        >
                            <div
                                class="text-[11px] font-bold tracking-widest uppercase"
                                :style="{ color: overlayTheme === 'dark' ? '#FBBF24' : business.brand_color }"
                            >
                                {{ business.category }}
                            </div>
                            <h2
                                class="mt-1.5 text-2xl font-extrabold tracking-tight"
                                :class="overlayTheme === 'dark' ? 'drop-shadow-sm text-white' : 'text-stone-950'"
                            >
                                {{ business.name }}
                            </h2>

                            <div
                                class="mt-4 inline-flex items-center gap-2 rounded-full border px-4 py-2 text-xs font-bold backdrop-blur-sm"
                                :class="
                                    overlayTheme === 'dark'
                                        ? 'border-white/25 bg-white/15 text-white'
                                        : 'border-stone-900/10 bg-white/90 text-stone-900'
                                "
                            >
                                <GoogleIcon class="h-4 w-4 shrink-0" />
                                <span>{{ headline }}</span>
                            </div>

                            <div class="my-4 flex items-center justify-center gap-1.5">
                                <Star v-for="n in 5" :key="n" class="h-6 w-6 fill-amber-400 text-amber-400 drop-shadow-xs" />
                            </div>

                            <div class="mx-auto inline-flex items-center justify-center rounded-2xl bg-white p-3.5 shadow-xl sm:p-4">
                                <div class="h-44 w-44 sm:h-52 sm:w-52 [&>svg]:h-full [&>svg]:w-full" v-html="activeQrSvg" />
                            </div>

                            <p
                                class="mt-5 text-sm font-extrabold"
                                :class="overlayTheme === 'dark' ? 'text-white drop-shadow-xs' : 'text-stone-950'"
                            >
                                {{ ctaTitle }}
                            </p>
                            <p
                                class="mt-1 text-xs leading-relaxed"
                                :class="overlayTheme === 'dark' ? 'text-white/85' : 'text-stone-700'"
                            >
                                {{ ctaSubtitle }}
                            </p>

                            <div
                                v-if="showUrl"
                                class="mt-5 truncate border-t pt-3 font-mono text-[11px]"
                                :class="
                                    overlayTheme === 'dark'
                                        ? 'border-white/15 text-white/65'
                                        : 'border-stone-900/10 text-stone-600'
                                "
                            >
                                {{ cleanDisplayUrl }}
                            </div>
                        </div>
                    </div>

                    <!-- TEMPLATE 1: GOOGLE CLASSIC -->
                    <div
                        v-else-if="selectedTemplate === 'google'"
                        class="print-only-card mx-auto max-w-[390px] overflow-hidden rounded-[2rem] border border-stone-200 bg-white shadow-xl shadow-stone-900/8"
                    >
                        <div class="grid h-2.5 grid-cols-4">
                            <div class="bg-[#4285F4]" />
                            <div class="bg-[#EA4335]" />
                            <div class="bg-[#FBBC05]" />
                            <div class="bg-[#34A853]" />
                        </div>

                        <div class="px-5 pt-7 pb-7 text-center sm:px-7 sm:pt-8">
                            <div class="text-[11px] font-bold tracking-widest text-stone-400 uppercase">
                                {{ business.category }}
                            </div>
                            <h2 class="mt-1.5 text-2xl font-extrabold tracking-tight text-stone-950">
                                {{ business.name }}
                            </h2>

                            <div class="mt-4 inline-flex items-center gap-2 rounded-full border border-stone-200 bg-stone-50 px-4 py-2 text-xs font-bold text-stone-900">
                                <GoogleIcon class="h-4 w-4 shrink-0" />
                                <span>{{ headline }}</span>
                            </div>

                            <div class="my-4 flex items-center justify-center gap-1.5">
                                <Star v-for="n in 5" :key="n" class="h-6 w-6 fill-amber-400 text-amber-400" />
                            </div>

                            <div class="mx-auto inline-flex items-center justify-center rounded-2xl border-[3px] border-stone-900 bg-white p-3.5 shadow-xs sm:p-4">
                                <div class="h-44 w-44 sm:h-52 sm:w-52 [&>svg]:h-full [&>svg]:w-full" v-html="activeQrSvg" />
                            </div>

                            <p class="mt-5 text-sm font-extrabold text-stone-950">{{ ctaTitle }}</p>
                            <p class="mt-1 text-xs leading-relaxed text-stone-500">{{ ctaSubtitle }}</p>

                            <div
                                v-if="showUrl"
                                class="mt-5 truncate border-t border-stone-100 pt-3 font-mono text-[11px] text-stone-400"
                            >
                                {{ cleanDisplayUrl }}
                            </div>
                        </div>
                    </div>

                    <!-- TEMPLATE 2: MINIMALIS AKRILIK -->
                    <div
                        v-else-if="selectedTemplate === 'minimal'"
                        class="print-only-card mx-auto max-w-[390px] rounded-[2rem] border border-stone-200/90 bg-[#FAFAF9] p-3.5 shadow-xl shadow-stone-900/6 sm:p-4"
                    >
                        <div class="rounded-[1.5rem] border border-stone-200/80 bg-white px-5 py-7 text-center sm:px-6 sm:py-8">
                            <h2 class="text-2xl font-extrabold tracking-tight text-stone-900">
                                {{ business.name }}
                            </h2>
                            <p class="mt-1 text-xs font-medium text-stone-400">{{ business.category }}</p>

                            <div class="mx-auto my-4 h-px w-16 bg-stone-200" />

                            <div class="mb-4 flex items-center justify-center gap-1.5">
                                <Star v-for="n in 5" :key="n" class="h-5 w-5 fill-amber-400 text-amber-400" />
                            </div>

                            <div class="mx-auto inline-flex items-center justify-center rounded-2xl border-2 border-stone-200 bg-white p-3.5 sm:p-4">
                                <div class="h-44 w-44 sm:h-52 sm:w-52 [&>svg]:h-full [&>svg]:w-full" v-html="activeQrSvg" />
                            </div>

                            <div class="mt-5 inline-flex items-center justify-center gap-2 text-sm font-bold text-stone-900">
                                <GoogleIcon class="h-4 w-4 shrink-0" />
                                <span>{{ headline }}</span>
                            </div>
                            <p class="mt-1.5 text-xs leading-relaxed text-stone-500">{{ ctaSubtitle }}</p>

                            <div
                                v-if="showUrl"
                                class="mt-5 truncate pt-2 font-mono text-[11px] text-stone-400"
                            >
                                {{ cleanDisplayUrl }}
                            </div>
                        </div>
                    </div>

                    <!-- TEMPLATE 3: DARK ELEGAN -->
                    <div
                        v-else-if="selectedTemplate === 'dark'"
                        class="print-only-card mx-auto max-w-[390px] overflow-hidden rounded-[2rem] bg-[#111113] p-3.5 text-white shadow-2xl shadow-stone-950/30"
                    >
                        <div class="rounded-[1.5rem] border border-amber-400/30 px-5 py-7 text-center sm:px-6 sm:py-8">
                            <div class="text-[11px] font-bold tracking-widest text-amber-400 uppercase">
                                {{ business.category }}
                            </div>
                            <h2 class="mt-1.5 text-2xl font-extrabold tracking-tight text-white">
                                {{ business.name }}
                            </h2>

                            <div class="my-4 flex items-center justify-center gap-1.5">
                                <Star v-for="n in 5" :key="n" class="h-6 w-6 fill-amber-400 text-amber-400" />
                            </div>

                            <div class="mx-auto inline-flex items-center justify-center rounded-2xl border-[3px] border-amber-400 bg-white p-3.5 shadow-lg sm:p-4">
                                <div class="h-44 w-44 sm:h-52 sm:w-52 [&>svg]:h-full [&>svg]:w-full" v-html="activeQrSvg" />
                            </div>

                            <div class="mt-5 inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-4 py-1.5 text-xs font-bold text-white">
                                <GoogleIcon class="h-4 w-4 shrink-0" />
                                <span>{{ headline }}</span>
                            </div>

                            <p class="mt-3 text-sm font-bold text-stone-100">{{ ctaTitle }}</p>
                            <p class="mt-1 text-xs leading-relaxed text-stone-400">{{ ctaSubtitle }}</p>

                            <div
                                v-if="showUrl"
                                class="mt-5 truncate border-t border-white/10 pt-3 font-mono text-[11px] text-stone-500"
                            >
                                {{ cleanDisplayUrl }}
                            </div>
                        </div>
                    </div>

                    <!-- TEMPLATE 4: BRAND FULL -->
                    <div
                        v-else
                        class="print-only-card mx-auto max-w-[390px] overflow-hidden rounded-[2rem] border border-stone-200 bg-white shadow-xl shadow-stone-900/8"
                    >
                        <div
                            class="px-5 py-6 text-center text-white sm:px-6 sm:py-7"
                            :style="{ backgroundColor: business.brand_color }"
                        >
                            <div class="text-[11px] font-bold tracking-widest uppercase opacity-85">
                                {{ business.category }}
                            </div>
                            <h2 class="mt-1.5 text-2xl font-extrabold tracking-tight">
                                {{ business.name }}
                            </h2>
                        </div>

                        <div class="px-5 pt-6 pb-7 text-center sm:px-7">
                            <div class="inline-flex items-center gap-2 rounded-full border border-stone-200 bg-stone-50 px-3.5 py-1.5 text-xs font-bold text-stone-800">
                                <GoogleIcon class="h-4 w-4 shrink-0" />
                                <span>{{ headline }}</span>
                            </div>

                            <div class="my-4 flex items-center justify-center gap-1.5">
                                <Star v-for="n in 5" :key="n" class="h-6 w-6 fill-amber-400 text-amber-400" />
                            </div>

                            <div
                                class="mx-auto inline-flex items-center justify-center rounded-2xl border-[3px] bg-white p-3.5 shadow-xs sm:p-4"
                                :style="{ borderColor: qrColorMode === 'brand' ? business.brand_color : '#1C1917' }"
                            >
                                <div class="h-44 w-44 sm:h-52 sm:w-52 [&>svg]:h-full [&>svg]:w-full" v-html="activeQrSvg" />
                            </div>

                            <p class="mt-5 text-sm font-bold text-stone-900">{{ ctaTitle }}</p>
                            <p class="mt-1 text-xs leading-relaxed text-stone-500">{{ ctaSubtitle }}</p>

                            <div
                                v-if="showUrl"
                                class="mt-5 truncate border-t border-stone-100 pt-3 font-mono text-[11px] text-stone-400"
                            >
                                {{ cleanDisplayUrl }}
                            </div>
                        </div>
                    </div>

                    <!-- WATERMARK OVERLAY WHEN UNPAID OR DEMO -->
                    <div
                        v-if="!business.is_unlocked"
                        @click="scrollToCheckout"
                        class="pointer-events-auto absolute inset-0 z-30 mx-auto flex max-w-[390px] cursor-pointer flex-col items-center justify-center rounded-[2rem] bg-stone-950/35 backdrop-blur-[2px] transition hover:bg-stone-950/45"
                    >
                        <div class="-rotate-12 rounded-2xl border-2 border-amber-300 bg-stone-950/90 px-5 py-3 text-center shadow-2xl">
                            <div class="flex items-center justify-center gap-1.5 text-xs font-extrabold tracking-widest text-amber-300 uppercase">
                                <Lock class="h-3.5 w-3.5" />
                                {{ isDemo ? 'Mode Demo — QR Terkunci' : 'Preview — Belum Aktif' }}
                            </div>
                            <p class="mt-1 text-[11px] font-medium text-stone-200">
                                {{
                                    isDemo
                                        ? 'Buat akun permanen & pilih paket untuk aktifkan QR asli'
                                        : 'Klik untuk mengaktifkan QR & buka unduhan HD'
                                }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right: Guided 2-Step Onboarding (when unpaid) OR Full Workspace (when active) -->
            <div class="no-print space-y-6 lg:col-span-7">
                <!-- Clean 2-Step Progress Bar for Unpaid Customers -->
                <nav
                    v-if="isOnboardingFlow"
                    aria-label="Tahap aktivasi stand QR"
                    class="grid grid-cols-2 gap-2.5 rounded-2xl border border-stone-200/90 bg-white p-2 shadow-2xs"
                >
                    <button
                        type="button"
                        @click="onboardingStep = 1"
                        class="flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-left transition-all"
                        :class="
                            onboardingStep === 1
                                ? 'bg-[#26463B] text-white shadow-xs'
                                : 'bg-stone-50/80 text-stone-700 hover:bg-stone-100'
                        "
                    >
                        <span
                            class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full font-mono text-xs font-extrabold"
                            :class="
                                onboardingStep === 1
                                    ? 'bg-white/20 text-white'
                                    : 'bg-emerald-100 text-emerald-800'
                            "
                        >
                            1
                        </span>
                        <div class="min-w-0">
                            <div class="text-xs font-extrabold">Desain Stand QR</div>
                            <div
                                class="truncate text-[11px]"
                                :class="onboardingStep === 1 ? 'text-emerald-100' : 'text-stone-500'"
                            >
                                Pilih template &amp; background
                            </div>
                        </div>
                    </button>

                    <button
                        type="button"
                        @click="onboardingStep = 2"
                        class="flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-left transition-all"
                        :class="
                            onboardingStep === 2
                                ? 'bg-[#26463B] text-white shadow-xs'
                                : 'bg-stone-50/80 text-stone-700 hover:bg-stone-100'
                        "
                    >
                        <span
                            class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full font-mono text-xs font-extrabold"
                            :class="
                                onboardingStep === 2
                                    ? 'bg-white/20 text-white'
                                    : 'bg-stone-200 text-stone-700'
                            "
                        >
                            2
                        </span>
                        <div class="min-w-0">
                            <div class="text-xs font-extrabold">Pembayaran &amp; Aktifkan</div>
                            <div
                                class="truncate text-[11px]"
                                :class="onboardingStep === 2 ? 'text-emerald-100' : 'text-stone-500'"
                            >
                                Pilih paket &amp; buka unduhan
                            </div>
                        </div>
                    </button>
                </nav>

                <!-- After-Payment: Fresh Paid Confirmation Hub (right after DOKU/manual settlement) -->
                <section
                    v-if="paymentReturnState === 'success' && business.is_unlocked && !isStaff && activePaidOrder"
                    class="overflow-hidden rounded-2xl border border-[#26463B]/20 bg-[#26463B] p-5 text-[#F2EBE0] shadow-sm sm:p-6"
                >
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex items-start gap-3">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/15 text-[#F2EBE0]">
                                <CheckCircle2 class="h-5 w-5" />
                            </div>
                            <div>
                                <div class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-0.5 text-[11px] font-bold text-[#F2EBE0]">
                                    <ShieldCheck class="h-3 w-3" />
                                    Pembayaran Lunas • Terverifikasi
                                </div>
                                <h2 class="mt-1.5 text-lg font-extrabold tracking-tight text-white">
                                    QR &amp; Stand {{ business.name }} Siap Digunakan!
                                </h2>
                                <p class="mt-0.5 text-xs leading-relaxed text-[#F2EBE0]/85">
                                    Invoice <span class="font-mono font-bold text-white">{{ activePaidOrder.order_number }}</span>
                                    <span v-if="activePaidOrder.paid_at_human"> • {{ activePaidOrder.paid_at_human }}</span>.
                                    {{
                                        activePaidOrder.is_physical_nfc
                                            ? 'File PDF digital sudah bisa langsung diunduh, dan Stand Akrilik + NFC Anda sedang masuk antrean produksi.'
                                            : 'Semua file PDF siap cetak, PNG HD, dan link review Google kini terbuka permanen.'
                                    }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="mt-4 flex flex-wrap items-center gap-2.5">
                        <button
                            type="button"
                            @click="scrollToPdfSection"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-[#F2EBE0] px-4 py-2.5 text-xs font-extrabold text-[#26463B] shadow-xs transition hover:bg-white"
                        >
                            <FileDown class="h-3.5 w-3.5" />
                            Unduh PDF Siap Print
                        </button>
                        <Link
                            :href="`/orders/${activePaidOrder.id}/invoice`"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-white/25 bg-white/10 px-3.5 py-2.5 text-xs font-bold text-white transition hover:bg-white/20"
                        >
                            <Receipt class="h-3.5 w-3.5" />
                            Lihat / Cetak Invoice
                        </Link>
                        <Link
                            v-if="remainingQuota > 0"
                            href="/businesses/create"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-300/40 bg-emerald-500/20 px-3.5 py-2.5 text-xs font-bold text-white transition hover:bg-emerald-500/30"
                        >
                            <Plus class="h-3.5 w-3.5" />
                            Daftar Usaha Bonus ({{ remainingQuota }} Kuota)
                        </Link>
                    </div>
                </section>

                <!-- DOKU Return: Auto-Polling Pending Verification Banner -->
                <section
                    v-if="
                        !isDemo &&
                        latestOrder &&
                        latestOrder.status !== 'paid' &&
                        latestOrder.payment_method === 'doku' &&
                        (paymentReturnState === 'return' || paymentReturnState === 'pending')
                    "
                    class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 shadow-xs sm:p-5"
                >
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex items-start gap-3">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#26463B] text-[#F2EBE0]">
                                <RefreshCw class="h-4 w-4" :class="{ 'animate-spin': autoPolling || checkingPayment }" />
                            </div>
                            <div>
                                <div class="text-xs font-extrabold text-stone-950">
                                    {{
                                        autoPolling
                                            ? 'Memverifikasi Pembayaran...'
                                            : 'Menunggu Penyelesaian Pembayaran'
                                    }}
                                </div>
                                <p class="mt-0.5 text-xs leading-relaxed text-stone-600">
                                    {{
                                        pollStatusMessage ||
                                        'Jika Anda baru saja membayar via QRIS / OVO / DANA / ShopeePay, halaman ini akan otomatis terbuka dalam beberapa detik.'
                                    }}
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                :disabled="checkingPayment"
                                @click="checkOrderStatus"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-[#26463B] px-3.5 py-2 text-xs font-bold text-white hover:bg-[#1E382F] disabled:opacity-60"
                            >
                                <RefreshCw class="h-3.5 w-3.5" :class="{ 'animate-spin': checkingPayment }" />
                                {{ checkingPayment ? 'Mengecek...' : 'Cek Sekarang' }}
                            </button>
                            <a
                                v-if="latestOrder.payment_url"
                                :href="latestOrder.payment_url"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-xs font-bold text-stone-800 hover:bg-stone-50"
                            >
                                Buka Halaman Bayar
                                <ExternalLink class="h-3.5 w-3.5" />
                            </a>
                        </div>
                    </div>
                </section>

                <!-- DOKU Return: Failed / Canceled Payment Banner -->
                <section
                    v-if="!isDemo && paymentReturnState === 'failed' && latestOrder && latestOrder.status !== 'paid'"
                    class="rounded-2xl border border-rose-200 bg-rose-50/70 p-4 shadow-xs sm:p-5"
                >
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex items-start gap-3">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-rose-600 text-white">
                                <AlertTriangle class="h-4 w-4" />
                            </div>
                            <div>
                                <div class="text-xs font-extrabold text-rose-950">
                                    Pembayaran Sebelumnya Belum Berhasil atau Dibatalkan
                                </div>
                                <p class="mt-0.5 text-xs leading-relaxed text-rose-900/80">
                                    Tenang, saldo tidak terpotong untuk transaksi gagal. Anda dapat langsung mengulangi pembayaran QRIS / E-Wallet di bawah.
                                </p>
                            </div>
                        </div>
                        <a
                            v-if="latestOrder.payment_url"
                            :href="latestOrder.payment_url"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-rose-700 px-3.5 py-2 text-xs font-bold text-white hover:bg-rose-800"
                        >
                            Coba Bayar Lagi
                            <ExternalLink class="h-3.5 w-3.5" />
                        </a>
                    </div>
                </section>

                <!-- Demo Account Restriction Gate -->
                <section
                    v-if="isDemo"
                    id="checkout-section"
                    class="overflow-hidden rounded-2xl border-2 border-amber-300 bg-gradient-to-br from-amber-50/90 via-white to-stone-50 p-5 shadow-sm sm:p-6"
                >
                    <div class="flex items-start gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-900 text-amber-100 shadow-xs">
                            <Lock class="h-5 w-5" />
                        </div>
                        <div>
                            <div class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-bold text-amber-900">
                                Sesi Demo Pribadi • Tidak Dapat Digunakan untuk Produksi
                            </div>
                            <h2 class="mt-1.5 text-lg font-extrabold text-stone-950">
                                QR Code &amp; Unduhan Terkunci di Akun Demo
                            </h2>
                            <p class="mt-1 text-xs leading-relaxed text-stone-600">
                                Akun demo ini terisolasi khusus untuk Anda mencoba tampilan dashboard, preview halaman review, dan desain stand. Data demo akan terhapus otomatis. Untuk mendapatkan <strong>QR Code aktif permanen</strong>, <strong>PDF siap cetak</strong>, atau memesan <strong>Stand Akrilik + NFC</strong>, silakan buat akun permanen terlebih dahulu.
                            </p>
                        </div>
                    </div>

                    <div class="mt-4 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                        <div
                            v-for="plan in salesPlans"
                            :key="plan.code"
                            class="rounded-xl border border-stone-200 bg-white/90 p-3.5"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-extrabold text-stone-900">{{ plan.name }}</span>
                                <span class="font-mono text-sm font-extrabold text-emerald-800">{{ formatRupiah(plan.price) }}</span>
                            </div>
                            <p class="mt-1 text-[11px] leading-relaxed text-stone-600">{{ plan.description }}</p>
                        </div>
                    </div>

                    <div class="mt-5 flex flex-wrap items-center gap-3">
                        <button
                            type="button"
                            :disabled="exitingDemo"
                            @click="exitDemoToRegister"
                            class="inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-800 px-5 py-3 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-900 disabled:opacity-60"
                        >
                            <Sparkles class="h-4 w-4" />
                            {{ exitingDemo ? 'Mengalihkan...' : 'Buat Akun Permanen & Pilih Paket →' }}
                        </button>
                    </div>
                </section>

                <!-- Web Self-Service Paywall & Activation Card (Step 2 when unpaid, or Physical Upgrade Form) -->
                <section
                    v-else-if="(isOnboardingFlow && onboardingStep === 2) || showPhysicalUpsellForm"
                    id="checkout-section"
                    class="overflow-hidden rounded-2xl border-2 border-emerald-800/20 bg-gradient-to-br from-emerald-50/80 via-white to-stone-50 p-5 shadow-sm sm:p-6"
                >
                    <!-- 1-Click Activate with Existing Quota Banner -->
                    <div
                        v-if="!business.is_unlocked && remainingQuota > 0"
                        class="mb-5 flex flex-col gap-3 rounded-xl border border-emerald-300 bg-emerald-50 p-4 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="flex items-start gap-2.5">
                            <Sparkles class="mt-0.5 h-5 w-5 shrink-0 text-emerald-700" />
                            <div>
                                <div class="text-xs font-extrabold text-emerald-950">
                                    Anda memiliki {{ remainingQuota }} sisa kuota Paket PDF!
                                </div>
                                <p class="mt-0.5 text-[11px] text-emerald-900/80">
                                    Aktifkan barcode usaha ini langsung tanpa bayar lagi menggunakan 1 kuota Anda.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            :disabled="activatingQuota"
                            @click="activateWithQuota"
                            class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-xl bg-emerald-800 px-4 py-2.5 text-xs font-bold text-white shadow-xs transition hover:bg-emerald-900 disabled:opacity-60"
                        >
                            <CheckCircle2 class="h-4 w-4" />
                            {{ activatingQuota ? 'Mengaktifkan...' : 'Aktifkan Pakai 1 Kuota' }}
                        </button>
                    </div>

                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex items-start gap-3">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-800 text-white shadow-xs">
                                <CreditCard class="h-5 w-5" />
                            </div>
                            <div>
                                <div class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-900">
                                    Sekali Bayar • Tanpa Biaya Bulanan
                                </div>
                                <h2 class="mt-1.5 text-lg font-extrabold text-stone-950">
                                    {{
                                        showPhysicalUpsellForm && business.is_unlocked
                                            ? 'Pesan Stand Akrilik + Chip NFC Fisik'
                                            : 'Pilih Paket Aktivasi QR & Stand'
                                    }}
                                </h2>
                                <p class="mt-0.5 text-xs leading-relaxed text-stone-600">
                                    Desain stand di samping bebas Anda ubah dulu. Setelah lunas, file PDF siap print langsung terbuka dan QR aktif selamanya.
                                </p>
                            </div>
                        </div>

                        <button
                            v-if="showPhysicalUpsellForm && business.is_unlocked"
                            type="button"
                            @click="showPhysicalUpsellForm = false"
                            class="rounded-lg border border-stone-200 bg-white px-2.5 py-1 text-xs font-semibold text-stone-600 hover:bg-stone-100"
                        >
                            Tutup
                        </button>
                    </div>

                    <!-- Package Selection -->
                    <form @submit.prevent="submitCheckout" class="mt-5 space-y-4">
                        <div class="grid grid-cols-1 gap-3">
                            <label
                                v-for="plan in salesPlans"
                                :key="plan.code"
                                v-show="!business.is_unlocked || plan.fulfillment_type === 'physical_nfc'"
                                class="relative flex cursor-pointer flex-col justify-between rounded-xl border-2 bg-white p-4 transition-all"
                                :class="
                                    checkoutForm.plan_code === plan.code
                                        ? 'border-emerald-700 bg-emerald-50/30 ring-2 ring-emerald-700/15'
                                        : 'border-stone-200 hover:border-stone-300'
                                "
                            >
                                <input
                                    v-model="checkoutForm.plan_code"
                                    type="radio"
                                    :value="plan.code"
                                    class="sr-only"
                                />
                                <div>
                                    <div class="flex flex-wrap items-start justify-between gap-2">
                                        <div>
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="text-sm font-extrabold text-stone-950">{{ plan.name }}</span>
                                                <span
                                                    v-if="plan.badge"
                                                    class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                                                    :class="
                                                        plan.is_highlighted
                                                            ? 'bg-[#26463B] text-[#F2EBE0]'
                                                            : 'bg-emerald-100 text-emerald-900'
                                                    "
                                                >
                                                    {{ plan.badge }}
                                                </span>
                                            </div>
                                            <p class="mt-1 text-xs leading-relaxed text-stone-600">
                                                {{ plan.description }}
                                            </p>
                                        </div>
                                        <div class="shrink-0 text-right">
                                            <div class="font-mono text-xl font-extrabold text-emerald-800">
                                                {{ formatRupiah(plan.price) }}
                                            </div>
                                            <div class="text-[10px] font-semibold text-stone-500">sekali bayar</div>
                                        </div>
                                    </div>
                                    <ul v-if="plan.features?.length" class="mt-3 grid grid-cols-1 gap-1.5 border-t border-stone-100 pt-2.5 sm:grid-cols-2">
                                        <li
                                            v-for="(feat, idx) in plan.features"
                                            :key="idx"
                                            class="flex items-start gap-1.5 text-[11px] text-stone-700"
                                        >
                                            <Check class="mt-0.5 h-3.5 w-3.5 shrink-0 text-emerald-700" />
                                            <span>{{ feat }}</span>
                                        </li>
                                    </ul>
                                </div>
                            </label>
                        </div>

                        <!-- Shipping Details Form (Only for Paket Stand Akrilik + NFC) -->
                        <div
                            v-if="isPhysicalSelected"
                            class="space-y-3 rounded-xl border border-stone-200 bg-white p-4"
                        >
                            <div class="flex items-center gap-2 border-b border-stone-100 pb-2.5">
                                <Truck class="h-4 w-4 text-emerald-700" />
                                <div>
                                    <div class="text-xs font-extrabold text-stone-900">
                                        Alamat Pengiriman Stand Akrilik + NFC
                                    </div>
                                    <p class="text-[11px] text-stone-500">
                                        Kami cetak, program chip NFC ke link usaha ini, lalu kirim ke alamat di bawah.
                                    </p>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1 block text-xs font-bold text-stone-700">Nama Penerima *</label>
                                    <input
                                        v-model="checkoutForm.shipping_name"
                                        type="text"
                                        required
                                        placeholder="Nama lengkap penerima"
                                        class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs text-stone-900 focus:border-emerald-700 focus:outline-none"
                                    />
                                    <p v-if="checkoutForm.errors.shipping_name" class="mt-1 text-[11px] font-medium text-rose-600">
                                        {{ checkoutForm.errors.shipping_name }}
                                    </p>
                                </div>

                                <div>
                                    <label class="mb-1 block text-xs font-bold text-stone-700">No. WhatsApp Penerima *</label>
                                    <input
                                        v-model="checkoutForm.shipping_phone"
                                        type="text"
                                        required
                                        placeholder="Contoh: 081234567890"
                                        class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs text-stone-900 focus:border-emerald-700 focus:outline-none"
                                    />
                                    <p v-if="checkoutForm.errors.shipping_phone" class="mt-1 text-[11px] font-medium text-rose-600">
                                        {{ checkoutForm.errors.shipping_phone }}
                                    </p>
                                </div>

                                <div class="sm:col-span-2">
                                    <label class="mb-1 block text-xs font-bold text-stone-700">Alamat Lengkap *</label>
                                    <textarea
                                        v-model="checkoutForm.shipping_address"
                                        rows="2"
                                        required
                                        placeholder="Jalan, nomor bangunan, RT/RW, kelurahan, kecamatan..."
                                        class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs text-stone-900 focus:border-emerald-700 focus:outline-none"
                                    />
                                    <p v-if="checkoutForm.errors.shipping_address" class="mt-1 text-[11px] font-medium text-rose-600">
                                        {{ checkoutForm.errors.shipping_address }}
                                    </p>
                                </div>

                                <div>
                                    <label class="mb-1 block text-xs font-bold text-stone-700">Kota / Kabupaten *</label>
                                    <input
                                        v-model="checkoutForm.shipping_city"
                                        type="text"
                                        required
                                        placeholder="Contoh: Bandung / Jakarta Selatan"
                                        class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs text-stone-900 focus:border-emerald-700 focus:outline-none"
                                    />
                                    <p v-if="checkoutForm.errors.shipping_city" class="mt-1 text-[11px] font-medium text-rose-600">
                                        {{ checkoutForm.errors.shipping_city }}
                                    </p>
                                </div>

                                <div>
                                    <label class="mb-1 block text-xs font-bold text-stone-700">Kode Pos (Opsional)</label>
                                    <input
                                        v-model="checkoutForm.shipping_postal_code"
                                        type="text"
                                        placeholder="Contoh: 40115"
                                        class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs text-stone-900 focus:border-emerald-700 focus:outline-none"
                                    />
                                </div>

                                <div class="sm:col-span-2">
                                    <label class="mb-1 block text-xs font-bold text-stone-700">Catatan Pengiriman / Desain (Opsional)</label>
                                    <input
                                        v-model="checkoutForm.shipping_notes"
                                        type="text"
                                        placeholder="Contoh: Warna stand hitam, patokan depan minimarket..."
                                        class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs text-stone-900 focus:border-emerald-700 focus:outline-none"
                                    />
                                </div>
                            </div>
                        </div>

                        <div class="flex flex-col gap-2.5 sm:flex-row sm:flex-wrap sm:items-center sm:gap-3">
                            <button
                                v-if="isOnboardingFlow"
                                type="button"
                                @click="goToOnboardingStep(1)"
                                class="inline-flex w-full items-center justify-center gap-1.5 rounded-xl border border-stone-300 bg-white px-4 py-3 text-xs font-bold text-stone-700 transition hover:bg-stone-50 sm:w-auto"
                            >
                                <ArrowLeft class="h-3.5 w-3.5" />
                                <span>Kembali ke Desain</span>
                            </button>

                            <button
                                type="submit"
                                :disabled="checkoutForm.processing"
                                class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 py-3 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-800 disabled:opacity-60 sm:w-auto"
                            >
                                <Sparkles class="h-4 w-4" />
                                {{
                                    checkoutForm.processing
                                        ? 'Membuka Pembayaran...'
                                        : paymentDriver === 'doku'
                                          ? `Bayar Sekarang — ${formatRupiah(selectedPlanObj?.price ?? 0)}`
                                          : `Buat Tagihan — ${formatRupiah(selectedPlanObj?.price ?? 0)}`
                                }}
                            </button>

                            <a
                                v-if="latestOrder && latestOrder.status !== 'paid' && latestOrder.payment_url"
                                :href="latestOrder.payment_url"
                                class="inline-flex w-full items-center justify-center gap-1.5 rounded-xl bg-stone-900 px-4 py-3 text-xs font-bold text-white hover:bg-stone-800 sm:w-auto"
                            >
                                Lanjutkan Pembayaran
                                <ExternalLink class="h-3.5 w-3.5" />
                            </a>

                            <button
                                v-if="latestOrder && latestOrder.status !== 'paid' && paymentDriver === 'doku' && latestOrder.payment_url"
                                type="button"
                                :disabled="checkingPayment"
                                @click="checkOrderStatus"
                                class="inline-flex w-full items-center justify-center gap-1.5 rounded-xl border border-stone-300 bg-white px-4 py-3 text-xs font-bold text-stone-800 hover:bg-stone-50 disabled:opacity-60 sm:w-auto"
                            >
                                <RefreshCw class="h-3.5 w-3.5" :class="{ 'animate-spin': checkingPayment }" />
                                {{ checkingPayment ? 'Mengecek...' : 'Cek Status Pembayaran' }}
                            </button>
                        </div>
                    </form>

                    <!-- Active Invoice / Manual Confirmation -->
                    <div
                        v-if="latestOrder && latestOrder.status !== 'paid' && (paymentDriver === 'manual' || latestOrder.payment_url)"
                        class="mt-5 space-y-4 rounded-xl border border-stone-200 bg-white p-4"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-stone-100 pb-3">
                            <div>
                                <div class="text-[11px] font-semibold text-stone-500">Nomor Tagihan Aktif</div>
                                <div class="font-mono text-sm font-extrabold text-stone-950">
                                    {{ latestOrder.order_number }} • {{ formatRupiah(latestOrder.amount) }}
                                </div>
                            </div>
                            <span
                                class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-bold"
                                :class="
                                    latestOrder.status === 'waiting_verification'
                                        ? 'bg-sky-50 text-sky-700'
                                        : 'bg-amber-50 text-amber-800'
                                "
                            >
                                <Clock class="h-3.5 w-3.5" />
                                {{
                                    latestOrder.status === 'waiting_verification'
                                        ? 'Menunggu Verifikasi Admin'
                                        : 'Menunggu Pembayaran'
                                }}
                            </span>
                        </div>

                        <!-- Manual Bank Transfer / QRIS Details -->
                        <div v-if="paymentDriver === 'manual' && manualPayment" class="space-y-3">
                            <div class="rounded-xl bg-stone-50 p-3.5 text-xs text-stone-700">
                                <div class="font-bold text-stone-900">Transfer Pembayaran ke Rekening Resmi:</div>
                                <div class="mt-1 font-mono text-sm font-extrabold text-emerald-800">
                                    {{ manualPayment.bank_name }} — {{ manualPayment.account_number }}
                                </div>
                                <div class="text-xs text-stone-600">a.n. {{ manualPayment.account_holder }}</div>
                            </div>

                            <form @submit.prevent="submitManualConfirm" class="space-y-3">
                                <label class="block text-xs font-bold text-stone-800">
                                    Konfirmasi Bukti Transfer (Catatan &amp; Foto Struk / Screenshot)
                                </label>
                                <div class="flex flex-col gap-2 sm:flex-row">
                                    <input
                                        v-model="manualConfirmForm.payment_proof_note"
                                        type="text"
                                        placeholder="Contoh: BCA a.n. Budi Santoso 19:30 WIB"
                                        class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-xs text-stone-900 focus:border-emerald-600 focus:outline-none"
                                    />
                                    <button
                                        type="submit"
                                        :disabled="manualConfirmForm.processing"
                                        class="shrink-0 rounded-xl bg-stone-900 px-4 py-2 text-xs font-bold text-white hover:bg-stone-800 disabled:opacity-60"
                                    >
                                        {{
                                            latestOrder.status === 'waiting_verification'
                                                ? 'Perbarui Konfirmasi'
                                                : 'Kirim Konfirmasi Bayar'
                                        }}
                                    </button>
                                </div>

                                <div class="flex flex-col gap-2 rounded-xl border border-dashed border-stone-300 bg-stone-50/70 p-3 sm:flex-row sm:items-center sm:justify-between">
                                    <label class="flex cursor-pointer items-center gap-2 text-xs font-semibold text-stone-700 hover:text-emerald-800">
                                        <ImagePlus class="h-4 w-4 shrink-0 text-emerald-700" />
                                        <span>
                                            {{ manualConfirmForm.payment_proof ? manualConfirmForm.payment_proof.name : 'Unggah Foto Bukti Transfer (JPG/PNG/WebP, maks 4MB)' }}
                                        </span>
                                        <input
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp"
                                            class="hidden"
                                            @change="handleManualProofChange"
                                        />
                                    </label>
                                    <a
                                        v-if="latestOrder.payment_proof_url && !proofPreviewUrl"
                                        :href="latestOrder.payment_proof_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex shrink-0 items-center gap-1 text-[11px] font-bold text-emerald-700 hover:underline"
                                    >
                                        <span>Lihat Bukti Tersimpan</span>
                                        <ExternalLink class="h-3 w-3" />
                                    </a>
                                </div>

                                <div v-if="proofPreviewUrl" class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50/50 p-2.5">
                                    <img
                                        :src="proofPreviewUrl"
                                        alt="Pratinjau bukti transfer"
                                        class="h-14 w-14 rounded-lg border border-stone-200 object-cover"
                                    />
                                    <div class="min-w-0 flex-1 text-[11px] text-emerald-900">
                                        <div class="font-bold">Foto bukti siap dikirim</div>
                                        <div class="truncate text-emerald-800/80">{{ manualConfirmForm.payment_proof?.name }}</div>
                                    </div>
                                </div>

                                <p v-if="manualConfirmForm.errors.payment_proof_note" class="text-xs font-medium text-rose-600">
                                    {{ manualConfirmForm.errors.payment_proof_note }}
                                </p>
                                <p v-if="manualConfirmForm.errors.payment_proof" class="text-xs font-medium text-rose-600">
                                    {{ manualConfirmForm.errors.payment_proof }}
                                </p>
                            </form>
                        </div>
                    </div>
                </section>

                <!-- Post-Payment: Stand Akrilik + NFC Delivery & Tracking Card -->
                <section
                    v-if="physicalOrder && physicalOrder.status === 'paid'"
                    class="rounded-2xl border border-emerald-200 bg-white p-5 shadow-xs sm:p-6"
                >
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex items-start gap-3">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-800 text-white">
                                <Package class="h-5 w-5" />
                            </div>
                            <div>
                                <div class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-bold text-emerald-900">
                                    <Wifi class="h-3 w-3" />
                                    Pesanan Stand Akrilik + NFC
                                </div>
                                <h2 class="mt-1 text-base font-extrabold text-stone-950">
                                    Status Penyerahan &amp; Pengiriman Fisik
                                </h2>
                                <p class="text-xs text-stone-500">
                                    Invoice <span class="font-mono font-bold text-stone-700">{{ physicalOrder.order_number }}</span>
                                    • Lunas {{ physicalOrder.paid_at_human }}
                                </p>
                            </div>
                        </div>

                        <Link
                            :href="`/orders/${physicalOrder.id}/invoice`"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-stone-200 bg-stone-50 px-3 py-2 text-xs font-bold text-stone-800 hover:bg-stone-100"
                        >
                            <Receipt class="h-3.5 w-3.5 text-emerald-700" />
                            Lihat Invoice
                        </Link>
                    </div>

                    <!-- 4-Step Progress Bar -->
                    <div class="mt-5 grid grid-cols-4 gap-2">
                        <div
                            v-for="(stepLabel, idx) in ['Lunas', 'Cetak & NFC', 'Dikirim', 'Diterima']"
                            :key="stepLabel"
                            class="rounded-xl border px-2.5 py-2 text-center"
                            :class="
                                idx <= fulfillmentStepIndex
                                    ? 'border-emerald-700 bg-emerald-50 text-emerald-950'
                                    : 'border-stone-200 bg-stone-50 text-stone-400'
                            "
                        >
                            <div class="text-[10px] font-bold">0{{ idx + 1 }}</div>
                            <div class="mt-0.5 text-[11px] font-extrabold">{{ stepLabel }}</div>
                        </div>
                    </div>

                    <!-- Shipping Destination & Tracking Number -->
                    <div class="mt-4 grid grid-cols-1 gap-3 rounded-xl bg-stone-50 p-3.5 text-xs sm:grid-cols-2">
                        <div>
                            <div class="text-[10px] font-bold tracking-wider text-stone-500 uppercase">Tujuan Pengiriman</div>
                            <div class="mt-1 font-bold text-stone-900">
                                {{ physicalOrder.shipping_name }} ({{ physicalOrder.shipping_phone }})
                            </div>
                            <div class="mt-0.5 text-stone-600">
                                {{ physicalOrder.shipping_address }}, {{ physicalOrder.shipping_city }}
                                {{ physicalOrder.shipping_postal_code }}
                            </div>
                        </div>

                        <div>
                            <div class="text-[10px] font-bold tracking-wider text-stone-500 uppercase">Kurir &amp; Nomor Resi</div>
                            <template v-if="physicalOrder.shipping_tracking_number">
                                <div class="mt-1 font-bold text-stone-900">
                                    {{ physicalOrder.shipping_courier || 'Ekspedisi' }}
                                </div>
                                <div class="mt-1 flex items-center gap-2">
                                    <code class="rounded-lg bg-white px-2.5 py-1 font-mono text-xs font-extrabold text-emerald-800 ring-1 ring-stone-200">
                                        {{ physicalOrder.shipping_tracking_number }}
                                    </code>
                                    <button
                                        type="button"
                                        @click="copyResi"
                                        class="inline-flex items-center gap-1 rounded-lg bg-stone-900 px-2.5 py-1 text-[11px] font-bold text-white hover:bg-stone-800"
                                    >
                                        <Check v-if="copiedResi" class="h-3 w-3 text-emerald-400" />
                                        <Copy v-else class="h-3 w-3" />
                                        {{ copiedResi ? 'Tersalin' : 'Salin' }}
                                    </button>
                                </div>
                            </template>
                            <p v-else class="mt-1 text-stone-500">
                                Sedang dalam proses cetak &amp; penulisan chip NFC. Nomor resi akan muncul di sini &amp; dikirim via WhatsApp saat paket dikirim.
                            </p>
                        </div>
                    </div>

                    <!-- Post-Payment Quick Actions (Bonus Quota + Admin WhatsApp) -->
                    <div
                        v-if="remainingQuota > 0 || whatsappAdminUrl(physicalOrder.order_number)"
                        class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-stone-100 pt-3.5"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <Link
                                v-if="remainingQuota > 0"
                                href="/businesses/create"
                                class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-50 px-3 py-2 text-xs font-bold text-emerald-800 ring-1 ring-emerald-200 transition hover:bg-emerald-100"
                            >
                                <Plus class="h-3.5 w-3.5" />
                                Pakai Bonus Kuota ({{ remainingQuota }} Usaha)
                            </Link>
                        </div>

                        <a
                            v-if="whatsappAdminUrl(physicalOrder.order_number)"
                            :href="whatsappAdminUrl(physicalOrder.order_number)"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3 py-2 text-xs font-bold text-stone-700 transition hover:bg-stone-50"
                        >
                            <MessageCircle class="h-3.5 w-3.5 text-emerald-700" />
                            Chat Admin Pengiriman (WA)
                        </a>
                    </div>
                </section>

                <!-- Post-Payment: Digital Active Summary + Optional Upgrade to Acrylic + NFC -->
                <section
                    v-else-if="business.is_unlocked && !isStaff && !showPhysicalUpsellForm"
                    class="flex flex-col gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/60 p-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="flex items-start gap-2.5">
                        <CheckCircle2 class="mt-0.5 h-5 w-5 shrink-0 text-emerald-700" />
                        <div class="text-xs">
                            <div class="font-extrabold text-emerald-950">
                                QR Code &amp; PDF Siap Print Sudah Aktif!
                                <span v-if="remainingQuota > 0" class="ml-1.5 rounded-full bg-white px-2 py-0.5 font-mono text-[11px] text-emerald-800">
                                    Sisa Kuota: {{ remainingQuota }} Usaha
                                </span>
                            </div>
                            <p class="mt-0.5 text-emerald-900/80">
                                Unduh file PDF siap print di bawah<template v-if="cheapestPhysicalPlan">, atau pesan versi fisik <strong>{{ cheapestPhysicalPlan.name }} ({{ formatRupiah(cheapestPhysicalPlan.price) }})</strong></template>.
                            </p>
                        </div>
                    </div>

                    <div class="flex shrink-0 flex-wrap items-center gap-2">
                        <Link
                            v-if="remainingQuota > 0"
                            href="/businesses/create"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-white px-3 py-2 text-xs font-bold text-emerald-800 hover:bg-emerald-50"
                        >
                            <Plus class="h-3.5 w-3.5" />
                            + Usaha ({{ remainingQuota }})
                        </Link>
                        <Link
                            v-if="latestOrder && latestOrder.status === 'paid'"
                            :href="`/orders/${latestOrder.id}/invoice`"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-white px-3 py-2 text-xs font-bold text-stone-800 hover:bg-stone-50"
                        >
                            <Receipt class="h-3.5 w-3.5 text-emerald-700" />
                            Invoice
                        </Link>
                        <button
                            v-if="cheapestPhysicalPlan"
                            type="button"
                            @click="openPhysicalUpsell"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-800 px-3.5 py-2 text-xs font-bold text-white hover:bg-emerald-900"
                        >
                            <Wifi class="h-3.5 w-3.5" />
                            Pesan Akrilik + NFC
                        </button>
                    </div>
                </section>

                <!-- Background & Template Customizer (Step 1 in Onboarding Flow, or Always Visible when Unlocked) -->
                <section
                    v-if="!isOnboardingFlow || onboardingStep === 1"
                    class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-xs sm:p-6"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2.5">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                                <Palette class="h-4 w-4" />
                            </div>
                            <div>
                                <h2 class="text-base font-bold text-stone-900">Background & Template Stand QR</h2>
                                <p class="text-xs text-stone-500">Upload background foto/desain sendiri atau pilih template siap pakai.</p>
                            </div>
                        </div>

                        <button
                            type="button"
                            @click="showTextEditor = !showTextEditor"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-stone-200 bg-stone-50 px-3 py-1.5 text-xs font-semibold text-stone-700 hover:bg-stone-100"
                        >
                            <SlidersHorizontal class="h-3.5 w-3.5" />
                            {{ showTextEditor ? 'Sembunyikan Teks' : 'Ubah Teks Stand' }}
                        </button>
                    </div>

                    <!-- Custom Background Upload Box -->
                    <div class="mt-4 rounded-xl border border-stone-200 bg-stone-50/80 p-4">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <div class="flex h-12 w-10 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-stone-200 bg-white">
                                    <img
                                        v-if="activeBackgroundUrl"
                                        :src="activeBackgroundUrl"
                                        alt="Thumb Background"
                                        class="h-full w-full object-cover"
                                    />
                                    <ImagePlus v-else class="h-4 w-4 text-stone-400" />
                                </div>
                                <div>
                                    <div class="text-xs font-bold text-stone-900">
                                        Background Gambar Custom
                                    </div>
                                    <div class="text-[11px] text-stone-500">
                                        Cocok untuk foto tempat, foto menu, atau desain poster Canva (portrait 2:3, maks 4MB).
                                    </div>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <label
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-stone-900 px-3.5 py-2 text-xs font-semibold text-white transition-colors hover:bg-stone-800"
                                >
                                    <ImagePlus class="h-3.5 w-3.5" />
                                    <span>{{ uploadingBg ? 'Mengunggah...' : activeBackgroundUrl ? 'Ganti Background' : 'Upload Background' }}</span>
                                    <input
                                        type="file"
                                        accept="image/*"
                                        class="hidden"
                                        :disabled="uploadingBg"
                                        @change="onBackgroundSelected"
                                    />
                                </label>

                                <button
                                    v-if="activeBackgroundUrl"
                                    type="button"
                                    :disabled="uploadingBg"
                                    @click="removeBackground"
                                    class="inline-flex items-center gap-1 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-100"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                    Hapus
                                </button>
                            </div>
                        </div>

                        <!-- Overlay controls when Custom Background is selected -->
                        <div
                            v-if="activeBackgroundUrl"
                            class="mt-3.5 flex flex-wrap items-center justify-between gap-3 border-t border-stone-200/80 pt-3.5"
                        >
                            <div class="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    @click="selectedTemplate = 'custom'"
                                    class="rounded-lg px-2.5 py-1 text-xs font-bold transition-colors"
                                    :class="
                                        selectedTemplate === 'custom'
                                            ? 'bg-emerald-700 text-white'
                                            : 'bg-white text-stone-700 ring-1 ring-stone-200 hover:bg-stone-100'
                                    "
                                >
                                    {{ selectedTemplate === 'custom' ? '✓ Pakai Background Ini' : 'Aktifkan Background' }}
                                </button>

                                <div v-if="selectedTemplate === 'custom'" class="inline-flex rounded-lg bg-white p-0.5 ring-1 ring-stone-200">
                                    <button
                                        type="button"
                                        @click="overlayTheme = 'dark'"
                                        class="rounded-md px-2.5 py-1 text-[11px] font-semibold"
                                        :class="overlayTheme === 'dark' ? 'bg-stone-900 text-white' : 'text-stone-600'"
                                    >
                                        Teks Putih
                                    </button>
                                    <button
                                        type="button"
                                        @click="overlayTheme = 'light'"
                                        class="rounded-md px-2.5 py-1 text-[11px] font-semibold"
                                        :class="overlayTheme === 'light' ? 'bg-stone-900 text-white' : 'text-stone-600'"
                                    >
                                        Teks Gelap
                                    </button>
                                </div>
                            </div>

                            <div v-if="selectedTemplate === 'custom'" class="flex flex-wrap items-center gap-1.5">
                                <span class="text-[11px] font-semibold text-stone-500">Overlay:</span>
                                <button
                                    v-for="lvl in overlayLevels"
                                    :key="lvl.value"
                                    type="button"
                                    @click="overlayOpacity = lvl.value"
                                    class="rounded-md px-2 py-1 font-mono text-[11px] font-semibold transition-colors"
                                    :class="
                                        overlayOpacity === lvl.value
                                            ? 'bg-emerald-700 text-white'
                                            : 'bg-white text-stone-600 ring-1 ring-stone-200 hover:bg-stone-100'
                                    "
                                >
                                    {{ lvl.label }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- 4 Built-in Preset Templates -->
                    <div class="mt-4">
                        <div class="mb-2 text-xs font-semibold text-stone-600">Atau pilih template bawaan:</div>
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <button
                                v-for="tpl in templates"
                                :key="tpl.id"
                                type="button"
                                @click="selectedTemplate = tpl.id"
                                class="flex flex-col items-start rounded-xl border p-3 text-left transition-all"
                                :class="
                                    selectedTemplate === tpl.id
                                        ? 'border-emerald-600 bg-emerald-50/60 ring-2 ring-emerald-600/20'
                                        : 'border-stone-200 bg-white hover:border-stone-300'
                                "
                            >
                                <div
                                    class="mb-2 flex h-8 w-full items-center justify-center overflow-hidden rounded-lg border border-stone-200/80"
                                    :style="{ backgroundColor: tpl.swatchBg }"
                                >
                                    <div v-if="tpl.id === 'google'" class="flex h-full w-full flex-col">
                                        <div class="grid h-1.5 grid-cols-4">
                                            <span class="bg-[#4285F4]" />
                                            <span class="bg-[#EA4335]" />
                                            <span class="bg-[#FBBC05]" />
                                            <span class="bg-[#34A853]" />
                                        </div>
                                        <div class="flex flex-1 items-center justify-center">
                                            <span class="h-3 w-3 rounded-xs border border-stone-800 bg-white" />
                                        </div>
                                    </div>
                                    <span
                                        v-else
                                        class="h-3 w-3 rounded-xs border-2"
                                        :style="{
                                            borderColor: tpl.swatchAccent,
                                            backgroundColor: tpl.id === 'dark' ? '#FFFFFF' : 'transparent',
                                        }"
                                    />
                                </div>
                                <span class="text-xs font-bold text-stone-900">{{ tpl.name }}</span>
                                <span class="mt-0.5 text-[10px] leading-snug text-stone-500">{{ tpl.desc }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- Optional Live Text Customization -->
                    <div
                        v-if="showTextEditor"
                        class="mt-4 space-y-3 rounded-xl border border-stone-200 bg-stone-50/70 p-4"
                    >
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-stone-700">Badge / Judul Google</label>
                                <input
                                    v-model="headline"
                                    type="text"
                                    class="w-full rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs text-stone-900 focus:border-emerald-600 focus:outline-none"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-stone-700">Ajakan Scan</label>
                                <input
                                    v-model="ctaTitle"
                                    type="text"
                                    class="w-full rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs text-stone-900 focus:border-emerald-600 focus:outline-none"
                                />
                            </div>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-stone-700">Subjudul</label>
                            <input
                                v-model="ctaSubtitle"
                                type="text"
                                class="w-full rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs text-stone-900 focus:border-emerald-600 focus:outline-none"
                            />
                        </div>
                        <label class="inline-flex items-center gap-2 text-xs font-medium text-stone-700">
                            <input
                                v-model="showUrl"
                                type="checkbox"
                                class="h-4 w-4 rounded border-stone-300 text-emerald-700"
                            />
                            Tampilkan alamat URL di bagian bawah kartu
                        </label>
                    </div>

                    <!-- QR Color Switcher -->
                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        <span class="text-xs font-semibold text-stone-600">Warna QR:</span>
                        <div class="inline-flex rounded-xl bg-stone-100 p-1">
                            <button
                                type="button"
                                @click="qrColorMode = 'dark'"
                                class="rounded-lg px-3 py-1.5 text-xs font-semibold transition-all"
                                :class="
                                    qrColorMode === 'dark'
                                        ? 'bg-white text-stone-900 shadow-xs'
                                        : 'text-stone-600 hover:text-stone-900'
                                "
                            >
                                Hitam Klasik
                            </button>
                            <button
                                type="button"
                                @click="qrColorMode = 'brand'"
                                class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition-all"
                                :class="
                                    qrColorMode === 'brand'
                                        ? 'bg-white text-stone-900 shadow-xs'
                                        : 'text-stone-600 hover:text-stone-900'
                                "
                            >
                                <span
                                    class="h-2.5 w-2.5 rounded-full"
                                    :style="{ backgroundColor: business.brand_color }"
                                />
                                Warna Brand
                            </button>
                        </div>
                    </div>

                    <!-- Step 1 Next CTA when Unpaid -->
                    <div
                        v-if="isOnboardingFlow"
                        class="mt-6 flex flex-col gap-3 border-t border-stone-100 pt-5 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <p class="text-xs text-stone-500">
                            Desain sudah cocok? Lanjut ke langkah pembayaran untuk mengaktifkan QR &amp; membuka file cetak HD.
                        </p>
                        <button
                            type="button"
                            @click="goToOnboardingStep(2)"
                            class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 py-3 text-xs font-bold text-white shadow-sm transition-colors hover:bg-emerald-800"
                        >
                            <span>Lanjut ke Pembayaran</span>
                            <ArrowRight class="h-4 w-4" />
                        </button>
                    </div>

                    <!-- Download Controls (ONLY shown when business is unlocked or viewed by staff) -->
                    <template v-if="business.is_unlocked">
                        <!-- PDF Ready-to-Print Layout Picker & Primary Download -->
                        <div id="pdf-download-section" class="mt-5 rounded-2xl border border-emerald-200/80 bg-emerald-50/40 p-3.5 sm:p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <FileDown class="h-4 w-4 text-emerald-700" />
                                    <span class="text-xs font-extrabold text-stone-900">
                                        Unduh PDF Siap Print (Tinggal Cetak & Tempel)
                                    </span>
                                </div>
                                <span class="rounded-full bg-white px-2 py-0.5 text-[10px] font-bold text-emerald-800 ring-1 ring-emerald-200">
                                    Garis Potong Otomatis
                                </span>
                            </div>

                            <div class="mt-2.5 grid grid-cols-1 gap-2 sm:grid-cols-3">
                                <button
                                    v-for="lay in pdfLayouts"
                                    :key="lay.id"
                                    type="button"
                                    @click="pdfLayout = lay.id"
                                    class="rounded-xl border px-3 py-2 text-left transition-all"
                                    :class="
                                        pdfLayout === lay.id
                                            ? 'border-emerald-700 bg-white ring-2 ring-emerald-600/20'
                                            : 'border-stone-200/80 bg-white/70 hover:border-stone-300'
                                    "
                                >
                                    <div class="text-[11px] font-extrabold text-stone-900">{{ lay.label }}</div>
                                    <div class="mt-0.5 text-[10px] leading-snug text-stone-500">{{ lay.desc }}</div>
                                </button>
                            </div>

                            <button
                                type="button"
                                :disabled="exportingPdf"
                                @click="downloadStandPdf"
                                class="mt-3 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-[#26463B] px-4 py-3 text-xs font-bold text-white shadow-sm transition-colors hover:bg-emerald-800 disabled:opacity-60"
                            >
                                <FileDown class="h-4 w-4 text-[#F2EBE0]" />
                                <span>
                                    {{
                                        exportingPdf
                                            ? 'Menyusun PDF Siap Cetak...'
                                            : 'Unduh PDF Siap Print (A4 / A5)'
                                    }}
                                </span>
                            </button>
                        </div>

                        <!-- Other Action Buttons: Full Stand Poster PNG + Print -->
                        <div class="mt-3 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                            <button
                                type="button"
                                :disabled="exportingStand"
                                @click="downloadStandPng"
                                class="inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-700 px-4 py-2.5 text-xs font-bold text-white shadow-sm transition-colors hover:bg-emerald-800 disabled:opacity-60"
                            >
                                <ImageDown class="h-4 w-4" />
                                <span>
                                    {{
                                        exportingStand
                                            ? 'Merender Poster HD...'
                                            : 'Unduh Poster (PNG HD)'
                                    }}
                                </span>
                            </button>

                            <button
                                type="button"
                                @click="printStand"
                                class="inline-flex items-center justify-center gap-2 rounded-xl border border-stone-300 bg-white px-4 py-2.5 text-xs font-bold text-stone-900 shadow-2xs transition-colors hover:bg-stone-50"
                            >
                                <Printer class="h-4 w-4 text-stone-700" />
                                Cetak Langsung (Browser Print)
                            </button>
                        </div>

                        <!-- Secondary Actions: Raw QR Code only -->
                        <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-stone-100 pt-3">
                            <span class="text-[11px] font-semibold text-stone-500">Butuh kotak QR-nya saja?</span>
                            <a
                                :href="downloadUrl('svg')"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-stone-200 bg-stone-50 px-3 py-1.5 text-xs font-semibold text-stone-700 hover:bg-stone-100"
                            >
                                <Download class="h-3.5 w-3.5 text-emerald-700" />
                                QR SVG
                            </a>
                            <a
                                v-if="pngAvailable"
                                :href="downloadUrl('png')"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-stone-200 bg-stone-50 px-3 py-1.5 text-xs font-semibold text-stone-700 hover:bg-stone-100"
                            >
                                <Download class="h-3.5 w-3.5 text-emerald-700" />
                                QR PNG
                            </a>
                        </div>
                    </template>
                </section>

                <!-- Link & Google Destination Details (Only shown when active or demo/staff) -->
                <section
                    v-if="!isOnboardingFlow"
                    class="space-y-4 rounded-2xl border border-stone-200/80 bg-white p-5 shadow-xs sm:p-6"
                >
                    <div>
                        <label class="text-xs font-bold tracking-wider text-stone-500 uppercase">
                            Link Scan QR (Bisa Dibagikan via WhatsApp / Bio IG)
                        </label>
                        <div v-if="business.is_unlocked && business.public_review_url" class="mt-1.5 flex items-center gap-2">
                            <input
                                :value="business.public_review_url"
                                readonly
                                class="min-w-0 flex-1 rounded-xl border border-stone-200 bg-stone-50 px-3.5 py-2 font-mono text-xs text-stone-800"
                            />
                            <button
                                type="button"
                                @click="copyPublicUrl"
                                class="inline-flex shrink-0 items-center gap-1.5 rounded-xl bg-stone-900 px-3.5 py-2 text-xs font-semibold text-white hover:bg-stone-800"
                            >
                                <Check v-if="copied" class="h-3.5 w-3.5 text-emerald-400" />
                                <Copy v-else class="h-3.5 w-3.5" />
                                {{ copied ? 'Tersalin!' : 'Salin' }}
                            </button>
                        </div>
                        <div
                            v-else
                            class="mt-1.5 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200 bg-amber-50/70 px-3.5 py-2.5 text-xs text-amber-900"
                        >
                            <span class="inline-flex items-center gap-1.5 font-semibold">
                                <Lock class="h-3.5 w-3.5 shrink-0" />
                                {{
                                    isDemo
                                        ? 'Link scan publik tidak tersedia di akun demo.'
                                        : 'Link scan publik akan aktif otomatis setelah aktivasi paket.'
                                }}
                            </span>
                            <button
                                type="button"
                                @click="isDemo ? exitDemoToRegister() : scrollToCheckout()"
                                class="font-bold text-emerald-800 hover:underline"
                            >
                                {{ isDemo ? 'Buat Akun Permanen →' : 'Aktifkan Sekarang →' }}
                            </button>
                        </div>
                    </div>

                    <div>
                        <label class="text-xs font-bold tracking-wider text-stone-500 uppercase">
                            Tujuan Google Review Terhubung
                        </label>
                        <div class="mt-1.5 flex items-center justify-between gap-2 rounded-xl border border-stone-200 bg-stone-50 px-3.5 py-2.5">
                            <div class="flex min-w-0 items-center gap-2">
                                <GoogleIcon class="h-4 w-4 shrink-0" />
                                <span class="truncate font-mono text-xs text-stone-700">
                                    {{ business.resolved_google_review_url || 'Belum diatur' }}
                                </span>
                            </div>
                            <a
                                v-if="business.resolved_google_review_url"
                                :href="business.resolved_google_review_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex shrink-0 items-center gap-1 text-xs font-semibold text-emerald-700 hover:underline"
                            >
                                Buka
                                <ExternalLink class="h-3 w-3" />
                            </a>
                        </div>
                    </div>
                </section>

                <!-- Business Performance Metrics (Only shown when active or demo/staff) -->
                <section
                    v-if="!isOnboardingFlow"
                    class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-xs sm:p-6"
                >
                    <h2 class="mb-4 text-base font-bold text-stone-900">Statistik Usaha Ini</h2>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div class="rounded-xl bg-stone-50 p-3.5">
                            <div class="text-[11px] font-semibold text-stone-500">Total Scan</div>
                            <div class="mt-1 flex items-center gap-1.5 font-mono text-2xl font-bold text-stone-900">
                                <ScanLine class="h-4 w-4 text-stone-400" />
                                {{ business.scans_count }}
                            </div>
                        </div>
                        <div class="rounded-xl bg-emerald-50/70 p-3.5">
                            <div class="text-[11px] font-semibold text-emerald-800">Klik Google</div>
                            <div class="mt-1 font-mono text-2xl font-bold text-emerald-900">
                                {{ business.google_clicks_count }}
                            </div>
                        </div>
                        <div class="rounded-xl bg-stone-50 p-3.5">
                            <div class="text-[11px] font-semibold text-stone-500">Konversi</div>
                            <div class="mt-1 font-mono text-2xl font-bold text-stone-900">
                                {{ business.conversion_rate }}%
                            </div>
                        </div>
                        <div class="rounded-xl bg-amber-50/70 p-3.5">
                            <div class="text-[11px] font-semibold text-amber-900">Avg Rating</div>
                            <div class="mt-1 flex items-center gap-1 font-mono text-2xl font-bold text-stone-900">
                                <Star class="h-4 w-4 fill-amber-400 text-amber-400" />
                                {{ business.avg_rating ?? '—' }}
                            </div>
                        </div>
                    </div>

                    <div v-if="recentFeedbacks.length > 0" class="mt-5 border-t border-stone-100 pt-5">
                        <h3 class="mb-3 text-xs font-bold tracking-wider text-stone-500 uppercase">
                            Ulasan Masuk Terbaru
                        </h3>
                        <div class="space-y-2.5">
                            <div
                                v-for="fb in recentFeedbacks"
                                :key="fb.id"
                                class="rounded-xl border border-stone-100 bg-stone-50/70 p-3"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs font-bold text-stone-900">{{ fb.reviewer_name }}</span>
                                        <div class="flex items-center gap-0.5">
                                            <Star
                                                v-for="n in 5"
                                                :key="n"
                                                class="h-3 w-3"
                                                :class="n <= fb.rating ? 'fill-amber-400 text-amber-400' : 'text-stone-300'"
                                            />
                                        </div>
                                    </div>
                                    <span class="text-[11px] text-stone-400">{{ fb.created_at_human }}</span>
                                </div>
                                <p v-if="fb.comment" class="mt-1 text-xs text-stone-600">
                                    "{{ fb.comment }}"
                                </p>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
