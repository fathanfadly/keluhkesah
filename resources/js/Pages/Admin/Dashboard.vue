<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import QrScannerModal from '@/Components/QrScannerModal.vue';
import {
    Users,
    Store,
    Wallet,
    QrCode,
    ScanLine,
    Plus,
    Printer,
    ArrowRight,
    CheckCircle2,
    XCircle,
    Footprints,
    ShoppingBag,
    Globe,
    MessageCircle,
    Copy,
    Check,
    ExternalLink,
} from 'lucide-vue-next';

const props = defineProps({
    stats: { type: Object, required: true },
    pendingVerifications: { type: Array, default: () => [] },
    recentBusinesses: { type: Array, default: () => [] },
    handoffSummary: { type: Object, default: null },
});

const showScanner = ref(false);
const copiedKey = ref('');

const formatRupiah = (amount) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));

const approveOrder = (orderId) => {
    router.post(`/admin/orders/${orderId}/approve`, {}, { preserveScroll: true });
};

const rejectOrder = (orderId) => {
    router.post(`/admin/orders/${orderId}/reject`, {}, { preserveScroll: true });
};

const copyText = async (key, value) => {
    if (!value) return;
    try {
        await navigator.clipboard.writeText(value);
        copiedKey.value = key;
        setTimeout(() => {
            if (copiedKey.value === key) copiedKey.value = '';
        }, 1800);
    } catch {
        // Ignore clipboard errors
    }
};

const channelLabel = (ch) => {
    if (ch === 'door_to_door') return 'Door-to-Door';
    if (ch === 'marketplace') return 'Marketplace';
    return 'Web Mandiri';
};

const channelBadgeClass = (ch) => {
    if (ch === 'door_to_door') return 'bg-amber-50 text-amber-800 ring-amber-200/80';
    if (ch === 'marketplace') return 'bg-orange-50 text-orange-800 ring-orange-200/80';
    return 'bg-sky-50 text-sky-800 ring-sky-200/80';
};
</script>

<template>
    <Head :title="`Dashboard Admin — ${$page.props.site?.brand_name || $page.props.appName}`" />

    <AppLayout>
        <!-- Header + Field Quick Actions -->
        <header class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div class="min-w-0">
                <h1 class="text-2xl font-extrabold tracking-tight text-stone-950 sm:text-[28px]">
                    Dashboard Admin
                </h1>
                <p class="mt-1 text-sm text-stone-600">
                    Pantau total pelanggan, usaha terinput, penjualan, dan stok barcode QR dari satu layar.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    @click="showScanner = true"
                    class="inline-flex h-10 flex-1 items-center justify-center gap-2 rounded-xl bg-emerald-700 px-4 text-xs font-bold text-white shadow-xs transition-colors hover:bg-emerald-800 sm:flex-none"
                >
                    <ScanLine class="h-4 w-4 shrink-0" />
                    <span>Scan QR Aktivasi</span>
                </button>
                <Link
                    href="/admin/marketplace/create"
                    class="inline-flex h-10 flex-1 items-center justify-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3.5 text-xs font-bold text-stone-800 shadow-2xs transition-colors hover:bg-stone-50 sm:flex-none"
                >
                    <Plus class="h-4 w-4 shrink-0 text-emerald-700" />
                    <span>Order Marketplace</span>
                </Link>
                <Link
                    href="/admin/qr-cards/print?unclaimed_only=1"
                    class="inline-flex h-10 items-center justify-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3.5 text-xs font-semibold text-stone-700 shadow-2xs transition-colors hover:border-stone-300 hover:bg-stone-50 hover:text-stone-950"
                >
                    <Printer class="h-4 w-4 shrink-0 text-stone-500" />
                    <span class="hidden sm:inline">Cetak Stok QR</span>
                </Link>
            </div>
        </header>

        <!-- Fresh Marketplace Handoff Banner (if redirected from Marketplace creation) -->
        <div
            v-if="handoffSummary"
            class="mb-6 rounded-2xl border border-green-200 bg-green-50/70 p-4 shadow-2xs sm:p-5"
        >
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div class="min-w-0">
                    <div class="inline-flex items-center gap-1.5 rounded-full bg-green-700 px-2.5 py-0.5 text-[11px] font-semibold text-white">
                        Order {{ handoffSummary.platform }} Siap Dikirim!
                    </div>
                    <h2 class="mt-1.5 text-lg font-semibold text-stone-950">
                        {{ handoffSummary.business_name }} ({{ handoffSummary.customer_name }})
                    </h2>
                    <p class="mt-0.5 text-xs text-stone-600">
                        Order <span class="font-mono font-semibold text-stone-800">{{ handoffSummary.order_number }}</span>
                        <span v-if="handoffSummary.qr_code">
                            · Kartu Smart QR <span class="font-mono font-semibold text-stone-800">{{ handoffSummary.qr_code }}</span>
                        </span>
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        :href="`/admin/businesses/${handoffSummary.business_id}/qr`"
                        class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-stone-900 px-3.5 text-xs font-semibold text-white hover:bg-stone-800"
                    >
                        <span>Stand QR</span>
                        <ExternalLink class="h-3.5 w-3.5" />
                    </Link>
                    <a
                        v-if="handoffSummary.whatsapp_url"
                        :href="handoffSummary.whatsapp_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-[#25D366] px-3.5 text-xs font-semibold text-stone-950 hover:brightness-95"
                    >
                        <MessageCircle class="h-4 w-4" />
                        <span>Kirim via WA</span>
                    </a>
                    <button
                        v-if="handoffSummary.claim_url"
                        type="button"
                        @click="copyText('banner-claim', handoffSummary.claim_url)"
                        class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3.5 text-xs font-semibold text-stone-700 hover:bg-stone-50"
                    >
                        <Check v-if="copiedKey === 'banner-claim'" class="h-3.5 w-3.5 text-green-600" />
                        <Copy v-else class="h-3.5 w-3.5" />
                        <span>{{ copiedKey === 'banner-claim' ? 'Tersalin!' : 'Salin Link Klaim' }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- 4 Core Platform Monitoring KPIs -->
        <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-4">
            <Link
                href="/admin/businesses"
                class="group rounded-2xl border border-stone-200/80 bg-white p-5 shadow-2xs transition-all hover:border-stone-300"
            >
                <div class="flex items-center justify-between text-xs font-medium text-stone-500">
                    <span>Total Pelanggan</span>
                    <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-stone-100 text-stone-600">
                        <Users class="h-4 w-4" />
                    </div>
                </div>
                <div class="mt-2.5 text-3xl font-semibold tracking-tight text-stone-950 tabular-nums">
                    {{ stats.total_customers }}
                </div>
                <p class="mt-1 text-xs text-stone-500">
                    {{ stats.claimed_customers }} akun aktif · {{ stats.unclaimed_customers }} belum klaim
                </p>
            </Link>

            <Link
                href="/admin/businesses"
                class="group rounded-2xl border border-stone-200/80 bg-white p-5 shadow-2xs transition-all hover:border-stone-300"
            >
                <div class="flex items-center justify-between text-xs font-medium text-stone-500">
                    <span>Usaha Terinput</span>
                    <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-sky-50 text-sky-600">
                        <Store class="h-4 w-4" />
                    </div>
                </div>
                <div class="mt-2.5 flex items-baseline gap-2">
                    <span class="text-3xl font-semibold tracking-tight text-stone-950 tabular-nums">
                        {{ stats.total_businesses }}
                    </span>
                    <span class="rounded-full bg-green-50 px-2 py-0.5 text-[11px] font-medium text-green-700 ring-1 ring-green-600/15">
                        {{ stats.active_businesses }} aktif
                    </span>
                </div>
                <p class="mt-1 text-xs text-stone-500">
                    {{ stats.total_scans.toLocaleString('id-ID') }} total scan pelanggan
                </p>
            </Link>

            <Link
                href="/admin/sales"
                class="group rounded-2xl border border-stone-200/80 bg-white p-5 shadow-xs transition-all hover:border-emerald-300"
            >
                <div class="flex items-center justify-between text-xs font-bold text-stone-500">
                    <span>Total Omzet Lunas</span>
                    <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-amber-50 text-amber-700">
                        <Wallet class="h-4 w-4" />
                    </div>
                </div>
                <div class="mt-2.5 font-mono text-2xl font-extrabold text-stone-950 tabular-nums">
                    {{ formatRupiah(stats.total_revenue) }}
                </div>
                <p class="mt-1 text-xs text-stone-500">
                    {{ stats.total_paid_orders }} transaksi lunas
                    <span v-if="stats.waiting_verification_count > 0" class="font-semibold text-sky-700">
                        · {{ stats.waiting_verification_count }} tunggu verifikasi
                    </span>
                </p>
            </Link>

            <Link
                href="/admin/qr-cards"
                class="group rounded-2xl border border-stone-200/80 bg-white p-5 shadow-xs transition-all hover:border-emerald-300"
            >
                <div class="flex items-center justify-between text-xs font-bold text-stone-500">
                    <span>Stok Smart QR</span>
                    <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-stone-100 text-stone-800">
                        <QrCode class="h-4 w-4" />
                    </div>
                </div>
                <div class="mt-2.5 flex items-baseline gap-2">
                    <span class="font-mono text-3xl font-extrabold text-stone-950 tabular-nums">
                        {{ stats.unclaimed_qr_count }}
                    </span>
                    <span class="text-xs font-semibold text-amber-700">siap jual</span>
                </div>
                <p class="mt-1 text-xs text-stone-500">
                    {{ stats.active_qr_count }} aktif di toko · {{ stats.total_qr_count }} total cetak
                </p>
            </Link>
        </div>

        <!-- Pending Payment Verifications (Only shown when action is needed) -->
        <section
            v-if="pendingVerifications.length > 0"
            class="mt-6 rounded-2xl border-2 border-sky-200 bg-sky-50/50 p-4 sm:p-5"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-extrabold text-stone-950">
                        Menunggu Verifikasi Pembayaran ({{ pendingVerifications.length }})
                    </h2>
                    <p class="text-xs text-stone-600">
                        Setujui setelah transfer masuk agar QR usaha customer langsung aktif.
                    </p>
                </div>
                <Link href="/admin/sales" class="text-xs font-bold text-sky-800 hover:underline">
                    Kelola semua order →
                </Link>
            </div>

            <div class="mt-3.5 space-y-2.5">
                <div
                    v-for="pv in pendingVerifications"
                    :key="pv.id"
                    class="flex flex-col gap-3 rounded-xl border border-stone-200 bg-white p-3.5 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-extrabold text-stone-950">{{ pv.order_number }}</span>
                            <span class="font-mono text-xs font-bold text-emerald-700">{{ formatRupiah(pv.amount) }}</span>
                            <span class="text-[11px] text-stone-400">{{ pv.created_at_human }}</span>
                        </div>
                        <div class="mt-1 text-xs font-bold text-stone-900">
                            {{ pv.business_name }} — <span class="font-normal text-stone-600">{{ pv.customer_name }}</span>
                        </div>
                        <p v-if="pv.payment_proof_note" class="mt-0.5 text-[11px] text-stone-500">
                            Catatan: {{ pv.payment_proof_note }}
                        </p>
                        <a
                            v-if="pv.payment_proof_url"
                            :href="pv.payment_proof_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="mt-1.5 inline-flex items-center gap-1 rounded-lg border border-sky-200 bg-sky-50 px-2.5 py-1 text-[11px] font-bold text-sky-800 hover:bg-sky-100"
                        >
                            <span>Lihat Foto Bukti Transfer</span>
                            <ExternalLink class="h-3 w-3" />
                        </a>
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            @click="approveOrder(pv.id)"
                            class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-emerald-700 px-3.5 text-xs font-bold text-white hover:bg-emerald-800"
                        >
                            <CheckCircle2 class="h-3.5 w-3.5" />
                            Setujui
                        </button>
                        <button
                            type="button"
                            @click="rejectOrder(pv.id)"
                            class="inline-flex h-9 items-center gap-1 rounded-xl border border-rose-200 bg-white px-3 text-xs font-semibold text-rose-700 hover:bg-rose-50"
                        >
                            <XCircle class="h-3.5 w-3.5" />
                            Tolak
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <!-- Main 2-Column Overview: Channel Breakdown + Recent Businesses -->
        <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-12">
            <!-- Channel Performance (4 cols) -->
            <section class="space-y-4 lg:col-span-4">
                <div class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-xs">
                    <div class="mb-4 flex items-center justify-between">
                        <h2 class="text-sm font-extrabold text-stone-950">Sebaran Kanal Penjualan</h2>
                        <Link href="/admin/sales" class="text-xs font-semibold text-emerald-700 hover:underline">
                            Detail
                        </Link>
                    </div>

                    <div class="space-y-3">
                        <div class="rounded-xl border border-stone-100 bg-stone-50/70 p-3.5">
                            <div class="flex items-center justify-between">
                                <span class="inline-flex items-center gap-1.5 text-xs font-bold text-stone-800">
                                    <Footprints class="h-3.5 w-3.5 text-amber-600" />
                                    Door-to-Door
                                </span>
                                <span class="font-mono text-xs font-extrabold text-stone-900">
                                    {{ stats.door_to_door_count }} usaha
                                </span>
                            </div>
                            <div class="mt-1 font-mono text-xs text-stone-500">
                                {{ formatRupiah(stats.door_to_door_revenue) }}
                            </div>
                        </div>

                        <div class="rounded-xl border border-stone-100 bg-stone-50/70 p-3.5">
                            <div class="flex items-center justify-between">
                                <span class="inline-flex items-center gap-1.5 text-xs font-bold text-stone-800">
                                    <ShoppingBag class="h-3.5 w-3.5 text-orange-600" />
                                    Marketplace
                                </span>
                                <span class="font-mono text-xs font-extrabold text-stone-900">
                                    {{ stats.marketplace_count }} usaha
                                </span>
                            </div>
                            <div class="mt-1 font-mono text-xs text-stone-500">
                                {{ formatRupiah(stats.marketplace_revenue) }}
                            </div>
                        </div>

                        <div class="rounded-xl border border-stone-100 bg-stone-50/70 p-3.5">
                            <div class="flex items-center justify-between">
                                <span class="inline-flex items-center gap-1.5 text-xs font-bold text-stone-800">
                                    <Globe class="h-3.5 w-3.5 text-sky-600" />
                                    Web Mandiri
                                </span>
                                <span class="font-mono text-xs font-extrabold text-stone-900">
                                    {{ stats.web_count }} usaha
                                </span>
                            </div>
                            <div class="mt-1 font-mono text-xs text-stone-500">
                                {{ formatRupiah(stats.web_revenue) }}
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Door-to-Door Quick Guide Card -->
                <div class="rounded-2xl border border-emerald-200 bg-emerald-50/60 p-5">
                    <div class="flex items-center gap-2 text-xs font-extrabold text-emerald-900">
                        <ScanLine class="h-4 w-4 text-emerald-700" />
                        <span>Alur Aktivasi Door-to-Door</span>
                    </div>
                    <ol class="mt-2.5 space-y-1.5 text-xs leading-relaxed text-emerald-950/90">
                        <li><strong>1.</strong> Cetak stok barcode QR terlebih dahulu.</li>
                        <li><strong>2.</strong> Bawa kartu/stand QR fisik saat penawaran ke toko.</li>
                        <li><strong>3.</strong> Saat deal, scan barcode QR → langsung muncul halaman aktivasi 30 detik.</li>
                    </ol>
                    <button
                        type="button"
                        @click="showScanner = true"
                        class="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-4 py-2.5 text-xs font-bold text-white shadow-2xs hover:bg-emerald-800"
                    >
                        <ScanLine class="h-4 w-4" />
                        Buka Kamera Scan QR
                    </button>
                </div>
            </section>

            <!-- Latest Registered Customer Businesses (8 cols) -->
            <section class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-xs lg:col-span-8">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-extrabold text-stone-950">Usaha & Pelanggan Terbaru</h2>
                        <p class="text-xs text-stone-500">Data toko yang paling baru masuk ke sistem.</p>
                    </div>
                    <Link
                        href="/admin/businesses"
                        class="inline-flex items-center gap-1 text-xs font-bold text-emerald-700 hover:underline"
                    >
                        <span>Lihat semua ({{ stats.total_businesses }})</span>
                        <ArrowRight class="h-3.5 w-3.5" />
                    </Link>
                </div>

                <div
                    v-if="recentBusinesses.length === 0"
                    class="rounded-xl border border-dashed border-stone-200 py-12 text-center text-xs text-stone-500"
                >
                    Belum ada usaha yang terinput. Mulai dengan scan barcode QR atau input order marketplace.
                </div>

                <div v-else class="divide-y divide-stone-100">
                    <div
                        v-for="biz in recentBusinesses"
                        :key="biz.id"
                        class="flex flex-col gap-3 py-3.5 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="flex min-w-0 items-center gap-3">
                            <span
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-xs font-extrabold text-white"
                                :style="{ backgroundColor: biz.brand_color || '#0F766E' }"
                            >
                                {{ biz.name.charAt(0).toUpperCase() }}
                            </span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <Link
                                        :href="`/admin/businesses/${biz.id}/qr`"
                                        class="truncate text-sm font-bold text-stone-950 hover:text-emerald-700"
                                    >
                                        {{ biz.name }}
                                    </Link>
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[10px] font-bold ring-1 ring-inset"
                                        :class="channelBadgeClass(biz.acquisition_channel)"
                                    >
                                        {{ channelLabel(biz.acquisition_channel) }}
                                    </span>
                                    <span
                                        v-if="biz.smart_qr_code"
                                        class="rounded-md bg-stone-100 px-1.5 py-0.5 font-mono text-[10px] font-bold text-stone-700"
                                    >
                                        {{ biz.smart_qr_code }}
                                    </span>
                                </div>
                                <div class="mt-0.5 text-xs text-stone-500">
                                    {{ biz.customer_name || 'Tanpa pemilik' }}
                                    <span v-if="biz.customer_phone"> · {{ biz.customer_phone }}</span>
                                    <span> · {{ biz.created_at_human }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="flex shrink-0 items-center justify-between gap-3 sm:justify-end">
                            <span class="font-mono text-xs font-semibold text-stone-600">
                                {{ biz.scans_count }} scan
                            </span>
                            <span
                                class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                                :class="
                                    biz.is_active && biz.is_unlocked
                                        ? 'bg-emerald-50 text-emerald-800'
                                        : 'bg-amber-50 text-amber-800'
                                "
                            >
                                <span
                                    class="h-1.5 w-1.5 rounded-full"
                                    :class="biz.is_active && biz.is_unlocked ? 'bg-emerald-500' : 'bg-amber-500'"
                                />
                                {{ biz.is_active && biz.is_unlocked ? 'Aktif' : 'Belum Aktif' }}
                            </span>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <QrScannerModal :show="showScanner" @close="showScanner = false" />
    </AppLayout>
</template>
