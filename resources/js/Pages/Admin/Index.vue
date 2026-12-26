<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    ShoppingBag,
    QrCode,
    Wallet,
    Footprints,
    Globe,
    CheckCircle2,
    XCircle,
    Copy,
    Check,
    MessageCircle,
    ExternalLink,
    RefreshCw,
    Search,
    Plus,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Package,
    Truck,
    Wifi,
    MapPin,
} from 'lucide-vue-next';

const props = defineProps({
    stats: { type: Object, required: true },
    pendingVerifications: { type: Array, default: () => [] },
    physicalQueue: { type: Array, default: () => [] },
    orders: { type: Object, default: () => ({ data: [], current_page: 1, last_page: 1, total: 0 }) },
    filters: { type: Object, default: () => ({ channel: 'all', status: 'all', q: '' }) },
    handoffSummary: { type: Object, default: null },
});

const orderItems = computed(() => props.orders?.data || []);

const goToOrdersPage = (url) => {
    if (!url) return;
    router.get(url, {}, { preserveState: true, preserveScroll: true });
};

const channel = ref(props.filters.channel || 'all');
const status = ref(props.filters.status || 'all');
const search = ref(props.filters.q || '');
const copiedKey = ref('');
const savingFulfillmentId = ref(null);

const buildFulfillmentDrafts = (list) => {
    const map = {};
    for (const item of list || []) {
        map[item.id] = {
            fulfillment_status: item.fulfillment_status || 'pending_production',
            shipping_courier: item.shipping_courier || '',
            shipping_tracking_number: item.shipping_tracking_number || '',
        };
    }
    return map;
};

const fulfillmentDrafts = ref(buildFulfillmentDrafts(props.physicalQueue));

const getDraft = (item) => {
    if (!fulfillmentDrafts.value[item.id]) {
        fulfillmentDrafts.value[item.id] = {
            fulfillment_status: item.fulfillment_status || 'pending_production',
            shipping_courier: item.shipping_courier || '',
            shipping_tracking_number: item.shipping_tracking_number || '',
        };
    }
    return fulfillmentDrafts.value[item.id];
};

const saveFulfillment = (item) => {
    const draft = getDraft(item);
    savingFulfillmentId.value = item.id;
    router.patch(`/admin/orders/${item.id}/fulfillment`, draft, {
        preserveScroll: true,
        onFinish: () => {
            savingFulfillmentId.value = null;
        },
    });
};

const fulfillmentBadge = (st) => {
    if (st === 'delivered') return { label: 'Diterima', cls: 'bg-emerald-100 text-emerald-800' };
    if (st === 'shipped') return { label: 'Dikirim', cls: 'bg-sky-100 text-sky-800' };
    if (st === 'printing_and_nfc') return { label: 'Cetak & Write NFC', cls: 'bg-indigo-100 text-indigo-800' };
    return { label: 'Antre Cetak', cls: 'bg-amber-100 text-amber-800' };
};

const formatRupiah = (amount) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));

const applyFilters = () => {
    router.get(
        '/admin/sales',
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

const approveOrder = (orderId) => {
    router.post(`/admin/orders/${orderId}/approve`, {}, { preserveScroll: true });
};

const rejectOrder = (orderId) => {
    router.post(`/admin/orders/${orderId}/reject`, {}, { preserveScroll: true });
};

const regenerateClaim = (userId) => {
    router.post(`/admin/users/${userId}/claim-link`, {}, { preserveScroll: true });
};

const channelLabel = (ch, platform) => {
    if (ch === 'door_to_door') return 'Door-to-Door';
    if (ch === 'marketplace') return platform ? `Marketplace (${platform.toUpperCase()})` : 'Marketplace';
    return 'Web Self-Service';
};
</script>

<template>
    <Head :title="`Penjualan & Transaksi — Admin ${$page.props.site?.brand_name || $page.props.appName}`" />

    <AppLayout>
        <!-- Top Header -->
        <div class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="min-w-0 max-w-2xl">
                <h1 class="text-2xl font-semibold tracking-tight text-stone-950 sm:text-[26px]">
                    Penjualan &amp; Transaksi
                </h1>
                <p class="mt-1 text-sm leading-relaxed text-stone-500">
                    Pantau omzet semua channel, verifikasi transfer Web Self-Service, dan kelola order Marketplace serta link klaim akun pelanggan.
                </p>
            </div>

            <div class="grid shrink-0 grid-cols-1 gap-2 sm:flex sm:flex-wrap sm:items-center sm:gap-2.5">
                <Link
                    href="/admin/qr-cards"
                    class="inline-flex h-10 items-center justify-center gap-2 rounded-xl border border-stone-200 bg-white px-4 text-xs font-semibold whitespace-nowrap text-stone-700 shadow-2xs transition-colors hover:border-stone-300 hover:bg-stone-50 hover:text-stone-950"
                >
                    <QrCode class="h-4 w-4 text-stone-500" />
                    <span>Stok QR ({{ stats.unclaimed_qr_count }} Ready)</span>
                </Link>
                <Link
                    href="/admin/marketplace/create"
                    class="inline-flex h-10 items-center justify-center gap-1.5 rounded-xl bg-emerald-700 px-4 text-xs font-semibold whitespace-nowrap text-white shadow-xs transition-colors hover:bg-emerald-800"
                >
                    <Plus class="h-4 w-4" />
                    <span>Input Order Marketplace</span>
                </Link>
            </div>
        </div>

        <!-- Fresh Marketplace Order Handoff Banner -->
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
                        <span v-if="handoffSummary.qr_code"> · Kartu Smart QR <span class="font-mono font-semibold text-stone-800">{{ handoffSummary.qr_code }}</span></span>
                    </p>
                </div>

                <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                    <Link
                        :href="`/admin/businesses/${handoffSummary.business_id}/qr`"
                        class="inline-flex h-10 items-center justify-center gap-1.5 rounded-xl bg-stone-900 px-3.5 text-xs font-semibold text-white hover:bg-stone-800"
                    >
                        <span>Desain &amp; Unduh Stand QR</span>
                        <ExternalLink class="h-3.5 w-3.5 shrink-0" />
                    </Link>
                    <a
                        v-if="handoffSummary.whatsapp_url"
                        :href="handoffSummary.whatsapp_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex h-10 items-center justify-center gap-1.5 rounded-xl bg-[#25D366] px-3.5 text-xs font-semibold text-stone-950 hover:brightness-95"
                    >
                        <MessageCircle class="h-4 w-4 shrink-0" />
                        <span>Kirim Link Klaim via WA</span>
                    </a>
                    <button
                        v-if="handoffSummary.claim_url"
                        type="button"
                        @click="copyText('banner-claim', handoffSummary.claim_url)"
                        class="inline-flex h-10 items-center justify-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3.5 text-xs font-semibold text-stone-700 hover:bg-stone-50"
                    >
                        <Check v-if="copiedKey === 'banner-claim'" class="h-3.5 w-3.5 text-green-600" />
                        <Copy v-else class="h-3.5 w-3.5" />
                        <span>{{ copiedKey === 'banner-claim' ? 'Link Klaim Tersalin!' : 'Salin Link Klaim Chat' }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- 4 Channel KPI Cards -->
        <div class="mb-7 grid grid-cols-1 gap-3.5 sm:grid-cols-2 sm:gap-4 lg:grid-cols-4">
            <div class="rounded-2xl border border-stone-200/80 bg-white p-4 shadow-2xs sm:p-5">
                <div class="flex items-center justify-between text-xs font-medium text-stone-500">
                    <span>Total Omzet Lunas</span>
                    <Wallet class="h-4 w-4 text-stone-400" />
                </div>
                <div class="mt-2.5 text-2xl font-semibold tracking-tight text-stone-950 tabular-nums">
                    {{ formatRupiah(stats.total_revenue) }}
                </div>
                <div class="mt-1 text-xs text-stone-500">{{ stats.total_paid_orders }} transaksi aktif</div>
            </div>

            <div class="rounded-2xl border border-stone-200/80 bg-white p-4 shadow-2xs sm:p-5">
                <div class="flex items-center justify-between text-xs font-medium text-stone-500">
                    <span>1. Door-to-Door</span>
                    <Footprints class="h-4 w-4 text-amber-500" />
                </div>
                <div class="mt-2.5 text-2xl font-semibold tracking-tight text-stone-950 tabular-nums">
                    {{ stats.door_to_door_count }} Toko
                </div>
                <div class="mt-1 text-xs text-stone-500">
                    {{ formatRupiah(stats.door_to_door_revenue) }} · Stok QR: {{ stats.unclaimed_qr_count }}
                </div>
            </div>

            <div class="rounded-2xl border border-stone-200/80 bg-white p-4 shadow-2xs sm:p-5">
                <div class="flex items-center justify-between text-xs font-medium text-stone-500">
                    <span>2. Marketplace</span>
                    <ShoppingBag class="h-4 w-4 text-orange-500" />
                </div>
                <div class="mt-2.5 text-2xl font-semibold tracking-tight text-stone-950 tabular-nums">
                    {{ stats.marketplace_count }} Order
                </div>
                <div class="mt-1 text-xs text-stone-500">{{ formatRupiah(stats.marketplace_revenue) }}</div>
            </div>

            <div class="rounded-2xl border border-stone-200/80 bg-white p-4 shadow-2xs sm:p-5">
                <div class="flex items-center justify-between text-xs font-medium text-stone-500">
                    <span>3. Web Self-Service</span>
                    <Globe class="h-4 w-4 text-sky-500" />
                </div>
                <div class="mt-2.5 text-2xl font-semibold tracking-tight text-stone-950 tabular-nums">
                    {{ stats.web_count }} Usaha
                </div>
                <div class="mt-1 text-xs text-stone-500">
                    {{ formatRupiah(stats.web_revenue) }} · {{ stats.waiting_verification_count }} verifikasi · {{ stats.physical_queue_count || 0 }} antre akrilik
                </div>
            </div>
        </div>

        <!-- Manual Payment Verification Queue -->
        <section
            v-if="pendingVerifications.length > 0"
            class="mb-7 rounded-2xl border-2 border-sky-200 bg-sky-50/50 p-4 sm:p-5"
        >
            <h2 class="text-sm font-extrabold text-stone-950">
                Antrean Verifikasi Pembayaran Web ({{ pendingVerifications.length }})
            </h2>
            <p class="mt-0.5 text-xs text-stone-600">
                Klik "Setujui & Aktifkan" setelah dana masuk untuk membuka kunci unduhan PDF (atau memasukkan pesanan Akrilik + NFC ke antrean produksi).
            </p>

            <div class="mt-4 space-y-2.5">
                <div
                    v-for="pv in pendingVerifications"
                    :key="pv.id"
                    class="flex flex-col gap-3 rounded-xl border border-stone-200 bg-white p-3.5 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-extrabold text-stone-950">{{ pv.order_number }}</span>
                            <span class="font-mono text-xs font-bold text-emerald-700">{{ formatRupiah(pv.amount) }}</span>
                            <span
                                v-if="pv.is_physical_nfc"
                                class="rounded-full bg-[#26463B] px-2 py-0.5 text-[10px] font-bold text-[#F2EBE0]"
                            >
                                Akrilik + NFC{{ pv.shipping_city ? ` · ${pv.shipping_city}` : '' }}
                            </span>
                            <span
                                v-else
                                class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-800"
                            >
                                Paket PDF 5 Usaha
                            </span>
                            <span
                                class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                                :class="
                                    pv.status === 'waiting_verification'
                                        ? 'bg-sky-100 text-sky-800'
                                        : 'bg-amber-100 text-amber-800'
                                "
                            >
                                {{ pv.status === 'waiting_verification' ? 'Sudah Konfirmasi Transfer' : 'Belum Konfirmasi' }}
                            </span>
                        </div>
                        <div class="mt-1 text-xs font-bold text-stone-900 break-words">
                            {{ pv.business_name }} — <span class="font-normal text-stone-600">{{ pv.customer_name }} ({{ pv.customer_email }})</span>
                        </div>
                        <div v-if="pv.payment_proof_note" class="mt-1.5 rounded-lg bg-stone-50 px-2.5 py-1.5 text-xs text-stone-700">
                            Catatan Bukti: <span class="font-semibold">{{ pv.payment_proof_note }}</span>
                        </div>
                        <a
                            v-if="pv.payment_proof_url"
                            :href="pv.payment_proof_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="mt-2 inline-flex items-center gap-1.5 rounded-lg border border-sky-200 bg-sky-50 px-2.5 py-1.5 text-[11px] font-bold text-sky-800 hover:bg-sky-100"
                        >
                            <span>Lihat Foto Bukti Transfer</span>
                            <ExternalLink class="h-3 w-3" />
                        </a>
                    </div>

                    <div class="flex w-full shrink-0 items-center gap-2 sm:w-auto">
                        <button
                            type="button"
                            @click="approveOrder(pv.id)"
                            class="inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-xl bg-emerald-700 px-3.5 text-xs font-bold text-white hover:bg-emerald-800 sm:flex-none"
                        >
                            <CheckCircle2 class="h-3.5 w-3.5 shrink-0" />
                            <span>Setujui & Aktifkan</span>
                        </button>
                        <button
                            type="button"
                            @click="rejectOrder(pv.id)"
                            class="inline-flex h-9 items-center justify-center gap-1 rounded-xl border border-rose-200 bg-rose-50 px-3 text-xs font-semibold text-rose-700 hover:bg-rose-100"
                        >
                            <XCircle class="h-3.5 w-3.5 shrink-0" />
                            <span>Tolak</span>
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <!-- Physical Acrylic + NFC Production & Shipping Queue -->
        <section
            v-if="physicalQueue.length > 0"
            class="mb-7 rounded-2xl border-2 border-emerald-200 bg-emerald-50/40 p-4 sm:p-5"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <div class="flex items-center gap-2">
                        <Package class="h-4 w-4 text-emerald-800" />
                        <h2 class="text-sm font-extrabold text-stone-950">
                            Antrean Produksi & Kirim Stand Akrilik + NFC ({{ physicalQueue.length }})
                        </h2>
                    </div>
                    <p class="mt-0.5 text-xs text-stone-600">
                        Salin link NFC untuk ditulis ke chip (aplikasi NFC Tools), unduh desain cetak, lalu input kurir & nomor resi agar otomatis tampil di dashboard pelanggan.
                    </p>
                </div>
            </div>

            <div class="mt-4 space-y-3">
                <div
                    v-for="item in physicalQueue"
                    :key="`phys-${item.id}`"
                    class="rounded-2xl border border-stone-200/90 bg-white p-4 shadow-2xs"
                >
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                        <!-- Order & Shipping Address Info -->
                        <div class="min-w-0 flex-1 space-y-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-extrabold text-stone-950">{{ item.order_number }}</span>
                                <span class="font-mono text-xs font-bold text-emerald-700">{{ formatRupiah(item.amount) }}</span>
                                <span
                                    class="rounded-full px-2.5 py-0.5 text-[10px] font-bold"
                                    :class="fulfillmentBadge(item.fulfillment_status).cls"
                                >
                                    {{ fulfillmentBadge(item.fulfillment_status).label }}
                                </span>
                                <span
                                    v-if="item.qr_code"
                                    class="rounded bg-[#26463B] px-1.5 py-0.5 font-mono text-[10px] font-bold text-[#F2EBE0]"
                                >
                                    {{ item.qr_code }}
                                </span>
                                <span v-if="item.paid_at" class="text-[11px] text-stone-400">
                                    Lunas {{ item.paid_at }}
                                </span>
                            </div>

                            <div class="text-xs font-extrabold text-stone-900">
                                {{ item.business_name }}
                                <span class="font-normal text-stone-500">· Pemesan: {{ item.customer_name }}</span>
                            </div>

                            <div class="rounded-xl bg-stone-50 p-3 text-xs text-stone-700">
                                <div class="flex items-start gap-2">
                                    <MapPin class="mt-0.5 h-3.5 w-3.5 shrink-0 text-emerald-700" />
                                    <div class="min-w-0">
                                        <span class="font-bold text-stone-900">{{ item.shipping_name }}</span>
                                        <span v-if="item.shipping_phone" class="font-mono text-[11px] text-stone-600">
                                            ({{ item.shipping_phone }})
                                        </span>
                                        <div class="mt-0.5 leading-relaxed">
                                            {{ item.shipping_address || 'Alamat belum diisi' }}
                                            <span v-if="item.shipping_city">, {{ item.shipping_city }}</span>
                                            <span v-if="item.shipping_postal_code"> {{ item.shipping_postal_code }}</span>
                                        </div>
                                        <div v-if="item.shipping_notes" class="mt-1 text-[11px] italic text-stone-500">
                                            Catatan: {{ item.shipping_notes }}
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- NFC URL & Stand Print Quick Tools -->
                            <div class="flex flex-wrap items-center gap-2 pt-0.5">
                                <button
                                    v-if="item.nfc_url"
                                    type="button"
                                    @click="copyText(`nfc-${item.id}`, item.nfc_url)"
                                    class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-emerald-300 bg-emerald-50 px-3 text-[11px] font-bold text-emerald-900 hover:bg-emerald-100"
                                >
                                    <Check v-if="copiedKey === `nfc-${item.id}`" class="h-3.5 w-3.5 text-emerald-700" />
                                    <Wifi v-else class="h-3.5 w-3.5 text-emerald-700" />
                                    <span>{{ copiedKey === `nfc-${item.id}` ? 'Link NFC Tersalin!' : 'Salin Link Write NFC' }}</span>
                                </button>

                                <Link
                                    v-if="item.business_id"
                                    :href="`/admin/businesses/${item.business_id}/qr`"
                                    class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-stone-300 bg-white px-3 text-[11px] font-bold text-stone-800 hover:bg-stone-50"
                                >
                                    <ExternalLink class="h-3 w-3" />
                                    <span>Buka & Unduh Stand Cetak</span>
                                </Link>

                                <a
                                    v-if="item.shipping_whatsapp_url"
                                    :href="item.shipping_whatsapp_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex h-8 items-center gap-1.5 rounded-lg bg-[#25D366] px-3 text-[11px] font-extrabold text-stone-950 hover:brightness-95"
                                >
                                    <MessageCircle class="h-3.5 w-3.5" />
                                    <span>Kirim Update / Resi WA</span>
                                </a>
                            </div>
                        </div>

                        <!-- Inline Fulfillment Update Form -->
                        <form
                            @submit.prevent="saveFulfillment(item)"
                            class="w-full shrink-0 space-y-2 rounded-xl border border-stone-200 bg-stone-50/70 p-3 lg:w-72"
                        >
                            <div>
                                <label class="mb-1 block text-[10px] font-bold tracking-wider text-stone-500 uppercase">
                                    Status Produksi & Kirim
                                </label>
                                <select
                                    v-model="getDraft(item).fulfillment_status"
                                    class="h-9 w-full rounded-lg border border-stone-300 bg-white px-2.5 text-xs font-semibold text-stone-900 focus:border-emerald-600 focus:outline-none"
                                >
                                    <option value="pending_production">1. Antrean Cetak</option>
                                    <option value="printing_and_nfc">2. Sedang Cetak & Write NFC</option>
                                    <option value="shipped">3. Sudah Dikirim Kurir</option>
                                    <option value="delivered">4. Selesai / Diterima</option>
                                </select>
                            </div>

                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="mb-1 block text-[10px] font-bold tracking-wider text-stone-500 uppercase">
                                        Kurir
                                    </label>
                                    <input
                                        v-model="getDraft(item).shipping_courier"
                                        type="text"
                                        placeholder="J&T / JNE / SPX"
                                        class="h-9 w-full rounded-lg border border-stone-300 bg-white px-2.5 text-xs text-stone-900 focus:border-emerald-600 focus:outline-none"
                                    />
                                </div>
                                <div>
                                    <label class="mb-1 block text-[10px] font-bold tracking-wider text-stone-500 uppercase">
                                        No. Resi
                                    </label>
                                    <input
                                        v-model="getDraft(item).shipping_tracking_number"
                                        type="text"
                                        placeholder="JP1234567890"
                                        class="h-9 w-full rounded-lg border border-stone-300 bg-white px-2.5 font-mono text-xs text-stone-900 focus:border-emerald-600 focus:outline-none"
                                    />
                                </div>
                            </div>

                            <button
                                type="submit"
                                :disabled="savingFulfillmentId === item.id"
                                class="inline-flex h-9 w-full items-center justify-center gap-1.5 rounded-lg bg-[#26463B] px-3 text-xs font-bold text-white transition-colors hover:bg-emerald-800 disabled:opacity-60"
                            >
                                <Truck class="h-3.5 w-3.5 text-[#F2EBE0]" />
                                <span>{{ savingFulfillmentId === item.id ? 'Menyimpan...' : 'Simpan Status & Resi' }}</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </section>

        <!-- All Orders & Customer Handoff Table -->
        <section class="overflow-hidden rounded-2xl border border-stone-200/80 bg-white shadow-2xs">
            <div class="border-b border-stone-200/80 p-4 sm:px-5">
                <form @submit.prevent="applyFilters" class="flex flex-col gap-2.5 lg:flex-row lg:items-center">
                    <div class="relative flex-1">
                        <Search class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-stone-400" />
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Cari order, no. resi, nama usaha, atau pemilik..."
                            class="h-10 w-full rounded-xl border border-stone-200 bg-stone-50/50 pr-3.5 pl-10 text-xs text-stone-900 placeholder:text-stone-400 transition focus:border-emerald-600 focus:bg-white focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-2 sm:flex sm:items-center sm:gap-2.5">
                        <div class="relative min-w-0 sm:min-w-[155px]">
                            <select
                                v-model="channel"
                                @change="applyFilters"
                                class="h-10 w-full appearance-none rounded-xl border border-stone-200 bg-white pr-8 pl-3 text-xs font-semibold text-stone-800 transition hover:border-stone-300 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none sm:pr-9 sm:pl-3.5"
                            >
                                <option value="all">Semua Channel</option>
                                <option value="door_to_door">Door-to-Door</option>
                                <option value="marketplace">Marketplace</option>
                                <option value="web_self_service">Web Self-Service</option>
                            </select>
                            <ChevronDown class="pointer-events-none absolute top-1/2 right-2.5 h-3.5 w-3.5 -translate-y-1/2 text-stone-400 sm:right-3" />
                        </div>

                        <div class="relative min-w-0 sm:min-w-[155px]">
                            <select
                                v-model="status"
                                @change="applyFilters"
                                class="h-10 w-full appearance-none rounded-xl border border-stone-200 bg-white pr-8 pl-3 text-xs font-semibold text-stone-800 transition hover:border-stone-300 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none sm:pr-9 sm:pl-3.5"
                            >
                                <option value="all">Semua Status</option>
                                <option value="paid">Lunas / Aktif</option>
                                <option value="waiting_verification">Menunggu Verifikasi</option>
                                <option value="pending">Pending</option>
                            </select>
                            <ChevronDown class="pointer-events-none absolute top-1/2 right-2.5 h-3.5 w-3.5 -translate-y-1/2 text-stone-400 sm:right-3" />
                        </div>

                        <button
                            type="submit"
                            class="col-span-2 inline-flex h-10 shrink-0 items-center justify-center rounded-xl border border-stone-200 bg-stone-100 px-4 text-xs font-semibold text-stone-700 transition hover:border-stone-300 hover:bg-stone-200/70 hover:text-stone-950 sm:col-span-1"
                        >
                            Cari
                        </button>
                    </div>
                </form>
            </div>

            <div v-if="orderItems.length === 0" class="px-5 py-14 text-center">
                <p class="text-sm font-semibold text-stone-800">Belum ada transaksi yang sesuai filter</p>
                <p class="mt-1 text-xs text-stone-500">
                    Transaksi dari Door-to-Door, Marketplace, dan Web Self-Service akan muncul otomatis di sini.
                </p>
            </div>

            <template v-else>
                <!-- Mobile Order Card List -->
                <div class="divide-y divide-stone-100 md:hidden">
                    <div
                        v-for="o in orderItems"
                        :key="`m-${o.id}`"
                        class="space-y-3 p-4"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="font-mono text-xs font-semibold text-stone-950">{{ o.order_number }}</div>
                                <div class="mt-0.5 text-[11px] font-medium text-stone-600">
                                    {{ channelLabel(o.channel, o.marketplace_platform) }}
                                </div>
                                <div v-if="o.external_ref" class="truncate font-mono text-[10px] text-stone-400">
                                    Ref: {{ o.external_ref }}
                                </div>
                            </div>
                            <div class="shrink-0 text-right">
                                <div class="text-xs font-semibold text-stone-950 tabular-nums">
                                    {{ formatRupiah(o.amount) }}
                                </div>
                                <span
                                    class="mt-1 inline-block rounded-full px-2 py-0.5 text-[10px] font-medium"
                                    :class="
                                        o.status === 'paid'
                                            ? 'bg-green-50 text-green-700 ring-1 ring-green-600/15'
                                            : o.status === 'waiting_verification'
                                              ? 'bg-sky-50 text-sky-700 ring-1 ring-sky-600/15'
                                              : 'bg-amber-50 text-amber-800 ring-1 ring-amber-600/15'
                                    "
                                >
                                    {{ o.status === 'paid' ? 'Lunas' : o.status }}
                                </span>
                            </div>
                        </div>

                        <div class="rounded-xl bg-stone-50 px-3 py-2 text-xs">
                            <div class="flex flex-wrap items-center gap-1.5 font-bold text-stone-900">
                                <span>{{ o.business_name || '—' }}</span>
                                <span
                                    v-if="o.qr_code"
                                    class="rounded bg-stone-900 px-1.5 py-0.5 font-mono text-[10px] text-white"
                                >
                                    {{ o.qr_code }}
                                </span>
                            </div>
                            <div class="mt-0.5 text-[11px] text-stone-600">
                                {{ o.customer_name }}
                                <span v-if="o.customer_phone" class="font-mono text-stone-500"> · {{ o.customer_phone }}</span>
                            </div>
                            <div class="mt-0.5 text-[10px] text-stone-400">{{ o.created_at }}</div>
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5">
                            <Link
                                v-if="o.business_id"
                                :href="`/admin/businesses/${o.business_id}/qr`"
                                class="inline-flex h-8 flex-1 items-center justify-center gap-1 rounded-lg border border-stone-200 bg-white px-2.5 text-[11px] font-bold text-stone-800 hover:bg-stone-50"
                            >
                                Stand QR
                            </Link>

                            <button
                                v-if="o.claim_url"
                                type="button"
                                @click="copyText(`claim-${o.id}`, o.claim_url)"
                                class="inline-flex h-8 flex-1 items-center justify-center gap-1 rounded-lg border border-amber-200 bg-amber-50 px-2.5 text-[11px] font-bold text-amber-900 hover:bg-amber-100"
                            >
                                <Check v-if="copiedKey === `claim-${o.id}`" class="h-3 w-3 text-emerald-700" />
                                <Copy v-else class="h-3 w-3" />
                                <span>{{ copiedKey === `claim-${o.id}` ? 'Tersalin' : 'Link Klaim' }}</span>
                            </button>

                            <button
                                v-else-if="o.customer_id"
                                type="button"
                                @click="regenerateClaim(o.customer_id)"
                                class="inline-flex h-8 flex-1 items-center justify-center gap-1 rounded-lg border border-stone-200 bg-stone-50 px-2.5 text-[11px] font-semibold text-stone-600 hover:bg-stone-100"
                            >
                                <RefreshCw class="h-3 w-3" />
                                <span>Reset Klaim</span>
                            </button>

                            <a
                                v-if="o.whatsapp_url"
                                :href="o.whatsapp_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex h-8 items-center justify-center gap-1 rounded-lg bg-[#25D366]/20 px-3 text-[11px] font-bold text-emerald-900 hover:bg-[#25D366]/30"
                            >
                                <MessageCircle class="h-3 w-3" />
                                <span>WA</span>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Desktop Table -->
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="border-b border-stone-200/80 bg-stone-50/70 text-[11px] font-bold tracking-wider text-stone-500 uppercase">
                                <th class="py-3 pr-3 pl-5">Order & Channel</th>
                                <th class="px-3 py-3">Usaha & Pemilik</th>
                                <th class="px-3 py-3">Nominal & Status</th>
                                <th class="py-3 pr-5 pl-3 text-right">Aksi Cepat</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            <tr v-for="o in orderItems" :key="o.id" class="transition-colors hover:bg-stone-50/70">
                                <td class="py-3.5 pr-3 pl-5 align-top">
                                    <div class="font-mono font-bold text-stone-950">{{ o.order_number }}</div>
                                    <div class="mt-0.5 text-[11px] font-semibold text-stone-600">
                                        {{ channelLabel(o.channel, o.marketplace_platform) }}
                                    </div>
                                    <div v-if="o.external_ref" class="font-mono text-[10px] text-stone-400">
                                        Ref: {{ o.external_ref }}
                                    </div>
                                    <div class="mt-0.5 text-[10px] text-stone-400">{{ o.created_at }}</div>
                                </td>

                                <td class="px-3 py-3.5 align-top">
                                    <div class="flex items-center gap-1.5 font-bold text-stone-900">
                                        <span>{{ o.business_name || '—' }}</span>
                                        <span
                                            v-if="o.qr_code"
                                            class="rounded bg-stone-900 px-1.5 py-0.5 font-mono text-[10px] text-white"
                                        >
                                            {{ o.qr_code }}
                                        </span>
                                    </div>
                                    <div class="mt-0.5 text-stone-600">{{ o.customer_name }}</div>
                                    <div v-if="o.customer_phone" class="font-mono text-[11px] text-stone-500">
                                        {{ o.customer_phone }}
                                    </div>
                                </td>

                                <td class="px-3 py-3.5 align-top">
                                    <div class="text-xs font-semibold text-stone-950 tabular-nums">{{ formatRupiah(o.amount) }}</div>
                                    <span
                                        class="mt-1 inline-block rounded-full px-2 py-0.5 text-[10px] font-medium"
                                        :class="
                                            o.status === 'paid'
                                                ? 'bg-green-50 text-green-700 ring-1 ring-green-600/15'
                                                : o.status === 'waiting_verification'
                                                  ? 'bg-sky-50 text-sky-700 ring-1 ring-sky-600/15'
                                                  : 'bg-amber-50 text-amber-800 ring-1 ring-amber-600/15'
                                        "
                                    >
                                        {{ o.status === 'paid' ? 'Lunas' : o.status }}
                                    </span>
                                    <div v-if="o.payment_proof_url" class="mt-1">
                                        <a
                                            :href="o.payment_proof_url"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="inline-flex items-center gap-1 text-[10px] font-bold text-sky-700 hover:underline"
                                        >
                                            <span>Foto Bukti</span>
                                            <ExternalLink class="h-2.5 w-2.5" />
                                        </a>
                                    </div>
                                </td>

                                <td class="py-3.5 pr-5 pl-3 text-right align-top">
                                    <div class="flex flex-wrap items-center justify-end gap-1.5">
                                        <Link
                                            v-if="o.business_id"
                                            :href="`/admin/businesses/${o.business_id}/qr`"
                                            class="inline-flex items-center gap-1 rounded-lg border border-stone-200 bg-white px-2.5 py-1.5 text-[11px] font-bold text-stone-800 hover:bg-stone-50"
                                        >
                                            Stand QR
                                        </Link>

                                        <button
                                            v-if="o.claim_url"
                                            type="button"
                                            @click="copyText(`claim-${o.id}`, o.claim_url)"
                                            class="inline-flex items-center gap-1 rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1.5 text-[11px] font-bold text-amber-900 hover:bg-amber-100"
                                        >
                                            <Check v-if="copiedKey === `claim-${o.id}`" class="h-3 w-3 text-emerald-700" />
                                            <Copy v-else class="h-3 w-3" />
                                            {{ copiedKey === `claim-${o.id}` ? 'Tersalin' : 'Link Klaim' }}
                                        </button>

                                        <button
                                            v-else-if="o.customer_id"
                                            type="button"
                                            title="Buat ulang link klaim akun"
                                            @click="regenerateClaim(o.customer_id)"
                                            class="inline-flex items-center gap-1 rounded-lg border border-stone-200 bg-stone-50 px-2 py-1.5 text-[11px] font-semibold text-stone-600 hover:bg-stone-100"
                                        >
                                            <RefreshCw class="h-3 w-3" />
                                            Reset Klaim
                                        </button>

                                        <a
                                            v-if="o.whatsapp_url"
                                            :href="o.whatsapp_url"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="inline-flex items-center gap-1 rounded-lg bg-[#25D366]/20 px-2.5 py-1.5 text-[11px] font-bold text-emerald-900 hover:bg-[#25D366]/30"
                                        >
                                            <MessageCircle class="h-3 w-3" />
                                            WA
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Footer -->
                <div
                    v-if="orders.last_page > 1"
                    class="flex flex-wrap items-center justify-between gap-3 border-t border-stone-200/80 bg-stone-50/40 px-4 py-3 sm:px-5"
                >
                    <span class="text-xs font-medium text-stone-500">
                        Menampilkan {{ orders.from || 1 }}–{{ orders.to || orderItems.length }} dari {{ orders.total }} transaksi (Halaman {{ orders.current_page }}/{{ orders.last_page }})
                    </span>
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            :disabled="!orders.prev_page_url"
                            @click="goToOrdersPage(orders.prev_page_url)"
                            class="inline-flex items-center gap-1 rounded-xl border border-stone-200 bg-white px-3 py-1.5 text-xs font-bold text-stone-700 shadow-2xs transition-colors hover:bg-stone-50 disabled:cursor-not-allowed disabled:opacity-45"
                        >
                            <ChevronLeft class="h-3.5 w-3.5" />
                            <span>Sebelumnya</span>
                        </button>
                        <button
                            type="button"
                            :disabled="!orders.next_page_url"
                            @click="goToOrdersPage(orders.next_page_url)"
                            class="inline-flex items-center gap-1 rounded-xl border border-stone-200 bg-white px-3 py-1.5 text-xs font-bold text-stone-700 shadow-2xs transition-colors hover:bg-stone-50 disabled:cursor-not-allowed disabled:opacity-45"
                        >
                            <span>Berikutnya</span>
                            <ChevronRight class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>
            </template>
        </section>
    </AppLayout>
</template>
