<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    Store,
    MapPin,
    Phone,
    Link2,
    HelpCircle,
    Upload,
    Trash2,
    Star,
    Sparkles,
    ArrowRight,
    Check,
    ExternalLink,
    ChevronDown,
    Search,
    Loader2,
    CheckCircle2,
    AlertCircle,
} from 'lucide-vue-next';
import GoogleIcon from '@/Components/GoogleIcon.vue';

const props = defineProps({
    form: { type: Object, required: true },
    categories: { type: Array, required: true },
    brandColors: { type: Array, required: true },
    isEdit: { type: Boolean, default: false },
    existingBackgroundUrl: { type: String, default: null },
    hasPlacesApi: { type: Boolean, default: false },
    submitLabel: { type: String, default: 'Simpan & Buat QR Code' },
    cancelHref: { type: String, default: '/businesses' },
});

const emit = defineEmits(['submit']);

const googleInputMode = ref(
    props.form.google_review_url && !props.form.google_place_id ? 'url' : 'smart',
);
const showGoogleGuide = ref(false);
const localBackgroundPreview = ref(null);

// Smart Google Maps URL / Name Resolver state
const smartQuery = ref(props.form.google_place_id || props.form.google_review_url || '');
const resolvingGoogle = ref(false);
const resolveError = ref('');
const resolveNotice = ref('');
const placeSuggestions = ref([]);

const previewBackground = computed(() => {
    if (localBackgroundPreview.value) return localBackgroundPreview.value;
    if (props.form.remove_background) return null;
    return props.existingBackgroundUrl;
});

const googleMapsSearchHref = computed(() => {
    const q = (smartQuery.value && !smartQuery.value.startsWith('http') ? smartQuery.value : props.form.name || '').trim();
    return q
        ? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(q)}`
        : 'https://www.google.com/maps';
});

const resolvedGooglePreview = computed(() => {
    if (props.form.google_place_id?.trim()) {
        return `https://search.google.com/local/writereview?placeid=${encodeURIComponent(
            props.form.google_place_id.trim(),
        )}`;
    }

    if (props.form.google_review_url?.trim()) {
        return props.form.google_review_url.trim();
    }

    return null;
});

const isPlainMapsUrl = computed(() => {
    const url = (props.form.google_review_url || '').toLowerCase();
    return (
        googleInputMode.value === 'url' &&
        !props.form.google_place_id &&
        url.includes('google.com/maps') &&
        !url.includes('writereview') &&
        !url.includes('/review')
    );
});

const getCsrfToken = () => {
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta?.content) return meta.content;
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
};

const resolveGoogleInput = async (overrideInput = null) => {
    const input = (overrideInput ?? smartQuery.value ?? '').trim();
    if (!input || resolvingGoogle.value) return;

    resolvingGoogle.value = true;
    resolveError.value = '';
    resolveNotice.value = '';
    placeSuggestions.value = [];

    try {
        const res = await fetch('/google-maps/resolve', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': getCsrfToken(),
                'X-XSRF-TOKEN': getCsrfToken(),
            },
            body: JSON.stringify({ input }),
        });

        const data = await res.json();

        if (!res.ok || !data.ok) {
            resolveError.value = data.message || 'Gagal mendeteksi Place ID dari link tersebut.';
            return;
        }

        if (data.mode === 'suggestions' && Array.isArray(data.suggestions)) {
            placeSuggestions.value = data.suggestions;
            resolveNotice.value = 'Pilih usaha Anda dari daftar Google Maps di bawah:';
            return;
        }

        applyResolvedPlace(data);
    } catch {
        resolveError.value = 'Koneksi terputus saat mendeteksi link Google Maps. Silakan coba lagi.';
    } finally {
        resolvingGoogle.value = false;
    }
};

const applyResolvedPlace = (place) => {
    placeSuggestions.value = [];
    resolveError.value = '';

    if (place.place_id) {
        props.form.google_place_id = place.place_id;
        props.form.google_review_url = '';
        resolveNotice.value = `Berhasil! Google Place ID (${place.place_id}) otomatis terdeteksi.`;
    } else if (place.review_url) {
        props.form.google_place_id = '';
        props.form.google_review_url = place.review_url;
        resolveNotice.value = 'Berhasil! Link langsung Google Review terhubung.';
    }

    if (place.business_name && !props.form.name?.trim()) {
        props.form.name = place.business_name;
    }
    if (place.name && !props.form.name?.trim()) {
        props.form.name = place.name;
    }
    if (place.address && !props.form.address?.trim()) {
        props.form.address = place.address;
    }
    if (place.phone && !props.form.phone?.trim()) {
        props.form.phone = place.phone;
    }
};

const onSmartPaste = (event) => {
    const pasted = event.clipboardData?.getData('text')?.trim();
    if (!pasted) return;
    if (/^(https?:\/\/|maps\.app\.goo\.gl|goo\.gl\/maps|g\.page|ChIJ)/i.test(pasted)) {
        smartQuery.value = pasted;
        setTimeout(() => resolveGoogleInput(pasted), 60);
    }
};

const onBackgroundChange = (event) => {
    const file = event.target.files?.[0];
    if (!file) return;
    props.form.background = file;
    if ('remove_background' in props.form) {
        props.form.remove_background = false;
    }
    localBackgroundPreview.value = URL.createObjectURL(file);
};

const clearBackground = () => {
    props.form.background = null;
    localBackgroundPreview.value = null;
    if ('remove_background' in props.form) {
        props.form.remove_background = true;
    }
};

const switchGoogleMode = (mode) => {
    googleInputMode.value = mode;
};

const handleSubmit = () => {
    if (googleInputMode.value === 'place_id') {
        props.form.google_review_url = '';
    } else if (googleInputMode.value === 'url') {
        props.form.google_place_id = '';
    }
    emit('submit');
};
</script>

<template>
    <form @submit.prevent="handleSubmit" class="grid grid-cols-1 gap-8 lg:grid-cols-12">
        <!-- Left Column: Form Inputs -->
        <div class="space-y-6 lg:col-span-8">
            <!-- Section 1: Informasi Usaha -->
            <section class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-xs sm:p-6">
                <div class="mb-5 flex items-center gap-3">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                        <Store class="h-4 w-4" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-stone-900">Informasi Usaha</h2>
                        <p class="text-xs text-stone-500">Data ini akan tampil pada halaman scan review dan stand QR.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="mb-1.5 block text-sm font-semibold text-stone-800">
                            Nama Usaha <span class="text-rose-500">*</span>
                        </label>
                        <input
                            v-model="form.name"
                            type="text"
                            placeholder="Contoh: Kopi Senja Nusantara"
                            class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                            required
                        />
                        <p v-if="form.errors.name" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.name }}
                        </p>
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-semibold text-stone-800">
                            Kategori Usaha <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <select
                                v-model="form.category"
                                class="w-full appearance-none rounded-xl border border-stone-300 bg-white py-2.5 pr-9 pl-3.5 text-sm text-stone-900 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                            >
                                <option v-for="cat in categories" :key="cat" :value="cat">
                                    {{ cat }}
                                </option>
                            </select>
                            <ChevronDown class="pointer-events-none absolute top-1/2 right-3 h-4 w-4 -translate-y-1/2 text-stone-400" />
                        </div>
                        <p v-if="form.errors.category" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.category }}
                        </p>
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-semibold text-stone-800">
                            WhatsApp / Telepon <span class="text-xs font-normal text-stone-400">(Opsional)</span>
                        </label>
                        <div class="relative">
                            <Phone class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-stone-400" />
                            <input
                                v-model="form.phone"
                                type="text"
                                placeholder="0812-3456-7890"
                                class="w-full rounded-xl border border-stone-300 bg-white py-2.5 pr-3.5 pl-10 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                            />
                        </div>
                        <p v-if="form.errors.phone" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.phone }}
                        </p>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="mb-1.5 block text-sm font-semibold text-stone-800">
                            Alamat Usaha <span class="text-xs font-normal text-stone-400">(Opsional)</span>
                        </label>
                        <div class="relative">
                            <MapPin class="pointer-events-none absolute top-3 left-3.5 h-4 w-4 text-stone-400" />
                            <input
                                v-model="form.address"
                                type="text"
                                placeholder="Jl. Kemang Raya No. 48, Jakarta Selatan"
                                class="w-full rounded-xl border border-stone-300 bg-white py-2.5 pr-3.5 pl-10 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                            />
                        </div>
                        <p v-if="form.errors.address" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.address }}
                        </p>
                    </div>

                    <!-- Custom Slug on Edit -->
                    <div v-if="isEdit" class="sm:col-span-2">
                        <label class="mb-1.5 block text-sm font-semibold text-stone-800">
                            Slug URL QR Code
                        </label>
                        <div class="flex items-center overflow-hidden rounded-xl border border-stone-300 bg-stone-50 focus-within:border-emerald-600 focus-within:ring-2 focus-within:ring-emerald-600/20">
                            <span class="px-3 font-mono text-xs text-stone-500">/r/</span>
                            <input
                                v-model="form.slug"
                                type="text"
                                class="min-w-0 flex-1 border-0 bg-white px-3 py-2.5 font-mono text-sm text-stone-900 focus:outline-none"
                            />
                        </div>
                        <p class="mt-1 text-xs text-stone-500">
                            Perhatian: mengubah slug akan mengubah alamat QR Code baru.
                        </p>
                        <p v-if="form.errors.slug" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.slug }}
                        </p>
                    </div>

                    <!-- Background Image Upload -->
                    <div class="sm:col-span-2">
                        <label class="mb-1.5 block text-sm font-semibold text-stone-800">
                            Background Stand QR <span class="text-xs font-normal text-stone-400">(Opsional, foto tempat / desain poster, maks 4MB)</span>
                        </label>
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:gap-4">
                            <div
                                class="flex h-20 w-16 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-stone-200 bg-stone-50"
                            >
                                <img
                                    v-if="previewBackground"
                                    :src="previewBackground"
                                    alt="Preview Background"
                                    class="h-full w-full object-cover"
                                />
                                <div
                                    v-else
                                    class="flex h-full w-full items-center justify-center text-[10px] font-bold text-white/90"
                                    :style="{ backgroundColor: form.brand_color }"
                                >
                                    2:3
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <label
                                    class="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-xs font-semibold text-stone-700 transition-colors hover:bg-stone-50"
                                >
                                    <Upload class="h-3.5 w-3.5" />
                                    {{ previewBackground ? 'Ganti Gambar Background' : 'Pilih Gambar Background' }}
                                    <input
                                        type="file"
                                        accept="image/*"
                                        class="hidden"
                                        @change="onBackgroundChange"
                                    />
                                </label>
                                <button
                                    v-if="previewBackground"
                                    type="button"
                                    @click="clearBackground"
                                    class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-100"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                    Hapus Background
                                </button>
                            </div>
                        </div>
                        <p class="mt-1.5 text-xs text-stone-500">
                            Bisa juga diunggah atau diubah kapan saja langsung di halaman <strong>QR &amp; Stand</strong>.
                        </p>
                        <p v-if="form.errors.background" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.background }}
                        </p>
                    </div>
                </div>
            </section>

            <!-- Section 2: Koneksi Google Review -->
            <section class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-xs sm:p-6">
                <div class="mb-5 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-3">
                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-stone-200 bg-stone-50">
                            <GoogleIcon class="h-5 w-5" />
                        </div>
                        <div>
                            <h2 class="text-base font-bold text-stone-900">Koneksi Google Business Review</h2>
                            <p class="text-xs text-stone-500">
                                Cukup tempel link Google Maps biasa — sistem otomatis mendeteksi Place ID tanpa ribet.
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="showGoogleGuide = !showGoogleGuide"
                        class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-50"
                    >
                        <HelpCircle class="h-3.5 w-3.5" />
                        {{ showGoogleGuide ? 'Tutup Panduan' : 'Cara Ambil Link (10 Detik)' }}
                    </button>
                </div>

                <!-- Collapsible 10-Second Guide (NO Place ID Finder needed!) -->
                <div
                    v-if="showGoogleGuide"
                    class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 text-xs leading-relaxed text-emerald-950"
                >
                    <p class="mb-2 font-bold">3 Langkah Super Cepat (Tidak Perlu Google Place ID Finder):</p>
                    <ol class="list-decimal space-y-1.5 pl-4">
                        <li>
                            Buka <strong>Google Maps</strong> di HP/Laptop → cari &amp; klik nama usaha Anda.
                        </li>
                        <li>
                            Tekan tombol <strong>Bagikan (Share)</strong> → pilih <strong>Salin Link</strong> (contoh: <code class="rounded bg-white px-1.5 py-0.5 font-mono">https://maps.app.goo.gl/...</code>).
                        </li>
                        <li>
                            <strong>Tempel (Paste)</strong> link tersebut di kotak bawah ini — Keluh Kesah otomatis mengubahnya menjadi <strong>Google Place ID (<code class="font-mono">ChIJ...</code>)</strong> &amp; popup Tulis Ulasan bintang 5!
                        </li>
                    </ol>
                </div>

                <!-- Mode Switcher -->
                <div class="mb-4 grid w-full grid-cols-3 rounded-xl bg-stone-100 p-1 sm:inline-flex sm:w-auto">
                    <button
                        type="button"
                        @click="switchGoogleMode('smart')"
                        class="rounded-lg px-3 py-2 text-center text-xs font-semibold transition-all sm:px-3.5 sm:py-1.5"
                        :class="
                            googleInputMode === 'smart'
                                ? 'bg-white text-stone-900 shadow-xs'
                                : 'text-stone-600 hover:text-stone-900'
                        "
                    >
                        Deteksi Link Maps
                    </button>
                    <button
                        type="button"
                        @click="switchGoogleMode('place_id')"
                        class="rounded-lg px-3 py-2 text-center text-xs font-semibold transition-all sm:px-3.5 sm:py-1.5"
                        :class="
                            googleInputMode === 'place_id'
                                ? 'bg-white text-stone-900 shadow-xs'
                                : 'text-stone-600 hover:text-stone-900'
                        "
                    >
                        Place ID Manual
                    </button>
                    <button
                        type="button"
                        @click="switchGoogleMode('url')"
                        class="rounded-lg px-3 py-2 text-center text-xs font-semibold transition-all sm:px-3.5 sm:py-1.5"
                        :class="
                            googleInputMode === 'url'
                                ? 'bg-white text-stone-900 shadow-xs'
                                : 'text-stone-600 hover:text-stone-900'
                        "
                    >
                        Link g.page
                    </button>
                </div>

                <div class="space-y-4">
                    <!-- Tab 1: Smart Google Maps Link Auto-Detector -->
                    <div v-show="googleInputMode === 'smart'" class="space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <label class="block text-sm font-semibold text-stone-800">
                                {{ hasPlacesApi ? 'Cari Nama Usaha atau Tempel Link Google Maps' : 'Tempel Link "Bagikan" dari Google Maps' }}
                            </label>
                            <a
                                :href="googleMapsSearchHref"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1 rounded-lg border border-stone-200 bg-stone-50 px-2.5 py-1 text-[11px] font-bold text-emerald-800 transition-colors hover:bg-emerald-50"
                            >
                                <MapPin class="h-3 w-3" />
                                Buka Google Maps{{ form.name ? ` ("${form.name.slice(0, 18)}")` : '' }}
                                <ExternalLink class="h-3 w-3" />
                            </a>
                        </div>

                        <div class="flex flex-col gap-2 sm:flex-row">
                            <div class="relative flex-1">
                                <Search class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-stone-400" />
                                <input
                                    v-model="smartQuery"
                                    type="text"
                                    :placeholder="
                                        hasPlacesApi
                                            ? 'Ketik nama usaha atau tempel https://maps.app.goo.gl/...'
                                            : 'Tempel link https://maps.app.goo.gl/... atau google.com/maps/place/...'
                                    "
                                    @paste="onSmartPaste"
                                    @keydown.enter.prevent="resolveGoogleInput()"
                                    class="w-full rounded-xl border border-stone-300 bg-white py-2.5 pr-3.5 pl-10 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                                />
                            </div>
                            <button
                                type="button"
                                :disabled="resolvingGoogle || !smartQuery.trim()"
                                @click="resolveGoogleInput()"
                                class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-xl bg-emerald-700 px-4 py-2.5 text-xs font-bold text-white shadow-xs transition-colors hover:bg-emerald-800 disabled:opacity-50"
                            >
                                <Loader2 v-if="resolvingGoogle" class="h-4 w-4 animate-spin" />
                                <Sparkles v-else class="h-4 w-4" />
                                {{ resolvingGoogle ? 'Mendeteksi...' : 'Deteksi Otomatis' }}
                            </button>
                        </div>

                        <p class="text-xs text-stone-500">
                            Cukup <strong>Paste</strong> link share dari aplikasi Google Maps — otomatis jadi Place ID resmi (<code class="font-mono text-stone-700">ChIJ...</code>) &amp; langsung membuka popup bintang 5!
                        </p>

                        <!-- Feedback: Error -->
                        <div
                            v-if="resolveError"
                            class="flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800"
                        >
                            <AlertCircle class="mt-0.5 h-4 w-4 shrink-0 text-rose-600" />
                            <span>{{ resolveError }}</span>
                        </div>

                        <!-- Feedback: Success -->
                        <div
                            v-if="resolveNotice"
                            class="flex items-start gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-medium text-emerald-900"
                        >
                            <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-emerald-700" />
                            <span>{{ resolveNotice }}</span>
                        </div>

                        <!-- Google Places Suggestions Dropdown (when API key is active) -->
                        <div
                            v-if="placeSuggestions.length > 0"
                            class="divide-y divide-stone-100 overflow-hidden rounded-xl border border-stone-200 bg-white shadow-xs"
                        >
                            <button
                                v-for="item in placeSuggestions"
                                :key="item.place_id"
                                type="button"
                                @click="applyResolvedPlace(item)"
                                class="flex w-full items-start justify-between gap-3 px-3.5 py-3 text-left transition-colors hover:bg-emerald-50/60"
                            >
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-stone-900">{{ item.name }}</div>
                                    <div class="mt-0.5 truncate text-[11px] text-stone-500">{{ item.address }}</div>
                                </div>
                                <span class="shrink-0 rounded-lg bg-emerald-100 px-2 py-1 text-[10px] font-bold text-emerald-900">
                                    Pilih
                                </span>
                            </button>
                        </div>

                        <!-- Detected Place ID Pill -->
                        <div
                            v-if="form.google_place_id"
                            class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-200 bg-emerald-50/50 px-3.5 py-2"
                        >
                            <div class="flex items-center gap-2 text-xs">
                                <CheckCircle2 class="h-4 w-4 text-emerald-700" />
                                <span class="font-semibold text-stone-700">Place ID Terpasang:</span>
                                <code class="rounded bg-white px-2 py-0.5 font-mono text-[11px] font-bold text-emerald-900">
                                    {{ form.google_place_id }}
                                </code>
                            </div>
                            <button
                                type="button"
                                @click="form.google_place_id = ''; smartQuery = ''; resolveNotice = ''"
                                class="text-[11px] font-semibold text-stone-500 hover:text-rose-600"
                            >
                                Ganti
                            </button>
                        </div>

                        <p v-if="form.errors.google_place_id" class="text-xs font-medium text-rose-600">
                            {{ form.errors.google_place_id }}
                        </p>
                    </div>

                    <!-- Tab 2: Manual Google Place ID -->
                    <div v-show="googleInputMode === 'place_id'">
                        <label class="mb-1.5 block text-sm font-semibold text-stone-800">
                            Google Place ID
                        </label>
                        <input
                            v-model="form.google_place_id"
                            type="text"
                            placeholder="Contoh: ChIJN1t_tDeuEmsRUsoyG83frY4"
                            class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 font-mono text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                        />
                        <p class="mt-1.5 text-xs text-stone-500">
                            Otomatis terhubung ke <span class="font-mono break-all text-stone-700">search.google.com/local/writereview?placeid=...</span>
                        </p>
                        <p v-if="form.errors.google_place_id" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.google_place_id }}
                        </p>
                    </div>

                    <!-- Tab 3: Direct g.page Review URL -->
                    <div v-show="googleInputMode === 'url'">
                        <label class="mb-1.5 block text-sm font-semibold text-stone-800">
                            Link Google Review Langsung (g.page)
                        </label>
                        <div class="relative">
                            <Link2 class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-stone-400" />
                            <input
                                v-model="form.google_review_url"
                                type="url"
                                placeholder="https://g.page/r/Cxxxxxxxxxx/review"
                                class="w-full rounded-xl border border-stone-300 bg-white py-2.5 pr-3.5 pl-10 font-mono text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                            />
                        </div>
                        <p
                            v-if="isPlainMapsUrl"
                            class="mt-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900"
                        >
                            Link Google Maps biasa? Pindahkan ke tab <strong>Deteksi Link Maps</strong> di atas agar otomatis diubah ke popup Tulis Ulasan bintang 5!
                        </p>
                        <p v-if="form.errors.google_review_url" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.google_review_url }}
                        </p>
                    </div>

                    <!-- Resolved Target Preview -->
                    <div
                        v-if="resolvedGooglePreview"
                        class="flex items-center justify-between gap-3 rounded-xl border border-stone-200 bg-stone-50 px-3.5 py-2.5"
                    >
                        <div class="min-w-0">
                            <div class="text-[11px] font-semibold tracking-wide text-stone-500 uppercase">
                                Target Tujuan Google Review
                            </div>
                            <div class="truncate font-mono text-xs text-emerald-800">
                                {{ resolvedGooglePreview }}
                            </div>
                        </div>
                        <a
                            :href="resolvedGooglePreview"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex shrink-0 items-center gap-1 rounded-lg border border-stone-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-stone-700 hover:bg-stone-100"
                        >
                            Tes Popup
                            <ExternalLink class="h-3 w-3" />
                        </a>
                    </div>
                </div>
            </section>

            <!-- Section 3: Pengalaman Halaman Scan & Warna Brand -->
            <section class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-xs sm:p-6">
                <div class="mb-5 flex items-center gap-3">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
                        <Sparkles class="h-4 w-4" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-stone-900">Tampilan Halaman Review & Mode Scan</h2>
                        <p class="text-xs text-stone-500">Atur apa yang muncul saat pelanggan memindai QR Code usaha Anda.</p>
                    </div>
                </div>

                <div class="space-y-5">
                    <!-- Redirect Mode -->
                    <div>
                        <label class="mb-2 block text-sm font-semibold text-stone-800">Perilaku Setelah Scan QR</label>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <button
                                type="button"
                                @click="form.redirect_mode = 'landing'"
                                class="flex flex-col items-start rounded-xl border p-4 text-left transition-all"
                                :class="
                                    form.redirect_mode === 'landing'
                                        ? 'border-emerald-600 bg-emerald-50/50 ring-2 ring-emerald-600/15'
                                        : 'border-stone-200 bg-white hover:border-stone-300'
                                "
                            >
                                <div class="mb-1 flex w-full items-center justify-between gap-2">
                                    <span class="text-sm font-bold text-stone-900">Halaman Review Interaktif</span>
                                    <span
                                        class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold uppercase"
                                        :class="
                                            form.redirect_mode === 'landing'
                                                ? 'bg-emerald-700 text-white'
                                                : 'bg-stone-100 text-stone-600'
                                        "
                                    >
                                        Rekomendasi
                                    </span>
                                </div>
                                <p class="text-xs leading-relaxed text-stone-600">
                                    Tampilkan halaman berlogo usaha + rating bintang + tombol langsung tulis ulasan di Google.
                                </p>
                            </button>

                            <button
                                type="button"
                                @click="form.redirect_mode = 'direct'"
                                class="flex flex-col items-start rounded-xl border p-4 text-left transition-all"
                                :class="
                                    form.redirect_mode === 'direct'
                                        ? 'border-emerald-600 bg-emerald-50/50 ring-2 ring-emerald-600/15'
                                        : 'border-stone-200 bg-white hover:border-stone-300'
                                "
                            >
                                <div class="mb-1 flex w-full items-center justify-between gap-2">
                                    <span class="text-sm font-bold text-stone-900">Direct Redirect Google</span>
                                    <span class="shrink-0 rounded-full bg-stone-100 px-2 py-0.5 text-[10px] font-bold text-stone-600 uppercase">
                                        Instan
                                    </span>
                                </div>
                                <p class="text-xs leading-relaxed text-stone-600">
                                    Scan QR langsung melompat otomatis ke halaman Google Review sambil tetap mencatat statistik scan.
                                </p>
                            </button>
                        </div>
                    </div>

                    <!-- Welcome Message -->
                    <div>
                        <label class="mb-1.5 block text-sm font-semibold text-stone-800">
                            Pesan Sambutan Pelanggan
                        </label>
                        <textarea
                            v-model="form.welcome_message"
                            rows="3"
                            placeholder="Terima kasih telah berkunjung! Bagikan pengalaman Anda di Google Review."
                            class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                        />
                    </div>

                    <!-- Brand Color -->
                    <div>
                        <label class="mb-2 block text-sm font-semibold text-stone-800">Warna Aksen Brand</label>
                        <div class="flex flex-wrap items-center gap-2.5">
                            <button
                                v-for="color in brandColors"
                                :key="color.hex"
                                type="button"
                                @click="form.brand_color = color.hex"
                                class="inline-flex items-center gap-2 rounded-xl border px-3 py-2 text-xs font-semibold transition-all"
                                :class="
                                    form.brand_color.toUpperCase() === color.hex.toUpperCase()
                                        ? 'border-stone-900 bg-stone-900 text-white shadow-xs'
                                        : 'border-stone-200 bg-white text-stone-700 hover:border-stone-300'
                                "
                            >
                                <span
                                    class="flex h-4 w-4 items-center justify-center rounded-full border border-white/40"
                                    :style="{ backgroundColor: color.hex }"
                                >
                                    <Check
                                        v-if="form.brand_color.toUpperCase() === color.hex.toUpperCase()"
                                        class="h-2.5 w-2.5 text-white"
                                    />
                                </span>
                                {{ color.label }}
                            </button>

                            <label class="inline-flex items-center gap-2 rounded-xl border border-stone-200 bg-white px-2.5 py-1.5 text-xs font-medium text-stone-600">
                                <input
                                    v-model="form.brand_color"
                                    type="color"
                                    class="h-5 w-5 cursor-pointer rounded border-0 bg-transparent p-0"
                                />
                                <span class="font-mono uppercase">{{ form.brand_color }}</span>
                            </label>
                        </div>
                    </div>

                    <!-- Active Status Toggle -->
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-stone-200 bg-stone-50/70 px-4 py-3">
                        <div>
                            <div class="text-sm font-semibold text-stone-900">Aktifkan QR Code</div>
                            <div class="text-xs text-stone-500">Jika dimatikan, pelanggan yang scan QR akan melihat info bahwa halaman nonaktif.</div>
                        </div>
                        <button
                            type="button"
                            role="switch"
                            :aria-checked="form.is_active"
                            @click="form.is_active = !form.is_active"
                            class="relative inline-flex h-6 w-11 shrink-0 rounded-full transition-colors"
                            :class="form.is_active ? 'bg-emerald-600' : 'bg-stone-300'"
                        >
                            <span
                                class="inline-block h-5 w-5 translate-y-0.5 rounded-full bg-white shadow-sm transition-transform"
                                :class="form.is_active ? 'translate-x-5.5' : 'translate-x-0.5'"
                            />
                        </button>
                    </div>
                </div>
            </section>

            <!-- Submit Bar -->
            <div class="flex flex-col-reverse gap-2.5 pt-1 sm:flex-row sm:items-center sm:justify-end sm:gap-3">
                <Link
                    :href="cancelHref"
                    class="inline-flex items-center justify-center rounded-xl border border-stone-300 bg-white px-4 py-2.5 text-sm font-semibold text-stone-700 hover:bg-stone-50"
                >
                    Batal
                </Link>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-emerald-800 disabled:opacity-60"
                >
                    <span>{{ form.processing ? 'Menyimpan...' : submitLabel }}</span>
                    <ArrowRight class="h-4 w-4" />
                </button>
            </div>
        </div>

        <!-- Right Column: Live Mobile Scan Preview -->
        <aside class="lg:col-span-4">
            <div class="lg:sticky lg:top-24">
                <div class="mb-3 flex items-center justify-between">
                    <span class="text-xs font-bold tracking-wider text-stone-500 uppercase">
                        Pratinjau Layar HP Pelanggan
                    </span>
                    <span class="rounded-full bg-stone-200/70 px-2.5 py-0.5 text-[11px] font-semibold text-stone-700">
                        {{ form.redirect_mode === 'direct' ? 'Direct Redirect' : 'Interaktif' }}
                    </span>
                </div>

                <div class="mx-auto max-w-[300px] overflow-hidden rounded-[2rem] border-[6px] border-stone-900 bg-white shadow-xl">
                    <!-- Custom Background Header Banner OR Top Brand Accent -->
                    <div v-if="previewBackground" class="relative h-24 w-full overflow-hidden">
                        <img :src="previewBackground" alt="Background" class="h-full w-full object-cover" />
                        <div class="absolute inset-0 bg-gradient-to-t from-black/50 to-transparent" />
                    </div>
                    <div v-else class="h-2.5 w-full" :style="{ backgroundColor: form.brand_color }" />

                    <div class="p-5 text-center">
                        <span class="inline-block rounded-full bg-stone-100 px-2.5 py-0.5 text-[10px] font-semibold text-stone-600">
                            {{ form.category }}
                        </span>
                        <h3 class="mt-2 text-base font-extrabold text-stone-900">
                            {{ form.name || 'Nama Usaha Anda' }}
                        </h3>
                        <p v-if="form.address" class="mt-0.5 text-[11px] text-stone-500 line-clamp-1">
                            {{ form.address }}
                        </p>

                        <p class="mt-3 text-xs leading-relaxed text-stone-600">
                            {{ form.welcome_message || 'Terima kasih telah berkunjung! Bagikan pengalaman Anda di Google Review.' }}
                        </p>

                        <!-- Mock Stars -->
                        <div class="my-4 rounded-xl border border-stone-100 bg-stone-50 px-3 py-3">
                            <p class="mb-2 text-[11px] font-semibold text-stone-700">
                                Bagaimana pengalaman Anda?
                            </p>
                            <div class="flex items-center justify-center gap-1.5">
                                <Star
                                    v-for="i in 5"
                                    :key="i"
                                    class="h-6 w-6 fill-amber-400 text-amber-400"
                                />
                            </div>
                        </div>

                        <!-- Mock Google CTA -->
                        <div
                            class="flex w-full items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-xs font-bold text-white shadow-xs"
                            :style="{ backgroundColor: form.brand_color }"
                        >
                            <span class="flex h-5 w-5 items-center justify-center rounded-full bg-white">
                                <GoogleIcon class="h-3.5 w-3.5" />
                            </span>
                            Tulis Review di Google
                        </div>

                        <p v-if="form.redirect_mode === 'direct'" class="mt-3 rounded-lg bg-amber-50 px-2.5 py-2 text-[10px] font-medium text-amber-900">
                            Mode Direct aktif: scan QR akan langsung diarahkan ke Google Review tanpa berhenti di halaman ini.
                        </p>
                    </div>
                </div>
            </div>
        </aside>
    </form>
</template>
