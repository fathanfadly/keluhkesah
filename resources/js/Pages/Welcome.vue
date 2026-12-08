<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import {
    Star,
    ArrowRight,
    Store,
    ScanLine,
    BarChart3,
    CheckCircle2,
    Printer,
    ExternalLink,
    FileDown,
    Wifi,
    Check,
    Menu,
    X,
    ChevronDown,
    ChevronUp,
    MessageCircle,
    Mail,
    MapPin,
    ShieldCheck,
    Sparkles,
    Smartphone,
    TrendingUp,
    MessageSquareHeart,
    Coffee,
    Utensils,
    Stethoscope,
    Scissors,
    Building2,
    ShoppingBag,
} from 'lucide-vue-next';
import GoogleIcon from '@/Components/GoogleIcon.vue';
import BrandLogo from '@/Components/BrandLogo.vue';

const props = defineProps({
    demoBusiness: { type: Object, default: null },
    demoQrSvg: { type: String, required: true },
    salesPlans: { type: Array, default: () => [] },
    paymentMethodsLabel: { type: String, default: 'QRIS & e-Wallet' },
});

const mobileNavOpen = ref(false);
const activePlanFilter = ref('all');
const expandedPlanFeatures = reactive({});
const heroPreviewMode = ref('stand'); // 'stand' | 'simulate'
const simulatedRating = ref(5);
const openFaqIndex = ref(0);

const FEATURE_PREVIEW_LIMIT = 6;

const page = usePage();
const isLoggedIn = computed(() => Boolean(page.props.auth?.user));
const isStaff = computed(() => Boolean(page.props.auth?.user?.is_staff));
const site = computed(() => page.props.site || {});

const brandName = computed(() => (site.value.brand_name || '').trim() || 'Keluh Kesah');
const brandTagline = computed(
    () => (site.value.brand_tagline || '').trim() || 'Platform QR Ulasan & Suara Pelanggan',
);
const hasCustomHeroTitle = computed(() => Boolean((site.value.hero_title || '').trim()));
const heroTitle = computed(() =>
    hasCustomHeroTitle.value ? site.value.hero_title.trim() : 'Ubah Setiap Kunjungan Jadi',
);
const heroHighlight = computed(() =>
    hasCustomHeroTitle.value ? (site.value.hero_highlight || '').trim() : 'Ulasan Bintang 5',
);
const heroTitleSuffix = computed(() =>
    hasCustomHeroTitle.value ? (site.value.hero_title_suffix || '').trim() : 'di Google.',
);
const heroBadge = computed(() => (site.value.hero_badge ?? '').trim());
const heroSubtitle = computed(
    () =>
        (site.value.hero_subtitle || '').trim() ||
        'Cukup tempel link Google Maps usaha Anda — tanpa ribet cari Place ID. Pilih paket yang sesuai untuk mulai mengumpulkan ulasan pelanggan.',
);

const formatRupiah = (amount) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));

const displayPlans = computed(() =>
    (props.salesPlans || []).filter((plan) => plan && typeof plan === 'object'),
);

const digitalPlansCount = computed(
    () => displayPlans.value.filter((p) => p.fulfillment_type !== 'physical_nfc').length,
);
const physicalPlansCount = computed(
    () => displayPlans.value.filter((p) => p.fulfillment_type === 'physical_nfc').length,
);
const hasDigitalPlans = computed(() => digitalPlansCount.value > 0);
const hasPhysicalPlans = computed(() => physicalPlansCount.value > 0);

const showPlanFilters = computed(
    () => displayPlans.value.length > 3 && hasDigitalPlans.value && hasPhysicalPlans.value,
);

watch(showPlanFilters, (visible) => {
    if (!visible) {
        activePlanFilter.value = 'all';
    }
});

const filteredPlans = computed(() => {
    if (!showPlanFilters.value || activePlanFilter.value === 'all') {
        return displayPlans.value;
    }

    if (activePlanFilter.value === 'physical_nfc') {
        return displayPlans.value.filter((p) => p.fulfillment_type === 'physical_nfc');
    }

    return displayPlans.value.filter((p) => p.fulfillment_type !== 'physical_nfc');
});

const pricingGridClass = computed(() => {
    const count = filteredPlans.value.length;

    if (count <= 1) {
        return 'mx-auto max-w-md grid-cols-1';
    }

    if (count === 2) {
        return 'mx-auto max-w-4xl grid-cols-1 md:grid-cols-2';
    }

    if (count === 3) {
        return 'grid-cols-1 md:grid-cols-2 lg:grid-cols-3';
    }

    if (count === 4) {
        return 'grid-cols-1 sm:grid-cols-2 xl:grid-cols-4';
    }

    return 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3';
});

const pricingCardSpanClass = (index) => {
    if (filteredPlans.value.length === 3 && index === 2) {
        return 'md:col-span-2 md:mx-auto md:w-full md:max-w-md lg:col-span-1 lg:max-w-none';
    }

    return '';
};

const lowestPlanPrice = computed(() => {
    if (!displayPlans.value.length) return null;
    return Math.min(...displayPlans.value.map((p) => Math.max(0, Number(p.price || 0))));
});

const fulfillmentSummaryText = computed(() => {
    if (hasDigitalPlans.value && hasPhysicalPlans.value) {
        return 'PDF Siap Print & Stand Akrilik + NFC';
    }
    if (hasPhysicalPlans.value) {
        return 'Stand Akrilik + NFC siap kirim';
    }
    if (hasDigitalPlans.value) {
        return 'PDF Siap Print langsung unduh';
    }
    return 'Aktivasi cepat tanpa langganan';
});

const stepTwoTitle = computed(() => {
    if (hasDigitalPlans.value && hasPhysicalPlans.value) {
        return 'Pilih PDF Print atau Akrilik + NFC';
    }
    if (hasPhysicalPlans.value) {
        return 'Pesan Stand Akrilik + NFC Anda';
    }
    return 'Unduh PDF QR Siap Print Instan';
});

const stepTwoDescription = computed(() => {
    const pay = props.paymentMethodsLabel || 'QRIS & e-Wallet';
    if (hasDigitalPlans.value && hasPhysicalPlans.value) {
        return `Bayar praktis via ${pay}. File PDF siap print langsung terbuka detik itu juga, atau pilih Stand Akrilik + NFC yang kami produksi dan kirim ke tempat usaha Anda.`;
    }
    if (hasPhysicalPlans.value) {
        return `Bayar praktis via ${pay}. Tim kami langsung memproduksi dan mengirimkan Stand Akrilik + NFC siap pakai ke alamat tempat usaha Anda.`;
    }
    return `Bayar praktis via ${pay}. File PDF QR resolusi tinggi langsung terbuka dan siap dicetak untuk meja kasir tempat usaha Anda.`;
});

const pricingSubtitle = computed(() => {
    const custom = (site.value.pricing_subtitle || '').trim();
    if (custom) return custom;
    if (hasDigitalPlans.value && hasPhysicalPlans.value) {
        return 'Pilih cetak sendiri lewat PDF hemat atau Stand Akrilik + NFC yang dikirim langsung ke tempat usaha Anda.';
    }
    return 'Pilih paket terbaik sesuai kebutuhan dan jumlah cabang usaha Anda.';
});

const sanitizedWhatsapp = computed(() =>
    String(site.value.whatsapp_admin || '').replace(/\D+/g, ''),
);
const whatsappHref = computed(() =>
    sanitizedWhatsapp.value.length >= 9 ? `https://wa.me/${sanitizedWhatsapp.value}` : null,
);

const normalizedFeatures = (plan) =>
    Array.isArray(plan?.features)
        ? plan.features.map((f) => String(f || '').trim()).filter(Boolean)
        : [];

const visibleFeatures = (plan) => {
    const list = normalizedFeatures(plan);
    if (expandedPlanFeatures[plan.code] || list.length <= FEATURE_PREVIEW_LIMIT) {
        return list;
    }
    return list.slice(0, FEATURE_PREVIEW_LIMIT);
};

const togglePlanFeatures = (planCode) => {
    expandedPlanFeatures[planCode] = !expandedPlanFeatures[planCode];
};

const footerTagline = computed(
    () => (site.value.footer_tagline || '').trim() || `${brandName.value} — ${brandTagline.value}`,
);

const primaryCtaHref = computed(() =>
    isLoggedIn.value ? (isStaff.value ? '/admin' : '/businesses/create') : '/register',
);

const industryItems = [
    { label: 'Kafe & Coffee Shop', icon: Coffee },
    { label: 'Restoran & Bakery', icon: Utensils },
    { label: 'Klinik & Dental', icon: Stethoscope },
    { label: 'Barbershop & Salon', icon: Scissors },
    { label: 'Hotel & Villa', icon: Building2 },
    { label: 'Toko & Retail', icon: ShoppingBag },
];

const faqs = computed(() => {
    const priceNote =
        lowestPlanPrice.value === null
            ? 'sekali bayar tanpa biaya langganan bulanan'
            : lowestPlanPrice.value === 0
              ? 'tersedia mulai gratis (Rp0) tanpa biaya bulanan'
              : `mulai ${formatRupiah(lowestPlanPrice.value)} sekali bayar tanpa biaya bulanan`;

    return [
        {
            q: 'Apakah benar sekali bayar tanpa biaya bulanan?',
            a: `Benar. Seluruh paket ${brandName.value} bersifat ${priceNote}. QR Code dan halaman ulasan usaha Anda tetap aktif selamanya selama usaha beroperasi.`,
        },
        {
            q: 'Apakah saya harus mencari Google Place ID secara manual?',
            a: 'Tidak perlu. Anda cukup menyalin link profil usaha dari aplikasi Google Maps lalu menempelkannya di formulir — sistem otomatis membaca Place ID dan membuat tautan tulis ulasan langsung.',
        },
        {
            q: 'Bagaimana sistem menangani pelanggan yang kurang puas?',
            a: 'Pelanggan yang memberi bintang 4–5 langsung diarahkan ke halaman Google Review usaha Anda. Sementara bintang 1–3 diarahkan ke kotak masukan privat agar Anda bisa memperbaiki layanan lebih cepat.',
        },
        {
            q: 'Metode pembayaran apa saja yang tersedia & kapan QR aktif?',
            a: `Pembayaran mendukung ${props.paymentMethodsLabel || 'QRIS & e-Wallet'}. Untuk paket PDF digital, file siap cetak langsung terbuka otomatis begitu pembayaran terkonfirmasi.`,
        },
    ];
});

const toggleFaq = (idx) => {
    openFaqIndex.value = openFaqIndex.value === idx ? -1 : idx;
};

const isPositiveSim = computed(() => simulatedRating.value >= 4);
</script>

<template>
    <Head :title="brandTagline" />

    <div class="min-h-screen overflow-x-clip bg-[#FAFAF8] text-stone-900">
        <!-- Navbar -->
        <header class="sticky top-0 z-30 border-b border-stone-200/80 bg-[#FAFAF8]/88 backdrop-blur-md">
            <div class="mx-auto flex h-16 max-w-[1280px] items-center justify-between gap-2.5 px-4 sm:gap-4 sm:px-6">
                <!-- Left: Brand -->
                <Link href="/" class="group flex min-w-0 items-center gap-2.5">
                    <BrandLogo size-class="h-8 w-8 shrink-0 transition-transform duration-200 group-hover:scale-105" />
                    <span class="max-w-[140px] truncate text-[15px] font-extrabold tracking-tight text-stone-950 sm:max-w-[220px] sm:text-base md:max-w-[240px]">
                        {{ brandName }}
                    </span>
                </Link>

                <!-- Center: Refined Pill Navigation -->
                <nav
                    aria-label="Navigasi landing page"
                    class="hidden shrink-0 items-center gap-0.5 rounded-full border border-stone-200/90 bg-white/90 p-1 shadow-2xs md:flex"
                >
                    <a
                        href="#keunggulan"
                        class="rounded-full px-3.5 py-1.5 text-[13px] font-medium whitespace-nowrap text-stone-600 transition-colors hover:bg-stone-100 hover:text-stone-950"
                    >
                        Keunggulan
                    </a>
                    <a
                        href="#cara-kerja"
                        class="rounded-full px-3.5 py-1.5 text-[13px] font-medium whitespace-nowrap text-stone-600 transition-colors hover:bg-stone-100 hover:text-stone-950"
                    >
                        Cara Kerja
                    </a>
                    <a
                        href="#paket-harga"
                        class="rounded-full px-3.5 py-1.5 text-[13px] font-medium whitespace-nowrap text-stone-600 transition-colors hover:bg-stone-100 hover:text-stone-950"
                    >
                        Harga Paket
                    </a>
                    <Link
                        href="/demo-review"
                        class="rounded-full px-3.5 py-1.5 text-[13px] font-medium whitespace-nowrap text-stone-600 transition-colors hover:bg-stone-100 hover:text-stone-950"
                    >
                        Demo Live
                    </Link>
                </nav>

                <!-- Right: Auth / CTA -->
                <div class="flex shrink-0 items-center gap-1.5 sm:gap-2">
                    <template v-if="isLoggedIn">
                        <Link
                            :href="isStaff ? '/admin' : '/dashboard'"
                            class="inline-flex h-9 items-center gap-1.5 rounded-full bg-[#26463B] px-3.5 text-xs font-bold whitespace-nowrap text-[#F2EBE0] shadow-xs transition-colors hover:bg-emerald-800 sm:px-4"
                        >
                            <span>{{ isStaff ? 'Panel Admin' : 'Dashboard' }}</span>
                            <ArrowRight class="h-3.5 w-3.5 shrink-0" />
                        </Link>
                    </template>
                    <template v-else>
                        <Link
                            href="/login"
                            class="hidden h-9 items-center rounded-full px-3.5 text-xs font-semibold whitespace-nowrap text-stone-700 transition-colors hover:bg-stone-200/70 hover:text-stone-950 sm:inline-flex"
                        >
                            Masuk
                        </Link>
                        <Link
                            href="/register"
                            class="inline-flex h-9 items-center gap-1.5 rounded-full bg-[#26463B] px-3.5 text-xs font-bold whitespace-nowrap text-[#F2EBE0] shadow-xs transition-colors hover:bg-emerald-800 sm:px-4"
                        >
                            <span>Mulai Gratis</span>
                            <ArrowRight class="h-3.5 w-3.5 shrink-0" />
                        </Link>
                    </template>

                    <button
                        type="button"
                        @click="mobileNavOpen = !mobileNavOpen"
                        class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-stone-200 bg-white text-stone-700 transition-colors hover:bg-stone-50 md:hidden"
                        :aria-expanded="mobileNavOpen"
                        aria-label="Toggle Menu"
                    >
                        <Menu v-if="!mobileNavOpen" class="h-4 w-4" />
                        <X v-else class="h-4 w-4" />
                    </button>
                </div>
            </div>

            <!-- Mobile Drawer -->
            <div v-if="mobileNavOpen" class="border-t border-stone-200/80 bg-white px-4 py-3.5 shadow-lg md:hidden">
                <div class="flex flex-col gap-1">
                    <a
                        href="#keunggulan"
                        @click="mobileNavOpen = false"
                        class="rounded-xl px-3.5 py-2.5 text-sm font-medium text-stone-700 hover:bg-stone-100"
                    >
                        Keunggulan
                    </a>
                    <a
                        href="#cara-kerja"
                        @click="mobileNavOpen = false"
                        class="rounded-xl px-3.5 py-2.5 text-sm font-medium text-stone-700 hover:bg-stone-100"
                    >
                        Cara Kerja
                    </a>
                    <a
                        href="#paket-harga"
                        @click="mobileNavOpen = false"
                        class="rounded-xl px-3.5 py-2.5 text-sm font-medium text-stone-700 hover:bg-stone-100"
                    >
                        Harga Paket
                    </a>
                    <Link
                        href="/demo-review"
                        @click="mobileNavOpen = false"
                        class="rounded-xl px-3.5 py-2.5 text-sm font-medium text-stone-700 hover:bg-stone-100"
                    >
                        Coba Halaman Demo
                    </Link>
                    <Link
                        v-if="!isLoggedIn"
                        href="/login"
                        @click="mobileNavOpen = false"
                        class="mt-1.5 rounded-xl border border-stone-200 px-3.5 py-2.5 text-center text-sm font-semibold text-stone-800 hover:bg-stone-50"
                    >
                        Masuk ke Akun
                    </Link>
                </div>
            </div>
        </header>

        <!-- Editorial Hero Section -->
        <section class="relative overflow-hidden pt-10 pb-16 sm:pt-16 sm:pb-24 lg:pt-20 lg:pb-28">
            <!-- Subtle Editorial Surface Accent -->
            <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-x-0 top-0 -z-10 h-[540px] bg-[radial-gradient(ellipse_at_top_right,_rgba(38,70,59,0.08),_transparent_58%),radial-gradient(ellipse_at_top_left,_rgba(242,235,224,0.65),_transparent_52%)]"
            />

            <div class="mx-auto grid max-w-[1280px] grid-cols-1 items-center gap-10 px-4 sm:gap-12 sm:px-6 lg:grid-cols-12 lg:gap-10">
                <!-- Left Copy -->
                <div class="min-w-0 lg:col-span-7">
                    <div
                        v-if="heroBadge"
                        class="mb-6 inline-flex max-w-full items-center gap-2 rounded-full border border-emerald-200/90 bg-white px-3.5 py-1.5 text-xs leading-snug font-semibold text-emerald-900 shadow-2xs"
                    >
                        <GoogleIcon class="h-4 w-4 shrink-0" />
                        <span class="min-w-0 break-words">{{ heroBadge }}</span>
                    </div>

                    <h1 class="break-words text-3xl leading-[1.09] font-extrabold tracking-tight text-stone-950 sm:text-4xl md:text-5xl lg:text-[3.5rem]">
                        <span>{{ heroTitle }}</span>
                        <template v-if="heroHighlight">
                            {{ ' ' }}<span class="relative inline-block text-[#26463B]">
                                <span class="relative z-10">{{ heroHighlight }}</span>
                                <span
                                    aria-hidden="true"
                                    class="absolute inset-x-0 bottom-1 -z-0 h-2.5 rounded-sm bg-[#F2EBE0] sm:bottom-1.5 sm:h-3"
                                />
                            </span>
                        </template>
                        <template v-if="heroTitleSuffix">
                            {{ ' ' }}<span>{{ heroTitleSuffix }}</span>
                        </template>
                    </h1>

                    <p class="mt-5 max-w-xl break-words text-base leading-relaxed text-stone-600 sm:text-lg">
                        {{ heroSubtitle }}
                    </p>

                    <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
                        <Link
                            :href="primaryCtaHref"
                            class="inline-flex items-center justify-center gap-2 rounded-2xl bg-[#26463B] px-6 py-3.5 text-center text-sm font-bold text-[#F2EBE0] shadow-lg shadow-emerald-950/15 transition-all hover:-translate-y-0.5 hover:bg-emerald-800"
                        >
                            <span>{{ isStaff ? 'Masuk ke Panel Admin' : 'Daftarkan Usaha Sekarang' }}</span>
                            <ArrowRight class="h-4 w-4 shrink-0" />
                        </Link>

                        <Link
                            href="/demo-review"
                            class="inline-flex items-center justify-center gap-2 rounded-2xl border border-stone-300/90 bg-white px-5 py-3.5 text-center text-sm font-semibold text-stone-800 shadow-2xs transition-all hover:border-stone-400 hover:bg-stone-50"
                        >
                            <span>Coba Halaman Review Demo</span>
                            <ExternalLink class="h-4 w-4 shrink-0 text-stone-500" />
                        </Link>
                    </div>

                    <!-- Dynamic Trust Metrics Row -->
                    <div class="mt-9 grid grid-cols-1 gap-3 border-t border-stone-200/80 pt-6 sm:grid-cols-3 sm:gap-4">
                        <div class="flex items-start gap-2.5">
                            <div class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-[#26463B]">
                                <CheckCircle2 class="h-4 w-4" />
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-stone-900">Tanpa Place ID Manual</p>
                                <p class="text-[11px] leading-snug text-stone-500">Tempel link Maps langsung jadi</p>
                            </div>
                        </div>

                        <div v-if="lowestPlanPrice !== null" class="flex items-start gap-2.5">
                            <div class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-[#26463B]">
                                <ShieldCheck class="h-4 w-4" />
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-stone-900 tabular-nums">
                                    {{ lowestPlanPrice === 0 ? 'Mulai Gratis Rp0' : `Mulai ${formatRupiah(lowestPlanPrice)}` }}
                                </p>
                                <p class="text-[11px] leading-snug text-stone-500">Sekali bayar, aktif selamanya</p>
                            </div>
                        </div>

                        <div class="flex items-start gap-2.5">
                            <div class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-[#26463B]">
                                <Sparkles class="h-4 w-4" />
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-stone-900">Format Fleksibel</p>
                                <p class="break-words text-[11px] leading-snug text-stone-500">{{ fulfillmentSummaryText }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Interactive Dual-Mode Tabletop Stand Showcase -->
                <div class="min-w-0 lg:col-span-5">
                    <div class="relative mx-auto w-full max-w-[420px]">
                        <!-- Decorative Warm Cream Frame Backplate -->
                        <div
                            aria-hidden="true"
                            class="absolute -inset-2.5 -z-10 rounded-[2.4rem] bg-gradient-to-br from-[#F2EBE0] via-[#F2EBE0]/60 to-emerald-100/50 blur-[1px]"
                        />

                        <div class="overflow-hidden rounded-[2rem] border border-stone-200/90 bg-white shadow-2xl shadow-emerald-950/10">
                            <!-- Mode Switcher Header -->
                            <div class="flex items-center justify-between gap-2 border-b border-stone-100 bg-[#FAFAF8] px-4 py-3">
                                <span class="inline-flex items-center gap-1.5 text-[11px] font-bold tracking-wide text-stone-500 uppercase">
                                    <span class="h-2 w-2 rounded-full bg-emerald-600" />
                                    Pratinjau Interaktif
                                </span>
                                <div class="inline-flex rounded-full border border-stone-200 bg-white p-0.5 text-[11px] font-semibold">
                                    <button
                                        type="button"
                                        @click="heroPreviewMode = 'stand'"
                                        class="rounded-full px-2.5 py-1 transition-colors"
                                        :class="
                                            heroPreviewMode === 'stand'
                                                ? 'bg-[#26463B] text-[#F2EBE0]'
                                                : 'text-stone-600 hover:text-stone-900'
                                        "
                                    >
                                        Stand QR
                                    </button>
                                    <button
                                        type="button"
                                        @click="heroPreviewMode = 'simulate'"
                                        class="rounded-full px-2.5 py-1 transition-colors"
                                        :class="
                                            heroPreviewMode === 'simulate'
                                                ? 'bg-[#26463B] text-[#F2EBE0]'
                                                : 'text-stone-600 hover:text-stone-900'
                                        "
                                    >
                                        Tes Rating
                                    </button>
                                </div>
                            </div>

                            <!-- Mode 1: Real Scannable Stand QR Preview -->
                            <div v-if="heroPreviewMode === 'stand'" class="p-5 text-center sm:p-6">
                                <!-- Tabletop Acrylic Stand Mockup -->
                                <div class="mx-auto rounded-3xl bg-[#26463B] p-5 text-[#F2EBE0] shadow-inner sm:p-6">
                                    <div class="mx-auto mb-3 inline-flex max-w-full items-center gap-1.5 rounded-full bg-white/12 px-3 py-1 text-[11px] font-semibold tracking-wide text-[#F2EBE0]">
                                        <GoogleIcon class="h-3.5 w-3.5 shrink-0" />
                                        <span class="truncate">Google Review Stand</span>
                                    </div>

                                    <h2 class="break-words text-lg font-extrabold tracking-tight text-white sm:text-xl">
                                        {{ demoBusiness ? demoBusiness.name : 'Kopi Senja Nusantara' }}
                                    </h2>
                                    <p class="mt-1 text-xs text-[#F2EBE0]/80">
                                        Scan QR atau tap HP Anda untuk beri ulasan
                                    </p>

                                    <div class="my-3.5 flex items-center justify-center gap-1">
                                        <Star
                                            v-for="n in 5"
                                            :key="n"
                                            class="h-4 w-4 fill-amber-400 text-amber-400"
                                        />
                                    </div>

                                    <!-- Real Generated QR Code SVG -->
                                    <div class="mx-auto inline-flex max-w-full items-center justify-center rounded-2xl bg-white p-3 shadow-md">
                                        <div class="h-36 w-36 sm:h-40 sm:w-40 [&>svg]:h-full [&>svg]:w-full" v-html="demoQrSvg" />
                                    </div>

                                    <div class="mt-4 flex items-center justify-center gap-2 font-mono text-[11px] text-[#F2EBE0]/85">
                                        <ScanLine class="h-3.5 w-3.5 shrink-0" />
                                        <span>Scan langsung pakai kamera HP Anda</span>
                                    </div>
                                </div>

                                <div class="mt-3.5 flex items-center justify-between gap-2 px-1 text-xs">
                                    <span class="text-stone-500">Ingin tes alur bintang 1–5?</span>
                                    <button
                                        type="button"
                                        @click="heroPreviewMode = 'simulate'"
                                        class="inline-flex items-center gap-1 font-bold text-[#26463B] hover:underline"
                                    >
                                        <span>Coba di sini</span>
                                        <ArrowRight class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            </div>

                            <!-- Mode 2: Interactive Smart-Routing Simulator -->
                            <div v-else class="p-5 sm:p-6">
                                <div class="text-center">
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-[#F2EBE0] px-3 py-1 text-[11px] font-bold text-[#26463B]">
                                        <Smartphone class="h-3.5 w-3.5" />
                                        Simulasi Layar HP Pelanggan
                                    </span>
                                    <h3 class="mt-3 break-words text-base font-extrabold text-stone-950">
                                        Bagaimana pengalaman Anda di {{ demoBusiness ? demoBusiness.name : 'usaha ini' }}?
                                    </h3>
                                    <p class="mt-1 text-xs text-stone-500">
                                        Klik bintang di bawah untuk melihat respons otomatis sistem:
                                    </p>

                                    <div class="my-5 flex items-center justify-center gap-1.5" role="radiogroup" aria-label="Simulasi rating pelanggan">
                                        <button
                                            v-for="star in 5"
                                            :key="star"
                                            type="button"
                                            @click="simulatedRating = star"
                                            class="rounded-xl p-1.5 transition-transform hover:scale-110 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700"
                                            :aria-label="`Pilih ${star} bintang`"
                                        >
                                            <Star
                                                class="h-8 w-8 transition-colors"
                                                :class="
                                                    star <= simulatedRating
                                                        ? 'fill-amber-400 text-amber-400'
                                                        : 'fill-stone-100 text-stone-300'
                                                "
                                            />
                                        </button>
                                    </div>
                                </div>

                                <!-- Routing Outcome Card -->
                                <div
                                    class="rounded-2xl border p-4 transition-colors"
                                    :class="
                                        isPositiveSim
                                            ? 'border-emerald-200 bg-emerald-50/80'
                                            : 'border-amber-200 bg-[#F2EBE0]/70'
                                    "
                                >
                                    <div class="flex items-start gap-3">
                                        <div
                                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl"
                                            :class="
                                                isPositiveSim
                                                    ? 'bg-[#26463B] text-[#F2EBE0]'
                                                    : 'bg-amber-600 text-white'
                                            "
                                        >
                                            <GoogleIcon v-if="isPositiveSim" class="h-4 w-4" />
                                            <MessageSquareHeart v-else class="h-4 w-4" />
                                        </div>
                                        <div class="min-w-0">
                                            <p class="text-xs font-extrabold text-stone-950">
                                                {{
                                                    isPositiveSim
                                                        ? `Rating ${simulatedRating}★ → Langsung ke Google Review`
                                                        : `Rating ${simulatedRating}★ → Masuk Masukan Privat`
                                                }}
                                            </p>
                                            <p class="mt-1 text-xs leading-relaxed text-stone-600">
                                                {{
                                                    isPositiveSim
                                                        ? 'Pelanggan puas langsung diarahkan 1-klik ke kolom tulis ulasan Google Maps untuk menaikkan rating bisnis Anda.'
                                                        : 'Keluhan ditampung langsung di dashboard owner agar tim Anda bisa menindaklanjuti sebelum pelanggan kecewa di publik.'
                                                }}
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-4 flex items-center justify-between gap-2 text-xs">
                                    <button
                                        type="button"
                                        @click="heroPreviewMode = 'stand'"
                                        class="font-semibold text-stone-600 hover:text-stone-950"
                                    >
                                        ← Lihat Stand QR
                                    </button>
                                    <Link
                                        href="/demo-review"
                                        class="inline-flex items-center gap-1 font-bold text-[#26463B] hover:underline"
                                    >
                                        <span>Buka Demo Penuh</span>
                                        <ExternalLink class="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Hospitality & Business Category Strip -->
        <section class="border-y border-stone-200/80 bg-white py-6">
            <div class="mx-auto max-w-[1280px] px-4 sm:px-6">
                <div class="flex flex-col items-center justify-between gap-4 lg:flex-row">
                    <p class="shrink-0 text-xs font-bold tracking-wider text-stone-400 uppercase">
                        Dirancang untuk meja kasir &amp; resepsionis
                    </p>
                    <div class="flex flex-wrap items-center justify-center gap-2 sm:gap-2.5 lg:justify-end">
                        <span
                            v-for="item in industryItems"
                            :key="item.label"
                            class="inline-flex items-center gap-1.5 rounded-full border border-stone-200/80 bg-[#FAFAF8] px-3 py-1.5 text-xs font-medium text-stone-700"
                        >
                            <component :is="item.icon" class="h-3.5 w-3.5 text-[#26463B]" />
                            <span>{{ item.label }}</span>
                        </span>
                    </div>
                </div>
            </div>
        </section>

        <!-- Editorial Bento: Why Smart QR Review Works -->
        <section id="keunggulan" class="scroll-mt-20 py-16 sm:py-24">
            <div class="mx-auto max-w-[1280px] px-4 sm:px-6">
                <div class="max-w-2xl">
                    <span class="text-xs font-bold tracking-widest text-[#26463B] uppercase">Kenapa {{ brandName }}?</span>
                    <h2 class="mt-2 break-words text-2xl font-extrabold tracking-tight text-stone-950 sm:text-3xl lg:text-4xl">
                        Lebih banyak bintang 5 di Google, lebih cepat dengar masukan pelanggan
                    </h2>
                    <p class="mt-3 text-sm leading-relaxed text-stone-600 sm:text-base">
                        Kebanyakan pelanggan puas lupa menulis ulasan karena ribet mencari nama toko di Google Maps. Dengan 1 scan di kasir, prosesnya selesai dalam 15 detik.
                    </p>
                </div>

                <div class="mt-10 grid grid-cols-1 gap-6 lg:grid-cols-12">
                    <!-- Editorial Photography Card -->
                    <div class="overflow-hidden rounded-3xl border border-stone-200/90 bg-white shadow-xs lg:col-span-7">
                        <div class="relative aspect-[16/10] w-full overflow-hidden bg-[#26463B]">
                            <img
                                src="/og-image.jpg?v=1"
                                :alt="`Stand QR Review ${brandName} di meja kasir`"
                                loading="lazy"
                                class="h-full w-full object-cover"
                            />
                            <div class="absolute inset-0 bg-gradient-to-t from-[#142620]/85 via-[#142620]/20 to-transparent" />
                            <div class="absolute inset-x-0 bottom-0 p-5 text-white sm:p-7">
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-[#F2EBE0] px-3 py-1 text-[11px] font-bold text-[#26463B]">
                                    <TrendingUp class="h-3.5 w-3.5" />
                                    Pengalaman Tanpa Install Aplikasi
                                </span>
                                <h3 class="mt-2.5 text-lg font-extrabold tracking-tight text-white sm:text-2xl">
                                    Cukup letakkan di meja kasir — pelanggan scan atau tap HP langsung terbuka
                                </h3>
                            </div>
                        </div>
                    </div>

                    <!-- Right Stacked Value Pillars -->
                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:col-span-5 lg:grid-cols-1">
                        <div class="flex flex-col justify-between rounded-3xl border border-stone-200/90 bg-white p-6 shadow-xs">
                            <div>
                                <div class="inline-flex h-11 w-11 items-center justify-center rounded-2xl bg-emerald-50 text-[#26463B]">
                                    <Star class="h-5 w-5 fill-amber-400 text-amber-500" />
                                </div>
                                <h3 class="mt-4 text-base font-bold text-stone-950 sm:text-lg">
                                    Alur Pintar Bintang 4–5 &amp; Masukan Privat
                                </h3>
                                <p class="mt-2 text-sm leading-relaxed text-stone-600">
                                    Pelanggan puas langsung diarahkan menulis ulasan di Google Maps, sedangkan kritik atau saran masuk privat ke dashboard Anda secara real-time.
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-col justify-between rounded-3xl border border-[#26463B]/15 bg-[#26463B] p-6 text-[#F2EBE0] shadow-md shadow-emerald-950/10">
                            <div>
                                <div class="inline-flex h-11 w-11 items-center justify-center rounded-2xl bg-white/12 text-[#F2EBE0]">
                                    <BarChart3 class="h-5 w-5" />
                                </div>
                                <h3 class="mt-4 text-base font-bold text-white sm:text-lg">
                                    Dashboard Analitik &amp; Multi-Cabang
                                </h3>
                                <p class="mt-2 text-sm leading-relaxed text-[#F2EBE0]/85">
                                    Pantau total scan harian, klik ke Google Review, serta riwayat masukan pelanggan dari satu dashboard — bisa ganti link Google Maps kapan saja tanpa cetak ulang QR.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- How It Works -->
        <section id="cara-kerja" class="scroll-mt-20 border-t border-stone-200/80 bg-white py-16 sm:py-24">
            <div class="mx-auto max-w-[1280px] px-4 sm:px-6">
                <div class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
                    <div class="max-w-2xl">
                        <span class="text-xs font-bold tracking-widest text-[#26463B] uppercase">Alur Kerja</span>
                        <h2 class="mt-2 text-2xl font-extrabold tracking-tight text-stone-950 sm:text-3xl">
                            Tiga langkah sederhana dari daftar hingga banjir ulasan Google
                        </h2>
                    </div>
                    <Link
                        :href="primaryCtaHref"
                        class="inline-flex items-center gap-1.5 text-sm font-bold text-[#26463B] hover:underline"
                    >
                        <span>Mulai pasang di usaha Anda</span>
                        <ArrowRight class="h-4 w-4" />
                    </Link>
                </div>

                <div class="mt-10 grid grid-cols-1 gap-5 sm:mt-12 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3">
                    <div class="group relative flex flex-col rounded-3xl border border-stone-200/90 bg-[#FAFAF8] p-6 transition-all hover:border-emerald-300/80 hover:bg-white hover:shadow-md">
                        <div class="mb-5 flex items-center justify-between">
                            <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#26463B] text-[#F2EBE0]">
                                <Store class="h-5 w-5" />
                            </div>
                            <span class="rounded-full bg-[#F2EBE0] px-2.5 py-1 font-mono text-xs font-bold text-[#26463B]">01</span>
                        </div>
                        <h3 class="text-base font-bold text-stone-950">Tempel Link Google Maps</h3>
                        <p class="mt-2 text-sm leading-relaxed text-stone-600">
                            Cukup salin link usaha Anda dari aplikasi Google Maps lalu tempel di form. Sistem <strong>otomatis mendeteksi Google Place ID</strong> Anda dalam hitungan detik.
                        </p>
                    </div>

                    <div class="group relative flex flex-col rounded-3xl border border-stone-200/90 bg-[#FAFAF8] p-6 transition-all hover:border-emerald-300/80 hover:bg-white hover:shadow-md">
                        <div class="mb-5 flex items-center justify-between">
                            <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#26463B] text-[#F2EBE0]">
                                <Printer class="h-5 w-5" />
                            </div>
                            <span class="rounded-full bg-[#F2EBE0] px-2.5 py-1 font-mono text-xs font-bold text-[#26463B]">02</span>
                        </div>
                        <h3 class="text-base font-bold text-stone-950">{{ stepTwoTitle }}</h3>
                        <p class="mt-2 text-sm leading-relaxed text-stone-600">
                            {{ stepTwoDescription }}
                        </p>
                    </div>

                    <div class="group relative flex flex-col rounded-3xl border border-stone-200/90 bg-[#FAFAF8] p-6 transition-all hover:border-emerald-300/80 hover:bg-white hover:shadow-md sm:col-span-2 lg:col-span-1">
                        <div class="mb-5 flex items-center justify-between">
                            <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#26463B] text-[#F2EBE0]">
                                <BarChart3 class="h-5 w-5" />
                            </div>
                            <span class="rounded-full bg-[#F2EBE0] px-2.5 py-1 font-mono text-xs font-bold text-[#26463B]">03</span>
                        </div>
                        <h3 class="text-base font-bold text-stone-950">Pelanggan Scan &amp; Pantau Analitik</h3>
                        <p class="mt-2 text-sm leading-relaxed text-stone-600">
                            Pelanggan scan QR atau tap NFC, pilih rating, dan langsung diarahkan ke Google Review. Semua statistik scan &amp; keluh kesah tercatat rapi di dashboard.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Pricing Packages -->
        <section id="paket-harga" class="scroll-mt-20 border-t border-stone-200/80 bg-[#FAFAF8] py-16 sm:py-24">
            <div class="mx-auto max-w-[1280px] px-4 sm:px-6">
                <div class="mx-auto max-w-2xl text-center">
                    <span class="text-xs font-bold tracking-widest text-[#26463B] uppercase">Pilihan Paket</span>
                    <h2 class="mt-2 break-words text-2xl font-extrabold tracking-tight text-stone-950 sm:text-3xl lg:text-4xl">
                        {{ (site.pricing_title || '').trim() || 'Satu kali bayar, tanpa biaya bulanan' }}
                    </h2>
                    <p class="mt-3 break-words text-sm leading-relaxed text-stone-600 sm:text-base">
                        {{ pricingSubtitle }}
                    </p>
                </div>

                <!-- Dynamic Filter Pills (auto-appears when >3 plans across both Digital & Physical types) -->
                <div
                    v-if="showPlanFilters"
                    class="mt-8 flex flex-wrap items-center justify-center gap-2"
                    role="tablist"
                    aria-label="Filter kategori paket"
                >
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activePlanFilter === 'all'"
                        @click="activePlanFilter = 'all'"
                        class="rounded-full px-4 py-2 text-xs font-semibold transition-colors"
                        :class="
                            activePlanFilter === 'all'
                                ? 'bg-[#26463B] text-[#F2EBE0] shadow-xs'
                                : 'border border-stone-200 bg-white text-stone-700 hover:bg-stone-100'
                        "
                    >
                        Semua Paket ({{ displayPlans.length }})
                    </button>
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activePlanFilter === 'digital'"
                        @click="activePlanFilter = 'digital'"
                        class="inline-flex items-center gap-1.5 rounded-full px-4 py-2 text-xs font-semibold transition-colors"
                        :class="
                            activePlanFilter === 'digital'
                                ? 'bg-[#26463B] text-[#F2EBE0] shadow-xs'
                                : 'border border-stone-200 bg-white text-stone-700 hover:bg-stone-100'
                        "
                    >
                        <FileDown class="h-3.5 w-3.5" />
                        <span>PDF Siap Print ({{ digitalPlansCount }})</span>
                    </button>
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activePlanFilter === 'physical_nfc'"
                        @click="activePlanFilter = 'physical_nfc'"
                        class="inline-flex items-center gap-1.5 rounded-full px-4 py-2 text-xs font-semibold transition-colors"
                        :class="
                            activePlanFilter === 'physical_nfc'
                                ? 'bg-[#26463B] text-[#F2EBE0] shadow-xs'
                                : 'border border-stone-200 bg-white text-stone-700 hover:bg-stone-100'
                        "
                    >
                        <Wifi class="h-3.5 w-3.5" />
                        <span>Stand Akrilik + NFC ({{ physicalPlansCount }})</span>
                    </button>
                </div>

                <!-- Dynamic Plans Grid -->
                <div
                    v-if="filteredPlans.length > 0"
                    class="mt-10 grid auto-rows-fr gap-6 sm:mt-12"
                    :class="pricingGridClass"
                >
                    <article
                        v-for="(plan, index) in filteredPlans"
                        :key="plan.code || index"
                        class="relative flex h-full min-w-0 flex-col justify-between rounded-3xl p-6 transition-all duration-200 sm:p-7"
                        :class="[
                            plan.is_highlighted
                                ? 'border-2 border-[#26463B] bg-[#26463B] text-white shadow-2xl shadow-emerald-950/15 ring-4 ring-[#F2EBE0]/70'
                                : 'border border-stone-200/90 bg-white text-stone-900 shadow-xs hover:-translate-y-0.5 hover:border-emerald-300/80 hover:shadow-lg',
                            pricingCardSpanClass(index),
                        ]"
                    >
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div
                                    class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl"
                                    :class="
                                        plan.is_highlighted
                                            ? 'bg-white/12 text-[#F2EBE0]'
                                            : 'bg-emerald-50 text-[#26463B]'
                                    "
                                >
                                    <Wifi v-if="plan.fulfillment_type === 'physical_nfc'" class="h-5 w-5" />
                                    <FileDown v-else class="h-5 w-5" />
                                </div>
                                <span
                                    v-if="plan.badge"
                                    class="max-w-full rounded-full px-3 py-1 text-[11px] leading-tight font-bold break-words"
                                    :class="
                                        plan.is_highlighted
                                            ? 'bg-[#F2EBE0] text-emerald-950'
                                            : 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200/80'
                                    "
                                >
                                    {{ plan.badge }}
                                </span>
                            </div>

                            <h3
                                class="mt-5 break-words text-lg leading-snug font-extrabold tracking-tight sm:text-xl"
                                :class="plan.is_highlighted ? 'text-white' : 'text-stone-950'"
                            >
                                {{ plan.name }}
                            </h3>

                            <p
                                v-if="plan.quota"
                                class="mt-2 inline-flex items-center rounded-lg px-2.5 py-0.5 text-[11px] font-semibold"
                                :class="
                                    plan.is_highlighted
                                        ? 'bg-white/12 text-[#F2EBE0]'
                                        : 'bg-stone-100 text-stone-700'
                                "
                            >
                                Kuota {{ plan.quota }} usaha / outlet
                            </p>

                            <p
                                v-if="plan.description"
                                class="mt-3 break-words text-xs leading-relaxed sm:text-sm"
                                :class="plan.is_highlighted ? 'text-emerald-100/90' : 'text-stone-600'"
                            >
                                {{ plan.description }}
                            </p>

                            <div
                                class="mt-6 flex flex-wrap items-baseline gap-x-2 gap-y-0.5 border-y py-4"
                                :class="plan.is_highlighted ? 'border-white/12' : 'border-stone-100'"
                            >
                                <span
                                    class="text-2xl font-extrabold tracking-tight tabular-nums sm:text-3xl"
                                    :class="plan.is_highlighted ? 'text-[#F2EBE0]' : 'text-stone-950'"
                                >
                                    {{ Number(plan.price || 0) === 0 ? 'Gratis' : formatRupiah(plan.price) }}
                                </span>
                                <span
                                    v-if="Number(plan.price || 0) > 0"
                                    class="text-xs font-medium whitespace-nowrap"
                                    :class="plan.is_highlighted ? 'text-emerald-100/80' : 'text-stone-500'"
                                >
                                    / sekali bayar
                                </span>
                            </div>

                            <ul v-if="normalizedFeatures(plan).length" class="mt-5 space-y-2.5 text-xs sm:text-sm">
                                <li
                                    v-for="(feat, idx) in visibleFeatures(plan)"
                                    :key="idx"
                                    class="flex min-w-0 items-start gap-2.5"
                                    :class="plan.is_highlighted ? 'text-white/95' : 'text-stone-700'"
                                >
                                    <Check
                                        class="mt-0.5 h-4 w-4 shrink-0"
                                        :class="plan.is_highlighted ? 'text-[#F2EBE0]' : 'text-[#26463B]'"
                                    />
                                    <span class="min-w-0 break-words">{{ feat }}</span>
                                </li>
                            </ul>

                            <button
                                v-if="normalizedFeatures(plan).length > FEATURE_PREVIEW_LIMIT"
                                type="button"
                                @click="togglePlanFeatures(plan.code)"
                                class="mt-3 inline-flex items-center gap-1 text-xs font-semibold underline-offset-2 hover:underline"
                                :class="plan.is_highlighted ? 'text-[#F2EBE0]' : 'text-[#26463B]'"
                            >
                                <template v-if="expandedPlanFeatures[plan.code]">
                                    <span>Tampilkan lebih ringkas</span>
                                    <ChevronUp class="h-3.5 w-3.5" />
                                </template>
                                <template v-else>
                                    <span>Lihat semua ({{ normalizedFeatures(plan).length }} fitur)</span>
                                    <ChevronDown class="h-3.5 w-3.5" />
                                </template>
                            </button>
                        </div>

                        <Link
                            :href="primaryCtaHref"
                            class="mt-8 inline-flex w-full items-center justify-center gap-2 rounded-2xl px-5 py-3.5 text-center text-sm leading-snug font-bold transition-colors"
                            :class="
                                plan.is_highlighted
                                    ? 'bg-[#F2EBE0] text-emerald-950 hover:bg-white'
                                    : 'bg-[#26463B] text-[#F2EBE0] hover:bg-emerald-800'
                            "
                        >
                            <span class="break-words">
                                {{
                                    plan.cta_label ||
                                    (plan.fulfillment_type === 'physical_nfc' ? 'Pesan Stand Akrilik + NFC' : 'Pilih Paket Ini')
                                }}
                            </span>
                            <ArrowRight class="h-4 w-4 shrink-0" />
                        </Link>
                    </article>
                </div>

                <!-- Graceful Empty State if all plans are temporarily disabled -->
                <div
                    v-else
                    class="mx-auto mt-10 max-w-lg rounded-3xl border border-stone-200 bg-white p-8 text-center shadow-xs"
                >
                    <p class="text-base font-bold text-stone-900">Paket sedang diperbarui</p>
                    <p class="mt-2 text-sm text-stone-600">
                        Hubungi tim kami atau daftar akun terlebih dahulu untuk mendapatkan informasi paket terbaru.
                    </p>
                    <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
                        <a
                            v-if="whatsappHref"
                            :href="whatsappHref"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-2 rounded-xl bg-[#26463B] px-5 py-2.5 text-xs font-bold text-[#F2EBE0] hover:bg-emerald-800"
                        >
                            <MessageCircle class="h-4 w-4" />
                            <span>Hubungi WhatsApp Admin</span>
                        </a>
                        <Link
                            href="/register"
                            class="inline-flex items-center gap-2 rounded-xl border border-stone-300 bg-white px-5 py-2.5 text-xs font-semibold text-stone-800 hover:bg-stone-50"
                        >
                            <span>Daftar Akun</span>
                            <ArrowRight class="h-3.5 w-3.5" />
                        </Link>
                    </div>
                </div>
            </div>
        </section>

        <!-- Compact FAQ Section -->
        <section class="border-t border-stone-200/80 bg-white py-16 sm:py-20">
            <div class="mx-auto max-w-3xl px-4 sm:px-6">
                <div class="text-center">
                    <span class="text-xs font-bold tracking-widest text-[#26463B] uppercase">Pertanyaan Umum</span>
                    <h2 class="mt-2 text-2xl font-extrabold tracking-tight text-stone-950 sm:text-3xl">
                        Yang sering ditanyakan pemilik usaha
                    </h2>
                </div>

                <div class="mt-8 divide-y divide-stone-200/80 rounded-3xl border border-stone-200/90 bg-[#FAFAF8] px-5 sm:px-7">
                    <div v-for="(item, idx) in faqs" :key="idx" class="py-4 sm:py-5">
                        <button
                            type="button"
                            @click="toggleFaq(idx)"
                            :aria-expanded="openFaqIndex === idx"
                            class="flex w-full items-center justify-between gap-4 text-left"
                        >
                            <span class="text-sm font-bold text-stone-950 sm:text-base">{{ item.q }}</span>
                            <ChevronUp
                                v-if="openFaqIndex === idx"
                                class="h-4 w-4 shrink-0 text-[#26463B]"
                            />
                            <ChevronDown
                                v-else
                                class="h-4 w-4 shrink-0 text-stone-400"
                            />
                        </button>
                        <p
                            v-if="openFaqIndex === idx"
                            class="mt-2.5 pr-6 text-xs leading-relaxed text-stone-600 sm:text-sm"
                        >
                            {{ item.a }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Final Conversion CTA Band -->
        <section class="border-t border-stone-200/80 bg-[#FAFAF8] py-14 sm:py-20">
            <div class="mx-auto max-w-[1280px] px-4 sm:px-6">
                <div class="relative overflow-hidden rounded-[2rem] bg-[#26463B] px-6 py-10 text-center shadow-xl shadow-emerald-950/15 sm:px-12 sm:py-14">
                    <div
                        aria-hidden="true"
                        class="pointer-events-none absolute -top-24 -right-24 h-64 w-64 rounded-full bg-[#F2EBE0]/10 blur-2xl"
                    />
                    <div class="relative mx-auto max-w-2xl">
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white/12 px-3 py-1 text-[11px] font-bold tracking-wide text-[#F2EBE0] uppercase">
                            Siap Dipakai Dalam 3 Menit
                        </span>
                        <h2 class="mt-4 break-words text-2xl font-extrabold tracking-tight text-white sm:text-3xl lg:text-4xl">
                            Mulai kumpulkan ulasan bintang 5 di usaha Anda hari ini
                        </h2>
                        <p class="mt-3 text-sm leading-relaxed text-[#F2EBE0]/85 sm:text-base">
                            Buat akun gratis, tempel link Google Maps usaha Anda, dan lihat langsung pratinjau halaman ulasan sebelum memilih paket.
                        </p>
                        <div class="mt-7 flex flex-col items-center justify-center gap-3 sm:flex-row">
                            <Link
                                :href="primaryCtaHref"
                                class="inline-flex w-full items-center justify-center gap-2 rounded-2xl bg-[#F2EBE0] px-6 py-3.5 text-sm font-extrabold text-emerald-950 shadow-md transition-colors hover:bg-white sm:w-auto"
                            >
                                <span>{{ isStaff ? 'Masuk ke Panel Admin' : 'Buat Halaman Review Sekarang' }}</span>
                                <ArrowRight class="h-4 w-4 shrink-0" />
                            </Link>
                            <a
                                v-if="whatsappHref"
                                :href="whatsappHref"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex w-full items-center justify-center gap-2 rounded-2xl border border-white/25 bg-white/8 px-5 py-3.5 text-sm font-semibold text-white transition-colors hover:bg-white/15 sm:w-auto"
                            >
                                <MessageCircle class="h-4 w-4 shrink-0" />
                                <span>Tanya via WhatsApp</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Editorial Multi-Column Footer -->
        <footer class="border-t border-stone-200/80 bg-white pt-10 pb-8">
            <div class="mx-auto max-w-[1280px] px-4 sm:px-6">
                <div class="grid grid-cols-1 gap-8 pb-8 md:grid-cols-12">
                    <!-- Brand Column -->
                    <div class="min-w-0 md:col-span-4">
                        <div class="flex items-center gap-2.5">
                            <BrandLogo size-class="h-7 w-7 shrink-0" />
                            <span class="text-base font-extrabold tracking-tight text-stone-950">{{ brandName }}</span>
                        </div>
                        <p class="mt-3 max-w-md break-words text-xs leading-relaxed text-stone-600 sm:text-sm">
                            {{ footerTagline }}
                        </p>
                        <p
                            v-if="(site.contact_address || '').trim()"
                            class="mt-2.5 inline-flex items-start gap-1.5 break-words text-xs text-stone-500"
                        >
                            <MapPin class="mt-0.5 h-3.5 w-3.5 shrink-0 text-stone-400" />
                            <span>{{ site.contact_address }}</span>
                        </p>
                    </div>

                    <!-- Navigation Column -->
                    <div class="md:col-span-2">
                        <p class="text-xs font-bold tracking-wider text-stone-900 uppercase">Navigasi</p>
                        <ul class="mt-3 space-y-2 text-xs text-stone-600">
                            <li>
                                <a href="#keunggulan" class="transition-colors hover:text-[#26463B]">Keunggulan</a>
                            </li>
                            <li>
                                <a href="#cara-kerja" class="transition-colors hover:text-[#26463B]">Cara Kerja</a>
                            </li>
                            <li>
                                <a href="#paket-harga" class="transition-colors hover:text-[#26463B]">Pilihan Paket</a>
                            </li>
                            <li>
                                <Link href="/demo-review" class="transition-colors hover:text-[#26463B]">Demo Interaktif</Link>
                            </li>
                        </ul>
                    </div>

                    <!-- Legal Column (Midtrans / Payment Gateway Compliance) -->
                    <div class="md:col-span-3">
                        <p class="text-xs font-bold tracking-wider text-stone-900 uppercase">Kebijakan</p>
                        <ul class="mt-3 space-y-2 text-xs text-stone-600">
                            <li>
                                <Link href="/syarat-ketentuan" class="transition-colors hover:text-[#26463B]">Syarat &amp; Ketentuan</Link>
                            </li>
                            <li>
                                <Link href="/kebijakan-privasi" class="transition-colors hover:text-[#26463B]">Kebijakan Privasi</Link>
                            </li>
                            <li>
                                <Link href="/kebijakan-pengembalian" class="transition-colors hover:text-[#26463B]">Pengembalian &amp; Pengiriman</Link>
                            </li>
                        </ul>
                    </div>

                    <!-- Contact Column -->
                    <div class="min-w-0 md:col-span-3">
                        <p class="text-xs font-bold tracking-wider text-stone-900 uppercase">Kontak &amp; Akses</p>
                        <ul class="mt-3 space-y-2.5 text-xs text-stone-600">
                            <li v-if="whatsappHref">
                                <a
                                    :href="whatsappHref"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1.5 font-semibold text-[#26463B] hover:underline"
                                >
                                    <MessageCircle class="h-3.5 w-3.5 shrink-0" />
                                    <span>Chat WhatsApp Admin</span>
                                </a>
                            </li>
                            <li v-if="(site.contact_email || '').trim()">
                                <a
                                    :href="`mailto:${site.contact_email}`"
                                    class="inline-flex items-center gap-1.5 break-all transition-colors hover:text-stone-900"
                                >
                                    <Mail class="h-3.5 w-3.5 shrink-0" />
                                    <span>{{ site.contact_email }}</span>
                                </a>
                            </li>
                            <li>
                                <Link
                                    :href="isLoggedIn ? (isStaff ? '/admin' : '/dashboard') : '/login'"
                                    class="transition-colors hover:text-[#26463B]"
                                >
                                    {{ isLoggedIn ? 'Buka Dashboard' : 'Masuk Akun' }}
                                </Link>
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="flex flex-col items-center justify-between gap-2 border-t border-stone-100 pt-6 text-xs text-stone-500 sm:flex-row">
                    <span>&copy; {{ new Date().getFullYear() }} {{ brandName }}.</span>
                    <span v-if="(site.domain_display || '').trim()" class="font-mono text-stone-600">
                        {{ site.domain_display }}
                    </span>
                </div>
            </div>
        </footer>
    </div>
</template>
