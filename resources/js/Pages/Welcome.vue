<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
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
} from 'lucide-vue-next';
import GoogleIcon from '@/Components/GoogleIcon.vue';
import BrandLogo from '@/Components/BrandLogo.vue';

const props = defineProps({
    demoBusiness: { type: Object, default: null },
    demoQrSvg: { type: String, required: true },
    salesPlans: { type: Array, default: () => [] },
});

const mobileNavOpen = ref(false);

const page = usePage();
const isLoggedIn = computed(() => Boolean(page.props.auth?.user));
const isStaff = computed(() => Boolean(page.props.auth?.user?.is_staff));
const site = computed(() => page.props.site || {});

const formatRupiah = (amount) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));

const displayPlans = computed(() => props.salesPlans || []);

const lowestPlanPrice = computed(() => {
    if (!displayPlans.value.length) return 20000;
    return Math.min(...displayPlans.value.map((p) => Number(p.price || 0)));
});
</script>

<template>
    <Head :title="site.brand_tagline || 'QR Ulasan & Keluh Kesah Pelanggan'" />

    <div class="min-h-screen bg-[#FAFAF8] text-stone-900">
        <!-- Navbar -->
        <header class="sticky top-0 z-30 border-b border-stone-200/80 bg-[#FAFAF8]/90 backdrop-blur-md">
            <div class="mx-auto flex h-16 max-w-[1280px] items-center justify-between gap-3 px-4 sm:px-6">
                <!-- Left: Brand -->
                <Link href="/" class="group flex shrink-0 items-center gap-2.5">
                    <BrandLogo size-class="h-8 w-8 transition-transform duration-200 group-hover:scale-105" />
                    <span class="text-[15px] font-extrabold tracking-tight whitespace-nowrap text-stone-950 sm:text-base">
                        {{ site.brand_name || 'Keluh Kesah' }}
                    </span>
                </Link>

                <!-- Center: Clean Pill Links (Desktop) -->
                <nav
                    aria-label="Navigasi landing page"
                    class="hidden items-center gap-0.5 rounded-full border border-stone-200/80 bg-white/80 p-1 shadow-2xs md:flex"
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
                <div class="flex shrink-0 items-center gap-2">
                    <template v-if="isLoggedIn">
                        <Link
                            :href="isStaff ? '/admin' : '/dashboard'"
                            class="inline-flex h-9 items-center gap-1.5 rounded-full bg-emerald-700 px-4 text-xs font-bold whitespace-nowrap text-white shadow-xs transition-colors hover:bg-emerald-800"
                        >
                            <span>{{ isStaff ? 'Panel Admin' : 'Dashboard' }}</span>
                            <ArrowRight class="h-3.5 w-3.5" />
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
                            class="inline-flex h-9 items-center gap-1.5 rounded-full bg-emerald-700 px-4 text-xs font-bold whitespace-nowrap text-white shadow-xs transition-colors hover:bg-emerald-800"
                        >
                            <span>Daftar Gratis</span>
                            <ArrowRight class="h-3.5 w-3.5" />
                        </Link>
                    </template>

                    <button
                        type="button"
                        @click="mobileNavOpen = !mobileNavOpen"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-stone-200 bg-white text-stone-700 transition-colors hover:bg-stone-50 md:hidden"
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
                <div class="lg:col-span-7">
                    <div class="mb-5 inline-flex items-center gap-2 rounded-full border border-emerald-200 bg-emerald-50 px-3.5 py-1.5 text-xs font-semibold text-emerald-900">
                        <GoogleIcon class="h-4 w-4 shrink-0" />
                        <span>{{ site.hero_badge || 'Terhubung Langsung ke Google Business Review' }}</span>
                    </div>

                    <h1 class="text-3xl leading-[1.12] font-extrabold tracking-tight text-stone-950 sm:text-5xl lg:text-[3.35rem]">
                        {{ site.hero_title || 'Ubah Setiap Kunjungan Jadi' }}
                        <span class="text-emerald-700">{{ site.hero_highlight || 'Ulasan Bintang 5' }}</span>
                        {{ site.hero_title_suffix || 'di Google.' }}
                    </h1>

                    <p class="mt-5 max-w-xl text-base leading-relaxed text-stone-600 sm:text-lg">
                        {{
                            site.hero_subtitle ||
                            'Cukup tempel link Google Maps usaha Anda — tanpa ribet cari Place ID. Pilih paket PDF siap print atau Stand Akrilik + NFC yang dikirim langsung ke tempat usaha Anda.'
                        }}
                    </p>

                    <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
                        <Link
                            :href="isLoggedIn ? (isStaff ? '/admin' : '/businesses/create') : '/register'"
                            class="inline-flex items-center justify-center gap-2 rounded-2xl bg-emerald-700 px-6 py-3.5 text-sm font-bold text-white shadow-md shadow-emerald-900/10 transition-all hover:bg-emerald-800"
                        >
                            {{ isStaff ? 'Masuk ke Panel Admin' : 'Daftarkan Usaha Sekarang' }}
                            <ArrowRight class="h-4 w-4" />
                        </Link>

                        <Link
                            href="/demo-review"
                            class="inline-flex items-center justify-center gap-2 rounded-2xl border border-stone-300 bg-white px-5 py-3.5 text-sm font-semibold text-stone-800 transition-colors hover:border-stone-400 hover:bg-stone-50"
                        >
                            Coba Halaman Review Demo
                            <ExternalLink class="h-4 w-4 text-stone-500" />
                        </Link>
                    </div>

                    <div class="mt-8 flex flex-wrap items-center gap-x-6 gap-y-2 text-xs font-medium text-stone-500">
                        <span class="inline-flex items-center gap-1.5">
                            <CheckCircle2 class="h-4 w-4 text-emerald-600" />
                            Tempel link Google Maps otomatis
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <CheckCircle2 class="h-4 w-4 text-emerald-600" />
                            Mulai {{ formatRupiah(lowestPlanPrice) }} sekali bayar
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <CheckCircle2 class="h-4 w-4 text-emerald-600" />
                            Tersedia PDF Siap Print &amp; Stand Akrilik + NFC
                        </span>
                    </div>
                </div>

                <!-- Right Live QR Stand Preview Card -->
                <div class="lg:col-span-5">
                    <div class="relative mx-auto max-w-sm">
                        <div class="rounded-[2rem] border border-stone-200/90 bg-white p-5 text-center shadow-2xl shadow-stone-900/8 sm:p-7">
                            <div class="mx-auto mb-3 inline-flex items-center gap-1.5 rounded-full bg-stone-100 px-3 py-1 text-[11px] font-bold tracking-wide text-stone-700 uppercase">
                                <GoogleIcon class="h-3.5 w-3.5" />
                                Google Review Stand
                            </div>

                            <h2 class="text-xl font-extrabold text-stone-950">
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
                            <div class="mx-auto inline-flex items-center justify-center rounded-2xl border-2 border-stone-900 bg-white p-3 shadow-xs sm:p-3.5">
                                <div class="h-40 w-40 sm:h-44 sm:w-44 [&>svg]:h-full [&>svg]:w-full" v-html="demoQrSvg" />
                            </div>

                            <div class="mt-4 flex items-center justify-center gap-2 font-mono text-[11px] text-stone-500">
                                <ScanLine class="h-3.5 w-3.5 text-emerald-700" />
                                <span>Arahkan kamera HP atau Tap NFC</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- How It Works -->
        <section id="cara-kerja" class="scroll-mt-20 border-t border-stone-200/80 bg-white py-20">
            <div class="mx-auto max-w-[1280px] px-4 sm:px-6">
                <div class="max-w-2xl">
                    <span class="text-xs font-bold tracking-widest text-emerald-700 uppercase">Alur Kerja</span>
                    <h2 class="mt-2 text-2xl font-extrabold tracking-tight text-stone-950 sm:text-3xl">
                        Tiga langkah sederhana dari daftar hingga banjir ulasan Google
                    </h2>
                </div>

                <div class="mt-12 grid grid-cols-1 gap-6 md:grid-cols-3">
                    <div class="rounded-2xl border border-stone-200/80 bg-[#FAFAF8] p-6">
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

                    <div class="rounded-2xl border border-stone-200/80 bg-[#FAFAF8] p-6">
                        <div class="mb-4 flex items-center justify-between">
                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-emerald-700 text-white">
                                <Printer class="h-5 w-5" />
                            </div>
                            <span class="font-mono text-xs font-bold text-stone-400">02</span>
                        </div>
                        <h3 class="text-base font-bold text-stone-900">Pilih PDF Print atau Akrilik + NFC</h3>
                        <p class="mt-2 text-sm leading-relaxed text-stone-600">
                            Bayar via QRIS / e-Wallet / VA. File <strong>PDF siap print</strong> langsung terbuka detik itu juga, atau pilih <strong>Stand Akrilik + NFC</strong> yang kami cetak &amp; kirim ke alamat Anda.
                        </p>
                    </div>

                    <div class="rounded-2xl border border-stone-200/80 bg-[#FAFAF8] p-6">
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
        <section id="paket-harga" class="scroll-mt-20 border-t border-stone-200/80 bg-[#FAFAF8] py-20">
            <div class="mx-auto max-w-[1280px] px-4 sm:px-6">
                <div class="mx-auto max-w-2xl text-center">
                    <span class="text-xs font-bold tracking-widest text-emerald-700 uppercase">Pilihan Paket</span>
                    <h2 class="mt-2 text-2xl font-bold tracking-tight text-stone-950 sm:text-3xl">
                        {{ site.pricing_title || 'Satu kali bayar, tanpa biaya bulanan' }}
                    </h2>
                    <p class="mt-2.5 text-sm text-stone-600">
                        {{
                            site.pricing_subtitle ||
                            'Pilih cetak sendiri lewat PDF hemat untuk 5 usaha, Stand Akrilik + NFC satuan, atau Paket Komplit 3 usaha (1 Akrilik + NFC + 2 Barcode).'
                        }}
                    </p>
                </div>

                <div
                    class="mt-12 grid grid-cols-1 gap-6"
                    :class="displayPlans.length >= 3 ? 'md:grid-cols-2 lg:grid-cols-3' : 'mx-auto max-w-4xl md:grid-cols-2'"
                >
                    <div
                        v-for="plan in displayPlans"
                        :key="plan.code"
                        class="relative flex flex-col justify-between rounded-3xl p-6 sm:p-7"
                        :class="
                            plan.is_highlighted
                                ? 'border-2 border-[#26463B] bg-[#26463B] text-white shadow-xl shadow-emerald-950/15'
                                : 'border border-stone-200/90 bg-white text-stone-900 shadow-xs'
                        "
                    >
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <div
                                    class="inline-flex h-10 w-10 items-center justify-center rounded-xl"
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
                                    class="rounded-full px-3 py-1 text-[11px] font-semibold"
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
                                class="mt-5 text-lg font-bold tracking-tight sm:text-xl"
                                :class="plan.is_highlighted ? 'text-white' : 'text-stone-950'"
                            >
                                {{ plan.name }}
                            </h3>
                            <p
                                class="mt-2 text-xs leading-relaxed sm:text-sm"
                                :class="plan.is_highlighted ? 'text-emerald-100/90' : 'text-stone-600'"
                            >
                                {{ plan.description }}
                            </p>

                            <div class="mt-6 flex items-baseline gap-2">
                                <span
                                    class="text-3xl font-bold tracking-tight tabular-nums"
                                    :class="plan.is_highlighted ? 'text-[#F2EBE0]' : 'text-stone-950'"
                                >
                                    {{ formatRupiah(plan.price) }}
                                </span>
                                <span
                                    class="text-xs font-medium"
                                    :class="plan.is_highlighted ? 'text-emerald-100/80' : 'text-stone-500'"
                                >
                                    / sekali bayar
                                </span>
                            </div>

                            <ul class="mt-6 space-y-2.5 text-xs sm:text-sm">
                                <li
                                    v-for="(feat, idx) in plan.features || []"
                                    :key="idx"
                                    class="flex items-start gap-2.5"
                                    :class="plan.is_highlighted ? 'text-white/95' : 'text-stone-700'"
                                >
                                    <Check
                                        class="mt-0.5 h-4 w-4 shrink-0"
                                        :class="plan.is_highlighted ? 'text-[#F2EBE0]' : 'text-emerald-700'"
                                    />
                                    <span>{{ feat }}</span>
                                </li>
                            </ul>
                        </div>

                        <Link
                            :href="isLoggedIn ? (isStaff ? '/admin' : '/businesses/create') : '/register'"
                            class="mt-8 inline-flex w-full items-center justify-center gap-2 rounded-2xl px-5 py-3.5 text-sm font-semibold transition-colors"
                            :class="
                                plan.is_highlighted
                                    ? 'bg-[#F2EBE0] text-emerald-950 hover:bg-white'
                                    : 'bg-emerald-700 text-white hover:bg-emerald-800'
                            "
                        >
                            <span>
                                {{
                                    plan.cta_label ||
                                    (plan.fulfillment_type === 'physical_nfc' ? 'Pesan Stand Akrilik + NFC' : 'Pilih Paket Ini')
                                }}
                            </span>
                            <ArrowRight class="h-4 w-4" />
                        </Link>
                    </div>
                </div>
            </div>
        </section>

        <!-- Footer -->
        <footer class="border-t border-stone-200/80 bg-white py-8">
            <div class="mx-auto flex max-w-[1280px] flex-col items-center justify-between gap-3 px-4 text-xs text-stone-500 sm:flex-row sm:px-6">
                <div class="flex items-center gap-2 font-semibold text-stone-700">
                    <BrandLogo size-class="h-5 w-5" />
                    <span>{{ site.footer_tagline || 'Keluh Kesah — Platform QR Ulasan & Suara Pelanggan' }}</span>
                </div>
                <div class="flex flex-wrap items-center gap-4">
                    <span v-if="site.contact_email">{{ site.contact_email }}</span>
                    <span>{{ site.domain_display || 'keluhkesah.my.id' }}</span>
                </div>
            </div>
        </footer>
    </div>
</template>
