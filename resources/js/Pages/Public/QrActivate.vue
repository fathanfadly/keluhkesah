<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    QrCode,
    ShieldCheck,
    Store,
    User,
    MapPin,
    KeyRound,
    Sparkles,
    ChevronDown,
    ChevronUp,
    SlidersHorizontal,
} from 'lucide-vue-next';

const props = defineProps({
    card: { type: Object, required: true },
    isStaff: { type: Boolean, default: false },
    requirePin: { type: Boolean, default: false },
    categories: { type: Array, default: () => [] },
    brandColors: { type: Array, default: () => [] },
    defaultPrice: { type: Number, default: 99000 },
});

const showAdvanced = ref(false);

const form = useForm({
    activation_pin: '',
    business_name: '',
    category: props.categories?.[0] || 'Cafe & Restoran',
    google_review_url: '',
    google_place_id: '',
    address: '',
    customer_name: '',
    customer_phone: '',
    customer_email: '',
    brand_color: props.brandColors?.[0]?.hex || '#0F766E',
    redirect_mode: 'landing',
    amount: props.defaultPrice,
    payment_method: 'cash',
});

const submit = () => {
    form.post(`/activate/${props.card.code}`);
};
</script>

<template>
    <Head :title="`Aktivasi Barcode QR ${card.code}`" />

    <div class="min-h-screen bg-[#FAFAF8] px-4 py-6 sm:py-10">
        <div class="mx-auto w-full max-w-lg">
            <!-- Compact Brand Header -->
            <div class="mb-5 flex flex-col items-center text-center">
                <Link href="/" class="inline-flex items-center gap-2">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-700 text-white shadow-xs">
                        <QrCode class="h-5 w-5" />
                    </div>
                    <span class="text-lg font-extrabold tracking-tight text-stone-950">Keluh Kesah</span>
                </Link>

                <div class="mt-3 inline-flex items-center gap-2 rounded-full bg-stone-900 px-3.5 py-1 font-mono text-xs font-bold text-white">
                    <span class="h-2 w-2 rounded-full bg-emerald-400" />
                    <span>Barcode QR: {{ card.code }}</span>
                </div>

                <h1 class="mt-3 text-2xl font-extrabold tracking-tight text-stone-950">
                    Aktivasi Stand QR Usaha
                </h1>
                <p class="mt-1 max-w-sm text-xs leading-relaxed text-stone-600 sm:text-sm">
                    Isi data singkat di bawah. Begitu disimpan, barcode QR ini langsung aktif mengarah ke Google Review usaha Anda.
                </p>
            </div>

            <!-- Staff Mode Info -->
            <div
                v-if="isStaff"
                class="mb-4 flex items-center gap-2 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs font-semibold text-emerald-900"
            >
                <ShieldCheck class="h-4 w-4 shrink-0 text-emerald-700" />
                <span>Mode Tim Sales / Admin aktif — langsung catat transaksi di bawah.</span>
            </div>

            <form
                @submit.prevent="submit"
                class="space-y-5 rounded-2xl border border-stone-200/90 bg-white p-5 shadow-sm sm:p-6"
            >
                <!-- Optional PIN (Only shown if SALES_REQUIRE_ACTIVATION_PIN=true) -->
                <div v-if="requirePin" class="rounded-xl border border-amber-200 bg-amber-50/70 p-4">
                    <label class="mb-1.5 flex items-center gap-1.5 text-xs font-extrabold tracking-wide text-amber-950 uppercase">
                        <KeyRound class="h-3.5 w-3.5 shrink-0 text-amber-700" />
                        <span>6 Digit PIN Aktivasi *</span>
                    </label>
                    <input
                        v-model="form.activation_pin"
                        type="text"
                        inputmode="numeric"
                        maxlength="8"
                        placeholder="Contoh: 482910"
                        class="h-11 w-full rounded-xl border border-amber-300 bg-white px-3.5 text-center font-mono text-lg font-extrabold tracking-widest text-stone-950 focus:border-emerald-600 focus:outline-none"
                        required
                    />
                    <p v-if="form.errors.activation_pin" class="mt-1.5 text-xs font-semibold text-rose-600">
                        {{ form.errors.activation_pin }}
                    </p>
                </div>

                <!-- Step 1: Core Business Info (Fast & Simple) -->
                <div class="space-y-3.5">
                    <div class="flex items-center gap-2 text-xs font-extrabold tracking-wider text-stone-500 uppercase">
                        <Store class="h-3.5 w-3.5 shrink-0 text-emerald-700" />
                        <span>1. Data Usaha</span>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-stone-800">Nama Usaha / Toko *</label>
                        <input
                            v-model="form.business_name"
                            type="text"
                            placeholder="Contoh: Kopi Senja Kemang"
                            class="h-11 w-full rounded-xl border border-stone-300 bg-white px-3.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                            required
                        />
                        <p v-if="form.errors.business_name" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.business_name }}
                        </p>
                    </div>

                    <div>
                        <label class="mb-1 flex items-center gap-1.5 text-xs font-semibold text-stone-800">
                            <MapPin class="h-3.5 w-3.5 shrink-0 text-emerald-700" />
                            <span>Link Google Maps Usaha *</span>
                        </label>
                        <input
                            v-model="form.google_review_url"
                            type="url"
                            placeholder="https://maps.app.goo.gl/... atau https://g.page/r/..."
                            class="h-11 w-full rounded-xl border border-stone-300 bg-white px-3.5 font-mono text-xs text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                        />
                        <p class="mt-1 text-[11px] text-stone-500">
                            Buka lokasi usaha di Google Maps → klik <strong>Bagikan (Share)</strong> → tempel link di sini.
                        </p>
                        <p v-if="form.errors.google_review_url" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.google_review_url }}
                        </p>
                    </div>
                </div>

                <!-- Step 2: Owner Contact -->
                <div class="space-y-3.5 border-t border-stone-100 pt-4">
                    <div class="flex items-center gap-2 text-xs font-extrabold tracking-wider text-stone-500 uppercase">
                        <User class="h-3.5 w-3.5 shrink-0 text-emerald-700" />
                        <span>2. Pemilik Usaha (Untuk Akses Dashboard)</span>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-stone-800">Nama Pemilik / PIC *</label>
                            <input
                                v-model="form.customer_name"
                                type="text"
                                placeholder="Contoh: Ibu Sari"
                                class="h-11 w-full rounded-xl border border-stone-300 bg-white px-3.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                                required
                            />
                            <p v-if="form.errors.customer_name" class="mt-1 text-xs font-medium text-rose-600">
                                {{ form.errors.customer_name }}
                            </p>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-stone-800">No. WhatsApp</label>
                            <input
                                v-model="form.customer_phone"
                                type="tel"
                                placeholder="081234567890"
                                class="h-11 w-full rounded-xl border border-stone-300 bg-white px-3.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                            />
                        </div>
                    </div>
                </div>

                <!-- Collapsible Extra Options (Keeps screen light & fast!) -->
                <div class="rounded-xl border border-stone-200/80 bg-stone-50/50">
                    <button
                        type="button"
                        @click="showAdvanced = !showAdvanced"
                        class="flex w-full items-center justify-between px-3.5 py-2.5 text-left text-xs font-semibold text-stone-600 hover:text-stone-900"
                    >
                        <span class="inline-flex items-center gap-1.5">
                            <SlidersHorizontal class="h-3.5 w-3.5 text-stone-400" />
                            Opsi Tambahan (Kategori, Email, Mode Scan, Place ID)
                        </span>
                        <ChevronUp v-if="showAdvanced" class="h-4 w-4 text-stone-400" />
                        <ChevronDown v-else class="h-4 w-4 text-stone-400" />
                    </button>

                    <div v-if="showAdvanced" class="space-y-3 border-t border-stone-200/70 p-3.5">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold text-stone-700">Kategori</label>
                                <div class="relative">
                                    <select
                                        v-model="form.category"
                                        class="h-10 w-full appearance-none rounded-xl border border-stone-200 bg-white pr-8 pl-3 text-xs font-medium text-stone-900 focus:border-emerald-600 focus:outline-none"
                                    >
                                        <option v-for="cat in categories" :key="cat" :value="cat">
                                            {{ cat }}
                                        </option>
                                    </select>
                                    <ChevronDown class="pointer-events-none absolute top-1/2 right-2.5 h-3.5 w-3.5 -translate-y-1/2 text-stone-400" />
                                </div>
                            </div>

                            <div>
                                <label class="mb-1 block text-[11px] font-semibold text-stone-700">Mode Saat Di-Scan</label>
                                <div class="relative">
                                    <select
                                        v-model="form.redirect_mode"
                                        class="h-10 w-full appearance-none rounded-xl border border-stone-200 bg-white pr-8 pl-3 text-xs font-medium text-stone-900 focus:border-emerald-600 focus:outline-none"
                                    >
                                        <option value="landing">Filter Bintang (Rekomendasi)</option>
                                        <option value="direct">Langsung ke Google Maps</option>
                                    </select>
                                    <ChevronDown class="pointer-events-none absolute top-1/2 right-2.5 h-3.5 w-3.5 -translate-y-1/2 text-stone-400" />
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold text-stone-700">Email Pemilik (Opsional)</label>
                                <input
                                    v-model="form.customer_email"
                                    type="email"
                                    placeholder="pemilik@gmail.com"
                                    class="h-10 w-full rounded-xl border border-stone-200 bg-white px-3 text-xs text-stone-900 focus:border-emerald-600 focus:outline-none"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold text-stone-700">Google Place ID (Opsional)</label>
                                <input
                                    v-model="form.google_place_id"
                                    type="text"
                                    placeholder="ChIJ..."
                                    class="h-10 w-full rounded-xl border border-stone-200 bg-white px-3 font-mono text-xs text-stone-800 focus:border-emerald-600 focus:outline-none"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Staff-Only Deal Recording -->
                <div v-if="isStaff" class="space-y-2.5 rounded-xl border border-stone-200 bg-stone-50 p-3.5">
                    <div class="text-xs font-extrabold text-stone-800">Catat Transaksi Lapangan (Khusus Sales)</div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="mb-1 block text-[11px] font-semibold text-stone-600">Harga Deal (Rp)</label>
                            <input
                                v-model.number="form.amount"
                                type="number"
                                min="0"
                                step="1000"
                                class="h-10 w-full rounded-xl border border-stone-300 bg-white px-3 font-mono text-xs font-bold text-stone-900 tabular-nums focus:border-emerald-600 focus:outline-none"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-[11px] font-semibold text-stone-600">Metode Bayar</label>
                            <div class="relative">
                                <select
                                    v-model="form.payment_method"
                                    class="h-10 w-full appearance-none rounded-xl border border-stone-300 bg-white pr-8 pl-3 text-xs font-semibold text-stone-900 focus:border-emerald-600 focus:outline-none"
                                >
                                    <option value="cash">Tunai / Cash</option>
                                    <option value="qris_offline">QRIS Toko</option>
                                    <option value="bank_transfer">Transfer Bank</option>
                                    <option value="complimentary">Sampel / Gratis</option>
                                </select>
                                <ChevronDown class="pointer-events-none absolute top-1/2 right-2.5 h-3.5 w-3.5 -translate-y-1/2 text-stone-400" />
                            </div>
                        </div>
                    </div>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 text-sm font-extrabold text-white shadow-sm transition hover:bg-emerald-800 disabled:opacity-60"
                >
                    <Sparkles class="h-4 w-4 shrink-0" />
                    <span>{{ form.processing ? 'Mengaktifkan Barcode QR...' : 'Aktifkan Barcode QR Sekarang' }}</span>
                </button>
            </form>
        </div>
    </div>
</template>
