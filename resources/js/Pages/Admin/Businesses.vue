<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import QrScannerModal from '@/Components/QrScannerModal.vue';
import {
    Search,
    ChevronDown,
    Store,
    Users,
    QrCode,
    ExternalLink,
    Copy,
    Check,
    MessageCircle,
    Pencil,
    Star,
    RefreshCw,
    ScanLine,
    ShoppingBag,
} from 'lucide-vue-next';

const props = defineProps({
    stats: { type: Object, required: true },
    businesses: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({ channel: 'all', status: 'all', q: '' }) },
});

const channel = ref(props.filters.channel || 'all');
const status = ref(props.filters.status || 'all');
const search = ref(props.filters.q || '');
const copiedKey = ref('');
const showScanner = ref(false);

const applyFilters = () => {
    router.get(
        '/admin/businesses',
        {
            channel: channel.value,
            status: status.value,
            q: search.value || undefined,
        },
        { preserveState: true, preserveScroll: true },
    );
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

const regenerateClaim = (customerId) => {
    router.post(`/admin/users/${customerId}/claim-link`, {}, { preserveScroll: true });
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
    <Head :title="`Usaha Terinput — Admin ${$page.props.site?.brand_name || $page.props.appName}`" />

    <AppLayout>
        <!-- Header -->
        <header class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-stone-950 sm:text-[28px]">
                    Usaha Terinput & Data Pelanggan
                </h1>
                <p class="mt-1 text-sm text-stone-600">
                    Pantau seluruh usaha pelanggan yang terdaftar dari Door-to-Door, Marketplace, maupun Web.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    @click="showScanner = true"
                    class="inline-flex h-10 flex-1 items-center justify-center gap-1.5 rounded-xl bg-emerald-700 px-4 text-xs font-bold whitespace-nowrap text-white shadow-xs hover:bg-emerald-800 sm:flex-none"
                >
                    <ScanLine class="h-4 w-4" />
                    <span>Scan QR Aktivasi</span>
                </button>
                <Link
                    href="/admin/marketplace/create"
                    class="inline-flex h-10 flex-1 items-center justify-center gap-1.5 rounded-xl border border-stone-200 bg-white px-4 text-xs font-bold whitespace-nowrap text-stone-800 shadow-2xs hover:bg-stone-50 sm:flex-none"
                >
                    <ShoppingBag class="h-3.5 w-3.5 text-orange-600" />
                    <span>Order Marketplace</span>
                </Link>
            </div>
        </header>

        <!-- Summary Strip -->
        <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-2xl border border-stone-200/80 bg-white p-4 shadow-2xs">
                <div class="flex items-center justify-between text-[11px] font-bold text-stone-500 uppercase">
                    <span>Total Pelanggan</span>
                    <Users class="h-3.5 w-3.5 text-emerald-700" />
                </div>
                <div class="mt-1.5 font-mono text-2xl font-extrabold text-stone-950 tabular-nums">
                    {{ stats.total_customers }}
                </div>
            </div>

            <div class="rounded-2xl border border-stone-200/80 bg-white p-4 shadow-2xs">
                <div class="flex items-center justify-between text-[11px] font-bold text-stone-500 uppercase">
                    <span>Total Usaha</span>
                    <Store class="h-3.5 w-3.5 text-sky-700" />
                </div>
                <div class="mt-1.5 font-mono text-2xl font-extrabold text-stone-950 tabular-nums">
                    {{ stats.total_businesses }}
                </div>
            </div>

            <div class="rounded-2xl border border-stone-200/80 bg-white p-4 shadow-2xs">
                <div class="flex items-center gap-1.5 text-[11px] font-bold text-emerald-700 uppercase">
                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-500" />
                    <span>Aktif & Lunas</span>
                </div>
                <div class="mt-1.5 font-mono text-2xl font-extrabold text-stone-950 tabular-nums">
                    {{ stats.active_businesses }}
                </div>
            </div>

            <div class="rounded-2xl border border-stone-200/80 bg-white p-4 shadow-2xs">
                <div class="flex items-center gap-1.5 text-[11px] font-bold text-amber-700 uppercase">
                    <span class="h-1.5 w-1.5 rounded-full bg-amber-500" />
                    <span>Belum Aktif</span>
                </div>
                <div class="mt-1.5 font-mono text-2xl font-extrabold text-stone-950 tabular-nums">
                    {{ stats.unpaid_businesses }}
                </div>
            </div>
        </div>

        <!-- Businesses Table Card -->
        <section class="overflow-hidden rounded-2xl border border-stone-200/80 bg-white shadow-2xs">
            <!-- Filter Toolbar -->
            <div class="border-b border-stone-200/80 p-4 sm:px-5">
                <form @submit.prevent="applyFilters" class="flex flex-col gap-2.5 md:flex-row md:items-center">
                    <div class="relative flex-1">
                        <Search class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-stone-400" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Cari nama usaha, pemilik, no. WA, email, atau kode KK-..."
                            class="h-10 w-full rounded-xl border border-stone-200 bg-stone-50/50 pr-3.5 pl-10 text-xs text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:bg-white focus:outline-none"
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-2 sm:flex sm:items-center sm:gap-2.5">
                        <div class="relative min-w-0 sm:min-w-[165px]">
                            <select
                                v-model="channel"
                                @change="applyFilters"
                                class="h-10 w-full appearance-none rounded-xl border border-stone-200 bg-white pr-8 pl-3 text-xs font-semibold text-stone-800 focus:border-emerald-600 focus:outline-none"
                            >
                                <option value="all">Semua Kanal ({{ stats.total_businesses }})</option>
                                <option value="door_to_door">Door-to-Door ({{ stats.door_to_door_businesses }})</option>
                                <option value="marketplace">Marketplace ({{ stats.marketplace_businesses }})</option>
                                <option value="web_self_service">Web Mandiri ({{ stats.web_businesses }})</option>
                            </select>
                            <ChevronDown class="pointer-events-none absolute top-1/2 right-2.5 h-3.5 w-3.5 -translate-y-1/2 text-stone-400" />
                        </div>

                        <div class="relative min-w-0 sm:min-w-[145px]">
                            <select
                                v-model="status"
                                @change="applyFilters"
                                class="h-10 w-full appearance-none rounded-xl border border-stone-200 bg-white pr-8 pl-3 text-xs font-semibold text-stone-800 focus:border-emerald-600 focus:outline-none"
                            >
                                <option value="all">Semua Status</option>
                                <option value="active">Aktif</option>
                                <option value="inactive">Belum Aktif</option>
                            </select>
                            <ChevronDown class="pointer-events-none absolute top-1/2 right-2.5 h-3.5 w-3.5 -translate-y-1/2 text-stone-400" />
                        </div>
                    </div>
                </form>
            </div>

            <div v-if="businesses.length === 0" class="px-5 py-14 text-center">
                <Store class="mx-auto h-9 w-9 text-stone-300" />
                <p class="mt-3 text-sm font-semibold text-stone-800">Tidak ada usaha yang cocok</p>
                <p class="mt-1 text-xs text-stone-500">Coba ubah filter atau kata kunci pencarian Anda.</p>
            </div>

            <template v-else>
                <!-- Mobile Cards -->
                <div class="divide-y divide-stone-100 md:hidden">
                    <div v-for="biz in businesses" :key="`m-${biz.id}`" class="space-y-3 p-4">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex min-w-0 items-center gap-2.5">
                                <span
                                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-xs font-extrabold text-white"
                                    :style="{ backgroundColor: biz.brand_color || '#0F766E' }"
                                >
                                    {{ biz.name.charAt(0).toUpperCase() }}
                                </span>
                                <div class="min-w-0">
                                    <div class="truncate text-sm font-bold text-stone-950">{{ biz.name }}</div>
                                    <div class="text-[11px] text-stone-500">{{ biz.category }} · {{ biz.created_at }}</div>
                                </div>
                            </div>
                            <span
                                class="shrink-0 rounded-full px-2.5 py-0.5 text-[10px] font-bold"
                                :class="
                                    biz.is_active && biz.is_unlocked
                                        ? 'bg-emerald-50 text-emerald-800'
                                        : 'bg-amber-50 text-amber-800'
                                "
                            >
                                {{ biz.is_active && biz.is_unlocked ? 'Aktif' : 'Belum Aktif' }}
                            </span>
                        </div>

                        <div class="rounded-xl bg-stone-50 p-3 text-xs">
                            <div class="font-bold text-stone-900">{{ biz.customer_name || '—' }}</div>
                            <div class="mt-0.5 text-[11px] text-stone-600">
                                {{ biz.customer_phone || biz.customer_email || 'Kontak belum diisi' }}
                            </div>
                            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                <span
                                    class="rounded-full px-2 py-0.5 text-[10px] font-bold ring-1 ring-inset"
                                    :class="channelBadgeClass(biz.acquisition_channel)"
                                >
                                    {{ channelLabel(biz.acquisition_channel) }}
                                </span>
                                <span
                                    v-if="biz.smart_qr_code"
                                    class="rounded-md bg-white px-2 py-0.5 font-mono text-[10px] font-bold text-stone-700 ring-1 ring-stone-200"
                                >
                                    {{ biz.smart_qr_code }}
                                </span>
                                <span class="font-mono text-[11px] text-stone-500">{{ biz.scans_count }} scan</span>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <Link
                                :href="`/admin/businesses/${biz.id}/qr`"
                                class="inline-flex h-8 flex-1 items-center justify-center gap-1 rounded-lg bg-stone-900 px-3 text-xs font-bold text-white"
                            >
                                <QrCode class="h-3.5 w-3.5 text-emerald-400" />
                                Stand QR
                            </Link>
                            <a
                                v-if="biz.whatsapp_url"
                                :href="biz.whatsapp_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex h-8 items-center gap-1 rounded-lg bg-[#25D366] px-3 text-xs font-bold text-stone-950"
                            >
                                <MessageCircle class="h-3.5 w-3.5" />
                                WA
                            </a>
                            <button
                                v-if="biz.claim_url"
                                type="button"
                                @click="copyText(`m-claim-${biz.id}`, biz.claim_url)"
                                class="inline-flex h-8 items-center gap-1 rounded-lg border border-stone-200 bg-white px-2.5 text-xs font-semibold text-stone-700"
                            >
                                <Check v-if="copiedKey === `m-claim-${biz.id}`" class="h-3.5 w-3.5 text-emerald-600" />
                                <Copy v-else class="h-3.5 w-3.5" />
                                Klaim
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Desktop Table -->
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="border-b border-stone-200/80 bg-stone-50/70 text-[11px] font-bold tracking-wider text-stone-500 uppercase">
                                <th class="py-3 pr-3 pl-5">Usaha</th>
                                <th class="px-3 py-3">Pelanggan (Pemilik)</th>
                                <th class="px-3 py-3">Kanal & QR</th>
                                <th class="px-3 py-3">Performa</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="py-3 pr-5 pl-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr
                                v-for="biz in businesses"
                                :key="biz.id"
                                class="transition-colors hover:bg-stone-50/70"
                            >
                                <td class="py-3.5 pr-3 pl-5">
                                    <div class="flex items-center gap-2.5">
                                        <span
                                            class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-xs font-extrabold text-white"
                                            :style="{ backgroundColor: biz.brand_color || '#0F766E' }"
                                        >
                                            {{ biz.name.charAt(0).toUpperCase() }}
                                        </span>
                                        <div class="min-w-0">
                                            <Link
                                                :href="`/admin/businesses/${biz.id}/qr`"
                                                class="block max-w-[200px] truncate font-bold text-stone-950 hover:text-emerald-700"
                                            >
                                                {{ biz.name }}
                                            </Link>
                                            <div class="text-[11px] text-stone-500">
                                                {{ biz.category }} · {{ biz.created_at }}
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <td class="px-3 py-3.5">
                                    <div class="font-semibold text-stone-900">{{ biz.customer_name || '—' }}</div>
                                    <div class="text-[11px] text-stone-500">
                                        {{ biz.customer_phone || biz.customer_email || '—' }}
                                    </div>
                                    <div v-if="!biz.customer_claimed" class="mt-1 flex items-center gap-1.5">
                                        <span class="rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-bold text-amber-800">
                                            Belum Klaim Akun
                                        </span>
                                        <button
                                            v-if="biz.claim_url"
                                            type="button"
                                            @click="copyText(`claim-${biz.id}`, biz.claim_url)"
                                            class="text-[10px] font-bold text-emerald-700 hover:underline"
                                        >
                                            {{ copiedKey === `claim-${biz.id}` ? 'Tersalin!' : 'Salin Link' }}
                                        </button>
                                        <button
                                            v-else-if="biz.customer_id"
                                            type="button"
                                            @click="regenerateClaim(biz.customer_id)"
                                            class="inline-flex items-center gap-0.5 text-[10px] font-bold text-stone-600 hover:underline"
                                        >
                                            <RefreshCw class="h-2.5 w-2.5" />
                                            Buat Link
                                        </button>
                                    </div>
                                </td>

                                <td class="px-3 py-3.5">
                                    <span
                                        class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-bold ring-1 ring-inset"
                                        :class="channelBadgeClass(biz.acquisition_channel)"
                                    >
                                        {{ channelLabel(biz.acquisition_channel) }}
                                    </span>
                                    <div v-if="biz.smart_qr_code" class="mt-1 font-mono text-[11px] font-bold text-stone-700">
                                        {{ biz.smart_qr_code }}
                                    </div>
                                </td>

                                <td class="px-3 py-3.5">
                                    <div class="font-mono font-bold text-stone-900">{{ biz.scans_count }} scan</div>
                                    <div class="mt-0.5 flex items-center gap-1.5 text-[11px] text-stone-500">
                                        <span>{{ biz.google_clicks_count }} klik</span>
                                        <span v-if="biz.google_rating" class="inline-flex items-center gap-0.5 font-semibold text-amber-700">
                                            · <Star class="h-3 w-3 fill-amber-400 text-amber-400" /> {{ biz.google_rating }}
                                        </span>
                                    </div>
                                </td>

                                <td class="px-3 py-3.5">
                                    <span
                                        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold whitespace-nowrap"
                                        :class="
                                            biz.is_active && biz.is_unlocked
                                                ? 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200/80 ring-inset'
                                                : 'bg-amber-50 text-amber-800 ring-1 ring-amber-200/80 ring-inset'
                                        "
                                    >
                                        <span
                                            class="h-1.5 w-1.5 rounded-full"
                                            :class="biz.is_active && biz.is_unlocked ? 'bg-emerald-500' : 'bg-amber-500'"
                                        />
                                        {{ biz.is_active && biz.is_unlocked ? 'Aktif' : 'Belum Aktif' }}
                                    </span>
                                </td>

                                <td class="py-3.5 pr-5 pl-3 text-right">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <Link
                                            :href="`/admin/businesses/${biz.id}/qr`"
                                            class="inline-flex h-8 items-center gap-1 rounded-lg bg-stone-900 px-2.5 text-[11px] font-bold text-white hover:bg-stone-800"
                                        >
                                            <QrCode class="h-3 w-3 text-emerald-400" />
                                            QR
                                        </Link>
                                        <a
                                            :href="biz.scan_url"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            title="Tes Scan Publik"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-stone-200 bg-white text-stone-600 hover:bg-stone-50 hover:text-stone-900"
                                        >
                                            <ExternalLink class="h-3.5 w-3.5" />
                                        </a>
                                        <a
                                            v-if="biz.whatsapp_url"
                                            :href="biz.whatsapp_url"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            title="Hubungi / Kirim Akses via WhatsApp"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100"
                                        >
                                            <MessageCircle class="h-3.5 w-3.5" />
                                        </a>
                                        <Link
                                            :href="`/admin/businesses/${biz.id}/edit`"
                                            title="Edit Usaha"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-stone-200 bg-white text-stone-600 hover:bg-stone-50 hover:text-stone-900"
                                        >
                                            <Pencil class="h-3.5 w-3.5" />
                                        </Link>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </section>

        <QrScannerModal :show="showScanner" @close="showScanner = false" />
    </AppLayout>
</template>
