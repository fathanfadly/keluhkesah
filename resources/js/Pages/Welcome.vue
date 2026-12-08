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
    // Center the 3rd card cleanly on medium (2-col) viewports so there's no lonely left-aligned orphan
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
        return 'Tersedia PDF Siap Print & Stand Akrilik + NFC';
    }
    if (hasPhysicalPlans.value) {
        return 'Tersedia Stand Akrilik + NFC siap kirim';
    }
    if (hasDigitalPlans.value) {
        return 'Tersedia PDF Siap Print langsung unduh';
    }
    return 'Aktivasi cepat tanpa biaya bulanan';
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
        return `Bayar via ${pay}. File PDF siap print langsung terbuka detik itu juga, atau pilih Stand Akrilik + NFC yang kami cetak & kirim ke alamat Anda.`;
    }
    if (hasPhysicalPlans.value) {
        return `Bayar via ${pay}. Tim kami langsung memproduksi dan mengirimkan Stand Akrilik + NFC siap pakai ke alamat tempat usaha Anda.`;
    }
    return `Bayar via ${pay}. File PDF QR resolusi tinggi langsung terbuka dan siap dicetak untuk meja kasir tempat usaha Anda.`;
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
</script>

<template>
    <Head :title="brandTagline" />

    <div class="min-h-screen overflow-x-clip bg-[#FAFAF8] text-stone-900">
        <!-- Navbar -->
        <header class="sticky top-0 z-30 border-b border-stone-200/80 bg-[#FAFAF8]/90 backdrop-blur-md">
            <div class="mx-auto flex h-16 max-w-[1280px] items-center justify-between gap-2.5 px-4 sm:gap-3 sm:px-6">
                <!-- Left: Brand -->
                <Link href="/" class="group flex min-w-0 items-center gap-2.5">
                    <BrandLogo size-class="h-8 w-8 shrink-0 transition-transform duration-200 group-hover:scale-105" />
                    <span class="max-w-[140px] truncate text-[15px] font-extrabold tracking-tight text-stone-950 sm:max-w-[220px] sm:text-base md:max-w-[240px]">
                        {{ brandName }}
                    </span>
                </Link>

                <!-- Center: Clean Pill Links (Desktop) -->
                <nav
                    aria-label="Navigasi landing page"
                    class="hidden shrink-0 items-center gap-0.5 rounded-full border border-stone-200/80 bg-white/80 p-1 shadow-2xs md:flex"
                >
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
                        Coba Demo
                    </Link>
                </nav>

                <!-- Right: Auth / CTA -->
                <div class="flex shrink-0 items-center gap-1.5 sm:gap-2">
                    <template v-if="isLoggedIn">
                        <Link
                            :href="isStaff ? '/admin' : '/dashboard'"
                            class="inline-flex h-9 items-center gap-1.5 rounded-full bg-emerald-700 px-3.5 text-xs font-bold whitespace-nowrap text-white shadow-xs transition-colors hover:bg-emerald-800 sm:px-4"
                        >
                            <span>{{ isStaff ? 'Panel Admin' : 'Dashboard' }}</span>
                            <ArrowRight class="h-3.5 w-3.5 shrink-0" />
                        </Link>
                    </template>
                    <template v-else>
                        <Link
                            href="/login"
                            class="hidden h-9 items-center rounded-full px-3.5 text-xs font-semibold whitespace-nowrap text-stone-700 transition-colors hover:bg-stone-200/60 hover:text-stone-950 sm:inline-flex"
                        >
                            Masuk
                        </Link>
                        <Link
                            href="/register"
                            class="inline-flex h-9 items-center gap-1.5 rounded-full bg-emerald-700 px-3.5 text-xs font-bold whitespace-nowrap text-white shadow-xs transition-colors hover:bg-emerald-800 sm:px-4"
                        >
                            <span>Daftar Gratis</span>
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
                        class="mt-1 rounded-xl border border-stone-200 px-3.5 py-2.5 text-center text-sm font-semibold text-stone-800 hover:bg-stone-50"
                    >
                        Masuk ke Akun
                    </Link>
                </div>
            </div>
        </header>

        <!-- Hero Section -->
        <section class="relative overflow-hidden pt-10 pb-16 sm:pt-20 sm:pb-28">
            <div class="mx-auto grid max-w-[1280px] grid-cols-1 items-center gap-10 px-4 sm:gap-12 sm:px-6 lg:grid-cols-12">
                <!-- Left Copy -->
                <div class="min-w-0 lg:col-span-7">
                    <div
                        v-if="heroBadge"
                        class="mb-5 inline-flex max-w-full items-center gap-2 rounded-full border border-emerald-200 bg-emerald-50 px-3.5 py-1.5 text-xs leading-snug font-semibold text-emerald-900"
                    >
                        <GoogleIcon class="h-4 w-4 shrink-0" />
                        <span class="min-w-0 break-words">{{ heroBadge }}</span>
                    </div>

                    <h1 class="break-words text-3xl leading-[1.12] font-extrabold tracking-tight text-stone-950 sm:text-4xl md:text-5xl lg:text-[3.35rem]">
                        <span>{{ heroTitle }}</span>
                        <template v-if="heroHighlight">
                            {{ ' ' }}<span class="text-emerald-700">{{ heroHighlight }}</span>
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
                            :href="isLoggedIn ? (isStaff ? '/admin' : '/businesses/create') : '/register'"
                            class="inline-flex items-center justify-center gap-2 rounded-2xl bg-emerald-700 px-6 py-3.5 text-center text-sm font-bold text-white shadow-md shadow-emerald-900/10 transition-all hover:bg-emerald-800"
                        >
                            <span>{{ isStaff ? 'Masuk ke Panel Admin' : 'Daftarkan Usaha Sekarang' }}</span>
                            <ArrowRight class="h-4 w-4 shrink-0" />
                        </Link>

                        <Link
                            href="/demo-review"
                            class="inline-flex items-center justify-center gap-2 rounded-2xl border border-stone-300 bg-white px-5 py-3.5 text-center text-sm font-semibold text-stone-800 transition-colors hover:border-stone-400 hover:bg-stone-50"
                        >
                            <span>Coba Halaman Review Demo</span>
                            <ExternalLink class="h-4 w-4 shrink-0 text-stone-500" />
                        </Link>
                    </div>

                    <div class="mt-8 flex flex-wrap items-center gap-x-5 gap-y-2.5 text-xs font-medium text-stone-500">
                        <span class="inline-flex items-center gap-1.5">
                            <CheckCircle2 class="h-4 w-4 shrink-0 text-emerald-600" />
                            <span>Tempel link Google Maps otomatis</span>
                        </span>
                        <span v-if="lowestPlanPrice !== null" class="inline-flex items-center gap-1.5">
                            <CheckCircle2 class="h-4 w-4 shrink-0 text-emerald-600" />
                            <span>
                                {{
                                    lowestPlanPrice === 0
                                        ? 'Tersedia paket gratis mulai Rp0'
                                        : `Mulai ${formatRupiah(lowestPlanPrice)} sekali bayar`
                                }}
                            </span>
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <CheckCircle2 class="h-4 w-4 shrink-0 text-emerald-600" />
                            <span>{{ fulfillmentSummaryText }}</span>
                        </span>
                    </div>
                </div>

                <!-- Right Live QR Stand Preview Card -->
                <div class="min-w-0 lg:col-span-5">
                    <div class="relative mx-auto w-full max-w-sm">
                        <div class="rounded-[2rem] border border-stone-200/90 bg-white p-5 text-center shadow-2xl shadow-stone-900/8 sm:p-7">
                            <div class="mx-auto mb-3 inline-flex max-w-full items-center gap-1.5 rounded-full bg-stone-100 px-3 py-1 text-[11px] font-bold tracking-wide text-stone-700 uppercase">
                                <GoogleIcon class="h-3.5 w-3.5 shrink-0" />
                                <span class="truncate">Google Review Stand</span>
                            </div>

                            <h2 class="break-words text-xl font-extrabold text-stone-950">
                                {{ demoBusiness ? demoBusiness.name : 'Kopi Senja Nusantara' }}
                            </h2>
                            <p class="mt-1 text-xs text-stone-500">
                                Scan QR di bawah untuk menulis ulasan di Google
                            </p>

                            <div class="my-4 flex items-center justify-center gap-1">
                                <Star
                                    v-for="n in 5"
                                    :key="n"
                                    class="h-5 w-5 fill-amber-400 text-amber-400"
                                />
                            </div>

                            <!-- Real Generated QR Code SVG -->
                            <div class="mx-auto inline-flex max-w-full items-center justify-center rounded-2xl border-2 border-stone-900 bg-white p-3 shadow-xs sm:p-3.5">
                                <div class="h-36 w-36 sm:h-44 sm:w-44 [&>svg]:h-full [&>svg]:w-full" v-html="demoQrSvg" />
                            </div>

                            <div class="mt-4 flex items-center justify-center gap-2 font-mono text-[11px] text-stone-500">
                                <ScanLine class="h-3.5 w-3.5 shrink-0 text-emerald-700" />
                                <span>Arahkan kamera HP atau Tap NFC</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- How It Works -->
        <section id="cara-kerja" class="scroll-mt-20 border-t border-stone-200/80 bg-white py-16 sm:py-20">
            <div class="mx-auto max-w-[1280px] px-4 sm:px-6">
                <div class="max-w-2xl">
                    <span class="text-xs font-bold tracking-widest text-emerald-700 uppercase">Alur Kerja</span>
                    <h2 class="mt-2 text-2xl font-extrabold tracking-tight text-stone-950 sm:text-3xl">
                        Tiga langkah sederhana dari daftar hingga banjir ulasan Google
                    </h2>
                </div>

                <div class="mt-10 grid grid-cols-1 gap-5 sm:mt-12 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3">
                    <div class="flex flex-col rounded-2xl border border-stone-200/80 bg-[#FAFAF8] p-6">
                        <div class="mb-4 flex items-center justify-between">
                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-emerald-700 text-white">
                                <Store class="h-5 w-5" />
                            </div>
                            <span class="font-mono text-xs font-bold text-stone-400">01</span>
                        </div>
                        <h3 class="text-base font-bold text-stone-900">Tempel Link Google Maps</h3>
                        <p class="mt-2 text-sm leading-relaxed text-stone-600">
                            Cukup salin link usaha Anda dari aplikasi Google Maps lalu tempel di form. Sistem <strong>otomatis mendeteksi Google Place ID</strong> Anda dalam hitungan detik.
                        </p>
                    </div>

                    <div class="flex flex-col rounded-2xl border border-stone-200/80 bg-[#FAFAF8] p-6">
                        <div class="mb-4 flex items-center justify-between">
                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-emerald-700 text-white">
                                <Printer class="h-5 w-5" />
                            </div>
                            <span class="font-mono text-xs font-bold text-stone-400">02</span>
                        </div>
                        <h3 class="text-base font-bold text-stone-900">{{ stepTwoTitle }}</h3>
                        <p class="mt-2 text-sm leading-relaxed text-stone-600">
                            {{ stepTwoDescription }}
                        </p>
                    </div>

                    <div class="flex flex-col rounded-2xl border border-stone-200/80 bg-[#FAFAF8] p-6 sm:col-span-2 lg:col-span-1">
                        <div class="mb-4 flex items-center justify-between">
                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-emerald-700 text-white">
                                <BarChart3 class="h-5 w-5" />
                            </div>
                            <span class="font-mono text-xs font-bold text-stone-400">03</span>
                        </div>
                        <h3 class="text-base font-bold text-stone-900">Pelanggan Scan &amp; Pantau Analitik</h3>
                        <p class="mt-2 text-sm leading-relaxed text-stone-600">
                            Pelanggan scan QR atau tap NFC, pilih rating, dan langsung diarahkan ke Google Review. Semua statistik scan &amp; keluh kesah tercatat di dashboard.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Pricing Packages -->
        <section id="paket-harga" class="scroll-mt-20 border-t border-stone-200/80 bg-[#FAFAF8] py-16 sm:py-20">
            <div class="mx-auto max-w-[1280px] px-4 sm:px-6">
                <div class="mx-auto max-w-2xl text-center">
                    <span class="text-xs font-bold tracking-widest text-emerald-700 uppercase">Pilihan Paket</span>
                    <h2 class="mt-2 break-words text-2xl font-bold tracking-tight text-stone-950 sm:text-3xl">
                        {{ (site.pricing_title || '').trim() || 'Satu kali bayar, tanpa biaya bulanan' }}
                    </h2>
                    <p class="mt-2.5 break-words text-sm leading-relaxed text-stone-600 sm:text-base">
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
                                ? 'bg-[#26463B] text-white shadow-xs'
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
                                ? 'bg-[#26463B] text-white shadow-xs'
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
                                ? 'bg-[#26463B] text-white shadow-xs'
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
                        class="relative flex h-full min-w-0 flex-col justify-between rounded-3xl p-6 transition-shadow sm:p-7"
                        :class="[
                            plan.is_highlighted
                                ? 'border-2 border-[#26463B] bg-[#26463B] text-white shadow-xl shadow-emerald-950/15'
                                : 'border border-stone-200/90 bg-white text-stone-900 shadow-xs hover:shadow-md',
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
                                            : 'bg-emerald-50 text-emerald-700'
                                    "
                                >
                                    <Wifi v-if="plan.fulfillment_type === 'physical_nfc'" class="h-5 w-5" />
                                    <FileDown v-else class="h-5 w-5" />
                                </div>
                                <span
                                    v-if="plan.badge"
                                    class="max-w-full rounded-full px-3 py-1 text-[11px] leading-tight font-semibold break-words"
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
                                class="mt-5 break-words text-lg leading-snug font-bold tracking-tight sm:text-xl"
                                :class="plan.is_highlighted ? 'text-white' : 'text-stone-950'"
                            >
                                {{ plan.name }}
                            </h3>

                            <p
                                v-if="plan.quota"
                                class="mt-1.5 inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-semibold"
                                :class="
                                    plan.is_highlighted
                                        ? 'bg-white/10 text-[#F2EBE0]'
                                        : 'bg-stone-100 text-stone-700'
                                "
                            >
                                Kuota {{ plan.quota }} usaha / outlet
                            </p>

                            <p
                                v-if="plan.description"
                                class="mt-2.5 break-words text-xs leading-relaxed sm:text-sm"
                                :class="plan.is_highlighted ? 'text-emerald-100/90' : 'text-stone-600'"
                            >
                                {{ plan.description }}
                            </p>

                            <div class="mt-6 flex flex-wrap items-baseline gap-x-2 gap-y-0.5">
                                <span
                                    class="text-2xl font-bold tracking-tight tabular-nums sm:text-3xl"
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

                            <ul v-if="normalizedFeatures(plan).length" class="mt-6 space-y-2.5 text-xs sm:text-sm">
                                <li
                                    v-for="(feat, idx) in visibleFeatures(plan)"
                                    :key="idx"
                                    class="flex min-w-0 items-start gap-2.5"
                                    :class="plan.is_highlighted ? 'text-white/95' : 'text-stone-700'"
                                >
                                    <Check
                                        class="mt-0.5 h-4 w-4 shrink-0"
                                        :class="plan.is_highlighted ? 'text-[#F2EBE0]' : 'text-emerald-700'"
                                    />
                                    <span class="min-w-0 break-words">{{ feat }}</span>
                                </li>
                            </ul>

                            <button
                                v-if="normalizedFeatures(plan).length > FEATURE_PREVIEW_LIMIT"
                                type="button"
                                @click="togglePlanFeatures(plan.code)"
                                class="mt-3 inline-flex items-center gap-1 text-xs font-semibold underline-offset-2 hover:underline"
                                :class="plan.is_highlighted ? 'text-[#F2EBE0]' : 'text-emerald-700'"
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
                            :href="isLoggedIn ? (isStaff ? '/admin' : '/businesses/create') : '/register'"
                            class="mt-8 inline-flex w-full items-center justify-center gap-2 rounded-2xl px-5 py-3.5 text-center text-sm leading-snug font-semibold transition-colors"
                            :class="
                                plan.is_highlighted
                                    ? 'bg-[#F2EBE0] text-emerald-950 hover:bg-white'
                                    : 'bg-emerald-700 text-white hover:bg-emerald-800'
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
                            class="inline-flex items-center gap-2 rounded-xl bg-emerald-700 px-5 py-2.5 text-xs font-bold text-white hover:bg-emerald-800"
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

        <!-- Footer -->
        <footer class="border-t border-stone-200/80 bg-white py-8">
            <div class="mx-auto flex max-w-[1280px] flex-col items-center justify-between gap-4 px-4 text-xs text-stone-500 sm:px-6 lg:flex-row">
                <div class="flex min-w-0 flex-col items-center gap-1.5 text-center lg:items-start lg:text-left">
                    <div class="flex items-center gap-2 font-semibold text-stone-700">
                        <BrandLogo size-class="h-5 w-5 shrink-0" />
                        <span class="break-words">{{ footerTagline }}</span>
                    </div>
                    <p
                        v-if="(site.contact_address || '').trim()"
                        class="inline-flex items-center gap-1.5 break-words text-[11px] text-stone-500"
                    >
                        <MapPin class="h-3.5 w-3.5 shrink-0 text-stone-400" />
                        <span>{{ site.contact_address }}</span>
                    </p>
                </div>

                <div class="flex flex-wrap items-center justify-center gap-x-4 gap-y-2 lg:justify-end">
                    <a
                        v-if="whatsappHref"
                        :href="whatsappHref"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1.5 font-medium text-emerald-700 transition-colors hover:text-emerald-900"
                    >
                        <MessageCircle class="h-3.5 w-3.5 shrink-0" />
                        <span>WhatsApp</span>
                    </a>
                    <a
                        v-if="(site.contact_email || '').trim()"
                        :href="`mailto:${site.contact_email}`"
                        class="inline-flex items-center gap-1.5 transition-colors hover:text-stone-800"
                    >
                        <Mail class="h-3.5 w-3.5 shrink-0" />
                        <span class="break-all">{{ site.contact_email }}</span>
                    </a>
                    <span v-if="(site.domain_display || '').trim()" class="font-mono text-stone-600">
                        {{ site.domain_display }}
                    </span>
                </div>
            </div>
        </footer>
    </div>
</template>
