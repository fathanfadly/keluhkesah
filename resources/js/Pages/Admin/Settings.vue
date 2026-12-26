<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    Package,
    CreditCard,
    Globe,
    Plus,
    Pencil,
    Trash2,
    Save,
    X,
    Check,
    Wifi,
    FileDown,
    Sparkles,
    ShieldCheck,
    AlertTriangle,
    Copy,
    CheckCircle2,
} from 'lucide-vue-next';

const props = defineProps({
    plans: { type: Array, default: () => [] },
    settings: { type: Object, required: true },
    dokuConfigured: { type: Boolean, default: false },
    dokuIsProduction: { type: Boolean, default: false },
    webhookUrl: { type: String, default: '' },
});

const activeTab = ref('plans'); // 'plans' | 'payment' | 'branding'

const formatRupiah = (amount) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));

const quotaBreakdownText = (fulfillmentType, quota) => {
    const q = Math.max(1, Number(quota || 1));
    if (fulfillmentType === 'physical_nfc') {
        const extra = Math.max(0, q - 1);
        if (extra === 0) {
            return '1× Stand Akrilik + Chip NFC + Barcode (dikirim), tanpa kuota tambahan';
        }
        return `1× Stand Akrilik + Chip NFC + Barcode (dikirim) + ${extra}× kuota barcode usaha tambahan (PDF saja tanpa akrilik & NFC). Total ${q} usaha.`;
    }
    return `${q}× pembuatan barcode usaha (file PDF siap print saja, tanpa akrilik & NFC)`;
};

// --- Plan Modal / Editor State ---
const showPlanModal = ref(false);
const editingPlan = ref(null); // null => create mode, object => edit mode

const planForm = useForm({
    code: '',
    name: '',
    badge: '',
    price: 20000,
    quota: 1,
    fulfillment_type: 'digital',
    is_highlighted: false,
    description: '',
    features_text: '',
    cta_label: '',
    sort_order: 1,
    is_active: true,
});

const openCreatePlan = () => {
    editingPlan.value = null;
    planForm.reset();
    planForm.clearErrors();
    planForm.code = '';
    planForm.name = '';
    planForm.badge = '';
    planForm.price = 20000;
    planForm.quota = 1;
    planForm.fulfillment_type = 'digital';
    planForm.is_highlighted = false;
    planForm.description = '';
    planForm.features_text = '';
    planForm.cta_label = '';
    planForm.sort_order = (props.plans?.length || 0) + 1;
    planForm.is_active = true;
    showPlanModal.value = true;
};

const openEditPlan = (plan) => {
    editingPlan.value = plan;
    planForm.clearErrors();
    planForm.code = plan.code || '';
    planForm.name = plan.name || '';
    planForm.badge = plan.badge || '';
    planForm.price = Number(plan.price || 0);
    planForm.quota = Number(plan.quota || 1);
    planForm.fulfillment_type = plan.fulfillment_type || 'digital';
    planForm.is_highlighted = Boolean(plan.is_highlighted);
    planForm.description = plan.description || '';
    planForm.features_text = Array.isArray(plan.features) ? plan.features.join('\n') : '';
    planForm.cta_label = plan.cta_label || '';
    planForm.sort_order = Number(plan.sort_order || 0);
    planForm.is_active = Boolean(plan.is_active);
    showPlanModal.value = true;
};

const submitPlan = () => {
    if (editingPlan.value) {
        planForm.put(`/admin/settings/plans/${editingPlan.value.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                showPlanModal.value = false;
            },
        });
    } else {
        planForm.post('/admin/settings/plans', {
            preserveScroll: true,
            onSuccess: () => {
                showPlanModal.value = false;
            },
        });
    }
};

const quickToggleActive = (plan) => {
    router.put(
        `/admin/settings/plans/${plan.id}`,
        {
            name: plan.name,
            badge: plan.badge,
            price: plan.price,
            quota: plan.quota,
            fulfillment_type: plan.fulfillment_type,
            is_highlighted: plan.is_highlighted,
            description: plan.description,
            features: plan.features || [],
            cta_label: plan.cta_label,
            sort_order: plan.sort_order,
            is_active: !plan.is_active,
        },
        { preserveScroll: true },
    );
};

const deletePlan = (plan) => {
    if (!window.confirm(`Hapus paket "${plan.name}" secara permanen?`)) {
        return;
    }
    router.delete(`/admin/settings/plans/${plan.id}`, {
        preserveScroll: true,
    });
};

// --- Payment & Operational Settings Form ---
const paymentForm = useForm({
    payment_driver: props.settings.payment_driver || 'manual',
    doku_payment_scope: props.settings.doku_payment_scope || 'all',
    web_paywall_enabled: Boolean(props.settings.web_paywall_enabled),
    require_activation_pin: Boolean(props.settings.require_activation_pin),
    bank_name: props.settings.bank_name || '',
    bank_account: props.settings.bank_account || '',
    bank_holder: props.settings.bank_holder || '',
    whatsapp_admin: props.settings.whatsapp_admin || '',
    default_door_to_door_price: Number(props.settings.default_door_to_door_price || 45000),
    default_marketplace_price: Number(props.settings.default_marketplace_price || 45000),
});

const copiedWebhook = ref(false);
const copyWebhookUrl = async () => {
    if (!props.webhookUrl) return;
    try {
        await navigator.clipboard.writeText(props.webhookUrl);
        copiedWebhook.value = true;
        setTimeout(() => {
            copiedWebhook.value = false;
        }, 1800);
    } catch {
        // Ignore clipboard errors
    }
};

const submitPaymentSettings = () => {
    paymentForm.put('/admin/settings', {
        preserveScroll: true,
    });
};

// --- Brand & Website Content Form ---
const brandingForm = useForm({
    brand_name: props.settings.brand_name || 'Keluh Kesah',
    brand_tagline: props.settings.brand_tagline || '',
    domain_display: props.settings.domain_display || 'keluhkesah.my.id',
    hero_badge: props.settings.hero_badge || '',
    hero_title: props.settings.hero_title || '',
    hero_highlight: props.settings.hero_highlight || '',
    hero_title_suffix: props.settings.hero_title_suffix || '',
    hero_subtitle: props.settings.hero_subtitle || '',
    pricing_title: props.settings.pricing_title || '',
    pricing_subtitle: props.settings.pricing_subtitle || '',
    footer_tagline: props.settings.footer_tagline || '',
    contact_email: props.settings.contact_email || '',
    contact_address: props.settings.contact_address || '',
    seo_description: props.settings.seo_description || '',
    seo_keywords: props.settings.seo_keywords || '',
});

const submitBrandingSettings = () => {
    brandingForm.put('/admin/settings', {
        preserveScroll: true,
    });
};

const activePlansCount = computed(() => (props.plans || []).filter((p) => p.is_active).length);
</script>

<template>
    <Head title="Pengaturan Website & Paket Harga" />

    <AppLayout>
        <!-- Header -->
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <div class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-[11px] font-semibold text-emerald-800 ring-1 ring-emerald-200/80">
                    <ShieldCheck class="h-3.5 w-3.5 text-emerald-700" />
                    Kontrol Penuh Tanpa Sentuh Kode
                </div>
                <h1 class="mt-2.5 text-2xl font-semibold tracking-tight text-stone-950 sm:text-[26px]">
                    Pengaturan Paket, Pembayaran &amp; Website
                </h1>
                <p class="mt-1 text-sm text-stone-500">
                    Ubah harga paket, kuota barcode, rekening transfer, mode pembayaran, hingga teks halaman depan secara instan.
                </p>
            </div>
        </div>

        <!-- Tabs -->
        <div class="mb-6 inline-flex flex-wrap gap-1 rounded-2xl border border-stone-200/80 bg-stone-100/80 p-1">
            <button
                type="button"
                @click="activeTab = 'plans'"
                class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-medium transition-all"
                :class="
                    activeTab === 'plans'
                        ? 'bg-white font-semibold text-emerald-800 shadow-xs ring-1 ring-emerald-200/80'
                        : 'text-stone-600 hover:bg-white/60 hover:text-stone-900'
                "
            >
                <Package class="h-4 w-4" :class="activeTab === 'plans' ? 'text-emerald-700' : 'text-stone-400'" />
                Paket Harga ({{ activePlansCount }} Aktif)
            </button>

            <button
                type="button"
                @click="activeTab = 'payment'"
                class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-medium transition-all"
                :class="
                    activeTab === 'payment'
                        ? 'bg-white font-semibold text-emerald-800 shadow-xs ring-1 ring-emerald-200/80'
                        : 'text-stone-600 hover:bg-white/60 hover:text-stone-900'
                "
            >
                <CreditCard class="h-4 w-4" :class="activeTab === 'payment' ? 'text-emerald-700' : 'text-stone-400'" />
                Pembayaran &amp; Operasional
            </button>

            <button
                type="button"
                @click="activeTab = 'branding'"
                class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-medium transition-all"
                :class="
                    activeTab === 'branding'
                        ? 'bg-white font-semibold text-emerald-800 shadow-xs ring-1 ring-emerald-200/80'
                        : 'text-stone-600 hover:bg-white/60 hover:text-stone-900'
                "
            >
                <Globe class="h-4 w-4" :class="activeTab === 'branding' ? 'text-emerald-700' : 'text-stone-400'" />
                Identitas &amp; Konten Website
            </button>
        </div>

        <!-- TAB 1: PAKET HARGA -->
        <section v-if="activeTab === 'plans'" class="space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-stone-200 bg-white p-4 sm:p-5">
                <div>
                    <h2 class="text-base font-extrabold text-stone-950">Daftar Paket Layanan</h2>
                    <p class="mt-0.5 text-xs text-stone-500">
                        Setiap perubahan harga, kuota usaha, atau fitur langsung tampil di halaman depan &amp; halaman checkout pelanggan.
                    </p>
                </div>
                <button
                    type="button"
                    @click="openCreatePlan"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-700 px-4 py-2.5 text-xs font-bold text-white shadow-xs transition hover:bg-emerald-800"
                >
                    <Plus class="h-4 w-4" />
                    Tambah Paket Baru
                </button>
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
                <div
                    v-for="plan in plans"
                    :key="plan.id"
                    class="flex flex-col justify-between rounded-2xl border bg-white p-5 shadow-xs transition"
                    :class="
                        !plan.is_active
                            ? 'border-stone-200 opacity-65'
                            : plan.is_highlighted
                              ? 'border-2 border-[#26463B] ring-1 ring-[#26463B]/15'
                              : 'border-stone-200'
                    "
                >
                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span
                                class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[10px] font-bold"
                                :class="
                                    plan.fulfillment_type === 'physical_nfc'
                                        ? 'bg-[#26463B] text-[#F2EBE0]'
                                        : 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200'
                                "
                            >
                                <Wifi v-if="plan.fulfillment_type === 'physical_nfc'" class="h-3 w-3" />
                                <FileDown v-else class="h-3 w-3" />
                                {{ plan.fulfillment_type === 'physical_nfc' ? 'Akrilik + NFC' : 'Digital PDF' }}
                            </span>

                            <div class="flex items-center gap-1.5">
                                <span
                                    v-if="plan.is_highlighted"
                                    class="inline-flex items-center gap-0.5 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-900"
                                >
                                    <Sparkles class="h-2.5 w-2.5" />
                                    Unggulan
                                </span>
                                <span
                                    class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                                    :class="plan.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-stone-200 text-stone-600'"
                                >
                                    {{ plan.is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </div>
                        </div>

                        <div class="mt-3">
                            <div class="font-mono text-[10px] font-semibold text-stone-400">
                                Kode: {{ plan.code }} • Urutan #{{ plan.sort_order }}
                            </div>
                            <h3 class="mt-0.5 text-base font-extrabold text-stone-950">{{ plan.name }}</h3>
                            <div v-if="plan.badge" class="mt-1 text-[11px] font-bold text-emerald-700">
                                Badge: {{ plan.badge }}
                            </div>
                        </div>

                        <div class="mt-3 flex items-baseline gap-2">
                            <span class="font-mono text-2xl font-extrabold text-emerald-800">
                                {{ formatRupiah(plan.price) }}
                            </span>
                            <span class="text-xs font-semibold text-stone-500">
                                • Kuota {{ plan.quota }} usaha
                            </span>
                        </div>

                        <div class="mt-2.5 rounded-xl bg-stone-50 p-2.5 text-[11px] leading-relaxed text-stone-700">
                            {{ quotaBreakdownText(plan.fulfillment_type, plan.quota) }}
                        </div>

                        <p v-if="plan.description" class="mt-2.5 text-xs leading-relaxed text-stone-600">
                            {{ plan.description }}
                        </p>

                        <ul v-if="plan.features?.length" class="mt-3 space-y-1 border-t border-stone-100 pt-2.5">
                            <li
                                v-for="(feat, idx) in plan.features"
                                :key="idx"
                                class="flex items-start gap-1.5 text-[11px] text-stone-700"
                            >
                                <Check class="mt-0.5 h-3 w-3 shrink-0 text-emerald-600" />
                                <span>{{ feat }}</span>
                            </li>
                        </ul>
                    </div>

                    <div class="mt-5 flex flex-wrap items-center justify-between gap-2 border-t border-stone-100 pt-3">
                        <span class="text-[11px] font-medium text-stone-400">
                            {{ plan.orders_count || 0 }} pesanan tercatat
                        </span>

                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                @click="quickToggleActive(plan)"
                                class="rounded-lg border border-stone-200 px-2.5 py-1.5 text-[11px] font-semibold text-stone-700 hover:bg-stone-50"
                            >
                                {{ plan.is_active ? 'Sembunyikan' : 'Aktifkan' }}
                            </button>
                            <button
                                type="button"
                                @click="openEditPlan(plan)"
                                class="inline-flex items-center gap-1 rounded-lg bg-stone-900 px-2.5 py-1.5 text-[11px] font-bold text-white hover:bg-stone-800"
                            >
                                <Pencil class="h-3 w-3" />
                                Edit
                            </button>
                            <button
                                v-if="(plan.orders_count || 0) === 0"
                                type="button"
                                @click="deletePlan(plan)"
                                class="inline-flex items-center justify-center rounded-lg border border-rose-200 bg-rose-50 p-1.5 text-rose-700 hover:bg-rose-100"
                                title="Hapus Paket"
                            >
                                <Trash2 class="h-3.5 w-3.5" />
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- TAB 2: PEMBAYARAN & OPERASIONAL -->
        <section v-if="activeTab === 'payment'">
            <form @submit.prevent="submitPaymentSettings" class="space-y-6">
                <div class="rounded-2xl border border-stone-200 bg-white p-5 shadow-xs sm:p-6">
                    <h2 class="text-base font-extrabold text-stone-950">Metode Pembayaran &amp; Paywall</h2>
                    <p class="mt-0.5 text-xs text-stone-500">
                        Atur apakah pelanggan membayar via transfer manual (verifikasi admin) atau otomatis via DOKU Checkout.
                    </p>

                    <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="space-y-4">
                            <div>
                                <label class="mb-1.5 block text-xs font-bold text-stone-800">Mode Pembayaran Web</label>
                                <select
                                    v-model="paymentForm.payment_driver"
                                    class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                                >
                                    <option value="manual">Manual Transfer Bank / QRIS (Verifikasi Admin)</option>
                                    <option value="doku">DOKU Otomatis (QRIS, E-Wallet &amp; VA)</option>
                                </select>
                                <p v-if="paymentForm.errors.payment_driver" class="mt-1.5 text-[11px] font-semibold text-rose-600">
                                    {{ paymentForm.errors.payment_driver }}
                                </p>
                                <p
                                    v-else-if="paymentForm.payment_driver === 'doku' && !dokuConfigured"
                                    class="mt-1.5 flex items-center gap-1 text-[11px] font-semibold text-amber-700"
                                >
                                    <AlertTriangle class="h-3.5 w-3.5 shrink-0" />
                                    DOKU_CLIENT_ID &amp; DOKU_SECRET_KEY belum terdeteksi di .env server.
                                </p>
                            </div>

                            <div>
                                <label class="mb-1.5 block text-xs font-bold text-stone-800">
                                    Channel Pembayaran DOKU
                                </label>
                                <select
                                    v-model="paymentForm.doku_payment_scope"
                                    class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                                >
                                    <option value="all">Semua Metode Aktif di Dashboard DOKU (Rekomendasi — Anti Error Channel)</option>
                                    <option value="qris_only">Khusus QRIS Saja (Langsung Tampil Kode QRIS)</option>
                                    <option value="qris_ewallet">QRIS + OVO, DANA &amp; ShopeePay (Jika Keempatnya Aktif di DOKU)</option>
                                </select>
                                <p class="mt-1 text-[11px] leading-relaxed text-stone-500">
                                    Mode <strong>Semua Metode Aktif</strong> otomatis mengikuti channel yang sudah aktif di DOKU Dashboard Anda sehingga tidak pernah gagal karena e-wallet yang belum aktif.
                                </p>
                            </div>
                        </div>

                        <div class="space-y-3 rounded-xl border border-stone-200 bg-stone-50/70 p-3.5">
                            <label class="flex cursor-pointer items-start gap-2.5">
                                <input
                                    v-model="paymentForm.web_paywall_enabled"
                                    type="checkbox"
                                    class="mt-0.5 h-4 w-4 rounded border-stone-300 text-emerald-700 focus:ring-emerald-600"
                                />
                                <div>
                                    <div class="text-xs font-bold text-stone-900">Aktifkan Paywall Web</div>
                                    <div class="text-[11px] text-stone-500">
                                        Usaha baru dari pendaftaran website terkunci sampai pelanggan membeli paket / memakai kuota.
                                    </div>
                                </div>
                            </label>

                            <label class="flex cursor-pointer items-start gap-2.5 border-t border-stone-200/80 pt-3">
                                <input
                                    v-model="paymentForm.require_activation_pin"
                                    type="checkbox"
                                    class="mt-0.5 h-4 w-4 rounded border-stone-300 text-emerald-700 focus:ring-emerald-600"
                                />
                                <div>
                                    <div class="text-xs font-bold text-stone-900">Wajib PIN 6 Digit (Kartu Fisik Door-to-Door)</div>
                                    <div class="text-[11px] text-stone-500">
                                        Jika dicentang, aktivasi kartu fisik oleh pelanggan memerlukan PIN di stiker belakang stand.
                                    </div>
                                </div>
                            </label>
                        </div>
                    </div>

                    <!-- DOKU Readiness & Webhook Info -->
                    <div class="mt-5 rounded-xl border border-stone-200 bg-[#FAFAF8] p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="text-xs font-bold text-stone-900">Status Integrasi DOKU Checkout</div>
                            <span
                                class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                                :class="
                                    dokuConfigured
                                        ? dokuIsProduction
                                            ? 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200'
                                            : 'bg-sky-50 text-sky-800 ring-1 ring-sky-200'
                                        : 'bg-amber-50 text-amber-800 ring-1 ring-amber-200'
                                "
                            >
                                <CheckCircle2 v-if="dokuConfigured" class="h-3 w-3" />
                                <AlertTriangle v-else class="h-3 w-3" />
                                {{
                                    dokuConfigured
                                        ? dokuIsProduction
                                            ? 'DOKU Produksi Siap'
                                            : 'DOKU Sandbox Siap'
                                        : 'Client ID & Secret Key DOKU Belum Diisi di .env'
                                }}
                            </span>
                        </div>

                        <div class="mt-3">
                            <div class="mb-1 text-[11px] font-semibold text-stone-600">
                                Notification URL (Tempel di DOKU Dashboard → Configuration → Notification URL)
                            </div>
                            <div class="flex flex-col gap-2 sm:flex-row">
                                <input
                                    :value="webhookUrl"
                                    readonly
                                    class="min-w-0 flex-1 rounded-xl border border-stone-200 bg-white px-3 py-2 font-mono text-xs text-stone-800"
                                />
                                <button
                                    type="button"
                                    @click="copyWebhookUrl"
                                    class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-xl bg-[#26463B] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#1E382F]"
                                >
                                    <Check v-if="copiedWebhook" class="h-3.5 w-3.5 text-emerald-300" />
                                    <Copy v-else class="h-3.5 w-3.5" />
                                    {{ copiedWebhook ? 'Tersalin!' : 'Salin URL Webhook' }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="rounded-2xl border border-stone-200 bg-white p-5 shadow-xs sm:p-6">
                    <h2 class="text-base font-extrabold text-stone-950">Rekening Transfer &amp; Kontak WhatsApp Admin</h2>
                    <p class="mt-0.5 text-xs text-stone-500">
                        Ditampilkan otomatis di halaman tagihan pelanggan saat menggunakan mode pembayaran transfer manual.
                    </p>

                    <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-bold text-stone-700">Nama Bank / E-Wallet</label>
                            <input
                                v-model="paymentForm.bank_name"
                                type="text"
                                placeholder="Contoh: BCA / QRIS"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-bold text-stone-700">Nomor Rekening</label>
                            <input
                                v-model="paymentForm.bank_account"
                                type="text"
                                placeholder="Contoh: 1234567890"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 font-mono text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-bold text-stone-700">Atas Nama Pemilik Rekening</label>
                            <input
                                v-model="paymentForm.bank_holder"
                                type="text"
                                placeholder="Contoh: Keluh Kesah Digital"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-bold text-stone-700">Nomor WhatsApp Admin (format 628...)</label>
                            <input
                                v-model="paymentForm.whatsapp_admin"
                                type="text"
                                placeholder="Contoh: 6281234567890"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 font-mono text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-bold text-stone-700">Harga Default Penjualan Door-to-Door (Rp)</label>
                            <input
                                v-model.number="paymentForm.default_door_to_door_price"
                                type="number"
                                min="0"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 font-mono text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-bold text-stone-700">Harga Default Order Marketplace (Rp)</label>
                            <input
                                v-model.number="paymentForm.default_marketplace_price"
                                type="number"
                                min="0"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 font-mono text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end border-t border-stone-100 pt-4">
                        <button
                            type="submit"
                            :disabled="paymentForm.processing"
                            class="inline-flex items-center gap-2 rounded-xl bg-emerald-700 px-5 py-2.5 text-xs font-bold text-white shadow-xs transition hover:bg-emerald-800 disabled:opacity-60"
                        >
                            <Save class="h-4 w-4" />
                            {{ paymentForm.processing ? 'Menyimpan...' : 'Simpan Pengaturan Pembayaran' }}
                        </button>
                    </div>
                </div>
            </form>
        </section>

        <!-- TAB 3: IDENTITAS & KONTEN WEBSITE -->
        <section v-if="activeTab === 'branding'">
            <form @submit.prevent="submitBrandingSettings" class="space-y-6">
                <div class="rounded-2xl border border-stone-200 bg-white p-5 shadow-xs sm:p-6">
                    <h2 class="text-base font-extrabold text-stone-950">Identitas Brand &amp; Teks Halaman Depan</h2>
                    <p class="mt-0.5 text-xs text-stone-500">
                        Sesuaikan judul hero, deskripsi paket, nama brand, dan footer langsung dari sini tanpa edit kode.
                    </p>

                    <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-bold text-stone-700">Nama Brand *</label>
                            <input
                                v-model="brandingForm.brand_name"
                                type="text"
                                required
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-bold text-stone-700">Domain Tampil di Footer</label>
                            <input
                                v-model="brandingForm.domain_display"
                                type="text"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 font-mono text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-bold text-stone-700">Tagline Brand (Judul Tab &amp; Open Graph)</label>
                            <input
                                v-model="brandingForm.brand_tagline"
                                type="text"
                                placeholder="Platform QR Ulasan & Suara Pelanggan"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-bold text-stone-700">Badge Atas Hero</label>
                            <input
                                v-model="brandingForm.hero_badge"
                                type="text"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-bold text-stone-700">Judul Hero (Awal)</label>
                            <input
                                v-model="brandingForm.hero_title"
                                type="text"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="mb-1 block text-xs font-bold text-emerald-800">Teks Highlight Hijau</label>
                                <input
                                    v-model="brandingForm.hero_highlight"
                                    type="text"
                                    class="w-full rounded-xl border border-emerald-300 bg-emerald-50/40 px-3 py-2.5 text-sm font-semibold text-emerald-950 focus:border-emerald-700 focus:outline-none"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-bold text-stone-700">Akhiran Judul</label>
                                <input
                                    v-model="brandingForm.hero_title_suffix"
                                    type="text"
                                    class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2.5 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                                />
                            </div>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-bold text-stone-700">Subjudul Hero</label>
                            <textarea
                                v-model="brandingForm.hero_subtitle"
                                rows="2"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-bold text-stone-700">Judul Seksi Paket Harga</label>
                            <input
                                v-model="brandingForm.pricing_title"
                                type="text"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-bold text-stone-700">Email Kontak (Opsional)</label>
                            <input
                                v-model="brandingForm.contact_email"
                                type="email"
                                placeholder="halo@keluhkesah.my.id"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-bold text-stone-700">Subjudul Seksi Paket Harga</label>
                            <textarea
                                v-model="brandingForm.pricing_subtitle"
                                rows="2"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-bold text-stone-700">Tagline Footer</label>
                            <input
                                v-model="brandingForm.footer_tagline"
                                type="text"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-bold text-stone-700">Alamat Kontak di Footer (Opsional)</label>
                            <input
                                v-model="brandingForm.contact_address"
                                type="text"
                                placeholder="Contoh: Jakarta Selatan, Indonesia"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div class="sm:col-span-2 mt-2 border-t border-stone-100 pt-4">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p class="text-xs font-bold uppercase tracking-wider text-emerald-800">SEO, Open Graph &amp; Sitemap</p>
                                    <p class="text-xs text-stone-500">
                                        Ditampilkan di hasil pencarian Google dan pratinjau share link WhatsApp/sosial media.
                                    </p>
                                </div>
                                <a
                                    href="/sitemap.xml"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-800 transition hover:bg-emerald-100"
                                >
                                    Buka /sitemap.xml
                                </a>
                            </div>

                            <div class="grid gap-4">
                                <div>
                                    <label class="mb-1 block text-xs font-bold text-stone-700">
                                        Meta Description SEO (opsional — kosongkan untuk pakai Subjudul Hero)
                                    </label>
                                    <textarea
                                        v-model="brandingForm.seo_description"
                                        rows="2"
                                        maxlength="320"
                                        placeholder="Kosongkan agar otomatis mengikuti Subjudul Hero (rekomendasi 120–160 karakter)"
                                        class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                                    />
                                </div>

                                <div>
                                    <label class="mb-1 block text-xs font-bold text-stone-700">Kata Kunci SEO (pisahkan dengan koma)</label>
                                    <input
                                        v-model="brandingForm.seo_keywords"
                                        type="text"
                                        maxlength="300"
                                        class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end border-t border-stone-100 pt-4">
                        <button
                            type="submit"
                            :disabled="brandingForm.processing"
                            class="inline-flex items-center gap-2 rounded-xl bg-emerald-700 px-5 py-2.5 text-xs font-bold text-white shadow-xs transition hover:bg-emerald-800 disabled:opacity-60"
                        >
                            <Save class="h-4 w-4" />
                            {{ brandingForm.processing ? 'Menyimpan...' : 'Simpan Konten Website' }}
                        </button>
                    </div>
                </div>
            </form>
        </section>

        <!-- MODAL TAMBAH / EDIT PAKET -->
        <div
            v-if="showPlanModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-stone-950/50 p-4 backdrop-blur-xs"
            @click.self="showPlanModal = false"
        >
            <div class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-stone-200 bg-white p-5 shadow-2xl sm:p-6">
                <div class="flex items-center justify-between border-b border-stone-100 pb-3">
                    <div>
                        <h3 class="text-lg font-extrabold text-stone-950">
                            {{ editingPlan ? `Edit Paket: ${editingPlan.name}` : 'Tambah Paket Harga Baru' }}
                        </h3>
                        <p class="text-xs text-stone-500">
                            Atur harga, jumlah usaha/barcode, jenis layanan (PDF saja atau Akrilik+NFC), dan daftar fitur.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="showPlanModal = false"
                        class="rounded-lg p-1.5 text-stone-400 hover:bg-stone-100 hover:text-stone-700"
                    >
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <form @submit.prevent="submitPlan" class="mt-4 space-y-4">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-bold text-stone-700">Nama Paket *</label>
                            <input
                                v-model="planForm.name"
                                type="text"
                                required
                                placeholder="Contoh: Paket Komplit Akrilik + NFC (3 Usaha)"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                            <p v-if="planForm.errors.name" class="mt-1 text-xs font-medium text-rose-600">{{ planForm.errors.name }}</p>
                        </div>

                        <div v-if="!editingPlan">
                            <label class="mb-1 block text-xs font-bold text-stone-700">Kode Paket (unik, huruf kecil)</label>
                            <input
                                v-model="planForm.code"
                                type="text"
                                placeholder="Otomatis dari nama jika dikosongkan"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 font-mono text-xs text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                            <p v-if="planForm.errors.code" class="mt-1 text-xs font-medium text-rose-600">{{ planForm.errors.code }}</p>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-bold text-stone-700">Label Badge Promo (Opsional)</label>
                            <input
                                v-model="planForm.badge"
                                type="text"
                                placeholder="Contoh: Terlaris • 1 Akrilik + 2 Barcode"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-bold text-stone-700">Harga (Rupiah) *</label>
                            <input
                                v-model.number="planForm.price"
                                type="number"
                                min="0"
                                required
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 font-mono text-sm font-bold text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                            <p v-if="planForm.errors.price" class="mt-1 text-xs font-medium text-rose-600">{{ planForm.errors.price }}</p>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-bold text-stone-700">Total Kuota Usaha / Barcode *</label>
                            <input
                                v-model.number="planForm.quota"
                                type="number"
                                min="1"
                                max="500"
                                required
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 font-mono text-sm font-bold text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                            <p v-if="planForm.errors.quota" class="mt-1 text-xs font-medium text-rose-600">{{ planForm.errors.quota }}</p>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-bold text-stone-700">Jenis Layanan *</label>
                            <select
                                v-model="planForm.fulfillment_type"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            >
                                <option value="digital">Digital PDF Siap Print Saja (Tanpa Akrilik &amp; NFC)</option>
                                <option value="physical_nfc">Stand Akrilik + Chip NFC (Pengiriman Fisik)</option>
                            </select>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-bold text-stone-700">Urutan Tampil</label>
                            <input
                                v-model.number="planForm.sort_order"
                                type="number"
                                min="0"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 font-mono text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div class="sm:col-span-2 rounded-xl border border-emerald-200 bg-emerald-50/70 px-3.5 py-2.5 text-xs text-emerald-950">
                            <span class="font-bold">Pratinjau Hak Pembeli:</span>
                            {{ quotaBreakdownText(planForm.fulfillment_type, planForm.quota) }}
                        </div>

                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-bold text-stone-700">Deskripsi Singkat</label>
                            <textarea
                                v-model="planForm.description"
                                rows="2"
                                placeholder="Jelaskan apa saja yang didapat pelanggan pada paket ini..."
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-bold text-stone-700">
                                Daftar Poin Fitur (tulis 1 poin per baris)
                            </label>
                            <textarea
                                v-model="planForm.features_text"
                                rows="4"
                                placeholder="1× Stand Akrilik + Chip NFC dikirim&#10;Bonus 2× kuota barcode usaha tambahan&#10;File PDF siap print langsung aktif"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-xs leading-relaxed text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-bold text-stone-700">Teks Tombol CTA (Opsional)</label>
                            <input
                                v-model="planForm.cta_label"
                                type="text"
                                placeholder="Contoh: Pesan Paket Komplit"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-sm text-stone-900 focus:border-emerald-700 focus:outline-none"
                            />
                        </div>

                        <div class="flex flex-col justify-center gap-2 pt-2">
                            <label class="flex cursor-pointer items-center gap-2 text-xs font-semibold text-stone-800">
                                <input
                                    v-model="planForm.is_highlighted"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-stone-300 text-emerald-700 focus:ring-emerald-600"
                                />
                                Tandai sebagai Paket Unggulan (Kartu Gelap)
                            </label>
                            <label class="flex cursor-pointer items-center gap-2 text-xs font-semibold text-stone-800">
                                <input
                                    v-model="planForm.is_active"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-stone-300 text-emerald-700 focus:ring-emerald-600"
                                />
                                Tampilkan Paket di Website (Aktif)
                            </label>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 border-t border-stone-100 pt-4">
                        <button
                            type="button"
                            @click="showPlanModal = false"
                            class="rounded-xl border border-stone-200 bg-white px-4 py-2 text-xs font-semibold text-stone-700 hover:bg-stone-50"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="planForm.processing"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-700 px-5 py-2 text-xs font-bold text-white shadow-xs transition hover:bg-emerald-800 disabled:opacity-60"
                        >
                            <Save class="h-4 w-4" />
                            {{ planForm.processing ? 'Menyimpan...' : editingPlan ? 'Simpan Perubahan' : 'Buat Paket' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
