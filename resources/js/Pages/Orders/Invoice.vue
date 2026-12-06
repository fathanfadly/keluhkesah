<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import BrandLogo from '@/Components/BrandLogo.vue';
import {
    ArrowLeft,
    Printer,
    CheckCircle2,
    Clock,
    Package,
    Truck,
    FileDown,
    Wifi,
} from 'lucide-vue-next';

const props = defineProps({
    order: { type: Object, required: true },
});

const page = usePage();
const brandName = computed(() => page.props.site?.brand_name || page.props.appName || '');
const domainDisplay = computed(() => page.props.site?.domain_display || '');

const formatRupiah = (amount) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));

const fulfillmentLabel = (status) => {
    if (status === 'delivered') return 'Sudah Diterima';
    if (status === 'shipped') return 'Sedang Dikirim Kurir';
    if (status === 'printing_and_nfc') return 'Proses Cetak & Program NFC';
    if (status === 'pending_production') return 'Antrean Produksi Akrilik + NFC';
    return 'Aktif Digital Instan';
};

const printInvoice = () => {
    window.print();
};
</script>

<template>
    <Head :title="`Invoice ${order.order_number} — ${brandName}`" />

    <div class="min-h-screen bg-[#FAFAFA] px-4 py-8 text-stone-900 sm:px-6">
        <div class="mx-auto max-w-2xl">
            <!-- Top Actions (Hidden on Print) -->
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3 print:hidden">
                <Link
                    :href="order.business_id ? `/businesses/${order.business_id}/qr` : '/dashboard'"
                    class="inline-flex items-center gap-1.5 text-xs font-bold text-stone-600 transition-colors hover:text-stone-950"
                >
                    <ArrowLeft class="h-3.5 w-3.5" />
                    Kembali ke QR & Stand Usaha
                </Link>

                <button
                    type="button"
                    @click="printInvoice"
                    class="inline-flex items-center gap-2 rounded-xl bg-[#26463B] px-4 py-2 text-xs font-bold text-white shadow-xs transition-colors hover:bg-emerald-800"
                >
                    <Printer class="h-3.5 w-3.5 text-[#F2EBE0]" />
                    Cetak / Simpan PDF Invoice
                </button>
            </div>

            <!-- Invoice Card -->
            <article class="overflow-hidden rounded-3xl border border-stone-200/90 bg-white shadow-sm print:rounded-none print:border-0 print:shadow-none">
                <!-- Header Band -->
                <div class="bg-[#26463B] px-6 py-6 text-white sm:px-8">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="flex items-center gap-3">
                            <BrandLogo size-class="h-10 w-10" />
                            <div>
                                <div class="text-base font-extrabold tracking-tight text-white">
                                    {{ brandName }}
                                </div>
                                <div class="text-[11px] text-[#F2EBE0]/80">
                                    {{ domainDisplay }} · Bukti Pembayaran Resmi
                                </div>
                            </div>
                        </div>

                        <div class="text-left sm:text-right">
                            <div class="text-[10px] font-bold tracking-widest text-[#F2EBE0]/75 uppercase">
                                Nomor Invoice
                            </div>
                            <div class="mt-0.5 font-mono text-sm font-extrabold text-white">
                                {{ order.order_number }}
                            </div>
                            <div class="mt-2 inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                                :class="
                                    order.status === 'paid'
                                        ? 'bg-white/15 text-[#F2EBE0] ring-1 ring-white/25'
                                        : 'bg-amber-400/20 text-amber-100 ring-1 ring-amber-300/40'
                                "
                            >
                                <CheckCircle2 v-if="order.status === 'paid'" class="h-3.5 w-3.5" />
                                <Clock v-else class="h-3.5 w-3.5" />
                                {{ order.status === 'paid' ? 'LUNAS' : 'MENUNGGU PEMBAYARAN' }}
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Body -->
                <div class="space-y-6 p-6 sm:p-8">
                    <!-- Metadata Grid -->
                    <div class="grid grid-cols-1 gap-4 border-b border-stone-200/80 pb-5 sm:grid-cols-2">
                        <div>
                            <div class="text-[10px] font-bold tracking-wider text-stone-400 uppercase">
                                Ditagihkan Kepada
                            </div>
                            <div class="mt-1 text-sm font-extrabold text-stone-950">
                                {{ order.customer_name || `Pelanggan ${brandName}` }}
                            </div>
                            <div class="text-xs text-stone-600">{{ order.customer_email }}</div>
                            <div v-if="order.business_name" class="mt-1 text-xs font-semibold text-emerald-800">
                                Usaha: {{ order.business_name }}
                            </div>
                        </div>

                        <div class="sm:text-right">
                            <div class="text-[10px] font-bold tracking-wider text-stone-400 uppercase">
                                Waktu Transaksi
                            </div>
                            <div class="mt-1 text-xs font-semibold text-stone-800">
                                Dibuat: {{ order.created_at }}
                            </div>
                            <div v-if="order.paid_at" class="mt-0.5 text-xs font-bold text-emerald-700">
                                Lunas: {{ order.paid_at }}
                            </div>
                            <div v-if="order.payment_method" class="mt-1 font-mono text-[11px] text-stone-500 uppercase">
                                Metode: {{ order.payment_method }}
                            </div>
                        </div>
                    </div>

                    <!-- Item Breakdown -->
                    <div>
                        <table class="w-full text-left text-xs">
                            <thead>
                                <tr class="border-b border-stone-200 text-[10px] font-bold tracking-wider text-stone-500 uppercase">
                                    <th class="pb-2.5">Paket / Layanan</th>
                                    <th class="pb-2.5 text-center">Qty</th>
                                    <th class="pb-2.5 text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-stone-100">
                                <tr>
                                    <td class="py-3.5 pr-4">
                                        <div class="font-extrabold text-stone-950">{{ order.plan_name }}</div>
                                        <div class="mt-0.5 text-[11px] text-stone-500">
                                            <template v-if="order.is_physical_nfc">
                                                Stand Akrilik Premium + Chip NFC aktif (dikirim ke alamat) + akses PDF siap print instan.
                                            </template>
                                            <template v-else>
                                                File PDF siap print + kuota {{ order.quota_granted || 5 }}× pembuatan barcode usaha (berlaku selamanya).
                                            </template>
                                        </div>
                                    </td>
                                    <td class="py-3.5 text-center font-mono font-bold text-stone-700">
                                        {{ order.quantity }}
                                    </td>
                                    <td class="py-3.5 text-right font-mono text-sm font-extrabold text-stone-950">
                                        {{ formatRupiah(order.amount) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <div class="mt-4 flex items-center justify-between rounded-2xl bg-stone-50 px-4 py-3.5">
                            <span class="text-xs font-bold text-stone-700">Total Pembayaran</span>
                            <span class="font-mono text-lg font-extrabold text-emerald-800">
                                {{ formatRupiah(order.amount) }}
                            </span>
                        </div>
                    </div>

                    <!-- Fulfillment / Delivery Info -->
                    <div
                        v-if="order.is_physical_nfc"
                        class="rounded-2xl border border-stone-200 bg-[#FAFAFA] p-4"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2 text-xs font-extrabold text-stone-900">
                                <Package class="h-4 w-4 text-emerald-700" />
                                Informasi Pengiriman Stand Akrilik + NFC
                            </div>
                            <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[10px] font-bold text-emerald-900">
                                {{ fulfillmentLabel(order.fulfillment_status) }}
                            </span>
                        </div>

                        <div class="mt-3 grid grid-cols-1 gap-3 text-xs text-stone-700 sm:grid-cols-2">
                            <div>
                                <div class="text-[10px] font-bold text-stone-400 uppercase">Penerima</div>
                                <div class="mt-0.5 font-bold text-stone-900">{{ order.shipping_name || order.customer_name }}</div>
                                <div class="font-mono text-[11px] text-stone-600">{{ order.shipping_phone }}</div>
                            </div>
                            <div>
                                <div class="text-[10px] font-bold text-stone-400 uppercase">Alamat Kirim</div>
                                <div class="mt-0.5 leading-relaxed text-stone-700">
                                    {{ order.shipping_address }}
                                    <span v-if="order.shipping_city">, {{ order.shipping_city }}</span>
                                    <span v-if="order.shipping_postal_code"> {{ order.shipping_postal_code }}</span>
                                </div>
                                <div v-if="order.shipping_notes" class="mt-1 text-[11px] italic text-stone-500">
                                    Catatan: {{ order.shipping_notes }}
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="order.shipping_tracking_number"
                            class="mt-3 flex flex-wrap items-center gap-2 rounded-xl border border-emerald-200 bg-white px-3 py-2 text-xs"
                        >
                            <Truck class="h-4 w-4 text-emerald-700" />
                            <span class="font-bold text-stone-900">{{ order.shipping_courier || 'Kurir' }}:</span>
                            <span class="font-mono font-extrabold text-emerald-800">{{ order.shipping_tracking_number }}</span>
                        </div>

                        <div
                            v-if="order.nfc_url"
                            class="mt-2.5 flex items-center gap-2 text-[11px] text-stone-600"
                        >
                            <Wifi class="h-3.5 w-3.5 text-emerald-700" />
                            <span>Link Chip NFC & QR permanen:</span>
                            <span class="truncate font-mono font-semibold text-stone-900">{{ order.nfc_url }}</span>
                        </div>
                    </div>

                    <div
                        v-else
                        class="flex items-start gap-3 rounded-2xl border border-emerald-200/80 bg-emerald-50/50 p-4 text-xs text-stone-700"
                    >
                        <FileDown class="mt-0.5 h-4 w-4 shrink-0 text-emerald-700" />
                        <div>
                            <div class="font-extrabold text-stone-900">Aktivasi Digital Instan</div>
                            <p class="mt-0.5 leading-relaxed">
                                File PDF siap print (A4 2× A6, 4× Stiker, atau Poster A5) langsung bisa diunduh di halaman QR Stand usaha Anda. Sisa kuota barcode otomatis aktif saat mendaftarkan usaha berikutnya.
                            </p>
                        </div>
                    </div>

                    <!-- Footer Note -->
                    <div class="border-t border-stone-100 pt-4 text-center text-[11px] text-stone-400">
                        Invoice ini dihasilkan secara otomatis oleh sistem {{ brandName }} ({{ domainDisplay }}) dan sah tanpa tanda tangan basah.
                    </div>
                </div>
            </article>
        </div>
    </div>
</template>
