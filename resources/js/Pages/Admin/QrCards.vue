<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import QrScannerModal from '@/Components/QrScannerModal.vue';
import {
    QrCode,
    Printer,
    Plus,
    Copy,
    Check,
    ExternalLink,
    Power,
    Search,
    ChevronDown,
    Layers,
    ScanLine,
    Download,
    X,
} from 'lucide-vue-next';

const props = defineProps({
    cards: { type: Array, default: () => [] },
    batches: { type: Array, default: () => [] },
    suggestedBatch: { type: String, default: 'BATCH-01' },
    requireActivationPin: { type: Boolean, default: false },
    filters: { type: Object, default: () => ({ batch: 'all', status: 'all', q: '' }) },
});

const batchForm = useForm({
    batch_name: props.suggestedBatch,
    quantity: 20,
    notes: 'Stok akrilik door-to-door',
});

const batchFilter = ref(props.filters.batch || 'all');
const statusFilter = ref(props.filters.status || 'all');
const search = ref(props.filters.q || '');
const copiedId = ref('');
const showScanner = ref(false);
const previewCard = ref(null);

const stockStats = computed(() =>
    props.batches.reduce(
        (acc, b) => {
            acc.total += Number(b.total || 0);
            acc.unclaimed += Number(b.unclaimed_count || 0);
            acc.active += Number(b.active_count || 0);
            return acc;
        },
        { total: 0, unclaimed: 0, active: 0 },
    ),
);

const createBatch = () => {
    batchForm.post('/admin/qr-cards/batches', {
        preserveScroll: true,
    });
};

const applyFilters = () => {
    router.get(
        '/admin/qr-cards',
        {
            batch: batchFilter.value,
            status: statusFilter.value,
            q: search.value || undefined,
        },
        { preserveState: true, preserveScroll: true },
    );
};

const toggleCard = (cardId) => {
    router.patch(`/admin/qr-cards/${cardId}/toggle`, {}, { preserveScroll: true });
};

const copyText = async (id, text) => {
    try {
        await navigator.clipboard.writeText(text);
        copiedId.value = id;
        setTimeout(() => {
            if (copiedId.value === id) copiedId.value = '';
        }, 1600);
    } catch {
        // Ignore clipboard errors
    }
};
</script>

<template>
    <Head :title="`Stok Barcode Smart QR — Admin ${$page.props.site?.brand_name || $page.props.appName}`" />

    <AppLayout>
        <!-- Page Header -->
        <div class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div class="min-w-0 max-w-2xl">
                <h1 class="text-2xl font-extrabold tracking-tight text-stone-950 sm:text-[28px]">
                    Stok Barcode Smart QR
                </h1>
                <p class="mt-1 text-sm leading-relaxed text-stone-600">
                    <strong>Alur Door-to-Door:</strong> 1) Buat & cetak stok barcode QR → 2) Bawa QR fisik saat penawaran ke customer → 3) Scan barcode langsung untuk membuka halaman aktivasi.
                </p>
            </div>

            <div class="flex shrink-0 flex-wrap items-center gap-2">
                <button
                    type="button"
                    @click="showScanner = true"
                    class="inline-flex h-10 flex-1 items-center justify-center gap-2 rounded-xl bg-emerald-700 px-4 text-xs font-bold whitespace-nowrap text-white shadow-xs transition-colors hover:bg-emerald-800 sm:flex-none"
                >
                    <ScanLine class="h-4 w-4 shrink-0" />
                    <span>Scan QR Aktivasi</span>
                </button>
                <Link
                    :href="`/admin/qr-cards/print?batch=${batchFilter}&unclaimed_only=1`"
                    class="inline-flex h-10 flex-1 items-center justify-center gap-2 rounded-xl bg-stone-900 px-4 text-xs font-bold whitespace-nowrap text-white shadow-xs transition-colors hover:bg-stone-800 sm:flex-none"
                >
                    <Printer class="h-4 w-4 text-emerald-400" />
                    <span>Cetak Batch QR</span>
                </Link>
            </div>
        </div>

        <!-- Compact Inventory Summary Strip -->
        <div class="mb-6 grid grid-cols-3 gap-2.5 sm:gap-4">
            <div class="rounded-2xl border border-stone-200/80 bg-white px-3 py-3 shadow-2xs sm:px-4 sm:py-3.5">
                <div class="text-[10px] font-semibold tracking-wide text-stone-500 uppercase sm:text-[11px]">Total Stok</div>
                <div class="mt-1 font-mono text-xl font-extrabold text-stone-950 tabular-nums sm:text-2xl">
                    {{ stockStats.total }}
                </div>
            </div>
            <div class="rounded-2xl border border-stone-200/80 bg-white px-3 py-3 shadow-2xs sm:px-4 sm:py-3.5">
                <div class="flex items-center gap-1 text-[10px] font-semibold tracking-wide text-amber-700 uppercase sm:gap-1.5 sm:text-[11px]">
                    <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-amber-500" />
                    <span class="truncate">Siap Bawa / Jual</span>
                </div>
                <div class="mt-1 font-mono text-xl font-extrabold text-stone-950 tabular-nums sm:text-2xl">
                    {{ stockStats.unclaimed }}
                </div>
            </div>
            <div class="rounded-2xl border border-stone-200/80 bg-white px-3 py-3 shadow-2xs sm:px-4 sm:py-3.5">
                <div class="flex items-center gap-1 text-[10px] font-semibold tracking-wide text-emerald-700 uppercase sm:gap-1.5 sm:text-[11px]">
                    <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-emerald-500" />
                    <span class="truncate">Aktif di Toko</span>
                </div>
                <div class="mt-1 font-mono text-xl font-extrabold text-stone-950 tabular-nums sm:text-2xl">
                    {{ stockStats.active }}
                </div>
            </div>
        </div>

        <!-- Generate New Batch Card -->
        <section class="mb-6 rounded-2xl border border-stone-200/80 bg-white p-4 shadow-2xs sm:p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-emerald-700">
                        <Layers class="h-4 w-4" />
                    </div>
                    <h2 class="text-sm font-bold text-stone-950">Generate Batch Barcode QR Baru</h2>
                </div>
                <span class="text-xs text-stone-500">Maksimal 200 kartu per batch</span>
            </div>

            <form @submit.prevent="createBatch" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
                <div class="lg:col-span-4">
                    <label class="mb-1.5 block text-xs font-semibold text-stone-700">Kode Batch</label>
                    <input
                        v-model="batchForm.batch_name"
                        type="text"
                        class="h-10 w-full rounded-xl border border-stone-200 bg-stone-50/50 px-3.5 font-mono text-xs font-bold text-stone-900 uppercase focus:border-emerald-600 focus:bg-white focus:outline-none"
                        required
                    />
                </div>

                <div class="lg:col-span-2">
                    <label class="mb-1.5 block text-xs font-semibold text-stone-700">Jumlah Kartu</label>
                    <input
                        v-model.number="batchForm.quantity"
                        type="number"
                        min="1"
                        max="200"
                        class="h-10 w-full rounded-xl border border-stone-200 bg-stone-50/50 px-3.5 font-mono text-xs font-bold text-stone-900 tabular-nums focus:border-emerald-600 focus:bg-white focus:outline-none"
                        required
                    />
                </div>

                <div class="sm:col-span-2 lg:col-span-4">
                    <label class="mb-1.5 block text-xs font-semibold text-stone-700">Catatan Produksi</label>
                    <input
                        v-model="batchForm.notes"
                        type="text"
                        placeholder="Misal: Akrilik A6 Tim Sales Jakarta"
                        class="h-10 w-full rounded-xl border border-stone-200 bg-stone-50/50 px-3.5 text-xs text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:bg-white focus:outline-none"
                    />
                </div>

                <div class="flex items-end sm:col-span-2 lg:col-span-2">
                    <button
                        type="submit"
                        :disabled="batchForm.processing"
                        class="inline-flex h-10 w-full items-center justify-center gap-1.5 rounded-xl bg-emerald-700 px-4 text-xs font-bold whitespace-nowrap text-white shadow-xs transition-colors hover:bg-emerald-800 disabled:opacity-60"
                    >
                        <Plus class="h-3.5 w-3.5 shrink-0" />
                        <span>{{ batchForm.processing ? 'Membuat...' : 'Buat Batch' }}</span>
                    </button>
                </div>
            </form>
        </section>

        <!-- Inventory Card & Table -->
        <section class="overflow-hidden rounded-2xl border border-stone-200/80 bg-white shadow-2xs">
            <!-- Filter Toolbar -->
            <div class="border-b border-stone-200/80 p-4 sm:px-5">
                <form @submit.prevent="applyFilters" class="flex flex-col gap-2.5 md:flex-row md:items-center">
                    <div class="relative flex-1">
                        <Search class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-stone-400" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Cari kode KK-XXXXXX atau nama toko..."
                            class="h-10 w-full rounded-xl border border-stone-200 bg-stone-50/50 pr-3.5 pl-10 text-xs text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:bg-white focus:outline-none"
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-2 sm:flex sm:items-center sm:gap-2.5">
                        <div class="relative min-w-0 sm:min-w-[175px]">
                            <select
                                v-model="batchFilter"
                                @change="applyFilters"
                                class="h-10 w-full appearance-none rounded-xl border border-stone-200 bg-white pr-8 pl-3 text-xs font-semibold text-stone-800 focus:border-emerald-600 focus:outline-none"
                            >
                                <option value="all">Semua Batch</option>
                                <option v-for="b in batches" :key="b.batch_name" :value="b.batch_name">
                                    {{ b.batch_name }} ({{ b.unclaimed_count }}/{{ b.total }})
                                </option>
                            </select>
                            <ChevronDown class="pointer-events-none absolute top-1/2 right-2.5 h-3.5 w-3.5 -translate-y-1/2 text-stone-400" />
                        </div>

                        <div class="relative min-w-0 sm:min-w-[145px]">
                            <select
                                v-model="statusFilter"
                                @change="applyFilters"
                                class="h-10 w-full appearance-none rounded-xl border border-stone-200 bg-white pr-8 pl-3 text-xs font-semibold text-stone-800 focus:border-emerald-600 focus:outline-none"
                            >
                                <option value="all">Semua Status</option>
                                <option value="unclaimed">Siap Jual</option>
                                <option value="active">Aktif di Toko</option>
                                <option value="disabled">Nonaktif</option>
                            </select>
                            <ChevronDown class="pointer-events-none absolute top-1/2 right-2.5 h-3.5 w-3.5 -translate-y-1/2 text-stone-400" />
                        </div>
                    </div>
                </form>
            </div>

            <div v-if="cards.length === 0" class="px-5 py-14 text-center">
                <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-2xl bg-stone-100 text-stone-400">
                    <QrCode class="h-5 w-5" />
                </div>
                <p class="mt-3 text-sm font-semibold text-stone-800">Belum ada kartu Smart QR yang cocok</p>
                <p class="mt-1 text-xs text-stone-500">
                    Coba ubah filter di atas atau generate batch baru untuk mulai mencetak stok.
                </p>
            </div>

            <template v-else>
                <!-- Mobile Card List -->
                <div class="divide-y divide-stone-100 md:hidden">
                    <div v-for="card in cards" :key="`m-${card.id}`" class="space-y-3 p-4">
                        <div class="flex items-start justify-between gap-3">
                            <button
                                type="button"
                                @click="previewCard = card"
                                class="flex min-w-0 items-center gap-2.5 text-left"
                            >
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-stone-200 bg-white p-1">
                                    <img :src="card.svg_url" :alt="card.code" class="h-full w-full" loading="lazy" />
                                </span>
                                <div class="min-w-0">
                                    <div class="truncate font-mono text-sm font-bold text-stone-950">{{ card.code }}</div>
                                    <div class="truncate font-mono text-[10px] font-medium text-stone-400">{{ card.batch_name }}</div>
                                </div>
                            </button>

                            <span
                                class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold whitespace-nowrap"
                                :class="
                                    card.status === 'active'
                                        ? 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200/80 ring-inset'
                                        : card.status === 'unclaimed'
                                          ? 'bg-amber-50 text-amber-800 ring-1 ring-amber-200/80 ring-inset'
                                          : 'bg-stone-100 text-stone-600 ring-1 ring-stone-200/80 ring-inset'
                                "
                            >
                                {{
                                    card.status === 'active'
                                        ? 'Aktif'
                                        : card.status === 'unclaimed'
                                          ? 'Siap Jual'
                                          : 'Nonaktif'
                                }}
                            </span>
                        </div>

                        <div class="rounded-xl bg-stone-50 px-3 py-2 text-xs">
                            <div class="text-[10px] font-semibold tracking-wide text-stone-400 uppercase">Terhubung ke Toko</div>
                            <Link
                                v-if="card.business_name"
                                :href="`/admin/businesses/${card.business_id}/qr`"
                                class="block truncate font-semibold text-stone-900 hover:text-emerald-700"
                            >
                                {{ card.business_name }}
                            </Link>
                            <span v-else class="text-stone-500">Siap di-scan saat penawaran</span>
                        </div>

                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="previewCard = card"
                                class="inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-xl bg-stone-900 px-3 text-xs font-bold text-white hover:bg-stone-800"
                            >
                                <QrCode class="h-3.5 w-3.5 text-emerald-400" />
                                <span>Lihat Barcode</span>
                            </button>

                            <button
                                type="button"
                                @click="copyText(`url-${card.id}`, card.scan_url)"
                                class="inline-flex h-9 items-center justify-center gap-1 rounded-xl border border-stone-200 bg-white px-3 text-xs font-semibold text-stone-700"
                            >
                                <Check v-if="copiedId === `url-${card.id}`" class="h-3.5 w-3.5 text-emerald-600" />
                                <Copy v-else class="h-3.5 w-3.5 text-stone-400" />
                            </button>

                            <button
                                type="button"
                                @click="toggleCard(card.id)"
                                class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-stone-200 bg-white text-stone-500 hover:bg-stone-100"
                                :title="card.status === 'disabled' ? 'Aktifkan kembali kartu' : 'Nonaktifkan sementara'"
                            >
                                <Power class="h-4 w-4" />
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Desktop Table -->
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="border-b border-stone-200/80 bg-stone-50/70 text-[11px] font-bold tracking-wider text-stone-500 uppercase">
                                <th class="py-3 pr-3 pl-5">Barcode Smart QR</th>
                                <th v-if="requireActivationPin" class="px-3 py-3">PIN</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Terhubung ke Toko</th>
                                <th class="py-3 pr-5 pl-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr
                                v-for="card in cards"
                                :key="card.id"
                                class="transition-colors hover:bg-stone-50/70"
                            >
                                <td class="py-3 pr-3 pl-5">
                                    <button
                                        type="button"
                                        @click="previewCard = card"
                                        class="group inline-flex items-center gap-3 text-left"
                                    >
                                        <span class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-stone-200 bg-white p-1 transition group-hover:border-emerald-500">
                                            <img :src="card.svg_url" :alt="card.code" class="h-full w-full" loading="lazy" />
                                        </span>
                                        <div>
                                            <div class="font-mono text-[13px] font-bold text-stone-950 group-hover:text-emerald-700">
                                                {{ card.code }}
                                            </div>
                                            <div class="mt-0.5 font-mono text-[10px] font-medium text-stone-400">
                                                {{ card.batch_name }}
                                            </div>
                                        </div>
                                    </button>
                                </td>

                                <td v-if="requireActivationPin" class="px-3 py-3">
                                    <button
                                        type="button"
                                        @click="copyText(`pin-${card.id}`, card.pin)"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1 font-mono text-xs font-bold tracking-widest text-amber-950"
                                    >
                                        <span>{{ card.pin }}</span>
                                        <Check v-if="copiedId === `pin-${card.id}`" class="h-3 w-3 text-emerald-700" />
                                    </button>
                                </td>

                                <td class="px-3 py-3">
                                    <span
                                        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold whitespace-nowrap"
                                        :class="
                                            card.status === 'active'
                                                ? 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200/80 ring-inset'
                                                : card.status === 'unclaimed'
                                                  ? 'bg-amber-50 text-amber-800 ring-1 ring-amber-200/80 ring-inset'
                                                  : 'bg-stone-100 text-stone-600 ring-1 ring-stone-200/80 ring-inset'
                                        "
                                    >
                                        <span
                                            class="h-1.5 w-1.5 rounded-full"
                                            :class="
                                                card.status === 'active'
                                                    ? 'bg-emerald-500'
                                                    : card.status === 'unclaimed'
                                                      ? 'bg-amber-500'
                                                      : 'bg-stone-400'
                                            "
                                        />
                                        {{
                                            card.status === 'active'
                                                ? 'Aktif di Toko'
                                                : card.status === 'unclaimed'
                                                  ? 'Siap Jual'
                                                  : 'Nonaktif'
                                        }}
                                    </span>
                                </td>

                                <td class="px-3 py-3">
                                    <template v-if="card.business_name">
                                        <Link
                                            :href="`/admin/businesses/${card.business_id}/qr`"
                                            class="font-semibold text-stone-900 hover:text-emerald-700 hover:underline"
                                        >
                                            {{ card.business_name }}
                                        </Link>
                                        <div class="mt-0.5 text-[11px] text-stone-500">
                                            {{ card.customer_name }} · {{ card.activated_at }}
                                        </div>
                                    </template>
                                    <span v-else class="text-stone-400">Siap di-scan saat penawaran</span>
                                </td>

                                <td class="py-3 pr-5 pl-3 text-right">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <button
                                            type="button"
                                            @click="previewCard = card"
                                            class="inline-flex h-8 items-center gap-1.5 rounded-lg bg-stone-900 px-2.5 text-[11px] font-bold whitespace-nowrap text-white transition hover:bg-stone-800"
                                        >
                                            <QrCode class="h-3 w-3 text-emerald-400" />
                                            <span>Lihat QR</span>
                                        </button>

                                        <button
                                            type="button"
                                            @click="copyText(`url-${card.id}`, card.scan_url)"
                                            class="inline-flex h-8 items-center gap-1 rounded-lg border border-stone-200 bg-white px-2.5 text-[11px] font-semibold whitespace-nowrap text-stone-700 hover:bg-stone-50"
                                        >
                                            <Check v-if="copiedId === `url-${card.id}`" class="h-3 w-3 text-emerald-600" />
                                            <Copy v-else class="h-3 w-3 text-stone-400" />
                                            <span>{{ copiedId === `url-${card.id}` ? 'Tersalin' : 'Salin' }}</span>
                                        </button>

                                        <button
                                            type="button"
                                            @click="toggleCard(card.id)"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-stone-200 bg-white text-stone-500 hover:bg-stone-100 hover:text-stone-900"
                                            :title="card.status === 'disabled' ? 'Aktifkan kembali kartu' : 'Nonaktifkan sementara'"
                                        >
                                            <Power class="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </section>

        <!-- Scannable Individual QR Preview Modal -->
        <div
            v-if="previewCard"
            class="fixed inset-0 z-50 flex items-center justify-center bg-stone-950/60 p-4 backdrop-blur-xs"
            @click.self="previewCard = null"
        >
            <div class="w-full max-w-sm rounded-3xl border border-stone-200 bg-white p-6 text-center shadow-2xl">
                <div class="flex items-start justify-between">
                    <span class="rounded-full bg-stone-900 px-3 py-1 font-mono text-xs font-bold text-white">
                        {{ previewCard.code }}
                    </span>
                    <button
                        type="button"
                        @click="previewCard = null"
                        class="rounded-lg p-1 text-stone-400 hover:bg-stone-100 hover:text-stone-700"
                    >
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <div class="mx-auto mt-4 inline-flex items-center justify-center rounded-2xl border-2 border-stone-900 bg-white p-4">
                    <img :src="previewCard.svg_url" :alt="previewCard.code" class="h-52 w-52" />
                </div>

                <p class="mt-4 text-sm font-extrabold text-stone-950">
                    {{
                        previewCard.status === 'unclaimed'
                            ? 'Scan Barcode ini dengan HP untuk Aktivasi'
                            : `Terhubung ke ${previewCard.business_name}`
                    }}
                </p>
                <p class="mt-1 text-xs text-stone-500">
                    {{
                        previewCard.status === 'unclaimed'
                            ? 'Saat di-scan kamera HP, halaman aktivasi usaha akan langsung terbuka.'
                            : 'Saat di-scan pelanggan, langsung membuka halaman review usaha.'
                    }}
                </p>

                <div class="mt-5 flex flex-col gap-2">
                    <a
                        :href="`${previewCard.svg_url}?download=1`"
                        class="inline-flex h-10 w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-4 text-xs font-bold text-white hover:bg-emerald-800"
                    >
                        <Download class="h-4 w-4" />
                        Unduh File QR (SVG)
                    </a>
                    <a
                        :href="previewCard.scan_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex h-10 w-full items-center justify-center gap-1.5 rounded-xl border border-stone-200 bg-white px-4 text-xs font-semibold text-stone-700 hover:bg-stone-50"
                    >
                        <span>Buka Halaman Hasil Scan</span>
                        <ExternalLink class="h-3.5 w-3.5" />
                    </a>
                </div>
            </div>
        </div>

        <QrScannerModal :show="showScanner" @close="showScanner = false" />
    </AppLayout>
</template>
