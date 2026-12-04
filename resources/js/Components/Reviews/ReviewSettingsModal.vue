<script setup>
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import GoogleIcon from '@/Components/GoogleIcon.vue';
import {
    X,
    Link2,
    Unlink,
    RefreshCw,
    ExternalLink,
    ChevronDown,
    ChevronUp,
    SlidersHorizontal,
    AlertTriangle,
    Code2,
} from 'lucide-vue-next';

const props = defineProps({
    show: { type: Boolean, default: false },
    business: { type: Object, required: true },
    providerStatus: { type: Object, required: true },
    engineStatus: { type: Object, required: true },
    selectedProvider: { type: String, required: true },
    selectedEngine: { type: String, required: true },
    syncing: { type: Boolean, default: false },
    analyzing: { type: Boolean, default: false },
    disconnecting: { type: Boolean, default: false },
    hasReviews: { type: Boolean, default: false },
});

const emit = defineEmits([
    'close',
    'update:selectedProvider',
    'update:selectedEngine',
    'sync',
    'analyze',
    'disconnect',
]);

const showAdvanced = ref(false);
const showEnvGuide = ref(false);

const engineBadgeText = (engine) => {
    if (engine === 'gemini') return 'AI Gemini';
    if (engine === 'openai') return 'AI OpenAI';
    return 'Analisis Lokal';
};
</script>

<template>
    <div
        v-if="show"
        class="fixed inset-0 z-50 flex items-end justify-center bg-stone-950/50 p-0 backdrop-blur-xs sm:items-center sm:p-4"
        @click.self="emit('close')"
    >
        <div
            class="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-t-2xl border border-stone-200 bg-white p-5 shadow-xl sm:rounded-2xl sm:p-6"
        >
            <!-- Modal Header -->
            <div class="flex items-start justify-between gap-3 border-b border-stone-100 pb-4">
                <div>
                    <h3 class="text-base font-extrabold text-stone-950">Pengaturan Sumber Ulasan</h3>
                    <p class="mt-0.5 text-xs text-stone-500">{{ business.name }} · {{ business.category }}</p>
                </div>
                <button
                    type="button"
                    @click="emit('close')"
                    class="rounded-lg p-1.5 text-stone-400 transition-colors hover:bg-stone-100 hover:text-stone-700"
                    aria-label="Tutup pengaturan"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <div class="mt-5 space-y-5">
                <!-- 1. Google Business Profile Connection -->
                <div
                    class="rounded-2xl border p-4"
                    :class="
                        business.is_gbp_connected
                            ? 'border-emerald-200 bg-emerald-50/50'
                            : 'border-stone-200 bg-stone-50/60'
                    "
                >
                    <div class="flex items-start gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-stone-200 bg-white shadow-2xs">
                            <GoogleIcon class="h-5 w-5" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h4 class="text-sm font-bold text-stone-950">Akun Google Bisnis</h4>
                                <span
                                    v-if="business.is_gbp_connected"
                                    class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-bold text-emerald-800"
                                >
                                    <Link2 class="h-3 w-3" />
                                    Terhubung
                                </span>
                                <span
                                    v-else
                                    class="rounded-full bg-white px-2 py-0.5 text-[11px] font-semibold text-stone-600 ring-1 ring-stone-200"
                                >
                                    Gratis · Semua Ulasan
                                </span>
                            </div>

                            <p v-if="business.is_gbp_connected" class="mt-1 break-words text-xs text-stone-600">
                                Lokasi: <strong class="text-stone-900">{{ business.google_gbp_location_title }}</strong>
                                <span v-if="business.google_oauth_email" class="block text-[11px] text-stone-500">
                                    {{ business.google_oauth_email }}
                                </span>
                            </p>
                            <p v-else class="mt-1 text-xs leading-relaxed text-stone-600">
                                Login dengan akun Gmail pemilik Google Maps usaha ini untuk menarik seluruh ulasan secara otomatis tanpa biaya.
                            </p>

                            <div class="mt-3 flex flex-wrap items-center gap-2">
                                <template v-if="business.is_gbp_connected">
                                    <a
                                        :href="`/businesses/${business.id}/google-business/connect`"
                                        class="inline-flex items-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3 py-1.5 text-xs font-semibold text-stone-700 hover:bg-stone-50"
                                    >
                                        <RefreshCw class="h-3.5 w-3.5" />
                                        Ganti Lokasi
                                    </a>
                                    <button
                                        type="button"
                                        @click="emit('disconnect')"
                                        :disabled="disconnecting"
                                        class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-white px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50 disabled:opacity-50"
                                    >
                                        <Unlink class="h-3.5 w-3.5" />
                                        Putuskan
                                    </button>
                                </template>
                                <a
                                    v-else
                                    :href="`/businesses/${business.id}/google-business/connect`"
                                    class="inline-flex items-center gap-2 rounded-xl bg-emerald-700 px-3.5 py-2 text-xs font-bold text-white shadow-2xs transition-colors hover:bg-emerald-800"
                                >
                                    <GoogleIcon class="h-3.5 w-3.5 rounded-full bg-white p-0.5" />
                                    Hubungkan Google Bisnis
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 2. Quick Business Google Info & External Link -->
                <div class="flex flex-col gap-2.5 rounded-xl border border-stone-200/80 bg-white p-3.5">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span class="font-semibold text-stone-600">Google Place ID</span>
                        <span
                            v-if="business.google_place_id"
                            class="max-w-[240px] truncate rounded-md bg-stone-100 px-2 py-0.5 font-mono text-[11px] text-stone-700"
                        >
                            {{ business.google_place_id }}
                        </span>
                        <Link
                            v-else
                            :href="`/businesses/${business.id}/edit`"
                            class="inline-flex items-center gap-1 font-semibold text-amber-700 hover:underline"
                        >
                            <AlertTriangle class="h-3.5 w-3.5" />
                            Belum diisi · Lengkapi di Profil Usaha
                        </Link>
                    </div>

                    <div
                        v-if="business.resolved_google_review_url"
                        class="border-t border-stone-100 pt-2.5"
                    >
                        <a
                            :href="business.resolved_google_review_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex w-full items-center justify-center gap-1.5 rounded-xl border border-stone-200 px-3 py-2 text-xs font-semibold text-stone-700 transition-colors hover:bg-stone-50"
                        >
                            <GoogleIcon class="h-3.5 w-3.5" />
                            Buka Halaman Google Review Usaha
                            <ExternalLink class="h-3 w-3 text-stone-400" />
                        </a>
                    </div>
                </div>

                <!-- 3. Advanced Settings (Provider, AI Engine, .env Guide) — Collapsed by default -->
                <div class="rounded-xl border border-stone-200/90">
                    <button
                        type="button"
                        @click="showAdvanced = !showAdvanced"
                        class="flex w-full items-center justify-between px-4 py-3 text-left text-xs font-bold text-stone-700 transition-colors hover:bg-stone-50"
                    >
                        <span class="inline-flex items-center gap-2">
                            <SlidersHorizontal class="h-3.5 w-3.5 text-stone-500" />
                            Opsi Lanjutan (Provider Sinkron & Engine AI)
                        </span>
                        <ChevronUp v-if="showAdvanced" class="h-4 w-4 text-stone-400" />
                        <ChevronDown v-else class="h-4 w-4 text-stone-400" />
                    </button>

                    <div v-if="showAdvanced" class="space-y-4 border-t border-stone-100 px-4 py-4">
                        <!-- Sync Provider -->
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-stone-700">
                                Sumber Tarik Ulasan Google
                            </label>
                            <div class="flex flex-col gap-2 sm:flex-row">
                                <div class="relative flex-1">
                                    <select
                                        :value="selectedProvider"
                                        @change="emit('update:selectedProvider', $event.target.value)"
                                        class="h-9 w-full appearance-none rounded-xl border border-stone-200 bg-white pr-8 pl-3 text-xs font-semibold text-stone-700 focus:border-emerald-600 focus:outline-none"
                                    >
                                        <option value="auto">
                                            Otomatis
                                            {{
                                                business.is_gbp_connected
                                                    ? '(Google Bisnis)'
                                                    : providerStatus.recommended_provider === 'serpapi'
                                                      ? '(SerpAPI)'
                                                      : providerStatus.recommended_provider === 'google_places'
                                                        ? '(Google Places)'
                                                        : ''
                                            }}
                                        </option>
                                        <option value="google_business_profile">
                                            Google Bisnis OAuth {{ business.is_gbp_connected ? '✓' : '(Belum terhubung)' }}
                                        </option>
                                        <option value="google_places">
                                            Google Places API {{ providerStatus.google_places_configured ? '✓' : '(Belum aktif)' }}
                                        </option>
                                        <option value="serpapi">
                                            SerpAPI {{ providerStatus.serpapi_configured ? '✓' : '(Belum aktif)' }}
                                        </option>
                                    </select>
                                    <ChevronDown class="pointer-events-none absolute top-1/2 right-2.5 h-3.5 w-3.5 -translate-y-1/2 text-stone-400" />
                                </div>
                                <button
                                    type="button"
                                    @click="emit('sync')"
                                    :disabled="syncing"
                                    class="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 rounded-xl bg-emerald-700 px-3.5 text-xs font-bold text-white hover:bg-emerald-800 disabled:opacity-50"
                                >
                                    <RefreshCw class="h-3.5 w-3.5" :class="syncing ? 'animate-spin' : ''" />
                                    Tarik Sekarang
                                </button>
                            </div>
                        </div>

                        <!-- AI Engine -->
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-stone-700">
                                Mesin Rangkuman Keluh Kesah
                            </label>
                            <div class="flex flex-col gap-2 sm:flex-row">
                                <div class="relative flex-1">
                                    <select
                                        :value="selectedEngine"
                                        @change="emit('update:selectedEngine', $event.target.value)"
                                        class="h-9 w-full appearance-none rounded-xl border border-stone-200 bg-white pr-8 pl-3 text-xs font-semibold text-stone-700 focus:border-emerald-600 focus:outline-none"
                                    >
                                        <option value="auto">
                                            Otomatis ({{ engineBadgeText(engineStatus.active_engine) }})
                                        </option>
                                        <option value="gemini" :disabled="!engineStatus.gemini_configured">
                                            AI Gemini {{ engineStatus.gemini_configured ? '✓' : '(Belum aktif)' }}
                                        </option>
                                        <option value="openai" :disabled="!engineStatus.openai_configured">
                                            AI OpenAI {{ engineStatus.openai_configured ? '✓' : '(Belum aktif)' }}
                                        </option>
                                        <option value="local">Analisis Lokal (Gratis)</option>
                                    </select>
                                    <ChevronDown class="pointer-events-none absolute top-1/2 right-2.5 h-3.5 w-3.5 -translate-y-1/2 text-stone-400" />
                                </div>
                                <button
                                    type="button"
                                    @click="emit('analyze')"
                                    :disabled="analyzing || !hasReviews"
                                    class="inline-flex h-9 shrink-0 items-center justify-center rounded-xl bg-stone-900 px-3.5 text-xs font-bold text-white hover:bg-stone-800 disabled:opacity-40"
                                >
                                    {{ analyzing ? 'Menganalisis...' : 'Analisis Ulang' }}
                                </button>
                            </div>
                        </div>

                        <!-- Status indicators -->
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 rounded-lg bg-stone-50 px-3 py-2 text-[11px] font-medium text-stone-600">
                            <span class="inline-flex items-center gap-1.5">
                                <span
                                    class="h-2 w-2 rounded-full"
                                    :class="providerStatus.google_business_oauth_configured ? 'bg-emerald-500' : 'bg-stone-300'"
                                />
                                GBP OAuth
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span
                                    class="h-2 w-2 rounded-full"
                                    :class="providerStatus.google_places_configured ? 'bg-emerald-500' : 'bg-stone-300'"
                                />
                                Places API
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span
                                    class="h-2 w-2 rounded-full"
                                    :class="providerStatus.serpapi_configured ? 'bg-emerald-500' : 'bg-stone-300'"
                                />
                                SerpAPI
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span
                                    class="h-2 w-2 rounded-full"
                                    :class="
                                        engineStatus.gemini_configured || engineStatus.openai_configured
                                            ? 'bg-emerald-500'
                                            : 'bg-amber-400'
                                    "
                                />
                                {{ engineBadgeText(engineStatus.active_engine) }}
                            </span>
                        </div>

                        <!-- Developer .env cheat sheet (nested toggle) -->
                        <div class="border-t border-stone-100 pt-3">
                            <button
                                type="button"
                                @click="showEnvGuide = !showEnvGuide"
                                class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-stone-500 hover:text-stone-800"
                            >
                                <Code2 class="h-3.5 w-3.5" />
                                {{ showEnvGuide ? 'Sembunyikan Panduan .env (Developer)' : 'Panduan Setup API & OAuth (.env)' }}
                            </button>

                            <div v-if="showEnvGuide" class="mt-2.5 rounded-xl bg-stone-900 p-3.5 text-stone-100">
                                <p class="text-[11px] leading-relaxed text-stone-300">
                                    Diisi 1× di file <code class="rounded bg-stone-800 px-1 text-emerald-300">.env</code>. Redirect URI Google Cloud:
                                    <code class="break-all rounded bg-stone-800 px-1 text-amber-300">{{ providerStatus.google_business_redirect_uri }}</code>
                                </p>
                                <pre class="mt-2.5 overflow-x-auto rounded-lg bg-stone-950 p-3 font-mono text-[10px] leading-relaxed text-emerald-200">GOOGLE_OAUTH_CLIENT_ID=
GOOGLE_OAUTH_CLIENT_SECRET=
GOOGLE_OAUTH_REDIRECT_URI={{ providerStatus.google_business_redirect_uri }}
GOOGLE_PLACES_API_KEY=
SERPAPI_API_KEY=
GEMINI_API_KEY=
OPENAI_API_KEY=</pre>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
