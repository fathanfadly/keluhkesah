<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import GoogleIcon from '@/Components/GoogleIcon.vue';
import {
    Store,
    ScanLine,
    MousePointerClick,
    Star,
    QrCode,
    Plus,
    ExternalLink,
    TrendingUp,
    MessageSquareText,
    Sparkles,
    AlertTriangle,
    FileDown,
} from 'lucide-vue-next';

const props = defineProps({
    stats: { type: Object, required: true },
    businesses: { type: Array, required: true },
    dailyTrend: { type: Array, required: true },
    recentFeedbacks: { type: Array, required: true },
    latestInsight: { type: Object, default: null },
});

const page = usePage();
const remainingQuota = computed(() => Number(page.props.auth?.user?.digital_qr_quota || 0));
const totalQuota = computed(() => Number(page.props.auth?.user?.digital_qr_quota_total || 0));

const maxDailyScans = computed(() => {
    const max = Math.max(...props.dailyTrend.map((d) => d.scans), 1);
    return max;
});

const barHeightPct = (value) => {
    if (!value) return 4;
    return Math.max(8, Math.round((value / maxDailyScans.value) * 100));
};
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout>
        <!-- Header -->
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-stone-950 sm:text-3xl">
                    Ringkasan Review & Scan QR
                </h1>
                <p class="mt-1 text-sm text-stone-600">
                    Pantau performa scan QR Code dan klik Google Review seluruh usaha Anda.
                </p>
            </div>
            <Link
                href="/businesses/create"
                class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-emerald-800 sm:w-auto"
            >
                <Plus class="h-4 w-4" />
                Daftarkan Usaha Baru
            </Link>
        </div>

        <!-- Remaining Digital PDF Barcode Quota Strip -->
        <div
            v-if="remainingQuota > 0"
            class="mb-6 flex flex-col gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/70 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-5"
        >
            <div class="flex items-start gap-3">
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#3F3F46] text-emerald-300">
                    <FileDown class="h-4 w-4" />
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-extrabold text-stone-950">
                            Sisa Kuota Paket PDF Siap Print: {{ remainingQuota }} Usaha
                        </span>
                        <span
                            v-if="totalQuota > 0"
                            class="rounded-full bg-white px-2 py-0.5 font-mono text-[10px] font-bold text-emerald-800 ring-1 ring-emerald-200"
                        >
                            {{ remainingQuota }} / {{ totalQuota }} slot tersisa
                        </span>
                    </div>
                    <p class="mt-0.5 text-xs text-stone-600">
                        Setiap usaha baru yang Anda daftarkan akan langsung terbuka unduhan PDF siap print tanpa perlu bayar ulang.
                    </p>
                </div>
            </div>
            <Link
                href="/businesses/create"
                class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-xl bg-emerald-700 px-3.5 py-2 text-xs font-bold text-white shadow-2xs transition-colors hover:bg-emerald-800"
            >
                <Plus class="h-3.5 w-3.5" />
                Pakai Kuota Sekarang
            </Link>
        </div>

        <!-- KPI Metrics Strip -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-stone-500">Usaha Terdaftar</span>
                    <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-stone-100 text-stone-700">
                        <Store class="h-4 w-4" />
                    </div>
                </div>
                <div class="mt-3 font-mono text-3xl font-bold text-stone-950">
                    {{ stats.total_businesses }}
                </div>
                <p class="mt-1 text-xs text-stone-500">
                    {{ stats.active_businesses }} aktif menerima scan
                </p>
            </div>

            <div class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-stone-500">Total Scan QR</span>
                    <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-50 text-emerald-700">
                        <ScanLine class="h-4 w-4" />
                    </div>
                </div>
                <div class="mt-3 font-mono text-3xl font-bold text-stone-950">
                    {{ stats.total_scans }}
                </div>
                <p class="mt-1 text-xs text-stone-500">Akumulasi pemindaian pelanggan</p>
            </div>

            <div class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-stone-500">Klik ke Google Review</span>
                    <div class="flex h-8 w-8 items-center justify-center rounded-lg border border-stone-200 bg-white">
                        <GoogleIcon class="h-4 w-4" />
                    </div>
                </div>
                <div class="mt-3 flex items-baseline gap-2">
                    <span class="font-mono text-3xl font-bold text-stone-950">
                        {{ stats.total_google_clicks }}
                    </span>
                    <span class="inline-flex items-center gap-0.5 rounded-full bg-emerald-50 px-2 py-0.5 font-mono text-xs font-semibold text-emerald-700">
                        <TrendingUp class="h-3 w-3" />
                        {{ stats.conversion_rate }}%
                    </span>
                </div>
                <p class="mt-1 text-xs text-stone-500">Konversi dari scan ke Google</p>
            </div>

            <div class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-stone-500">
                        {{ stats.rating_source === 'google' ? 'Rating Resmi Google' : 'Rata-rata Rating' }}
                    </span>
                    <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-amber-50 text-amber-500">
                        <Star class="h-4 w-4 fill-amber-400" />
                    </div>
                </div>
                <div class="mt-3 flex items-baseline gap-1.5">
                    <span class="font-mono text-3xl font-bold text-stone-950">
                        {{ stats.avg_rating ?? '—' }}
                    </span>
                    <span v-if="stats.avg_rating" class="text-sm font-semibold text-stone-400">/ 5.0</span>
                </div>
                <p class="mt-1 text-xs text-stone-500">
                    <template v-if="stats.rating_source === 'google' && stats.total_google_reviews > 0">
                        Dari {{ stats.total_google_reviews.toLocaleString('id-ID') }} ulasan Google
                    </template>
                    <template v-else-if="stats.rating_source === 'internal'">
                        Dari ulasan halaman scan QR
                    </template>
                    <template v-else>
                        <Link href="/reviews" class="font-semibold text-emerald-700 hover:underline">
                            Sinkronkan ulasan Google →
                        </Link>
                    </template>
                </p>
            </div>
        </div>

        <!-- Rangkuman Keluh Kesah Highlight Strip -->
        <section
            class="mt-6 rounded-2xl border border-stone-200/80 bg-white p-4 shadow-xs sm:p-5"
        >
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div class="flex items-start gap-3">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-700 text-white">
                        <Sparkles class="h-4 w-4" />
                    </div>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-sm font-extrabold text-stone-950">Rangkuman Keluh Kesah Customer</h2>
                            <span
                                v-if="latestInsight"
                                class="rounded-full bg-stone-100 px-2 py-0.5 text-[10px] font-bold text-stone-700"
                            >
                                {{ latestInsight.business_name }} · {{ latestInsight.generated_at_human }}
                            </span>
                        </div>
                        <p v-if="latestInsight" class="mt-1 max-w-3xl text-xs leading-relaxed text-stone-600">
                            {{ latestInsight.executive_summary }}
                        </p>
                        <p v-else class="mt-1 text-xs text-stone-500">
                            Tarik ulasan Google Maps (Google Places API / SerpAPI) untuk melihat rangkuman keluhan pelanggan & rekomendasi perbaikan otomatis.
                        </p>
                        <div
                            v-if="latestInsight && latestInsight.top_complaints && latestInsight.top_complaints.length > 0"
                            class="mt-2.5 flex flex-wrap items-center gap-1.5"
                        >
                            <span
                                v-for="(c, idx) in latestInsight.top_complaints"
                                :key="idx"
                                class="inline-flex items-center gap-1 rounded-full bg-rose-50 px-2.5 py-0.5 text-[11px] font-semibold text-rose-800 ring-1 ring-rose-200/70"
                            >
                                <AlertTriangle class="h-3 w-3" />
                                {{ c.topic }} ({{ c.count }})
                            </span>
                        </div>
                    </div>
                </div>
                <Link
                    :href="latestInsight ? `/reviews?business=${latestInsight.business_id}` : '/reviews'"
                    class="inline-flex w-full shrink-0 items-center justify-center gap-1.5 rounded-xl bg-stone-900 px-3.5 py-2.5 text-xs font-bold text-white transition-colors hover:bg-stone-800 sm:w-auto sm:py-2"
                >
                    <Sparkles class="h-3.5 w-3.5" />
                    {{ latestInsight ? 'Lihat Detail & Sinkronkan' : 'Buka Ulasan & Keluh Kesah' }}
                </Link>
            </div>
        </section>

        <!-- 14-Day Activity Chart + Recent Feedback -->
        <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-12">
            <!-- Chart -->
            <section class="rounded-2xl border border-stone-200/80 bg-white p-4 shadow-xs sm:p-6 lg:col-span-7">
                <div class="mb-6 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold text-stone-900">Tren Scan & Klik Google (14 Hari)</h2>
                        <p class="text-xs text-stone-500">Perbandingan scan QR harian dengan klik menuju Google Review.</p>
                    </div>
                    <div class="flex items-center gap-4 text-xs font-medium text-stone-600">
                        <span class="inline-flex items-center gap-1.5">
                            <span class="h-2.5 w-2.5 rounded-sm bg-stone-300" />
                            Scan QR
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="h-2.5 w-2.5 rounded-sm bg-emerald-600" />
                            Klik Google
                        </span>
                    </div>
                </div>

                <div class="flex h-52 items-end gap-1 sm:gap-2">
                    <div
                        v-for="day in dailyTrend"
                        :key="day.date"
                        class="group relative flex h-full flex-1 flex-col items-center justify-end"
                    >
                        <!-- Tooltip on hover -->
                        <div class="pointer-events-none absolute -top-11 z-10 hidden whitespace-nowrap rounded-lg bg-stone-900 px-2.5 py-1 text-[11px] font-medium text-white shadow-md group-hover:block">
                            {{ day.label }}: {{ day.scans }} scan · {{ day.google_clicks }} Google
                        </div>

                        <div class="flex h-40 w-full items-end justify-center gap-0.5">
                            <div
                                class="w-1/2 max-w-[14px] rounded-t bg-stone-200 transition-all group-hover:bg-stone-300"
                                :style="{ height: `${barHeightPct(day.scans)}%` }"
                            />
                            <div
                                class="w-1/2 max-w-[14px] rounded-t bg-emerald-600 transition-all group-hover:bg-emerald-700"
                                :style="{ height: `${barHeightPct(day.google_clicks)}%` }"
                            />
                        </div>
                        <span class="mt-2 truncate font-mono text-[10px] text-stone-400">
                            {{ day.label.split(' ')[0] }}
                        </span>
                    </div>
                </div>
            </section>

            <!-- Recent Feedbacks -->
            <section class="rounded-2xl border border-stone-200/80 bg-white p-4 shadow-xs sm:p-6 lg:col-span-5">
                <div class="mb-4 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <MessageSquareText class="h-4 w-4 text-emerald-700" />
                        <h2 class="text-base font-bold text-stone-900">Ulasan Terbaru</h2>
                    </div>
                    <Link href="/reviews" class="text-xs font-semibold text-emerald-700 hover:underline">
                        Semua Ulasan →
                    </Link>
                </div>

                <div v-if="recentFeedbacks.length === 0" class="rounded-xl border border-dashed border-stone-200 py-10 px-4 text-center text-sm text-stone-500">
                    Belum ada ulasan tersimpan.
                    <Link href="/reviews" class="mt-2 block text-xs font-bold text-emerald-700 hover:underline">
                        Tarik Ulasan Google sekarang →
                    </Link>
                </div>

                <div v-else class="space-y-3 max-h-[250px] overflow-y-auto pr-1">
                    <div
                        v-for="fb in recentFeedbacks"
                        :key="fb.id"
                        class="rounded-xl border border-stone-100 bg-stone-50/70 p-3.5"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex min-w-0 items-center gap-1.5">
                                <span class="truncate text-xs font-bold text-stone-900">{{ fb.reviewer_name }}</span>
                                <span
                                    class="inline-flex shrink-0 items-center gap-1 rounded-full bg-white px-2 py-0.5 text-[10px] font-semibold ring-1"
                                    :class="
                                        fb.is_google
                                            ? 'text-emerald-700 ring-emerald-200'
                                            : 'text-stone-600 ring-stone-200'
                                    "
                                >
                                    <GoogleIcon v-if="fb.is_google" class="h-2.5 w-2.5" />
                                    {{ fb.source_label || 'Google' }}
                                </span>
                            </div>
                            <span class="shrink-0 text-[11px] text-stone-400">{{ fb.created_at_human }}</span>
                        </div>

                        <div class="mt-1 flex items-center gap-2">
                            <div class="flex items-center gap-0.5">
                                <Star
                                    v-for="n in 5"
                                    :key="n"
                                    class="h-3.5 w-3.5"
                                    :class="n <= fb.rating ? 'fill-amber-400 text-amber-400' : 'text-stone-300'"
                                />
                            </div>
                            <span v-if="fb.business" class="truncate text-[11px] font-medium text-stone-500">
                                · {{ fb.business.name }}
                            </span>
                        </div>

                        <p v-if="fb.comment" class="mt-1.5 text-xs leading-relaxed text-stone-600">
                            "{{ fb.comment }}"
                        </p>
                    </div>
                </div>
            </section>
        </div>

        <!-- Business Quick List -->
        <section class="mt-7 rounded-2xl border border-stone-200/80 bg-white p-4 shadow-xs sm:p-6">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold text-stone-900">Daftar Usaha & QR Code</h2>
                    <p class="text-xs text-stone-500">Klik "QR & Stand" untuk mengunduh barcode atau "Ulasan" untuk melihat keluh kesah pelanggan.</p>
                </div>
                <Link href="/businesses" class="shrink-0 text-xs font-semibold text-emerald-700 hover:underline">
                    Lihat Semua →
                </Link>
            </div>

            <div v-if="businesses.length === 0" class="rounded-2xl border border-dashed border-stone-300 bg-stone-50/70 px-4 py-12 text-center">
                <QrCode class="mx-auto h-10 w-10 text-stone-400" />
                <h3 class="mt-3 text-base font-bold text-stone-900">Belum Ada Usaha Terdaftar</h3>
                <p class="mt-1 text-sm text-stone-500">
                    Daftarkan usaha pertama Anda untuk langsung membuat QR Code review Google.
                </p>
                <Link
                    href="/businesses/create"
                    class="mt-4 inline-flex items-center gap-2 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800"
                >
                    <Plus class="h-4 w-4" />
                    Daftarkan Usaha Pertama
                </Link>
            </div>

            <template v-else>
                <!-- Mobile Business Cards (< md) -->
                <div class="space-y-3 md:hidden">
                    <div
                        v-for="biz in businesses"
                        :key="`mob-${biz.id}`"
                        class="rounded-xl border border-stone-200/80 bg-stone-50/50 p-3.5"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <div class="flex min-w-0 items-center gap-2.5">
                                <div
                                    class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-xl text-sm font-extrabold text-white"
                                    :style="{ backgroundColor: biz.brand_color }"
                                >
                                    <img
                                        v-if="biz.logo_url"
                                        :src="biz.logo_url"
                                        :alt="biz.name"
                                        class="h-full w-full object-cover"
                                    />
                                    <span v-else>{{ biz.name.charAt(0).toUpperCase() }}</span>
                                </div>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="truncate text-sm font-bold text-stone-900">{{ biz.name }}</span>
                                        <span
                                            class="rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                            :class="
                                                biz.is_active
                                                    ? 'bg-emerald-50 text-emerald-700'
                                                    : 'bg-stone-100 text-stone-500'
                                            "
                                        >
                                            {{ biz.is_active ? 'Aktif' : 'Nonaktif' }}
                                        </span>
                                    </div>
                                    <div class="truncate font-mono text-[11px] text-stone-500">/r/{{ biz.slug }}</div>
                                </div>
                            </div>
                            <a
                                :href="`${biz.public_review_url}?preview=1`"
                                target="_blank"
                                rel="noopener noreferrer"
                                title="Buka Halaman Review"
                                class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-stone-200 bg-white text-stone-600"
                            >
                                <ExternalLink class="h-3.5 w-3.5" />
                            </a>
                        </div>

                        <div class="mt-3 grid grid-cols-3 gap-2 text-center">
                            <div class="rounded-lg bg-white py-1.5 ring-1 ring-stone-200/70">
                                <div class="font-mono text-sm font-bold text-stone-900">{{ biz.scans_count }}</div>
                                <div class="text-[10px] text-stone-500">Scan</div>
                            </div>
                            <div class="rounded-lg bg-white py-1.5 ring-1 ring-stone-200/70">
                                <div class="font-mono text-sm font-bold text-emerald-700">{{ biz.google_clicks_count }}</div>
                                <div class="text-[10px] text-stone-500">Google ({{ biz.conversion_rate }}%)</div>
                            </div>
                            <div class="rounded-lg bg-white py-1.5 ring-1 ring-stone-200/70">
                                <div class="flex items-center justify-center gap-0.5 font-mono text-sm font-bold text-stone-900">
                                    <Star v-if="biz.avg_rating" class="h-3 w-3 fill-amber-400 text-amber-400" />
                                    {{ biz.avg_rating ?? '—' }}
                                </div>
                                <div class="text-[10px] text-stone-500">Rating</div>
                            </div>
                        </div>

                        <div class="mt-3 grid grid-cols-2 gap-2">
                            <Link
                                :href="`/reviews?business=${biz.id}`"
                                class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-stone-200 bg-white px-3 py-2 text-xs font-semibold text-stone-700 hover:bg-stone-50"
                            >
                                <Sparkles class="h-3.5 w-3.5 text-emerald-700" />
                                Ulasan
                            </Link>
                            <Link
                                :href="`/businesses/${biz.id}/qr`"
                                class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-800"
                            >
                                <QrCode class="h-3.5 w-3.5" />
                                QR & Stand
                            </Link>
                        </div>
                    </div>
                </div>

                <!-- Desktop Table (>= md) -->
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-stone-200 text-xs font-semibold text-stone-500">
                                <th class="pb-3 pr-4">Usaha</th>
                                <th class="pb-3 px-3">Mode</th>
                                <th class="pb-3 px-3 text-right">Scan</th>
                                <th class="pb-3 px-3 text-right">Klik Google</th>
                                <th class="pb-3 px-3 text-right">Rating</th>
                                <th class="pb-3 pl-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr v-for="biz in businesses" :key="biz.id" class="hover:bg-stone-50/60">
                                <td class="py-3.5 pr-4">
                                    <div class="flex items-center gap-3">
                                        <div
                                            class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-xl text-sm font-extrabold text-white"
                                            :style="{ backgroundColor: biz.brand_color }"
                                        >
                                            <img
                                                v-if="biz.logo_url"
                                                :src="biz.logo_url"
                                                :alt="biz.name"
                                                class="h-full w-full object-cover"
                                            />
                                            <span v-else>{{ biz.name.charAt(0).toUpperCase() }}</span>
                                        </div>
                                        <div>
                                            <div class="flex items-center gap-2">
                                                <span class="font-bold text-stone-900">{{ biz.name }}</span>
                                                <span
                                                    class="rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                                    :class="
                                                        biz.is_active
                                                            ? 'bg-emerald-50 text-emerald-700'
                                                            : 'bg-stone-100 text-stone-500'
                                                    "
                                                >
                                                    {{ biz.is_active ? 'Aktif' : 'Nonaktif' }}
                                                </span>
                                            </div>
                                            <div class="font-mono text-xs text-stone-500">/r/{{ biz.slug }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-3 text-xs text-stone-600">
                                    {{ biz.redirect_mode === 'direct' ? 'Direct Google' : 'Interaktif' }}
                                </td>
                                <td class="py-3.5 px-3 text-right font-mono font-semibold text-stone-800">
                                    {{ biz.scans_count }}
                                </td>
                                <td class="py-3.5 px-3 text-right font-mono font-semibold text-emerald-700">
                                    {{ biz.google_clicks_count }}
                                    <span class="ml-1 text-[11px] font-normal text-stone-400">({{ biz.conversion_rate }}%)</span>
                                </td>
                                <td class="py-3.5 px-3 text-right font-mono text-xs font-semibold text-stone-700">
                                    <span v-if="biz.avg_rating" class="inline-flex items-center gap-1">
                                        <Star class="h-3.5 w-3.5 fill-amber-400 text-amber-400" />
                                        {{ biz.avg_rating }}
                                    </span>
                                    <span v-else class="text-stone-400">—</span>
                                </td>
                                <td class="py-3.5 pl-4 text-right">
                                    <div class="inline-flex items-center gap-2">
                                        <Link
                                            :href="`/reviews?business=${biz.id}`"
                                            class="inline-flex items-center gap-1 rounded-lg border border-stone-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-stone-700 hover:bg-stone-50"
                                        >
                                            <Sparkles class="h-3.5 w-3.5 text-emerald-700" />
                                            Ulasan
                                        </Link>
                                        <Link
                                            :href="`/businesses/${biz.id}/qr`"
                                            class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-800"
                                        >
                                            <QrCode class="h-3.5 w-3.5" />
                                            QR & Stand
                                        </Link>
                                        <a
                                            :href="`${biz.public_review_url}?preview=1`"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            title="Buka Halaman Review"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-stone-200 text-stone-600 hover:bg-stone-100"
                                        >
                                            <ExternalLink class="h-3.5 w-3.5" />
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </section>
    </AppLayout>
</template>
