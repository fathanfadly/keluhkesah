<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { ArrowLeft, ShoppingBag, QrCode, Sparkles, Upload, ChevronDown, CheckCircle2, Store, UserCheck } from 'lucide-vue-next';

const props = defineProps({
    categories: { type: Array, default: () => [] },
    brandColors: { type: Array, default: () => [] },
    availableCards: { type: Array, default: () => [] },
    defaultPrice: { type: Number, default: 99000 },
});

const qrMode = ref(props.availableCards.length > 0 ? 'stock' : 'custom');

const form = useForm({
    marketplace_platform: 'shopee',
    external_ref: '',
    amount: props.defaultPrice,
    customer_name: '',
    customer_phone: '',
    customer_email: '',
    business_name: '',
    category: props.categories?.[0] || 'Kuliner / Restoran',
    address: '',
    google_review_url: '',
    google_place_id: '',
    welcome_message: '',
    brand_color: props.brandColors?.[0]?.hex || '#0F766E',
    redirect_mode: 'landing',
    qr_card_id: props.availableCards?.[0]?.id || '',
    logo: null,
    background: null,
    notes: '',
});

const platformLabels = {
    shopee: 'Shopee',
    tokopedia: 'Tokopedia',
    tiktok: 'TikTok Shop',
    whatsapp: 'WhatsApp / Direct',
    other: 'Lainnya',
};

const selectedCard = computed(() =>
    props.availableCards.find((c) => String(c.id) === String(form.qr_card_id)) || null,
);

const formatRupiah = (amount) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));

const submit = () => {
    if (qrMode.value === 'custom') {
        form.qr_card_id = '';
    }
    form.post('/admin/marketplace', {
        forceFormData: true,
    });
};
</script>

<template>
    <Head :title="`Input Pesanan Marketplace — Admin ${$page.props.site?.brand_name || $page.props.appName}`" />

    <AppLayout>
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div class="max-w-2xl">
                <Link
                    href="/admin/sales"
                    class="mb-2 inline-flex items-center gap-1.5 text-xs font-semibold text-stone-500 transition-colors hover:text-stone-900"
                >
                    <ArrowLeft class="h-3.5 w-3.5" />
                    <span>Kembali ke Penjualan</span>
                </Link>
                <h1 class="text-2xl font-bold tracking-tight text-stone-950 sm:text-[26px]">
                    Input Order Marketplace
                </h1>
                <p class="mt-1 text-sm leading-relaxed text-stone-500">
                    Masukkan detail pesanan dari Shopee, Tokopedia, atau TikTok Shop. Akun pembeli &amp; QR Code usaha otomatis aktif tanpa password awal.
                </p>
            </div>

            <div class="inline-flex items-center gap-2 rounded-full border border-emerald-200/80 bg-emerald-50 px-3.5 py-1.5 text-xs font-semibold text-emerald-800">
                <QrCode class="h-3.5 w-3.5 text-emerald-700" />
                <span>{{ availableCards.length }} Kartu Smart QR Ready</span>
            </div>
        </div>

        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
            <div class="lg:col-span-8">
                <form
                    @submit.prevent="submit"
                    class="space-y-6 rounded-2xl border border-stone-200/80 bg-white p-5 shadow-2xs sm:p-7"
                >
                <!-- 1. Platform & Order Info -->
                <div class="space-y-4">
                    <div class="flex items-center gap-2 text-xs font-extrabold tracking-wider text-stone-500 uppercase">
                        <ShoppingBag class="h-4 w-4 shrink-0 text-orange-600" />
                        <span>1. Informasi Order Marketplace</span>
                    </div>

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-stone-800">Platform *</label>
                            <div class="relative">
                                <select
                                    v-model="form.marketplace_platform"
                                    class="h-10 w-full appearance-none rounded-xl border border-stone-300 bg-white pr-9 pl-3.5 text-sm font-semibold text-stone-900 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                                >
                                    <option value="shopee">Shopee</option>
                                    <option value="tokopedia">Tokopedia</option>
                                    <option value="tiktok">TikTok Shop</option>
                                    <option value="whatsapp">WhatsApp / Direct</option>
                                    <option value="other">Lainnya</option>
                                </select>
                                <ChevronDown class="pointer-events-none absolute top-1/2 right-3 h-4 w-4 -translate-y-1/2 text-stone-400" />
                            </div>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-stone-800">No. Pesanan / Resi</label>
                            <input
                                v-model="form.external_ref"
                                type="text"
                                placeholder="261203ABCDE"
                                class="h-10 w-full rounded-xl border border-stone-300 bg-white px-3.5 font-mono text-xs text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-stone-800">Nominal Order (Rp) *</label>
                            <input
                                v-model.number="form.amount"
                                type="number"
                                min="0"
                                step="1000"
                                class="h-10 w-full rounded-xl border border-stone-300 bg-white px-3.5 font-mono text-sm font-bold text-stone-900 tabular-nums focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                                required
                            />
                        </div>
                    </div>
                </div>

                <!-- 2. QR Mode: Stock Pre-printed Card vs Custom Stand -->
                <div class="space-y-3 border-t border-stone-100 pt-5">
                    <div class="flex items-center gap-2 text-xs font-extrabold tracking-wider text-stone-500 uppercase">
                        <QrCode class="h-4 w-4 shrink-0 text-emerald-700" />
                        <span>2. Jenis Fisik Stand QR yang Dikirim</span>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <button
                            type="button"
                            @click="qrMode = 'custom'"
                            class="rounded-xl border-2 p-3.5 text-left transition"
                            :class="
                                qrMode === 'custom'
                                    ? 'border-emerald-600 bg-emerald-50/50'
                                    : 'border-stone-200 hover:border-stone-300'
                            "
                        >
                            <div class="text-xs font-extrabold text-stone-950">Desain Custom (Cetak Baru)</div>
                            <div class="mt-0.5 text-[11px] leading-relaxed text-stone-600">
                                Cetak kartu stand baru dengan nama toko, logo, atau background custom pembeli.
                            </div>
                        </button>

                        <button
                            type="button"
                            @click="qrMode = 'stock'"
                            class="rounded-xl border-2 p-3.5 text-left transition"
                            :class="
                                qrMode === 'stock'
                                    ? 'border-emerald-600 bg-emerald-50/50'
                                    : 'border-stone-200 hover:border-stone-300'
                            "
                        >
                            <div class="text-xs font-extrabold text-stone-950">
                                Ambil dari Stok Smart QR ({{ availableCards.length }} Ready)
                            </div>
                            <div class="mt-0.5 text-[11px] leading-relaxed text-stone-600">
                                Hubungkan ke kartu fisik <span class="font-mono">KK-XXXXXX</span> yang sudah dicetak untuk langsung masuk paket.
                            </div>
                        </button>
                    </div>

                    <div v-if="qrMode === 'stock'" class="pt-1">
                        <div class="relative">
                            <select
                                v-model="form.qr_card_id"
                                class="h-10 w-full appearance-none rounded-xl border border-stone-300 bg-stone-50 pr-9 pl-3.5 font-mono text-xs font-bold text-stone-900 focus:border-emerald-600 focus:bg-white focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                            >
                                <option value="">-- Pilih Kode Kartu Smart QR Belum Terpakai --</option>
                                <option v-for="c in availableCards" :key="c.id" :value="c.id">
                                    {{ c.code }} ({{ c.batch_name }})
                                </option>
                            </select>
                            <ChevronDown class="pointer-events-none absolute top-1/2 right-3 h-4 w-4 -translate-y-1/2 text-stone-400" />
                        </div>
                        <p v-if="form.errors.qr_card_id" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.qr_card_id }}
                        </p>
                    </div>
                </div>

                <!-- 3. Business & Google Link -->
                <div class="space-y-4 border-t border-stone-100 pt-5">
                    <div class="text-xs font-extrabold tracking-wider text-stone-500 uppercase">
                        3. Data Toko & Tujuan Google Maps Review
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-stone-800">Nama Usaha / Toko *</label>
                            <input
                                v-model="form.business_name"
                                type="text"
                                placeholder="Contoh: Bakmi Jawa Pak Darto"
                                class="h-10 w-full rounded-xl border border-stone-300 bg-white px-3.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                                required
                            />
                            <p v-if="form.errors.business_name" class="mt-1 text-xs font-medium text-rose-600">
                                {{ form.errors.business_name }}
                            </p>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-stone-800">Kategori Usaha *</label>
                            <div class="relative">
                                <select
                                    v-model="form.category"
                                    class="h-10 w-full appearance-none rounded-xl border border-stone-300 bg-white pr-9 pl-3.5 text-sm text-stone-900 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                                >
                                    <option v-for="cat in categories" :key="cat" :value="cat">
                                        {{ cat }}
                                    </option>
                                </select>
                                <ChevronDown class="pointer-events-none absolute top-1/2 right-3 h-4 w-4 -translate-y-1/2 text-stone-400" />
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-stone-800">Link Google Maps / Review *</label>
                            <input
                                v-model="form.google_review_url"
                                type="url"
                                placeholder="https://maps.app.goo.gl/..."
                                class="h-10 w-full rounded-xl border border-stone-300 bg-white px-3.5 font-mono text-xs text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                            />
                            <p v-if="form.errors.google_review_url" class="mt-1 text-xs font-medium text-rose-600">
                                {{ form.errors.google_review_url }}
                            </p>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-stone-800">Atau Google Place ID</label>
                            <input
                                v-model="form.google_place_id"
                                type="text"
                                placeholder="ChIJ..."
                                class="h-10 w-full rounded-xl border border-stone-300 bg-white px-3.5 font-mono text-xs text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-stone-800">Warna Aksen Stand</label>
                            <div class="flex flex-wrap items-center gap-2.5 pt-1">
                                <button
                                    v-for="c in brandColors"
                                    :key="c.hex"
                                    type="button"
                                    @click="form.brand_color = c.hex"
                                    class="h-8 w-8 rounded-full border-2 transition"
                                    :style="{ backgroundColor: c.hex }"
                                    :class="
                                        form.brand_color === c.hex
                                            ? 'scale-110 border-stone-950 ring-2 ring-stone-900/20'
                                            : 'border-white shadow-xs'
                                    "
                                    :title="c.name || c.label"
                                />
                            </div>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-stone-800">Mode Redirect QR</label>
                            <div class="relative">
                                <select
                                    v-model="form.redirect_mode"
                                    class="h-10 w-full appearance-none rounded-xl border border-stone-300 bg-white pr-9 pl-3.5 text-xs font-semibold text-stone-900 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                                >
                                    <option value="landing">Filter Bintang & Keluhan (Rekomendasi)</option>
                                    <option value="direct">Redirect Langsung ke Google Review</option>
                                </select>
                                <ChevronDown class="pointer-events-none absolute top-1/2 right-3 h-4 w-4 -translate-y-1/2 text-stone-400" />
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="min-w-0">
                            <label class="mb-1.5 flex items-center gap-1.5 text-xs font-semibold text-stone-800">
                                <Upload class="h-3.5 w-3.5 shrink-0 text-stone-500" />
                                <span>Upload Logo Toko (Opsional)</span>
                            </label>
                            <input
                                type="file"
                                accept="image/*"
                                @change="(e) => (form.logo = e.target.files?.[0] || null)"
                                class="block w-full min-w-0 max-w-full cursor-pointer rounded-xl border border-stone-200 bg-stone-50 px-2.5 py-2 text-xs text-stone-700 file:mr-2.5 file:cursor-pointer file:rounded-lg file:border-0 file:bg-stone-900 file:px-2.5 file:py-1 file:text-[11px] file:font-semibold file:text-white hover:file:bg-stone-800"
                            />
                        </div>

                        <div class="min-w-0">
                            <label class="mb-1.5 flex items-center gap-1.5 text-xs font-semibold text-stone-800">
                                <Upload class="h-3.5 w-3.5 shrink-0 text-stone-500" />
                                <span>Upload Background Stand (Opsional)</span>
                            </label>
                            <input
                                type="file"
                                accept="image/*"
                                @change="(e) => (form.background = e.target.files?.[0] || null)"
                                class="block w-full min-w-0 max-w-full cursor-pointer rounded-xl border border-stone-200 bg-stone-50 px-2.5 py-2 text-xs text-stone-700 file:mr-2.5 file:cursor-pointer file:rounded-lg file:border-0 file:bg-stone-900 file:px-2.5 file:py-1 file:text-[11px] file:font-semibold file:text-white hover:file:bg-stone-800"
                            />
                        </div>
                    </div>
                </div>

                <!-- 4. Buyer / Account Handoff -->
                <div class="space-y-4 border-t border-stone-100 pt-5">
                    <div class="text-xs font-extrabold tracking-wider text-stone-500 uppercase">
                        4. Data Pembeli (Untuk Link Klaim Dashboard)
                    </div>

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-stone-800">Nama Pembeli *</label>
                            <input
                                v-model="form.customer_name"
                                type="text"
                                placeholder="Nama akun pembeli"
                                class="h-10 w-full rounded-xl border border-stone-300 bg-white px-3.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                                required
                            />
                            <p v-if="form.errors.customer_name" class="mt-1 text-xs font-medium text-rose-600">
                                {{ form.errors.customer_name }}
                            </p>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-stone-800">No. WhatsApp (Opsional)</label>
                            <input
                                v-model="form.customer_phone"
                                type="tel"
                                placeholder="0812..."
                                class="h-10 w-full rounded-xl border border-stone-300 bg-white px-3.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-stone-800">Email (Opsional)</label>
                            <input
                                v-model="form.customer_email"
                                type="email"
                                placeholder="Kosongkan jika belum tahu"
                                class="h-10 w-full rounded-xl border border-stone-300 bg-white px-3.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                            />
                        </div>
                    </div>
                </div>

                <div class="flex flex-col-reverse gap-2.5 border-t border-stone-100 pt-5 sm:flex-row sm:items-center sm:justify-end">
                    <Link
                        href="/admin/sales"
                        class="inline-flex h-11 w-full items-center justify-center rounded-xl border border-stone-300 bg-white px-4 text-xs font-bold text-stone-700 hover:bg-stone-50 sm:w-auto"
                    >
                        Batal
                    </Link>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-6 text-xs font-extrabold text-white shadow-sm hover:bg-emerald-800 disabled:opacity-60 sm:w-auto"
                    >
                        <Sparkles class="h-4 w-4 shrink-0" />
                        <span>{{ form.processing ? 'Memproses Pesanan...' : 'Buat Akun + Aktifkan QR Pembeli' }}</span>
                    </button>
                </div>
                </form>
            </div>

            <!-- Right Sticky Sidebar: Live Order Summary & Stand Preview -->
            <aside class="space-y-4 lg:sticky lg:top-24 lg:col-span-4">
                <!-- Mini Stand & Summary Card -->
                <div class="overflow-hidden rounded-2xl border border-stone-200/80 bg-white shadow-2xs">
                    <!-- Dynamic Brand Accent Preview Header -->
                    <div
                        class="px-5 py-4 text-white transition-colors"
                        :style="{ backgroundColor: form.brand_color || '#26463B' }"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-0.5 text-[10px] font-semibold tracking-wider uppercase backdrop-blur-xs">
                                <Store class="h-3 w-3" />
                                {{ platformLabels[form.marketplace_platform] || 'Marketplace' }}
                            </span>
                            <span class="rounded-full bg-white/15 px-2.5 py-0.5 font-mono text-[10px] font-bold">
                                {{ qrMode === 'stock' && selectedCard ? selectedCard.code : 'CUSTOM BARU' }}
                            </span>
                        </div>
                        <div class="mt-3 truncate text-base font-bold tracking-tight">
                            {{ form.business_name?.trim() || 'Nama Usaha Pembeli' }}
                        </div>
                        <div class="mt-0.5 text-xs text-white/80">
                            {{ form.category || 'Kategori Usaha' }}
                        </div>
                    </div>

                    <!-- Summary Key-Value Rows -->
                    <div class="space-y-3 p-5 text-xs">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-stone-500">Nominal Order</span>
                            <span class="text-base font-bold text-stone-950 tabular-nums">
                                {{ formatRupiah(form.amount) }}
                            </span>
                        </div>

                        <div class="h-px bg-stone-100" />

                        <div class="flex items-center justify-between gap-3">
                            <span class="text-stone-500">No. Pesanan / Resi</span>
                            <span class="truncate font-mono font-semibold text-stone-800">
                                {{ form.external_ref?.trim() || '—' }}
                            </span>
                        </div>

                        <div class="flex items-center justify-between gap-3">
                            <span class="text-stone-500">Fisik Stand</span>
                            <span class="font-semibold text-stone-800">
                                {{ qrMode === 'stock' ? 'Stok Smart QR' : 'Desain Custom' }}
                            </span>
                        </div>

                        <div class="flex items-center justify-between gap-3">
                            <span class="text-stone-500">Mode QR</span>
                            <span class="font-semibold text-stone-800">
                                {{ form.redirect_mode === 'direct' ? 'Direct Google' : 'Filter Bintang' }}
                            </span>
                        </div>

                        <div class="flex items-center justify-between gap-3">
                            <span class="text-stone-500">Pembeli</span>
                            <span class="truncate font-semibold text-stone-800">
                                {{ form.customer_name?.trim() || 'Belum diisi' }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Automatic Flow Guide Card -->
                <div class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-2xs">
                    <div class="flex items-center gap-2 text-xs font-bold text-stone-900">
                        <UserCheck class="h-4 w-4 text-emerald-700" />
                        <span>Otomatis Saat Order Disimpan</span>
                    </div>
                    <ul class="mt-3 space-y-2.5 text-xs leading-relaxed text-stone-600">
                        <li class="flex items-start gap-2">
                            <CheckCircle2 class="mt-0.5 h-3.5 w-3.5 shrink-0 text-emerald-600" />
                            <span>Akun pembeli langsung aktif tanpa password awal — cukup kirim link klaim via chat/WA.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <CheckCircle2 class="mt-0.5 h-3.5 w-3.5 shrink-0 text-emerald-600" />
                            <span>QR Code &amp; halaman review Google langsung terhubung ke kartu stok atau desain stand cetak.</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <CheckCircle2 class="mt-0.5 h-3.5 w-3.5 shrink-0 text-emerald-600" />
                            <span>Transaksi otomatis masuk rekap omzet channel <strong>Marketplace</strong> sebagai lunas.</span>
                        </li>
                    </ul>
                </div>
            </aside>
        </div>
    </AppLayout>
</template>
