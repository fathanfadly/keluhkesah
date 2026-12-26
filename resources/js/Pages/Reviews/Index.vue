<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import GoogleIcon from '@/Components/GoogleIcon.vue';
import ReviewSettingsModal from '@/Components/Reviews/ReviewSettingsModal.vue';
import ReviewImportModal from '@/Components/Reviews/ReviewImportModal.vue';
import {
    Star,
    RefreshCw,
    Sparkles,
    AlertTriangle,
    ThumbsUp,
    CheckCircle2,
    Upload,
    Search,
    Trash2,
    Settings2,
    ChevronDown,
    ChevronUp,
    MessageSquareText,
    Plus,
    Quote,
    MapPin,
    ArrowRight,
    BarChart3,
    ChevronLeft,
    ChevronRight,
    X,
} from 'lucide-vue-next';

const props = defineProps({
    businesses: { type: Array, required: true },
    selectedBusinessId: { type: Number, default: null },
    pendingLocations: { type: Array, default: () => [] },
    stats: { type: Object, required: true },
    ratingDistribution: { type: Object, required: true },
    latestInsight: { type: Object, default: null },
    reviews: { type: Object, required: true },
    filters: {
        type: Object,
        default: () => ({ tab: 'summary', quick: 'all', star: 'all', source: 'all', q: '' }),
    },
    providerStatus: { type: Object, required: true },
    engineStatus: { type: Object, required: true },
});

const selectedBusiness = computed(
    () => props.businesses.find((b) => b.id === props.selectedBusinessId) || props.businesses[0] || null,
);

// Primary workspace tab: 'summary' | 'list'
const activeTab = ref(props.filters?.tab === 'list' ? 'list' : 'summary');

// Modals
const showSettingsModal = ref(false);
const showImportModal = ref(false);

// Sync & AI state (provider & engine live inside Settings modal)
const selectedProvider = ref('auto');
const selectedEngine = ref('auto');
const syncing = ref(false);
const analyzing = ref(false);
const bindingLocationKey = ref(null);
const disconnecting = ref(false);

const isSyncQueuedOrRunning = computed(() =>
    ['queued', 'running'].includes(selectedBusiness.value?.google_sync_status || 'idle'),
);
const isAnalysisQueuedOrRunning = computed(() =>
    ['queued', 'running'].includes(selectedBusiness.value?.ai_analysis_status || 'idle'),
);
const isBackgroundJobRunning = computed(
    () => isSyncQueuedOrRunning.value || isAnalysisQueuedOrRunning.value,
);

let statusPollTimer = null;

const stopStatusPolling = () => {
    if (statusPollTimer) {
        clearInterval(statusPollTimer);
        statusPollTimer = null;
    }
};

const pollBackgroundJobStatus = async () => {
    if (!selectedBusiness.value) {
        stopStatusPolling();
        return;
    }

    try {
        const res = await fetch(`/businesses/${selectedBusiness.value.id}/reviews/status`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });

        if (!res.ok) return;
        const data = await res.json();
        const stillSyncing = ['queued', 'running'].includes(data.google_sync_status);
        const stillAnalyzing = ['queued', 'running'].includes(data.ai_analysis_status);

        if (!stillSyncing && !stillAnalyzing) {
            stopStatusPolling();
            router.reload({ preserveScroll: true });
        }
    } catch {
        // Retry on next interval
    }
};

const startStatusPollingIfNeeded = () => {
    stopStatusPolling();
    if (isBackgroundJobRunning.value) {
        statusPollTimer = setInterval(pollBackgroundJobStatus, 3000);
    }
};

onMounted(() => {
    startStatusPollingIfNeeded();
});

onBeforeUnmount(() => {
    stopStatusPolling();
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
    }
});

watch(
    () => [
        selectedBusiness.value?.id,
        selectedBusiness.value?.google_sync_status,
        selectedBusiness.value?.ai_analysis_status,
    ],
    () => {
        startStatusPollingIfNeeded();
    },
);

// Progressive disclosure states for Summary tab
const showAllComplaints = ref(false);
const showAllRecommendations = ref(false);
const expandedComplaintQuotes = ref({});

// Server-driven filter & pagination states for Review List tab
const quickFilter = ref(props.filters?.quick || 'all'); // all | complaints | positive
const starFilter = ref(props.filters?.star || 'all'); // all | 5 | 4 | 3 | 2 | 1
const sourceFilter = ref(props.filters?.source || 'all'); // all | google | internal
const searchQuery = ref(props.filters?.q || '');
const showDistribution = ref(false);
const expandedComments = ref({});
let searchDebounceTimer = null;

watch(
    () => props.filters,
    (next) => {
        if (!next) return;
        quickFilter.value = next.quick || 'all';
        starFilter.value = next.star || 'all';
        sourceFilter.value = next.source || 'all';
        searchQuery.value = next.q || '';
        if (next.tab === 'list') {
            activeTab.value = 'list';
        }
    },
);

const applyServerFilters = (overrides = {}) => {
    if (!selectedBusiness.value) return;
    const params = {
        business: selectedBusiness.value.id,
        tab: overrides.tab ?? 'list',
        quick: overrides.quick ?? quickFilter.value,
        star: overrides.star ?? starFilter.value,
        source: overrides.source ?? sourceFilter.value,
        q: (overrides.q ?? searchQuery.value).trim() || undefined,
    };

    if (params.quick === 'all') delete params.quick;
    if (params.star === 'all') delete params.star;
    if (params.source === 'all') delete params.source;

    router.get('/reviews', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const handleSearchInput = () => {
    if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
    searchDebounceTimer = setTimeout(() => {
        applyServerFilters();
    }, 350);
};

const clearSearch = () => {
    searchQuery.value = '';
    applyServerFilters({ q: '' });
};

const hasSyncProviderReady = computed(() => {
    if (!selectedBusiness.value) return false;
    return (
        selectedBusiness.value.is_gbp_connected ||
        props.providerStatus.google_places_configured ||
        props.providerStatus.serpapi_configured
    );
});

const connectionStatusText = computed(() => {
    if (!selectedBusiness.value) return '';
    if (selectedBusiness.value.is_gbp_connected) {
        return selectedBusiness.value.google_last_synced_human
            ? `Google terhubung · Sinkron ${selectedBusiness.value.google_last_synced_human}`
            : 'Google Bisnis terhubung';
    }
    if (selectedBusiness.value.google_last_synced_human) {
        return `Sinkron ${selectedBusiness.value.google_last_synced_human}`;
    }
    return 'Belum terhubung ke Google';
});

const switchBusiness = (event) => {
    const id = event.target.value;
    router.get('/reviews', { business: id }, { preserveScroll: true });
};

const syncGoogleReviews = () => {
    if (!selectedBusiness.value || syncing.value) return;
    syncing.value = true;
    router.post(
        `/businesses/${selectedBusiness.value.id}/reviews/sync`,
        {
            provider: selectedProvider.value,
            auto_analyze: true,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                syncing.value = false;
            },
        },
    );
};

const selectGbpLocation = (loc) => {
    if (!selectedBusiness.value || bindingLocationKey.value) return;
    bindingLocationKey.value = `${loc.account_name}:${loc.location_name}`;
    router.post(
        `/businesses/${selectedBusiness.value.id}/google-business/location`,
        {
            account_name: loc.account_name,
            location_name: loc.location_name,
            title: loc.title,
            place_id: loc.place_id,
            new_review_uri: loc.new_review_uri,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                bindingLocationKey.value = null;
            },
        },
    );
};

const disconnectGoogleBusiness = () => {
    if (!selectedBusiness.value || disconnecting.value) return;
    if (!window.confirm(`Putuskan koneksi Google Business Profile dari "${selectedBusiness.value.name}"?`)) {
        return;
    }
    disconnecting.value = true;
    router.delete(`/businesses/${selectedBusiness.value.id}/google-business/disconnect`, {
        preserveScroll: true,
        onFinish: () => {
            disconnecting.value = false;
            showSettingsModal.value = false;
        },
    });
};

const runAnalysis = () => {
    if (!selectedBusiness.value || analyzing.value) return;
    analyzing.value = true;
    router.post(
        `/businesses/${selectedBusiness.value.id}/reviews/analyze`,
        {
            engine: selectedEngine.value,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                analyzing.value = false;
            },
        },
    );
};

const deleteReview = (review) => {
    if (!selectedBusiness.value || !review.can_delete) return;
    if (!window.confirm(`Hapus ulasan dari "${review.author_name}"?`)) return;
    router.delete(`/businesses/${selectedBusiness.value.id}/reviews/${review.raw_id}`, {
        preserveScroll: true,
    });
};

const jumpToComplaints = () => {
    quickFilter.value = 'complaints';
    starFilter.value = 'all';
    activeTab.value = 'list';
    applyServerFilters({ tab: 'list', quick: 'complaints', star: 'all' });
};

const selectQuickFilter = (val) => {
    quickFilter.value = val;
    starFilter.value = 'all';
    applyServerFilters({ quick: val, star: 'all' });
};

const selectStarFromChart = (star) => {
    const str = String(star);
    if (starFilter.value === str) {
        starFilter.value = 'all';
        applyServerFilters({ star: 'all' });
    } else {
        starFilter.value = str;
        quickFilter.value = 'all';
        applyServerFilters({ star: str, quick: 'all' });
    }
};

const onStarSelectChange = () => {
    quickFilter.value = 'all';
    applyServerFilters({ quick: 'all', star: starFilter.value });
};

const onSourceSelectChange = () => {
    applyServerFilters({ source: sourceFilter.value });
};

const resetFilters = () => {
    quickFilter.value = 'all';
    starFilter.value = 'all';
    sourceFilter.value = 'all';
    searchQuery.value = '';
    applyServerFilters({ quick: 'all', star: 'all', source: 'all', q: '' });
};

const hasActiveFilter = computed(
    () =>
        quickFilter.value !== 'all' ||
        starFilter.value !== 'all' ||
        sourceFilter.value !== 'all' ||
        searchQuery.value.trim() !== '',
);

const positiveCount = computed(() => props.stats.sentiment?.positive || 0);
const reviewItems = computed(() => props.reviews?.data || []);
const totalFilteredReviews = computed(() => Number(props.reviews?.total || 0));

const goToReviewsPage = (url) => {
    if (!url) return;
    router.get(url, {}, { preserveState: true, preserveScroll: true });
};

const visibleComplaints = computed(() => {
    const list = props.latestInsight?.top_complaints || [];
    return showAllComplaints.value ? list : list.slice(0, 3);
});

const hiddenComplaintsCount = computed(() =>
    Math.max(0, (props.latestInsight?.top_complaints?.length || 0) - 3),
);

const visibleRecommendations = computed(() => {
    const list = props.latestInsight?.action_recommendations || [];
    return showAllRecommendations.value ? list : list.slice(0, 3);
});

const hiddenRecommendationsCount = computed(() =>
    Math.max(0, (props.latestInsight?.action_recommendations?.length || 0) - 3),
);

const toggleComplaintQuote = (idx) => {
    expandedComplaintQuotes.value[idx] = !expandedComplaintQuotes.value[idx];
};

const toggleCommentExpand = (id) => {
    expandedComments.value[id] = !expandedComments.value[id];
};

const isLongComment = (text) => typeof text === 'string' && text.length > 220;

const sentimentTotal = computed(() => {
    const s = props.stats.sentiment || { positive: 0, neutral: 0, negative: 0 };
    return s.positive + s.neutral + s.negative;
});

const sentimentPct = (key) => {
    if (sentimentTotal.value === 0) return 0;
    return Math.round(((props.stats.sentiment?.[key] || 0) / sentimentTotal.value) * 100);
};

const starBarPct = (star) => {
    if (props.stats.total_stored_reviews === 0) return 0;
    return Math.round(((props.ratingDistribution[star] || 0) / props.stats.total_stored_reviews) * 100);
};

const severityBadgeClass = (severity) => {
    if (severity === 'tinggi') return 'bg-rose-50 text-rose-700 ring-rose-200';
    if (severity === 'sedang') return 'bg-amber-50 text-amber-800 ring-amber-200';
    return 'bg-stone-100 text-stone-700 ring-stone-200';
};

const severityLabel = (severity) => {
    if (severity === 'tinggi') return 'Penting';
    if (severity === 'sedang') return 'Sedang';
    return 'Pantau';
};

const priorityBadgeClass = (priority) => {
    if (priority === 'segera') return 'bg-rose-50 text-rose-700 border-rose-200';
    if (priority === 'minggu_ini') return 'bg-amber-50 text-amber-800 border-amber-200';
    return 'bg-emerald-50 text-emerald-700 border-emerald-200';
};

const priorityLabel = (priority) => {
    if (priority === 'segera') return 'Segera';
    if (priority === 'minggu_ini') return 'Minggu Ini';
    return 'Bertahap';
};
</script>

<template>
    <Head title="Ulasan & Keluh Kesah" />

    <AppLayout>
        <!-- Empty state when user has no businesses yet -->
        <div
            v-if="!selectedBusiness"
            class="rounded-2xl border border-dashed border-stone-300 bg-white py-16 text-center shadow-xs"
        >
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-700">
                <MessageSquareText class="h-7 w-7" />
            </div>
            <h1 class="mt-4 text-lg font-extrabold text-stone-950">Belum Ada Usaha Terdaftar</h1>
            <p class="mx-auto mt-1.5 max-w-sm text-sm text-stone-500">
                Daftarkan usaha Anda terlebih dahulu untuk mulai memantau ulasan dan merangkum keluhan pelanggan.
            </p>
            <Link
                href="/businesses/create"
                class="mt-6 inline-flex items-center gap-2 rounded-xl bg-emerald-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800"
            >
                <Plus class="h-4 w-4" />
                Daftarkan Usaha Pertama
            </Link>
        </div>

        <template v-else>
            <!-- 1. Clean Top Header -->
            <header class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <h1 class="text-2xl font-extrabold tracking-tight text-stone-950 sm:text-[28px]">
                        Ulasan & Keluh Kesah
                    </h1>

                    <!-- Business selector / identity + simple status pill -->
                    <div class="mt-2 flex flex-wrap items-center gap-2.5">
                        <div v-if="businesses.length > 1" class="relative">
                            <select
                                :value="selectedBusiness.id"
                                @change="switchBusiness"
                                aria-label="Pilih Usaha"
                                class="h-8 appearance-none rounded-lg border border-stone-200 bg-white pr-7 pl-2.5 text-xs font-bold text-stone-800 shadow-2xs focus:border-emerald-600 focus:outline-none"
                            >
                                <option v-for="biz in businesses" :key="biz.id" :value="biz.id">
                                    {{ biz.name }}
                                </option>
                            </select>
                            <ChevronDown class="pointer-events-none absolute top-1/2 right-2 h-3.5 w-3.5 -translate-y-1/2 text-stone-400" />
                        </div>
                        <div v-else class="inline-flex items-center gap-2 text-xs font-bold text-stone-800">
                            <span
                                class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-md text-[10px] font-extrabold text-white"
                                :style="{ backgroundColor: selectedBusiness.brand_color }"
                            >
                                {{ selectedBusiness.name.charAt(0).toUpperCase() }}
                            </span>
                            <span>{{ selectedBusiness.name }}</span>
                        </div>

                        <button
                            type="button"
                            @click="showSettingsModal = true"
                            class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold transition-colors"
                            :class="
                                selectedBusiness.is_gbp_connected || selectedBusiness.google_last_synced_human
                                    ? 'border-emerald-200 bg-emerald-50/80 text-emerald-800 hover:bg-emerald-100'
                                    : 'border-stone-200 bg-white text-stone-600 hover:bg-stone-50'
                            "
                        >
                            <span
                                class="h-1.5 w-1.5 rounded-full"
                                :class="
                                    selectedBusiness.is_gbp_connected || selectedBusiness.google_last_synced_human
                                        ? 'bg-emerald-500'
                                        : 'bg-stone-400'
                                "
                            />
                            {{ connectionStatusText }}
                        </button>
                    </div>
                </div>

                <!-- Focused Action Buttons (Max 3 clear controls) -->
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        v-if="hasSyncProviderReady"
                        type="button"
                        @click="syncGoogleReviews"
                        :disabled="syncing || isSyncQueuedOrRunning"
                        class="inline-flex h-10 flex-1 items-center justify-center gap-2 rounded-xl bg-emerald-700 px-4 text-xs font-bold text-white shadow-xs transition-colors hover:bg-emerald-800 disabled:opacity-60 sm:flex-none sm:text-sm"
                    >
                        <RefreshCw class="h-4 w-4 shrink-0" :class="syncing || isSyncQueuedOrRunning ? 'animate-spin' : ''" />
                        <span>{{ syncing || isSyncQueuedOrRunning ? 'Menarik...' : 'Tarik Ulasan' }}</span>
                    </button>
                    <a
                        v-else-if="providerStatus.google_business_oauth_configured"
                        :href="`/businesses/${selectedBusiness.id}/google-business/connect`"
                        class="inline-flex h-10 flex-1 items-center justify-center gap-2 rounded-xl bg-emerald-700 px-4 text-xs font-bold text-white shadow-xs transition-colors hover:bg-emerald-800 sm:flex-none sm:text-sm"
                    >
                        <GoogleIcon class="h-4 w-4 rounded-full bg-white p-0.5" />
                        <span>Hubungkan Google</span>
                    </a>

                    <button
                        type="button"
                        @click="showImportModal = true"
                        class="inline-flex h-10 flex-1 items-center justify-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3.5 text-xs font-semibold text-stone-700 shadow-2xs transition-colors hover:bg-stone-50 sm:flex-none sm:text-sm"
                    >
                        <Upload class="h-4 w-4 shrink-0" />
                        <span>Impor</span>
                    </button>

                    <button
                        type="button"
                        @click="showSettingsModal = true"
                        title="Pengaturan Sumber Ulasan & AI"
                        class="inline-flex h-10 items-center justify-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3 text-xs font-semibold text-stone-700 shadow-2xs transition-colors hover:bg-stone-50"
                    >
                        <Settings2 class="h-4 w-4 shrink-0" />
                        <span class="hidden sm:inline">Pengaturan</span>
                    </button>
                </div>
            </header>

            <!-- Async Background Sync / Analysis Banner -->
            <div
                v-if="isBackgroundJobRunning"
                class="mb-5 flex items-center gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/80 px-4 py-3 text-xs font-semibold text-emerald-950 shadow-2xs"
            >
                <RefreshCw class="h-4 w-4 shrink-0 animate-spin text-emerald-700" />
                <span>
                    {{
                        isSyncQueuedOrRunning
                            ? 'Sedang menarik ulasan Google di latar belakang... Halaman akan otomatis diperbarui saat selesai.'
                            : 'Sedang menganalisis keluh kesah pelanggan dengan AI di latar belakang... Halaman akan otomatis diperbarui saat selesai.'
                    }}
                </span>
            </div>

            <!-- Multi-location Picker (Only shown immediately after Google OAuth if user has 2+ branches) -->
            <div
                v-if="pendingLocations.length > 0"
                class="mb-6 rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 shadow-xs"
            >
                <div class="mb-3 flex items-center gap-2 text-sm font-bold text-emerald-950">
                    <MapPin class="h-4 w-4 shrink-0 text-emerald-700" />
                    <span>Pilih Lokasi Google Bisnis untuk "{{ selectedBusiness.name }}"</span>
                </div>
                <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                    <div
                        v-for="loc in pendingLocations"
                        :key="`${loc.account_name}:${loc.location_name}`"
                        class="flex items-center justify-between gap-3 rounded-xl border border-emerald-200/70 bg-white p-3"
                    >
                        <div class="min-w-0">
                            <div class="truncate text-xs font-bold text-stone-900">{{ loc.title }}</div>
                            <p v-if="loc.address" class="mt-0.5 truncate text-[11px] text-stone-500">
                                {{ loc.address }}
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="selectGbpLocation(loc)"
                            :disabled="bindingLocationKey !== null"
                            class="shrink-0 rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-800 disabled:opacity-50"
                        >
                            {{
                                bindingLocationKey === `${loc.account_name}:${loc.location_name}`
                                    ? 'Menyambung...'
                                    : 'Pilih'
                            }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- 2. Streamlined 3-Metric Summary Strip -->
            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-3">
                <!-- Card 1: Rating -->
                <div class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-xs">
                    <div class="flex items-center justify-between text-xs font-semibold text-stone-500">
                        <span>Rating Usaha</span>
                        <Star class="h-4 w-4 fill-amber-400 text-amber-400" />
                    </div>
                    <div class="mt-2.5 flex items-baseline gap-1.5">
                        <span class="font-mono text-3xl font-extrabold text-stone-950">
                            {{ stats.google_rating ?? stats.stored_avg_rating ?? '—' }}
                        </span>
                        <span v-if="stats.google_rating || stats.stored_avg_rating" class="text-sm font-semibold text-stone-400">
                            / 5.0
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-stone-500">
                        <template v-if="stats.google_reviews_total > 0">
                            Dari {{ stats.google_reviews_total.toLocaleString('id-ID') }} ulasan Google
                        </template>
                        <template v-else-if="stats.total_stored_reviews > 0">
                            Rata-rata dari {{ stats.total_stored_reviews }} ulasan masuk
                        </template>
                        <template v-else>
                            Belum ada data ulasan
                        </template>
                    </p>
                </div>

                <!-- Card 2: Complaints (Clickable shortcut to filtered review list) -->
                <button
                    type="button"
                    @click="stats.complaints_count > 0 ? jumpToComplaints() : null"
                    class="group rounded-2xl border border-stone-200/80 bg-white p-5 text-left shadow-xs transition-all"
                    :class="stats.complaints_count > 0 ? 'cursor-pointer hover:border-rose-300 hover:bg-rose-50/20' : 'cursor-default'"
                >
                    <div class="flex items-center justify-between text-xs font-semibold text-stone-500">
                        <span>Perlu Perhatian (1–3★)</span>
                        <AlertTriangle class="h-4 w-4 text-rose-500" />
                    </div>
                    <div class="mt-2.5 flex items-baseline gap-2">
                        <span class="font-mono text-3xl font-extrabold text-stone-950">
                            {{ stats.complaints_count }}
                        </span>
                        <span
                            v-if="stats.total_stored_reviews > 0"
                            class="rounded-full bg-rose-50 px-2 py-0.5 font-mono text-xs font-bold text-rose-700"
                        >
                            {{ stats.complaints_percentage }}%
                        </span>
                    </div>
                    <p class="mt-1 flex items-center gap-1 text-xs text-stone-500">
                        <template v-if="stats.complaints_count > 0">
                            <span class="font-medium text-rose-700 group-hover:underline">Lihat daftar keluhan</span>
                            <ArrowRight class="h-3 w-3 text-rose-600 transition-transform group-hover:translate-x-0.5" />
                        </template>
                        <template v-else>
                            Tidak ada keluhan tercatat
                        </template>
                    </p>
                </button>

                <!-- Card 3: Total Reviews + Compact Sentiment Bar -->
                <div class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-xs">
                    <div class="flex items-center justify-between text-xs font-semibold text-stone-500">
                        <span>Ulasan Dianalisis</span>
                        <MessageSquareText class="h-4 w-4 text-emerald-600" />
                    </div>
                    <div class="mt-2.5 flex items-baseline justify-between gap-2">
                        <span class="font-mono text-3xl font-extrabold text-stone-950">
                            {{ stats.total_stored_reviews }}
                        </span>
                        <span v-if="stats.total_stored_reviews > 0" class="text-xs font-semibold text-emerald-700">
                            {{ sentimentPct('positive') }}% positif
                        </span>
                    </div>
                    <div class="mt-2.5 flex h-2 w-full overflow-hidden rounded-full bg-stone-100">
                        <div
                            class="bg-emerald-500 transition-all"
                            :style="{ width: `${sentimentPct('positive')}%` }"
                        />
                        <div
                            class="bg-amber-400 transition-all"
                            :style="{ width: `${sentimentPct('neutral')}%` }"
                        />
                        <div
                            class="bg-rose-500 transition-all"
                            :style="{ width: `${sentimentPct('negative')}%` }"
                        />
                    </div>
                </div>
            </div>

            <!-- 3. Clear 2-Tab Navigation -->
            <div class="mt-7 mb-5 flex items-center justify-between border-b border-stone-200">
                <nav class="-mb-px flex gap-1 sm:gap-2" aria-label="Tab halaman ulasan">
                    <button
                        type="button"
                        @click="activeTab = 'summary'"
                        class="inline-flex items-center gap-2 border-b-2 px-3 py-3 text-sm font-bold transition-colors sm:px-4"
                        :class="
                            activeTab === 'summary'
                                ? 'border-emerald-700 text-emerald-800'
                                : 'border-transparent text-stone-500 hover:border-stone-300 hover:text-stone-800'
                        "
                    >
                        <Sparkles class="h-4 w-4" />
                        <span>Ringkasan & Saran</span>
                    </button>

                    <button
                        type="button"
                        @click="activeTab = 'list'"
                        class="inline-flex items-center gap-2 border-b-2 px-3 py-3 text-sm font-bold transition-colors sm:px-4"
                        :class="
                            activeTab === 'list'
                                ? 'border-emerald-700 text-emerald-800'
                                : 'border-transparent text-stone-500 hover:border-stone-300 hover:text-stone-800'
                        "
                    >
                        <MessageSquareText class="h-4 w-4" />
                        <span>Daftar Ulasan</span>
                        <span
                            class="rounded-full px-2 py-0.5 font-mono text-[11px] font-bold"
                            :class="
                                activeTab === 'list'
                                    ? 'bg-emerald-100 text-emerald-800'
                                    : 'bg-stone-100 text-stone-600'
                            "
                        >
                            {{ stats.total_stored_reviews }}
                        </span>
                    </button>
                </nav>
            </div>

            <!-- ==================== TAB 1: RINGKASAN & SARAN ==================== -->
            <section v-if="activeTab === 'summary'">
                <!-- Empty State: No reviews at all -->
                <div
                    v-if="stats.total_stored_reviews === 0"
                    class="rounded-2xl border border-dashed border-stone-300 bg-white px-6 py-14 text-center shadow-xs"
                >
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-700">
                        <Sparkles class="h-6 w-6" />
                    </div>
                    <h2 class="mt-4 text-base font-extrabold text-stone-950">
                        Belum Ada Ulasan untuk {{ selectedBusiness.name }}
                    </h2>
                    <p class="mx-auto mt-1.5 max-w-md text-sm text-stone-500">
                        Hubungkan akun Google Bisnis untuk menarik ulasan otomatis, atau tambahkan ulasan pelanggan secara manual.
                    </p>
                    <div class="mt-6 flex flex-col items-center justify-center gap-2.5 sm:flex-row">
                        <a
                            v-if="!selectedBusiness.is_gbp_connected && providerStatus.google_business_oauth_configured"
                            :href="`/businesses/${selectedBusiness.id}/google-business/connect`"
                            class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 py-2.5 text-sm font-bold text-white shadow-xs hover:bg-emerald-800 sm:w-auto"
                        >
                            <GoogleIcon class="h-4 w-4 rounded-full bg-white p-0.5" />
                            Hubungkan Google Bisnis
                        </a>
                        <button
                            v-else-if="hasSyncProviderReady"
                            type="button"
                            @click="syncGoogleReviews"
                            :disabled="syncing"
                            class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 py-2.5 text-sm font-bold text-white shadow-xs hover:bg-emerald-800 disabled:opacity-50 sm:w-auto"
                        >
                            <RefreshCw class="h-4 w-4" :class="syncing ? 'animate-spin' : ''" />
                            Tarik Ulasan Google
                        </button>

                        <button
                            type="button"
                            @click="showImportModal = true"
                            class="inline-flex w-full items-center justify-center gap-2 rounded-xl border border-stone-200 bg-white px-5 py-2.5 text-sm font-semibold text-stone-700 hover:bg-stone-50 sm:w-auto"
                        >
                            <Upload class="h-4 w-4 text-emerald-700" />
                            Impor Ulasan Manual
                        </button>
                    </div>
                </div>

                <!-- Has reviews, but no summary generated yet -->
                <div
                    v-else-if="!latestInsight"
                    class="rounded-2xl border border-stone-200 bg-white px-6 py-12 text-center shadow-xs"
                >
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-700">
                        <Sparkles class="h-6 w-6" />
                    </div>
                    <h2 class="mt-4 text-base font-extrabold text-stone-950">
                        {{ stats.total_stored_reviews }} Ulasan Siap Dirangkum
                    </h2>
                    <p class="mx-auto mt-1.5 max-w-md text-sm text-stone-500">
                        Sistem akan menemukan pola keluhan yang paling sering muncul dan menyusun langkah perbaikan yang praktis.
                    </p>
                    <button
                        type="button"
                        @click="runAnalysis"
                        :disabled="analyzing"
                        class="mt-5 inline-flex items-center gap-2 rounded-xl bg-emerald-700 px-5 py-2.5 text-sm font-bold text-white shadow-xs hover:bg-emerald-800 disabled:opacity-50"
                    >
                        <Sparkles class="h-4 w-4" :class="analyzing ? 'animate-pulse' : ''" />
                        {{ analyzing ? 'Sedang Merangkum...' : 'Buat Rangkuman Sekarang' }}
                    </button>
                </div>

                <!-- Main Insight Content (Clean, Scannable, Progressive Disclosure) -->
                <div v-else class="space-y-5">
                    <!-- Executive Summary Card -->
                    <div class="rounded-2xl border border-emerald-200/80 bg-emerald-50/50 p-5">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 text-xs font-bold text-emerald-800">
                                    <Sparkles class="h-3.5 w-3.5" />
                                    <span>Kesimpulan Utama</span>
                                </div>
                                <p class="mt-2 text-sm leading-relaxed font-medium text-stone-800">
                                    {{ latestInsight.executive_summary }}
                                </p>
                                <p class="mt-2 text-[11px] text-stone-500">
                                    Berdasarkan {{ latestInsight.analyzed_reviews_count }} ulasan · Diperbarui {{ latestInsight.generated_at_formatted }}
                                </p>
                            </div>

                            <button
                                type="button"
                                @click="runAnalysis"
                                :disabled="analyzing"
                                class="inline-flex h-8 shrink-0 items-center justify-center gap-1.5 rounded-lg border border-emerald-200 bg-white px-3 text-xs font-semibold text-emerald-800 transition-colors hover:bg-emerald-50 disabled:opacity-50"
                            >
                                <RefreshCw class="h-3.5 w-3.5" :class="analyzing ? 'animate-spin' : ''" />
                                {{ analyzing ? 'Memperbarui...' : 'Perbarui' }}
                            </button>
                        </div>
                    </div>

                    <!-- 2-Column Core Insight: Complaints + Action Plan -->
                    <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
                        <!-- Top Complaints -->
                        <div class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-xs">
                            <div class="mb-4 flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <AlertTriangle class="h-4 w-4 text-rose-600" />
                                    <h2 class="text-sm font-extrabold text-stone-950">Keluhan Paling Sering</h2>
                                </div>
                                <span
                                    v-if="latestInsight.top_complaints?.length"
                                    class="text-xs font-medium text-stone-400"
                                >
                                    {{ latestInsight.top_complaints.length }} topik
                                </span>
                            </div>

                            <div
                                v-if="!latestInsight.top_complaints || latestInsight.top_complaints.length === 0"
                                class="rounded-xl border border-dashed border-stone-200 p-6 text-center text-xs text-stone-500"
                            >
                                Tidak ditemukan pola keluhan berulang. Pertahankan kualitas layanan Anda!
                            </div>

                            <div v-else class="space-y-3">
                                <div
                                    v-for="(item, idx) in visibleComplaints"
                                    :key="idx"
                                    class="rounded-xl border border-stone-200/70 bg-stone-50/50 p-3.5"
                                >
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h3 class="text-sm font-bold text-stone-900">{{ item.topic }}</h3>
                                            <span
                                                class="rounded-full px-2 py-0.5 text-[10px] font-bold ring-1"
                                                :class="severityBadgeClass(item.severity)"
                                            >
                                                {{ severityLabel(item.severity) }}
                                            </span>
                                        </div>
                                        <span class="shrink-0 font-mono text-xs font-semibold text-stone-500">
                                            {{ item.count }}x
                                        </span>
                                    </div>

                                    <p class="mt-1.5 text-xs leading-relaxed text-stone-600">
                                        {{ item.summary }}
                                    </p>

                                    <!-- Progressive Disclosure for Sample Quotes -->
                                    <div v-if="item.sample_quotes && item.sample_quotes.length > 0" class="mt-2.5">
                                        <button
                                            type="button"
                                            @click="toggleComplaintQuote(idx)"
                                            class="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-700 hover:text-emerald-900"
                                        >
                                            <span>
                                                {{
                                                    expandedComplaintQuotes[idx]
                                                        ? 'Sembunyikan kutipan'
                                                        : `Lihat contoh komentar (${item.sample_quotes.length})`
                                                }}
                                            </span>
                                            <ChevronUp v-if="expandedComplaintQuotes[idx]" class="h-3 w-3" />
                                            <ChevronDown v-else class="h-3 w-3" />
                                        </button>

                                        <div
                                            v-if="expandedComplaintQuotes[idx]"
                                            class="mt-2 space-y-1.5 border-t border-stone-200/70 pt-2"
                                        >
                                            <div
                                                v-for="(quote, qIdx) in item.sample_quotes"
                                                :key="qIdx"
                                                class="flex items-start gap-1.5 text-[11px] italic text-stone-600"
                                            >
                                                <Quote class="mt-0.5 h-3 w-3 shrink-0 text-stone-400" />
                                                <span>"{{ quote }}"</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <button
                                    v-if="hiddenComplaintsCount > 0"
                                    type="button"
                                    @click="showAllComplaints = !showAllComplaints"
                                    class="w-full rounded-xl border border-stone-200 py-2 text-xs font-semibold text-stone-600 transition-colors hover:bg-stone-50"
                                >
                                    {{
                                        showAllComplaints
                                            ? 'Tampilkan lebih ringkas'
                                            : `Lihat ${hiddenComplaintsCount} keluhan lainnya`
                                    }}
                                </button>
                            </div>
                        </div>

                        <!-- Action Recommendations -->
                        <div class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-xs">
                            <div class="mb-4 flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <CheckCircle2 class="h-4 w-4 text-emerald-700" />
                                    <h2 class="text-sm font-extrabold text-stone-950">Saran Perbaikan</h2>
                                </div>
                                <span
                                    v-if="latestInsight.action_recommendations?.length"
                                    class="text-xs font-medium text-stone-400"
                                >
                                    Prioritas utama
                                </span>
                            </div>

                            <div
                                v-if="!latestInsight.action_recommendations || latestInsight.action_recommendations.length === 0"
                                class="rounded-xl border border-dashed border-stone-200 p-6 text-center text-xs text-stone-500"
                            >
                                Belum ada tindakan perbaikan mendesak saat ini.
                            </div>

                            <div v-else class="space-y-3">
                                <div
                                    v-for="(rec, idx) in visibleRecommendations"
                                    :key="idx"
                                    class="flex items-start gap-3 rounded-xl border border-stone-200/70 bg-white p-3.5"
                                >
                                    <span
                                        class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-emerald-50 font-mono text-[11px] font-extrabold text-emerald-800"
                                    >
                                        {{ idx + 1 }}
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-start justify-between gap-2">
                                            <h3 class="text-xs font-bold text-stone-900">{{ rec.title }}</h3>
                                            <span
                                                class="shrink-0 rounded-md border px-2 py-0.5 text-[10px] font-bold"
                                                :class="priorityBadgeClass(rec.priority)"
                                            >
                                                {{ priorityLabel(rec.priority) }}
                                            </span>
                                        </div>
                                        <p class="mt-1 text-xs leading-relaxed text-stone-600">
                                            {{ rec.detail }}
                                        </p>
                                    </div>
                                </div>

                                <button
                                    v-if="hiddenRecommendationsCount > 0"
                                    type="button"
                                    @click="showAllRecommendations = !showAllRecommendations"
                                    class="w-full rounded-xl border border-stone-200 py-2 text-xs font-semibold text-stone-600 transition-colors hover:bg-stone-50"
                                >
                                    {{
                                        showAllRecommendations
                                            ? 'Tampilkan lebih ringkas'
                                            : `Lihat ${hiddenRecommendationsCount} saran lainnya`
                                    }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Strengths (Compact Bottom Strip) -->
                    <div
                        v-if="latestInsight.strengths && latestInsight.strengths.length > 0"
                        class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-xs"
                    >
                        <div class="mb-3.5 flex items-center gap-2">
                            <ThumbsUp class="h-4 w-4 text-emerald-600" />
                            <h2 class="text-sm font-extrabold text-stone-950">Yang Paling Disukai Pelanggan</h2>
                        </div>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            <div
                                v-for="(str, idx) in latestInsight.strengths.slice(0, 3)"
                                :key="idx"
                                class="rounded-xl border border-emerald-100 bg-emerald-50/40 p-3.5"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-bold text-emerald-950">{{ str.topic }}</span>
                                    <span class="font-mono text-[11px] font-bold text-emerald-700">
                                        {{ str.count }}x
                                    </span>
                                </div>
                                <p class="mt-1 text-xs leading-relaxed text-stone-600">{{ str.summary }}</p>
                            </div>
                        </div>
                    </div>

                    <!-- Bridge CTA to Review List -->
                    <div class="flex justify-center pt-1">
                        <button
                            type="button"
                            @click="activeTab = 'list'"
                            class="inline-flex items-center gap-2 rounded-xl border border-stone-200 bg-white px-4 py-2.5 text-xs font-bold text-stone-700 shadow-2xs transition-colors hover:bg-stone-50"
                        >
                            <span>Baca komentar asli pelanggan ({{ stats.total_stored_reviews }} ulasan)</span>
                            <ArrowRight class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>
            </section>

            <!-- ==================== TAB 2: DAFTAR ULASAN ==================== -->
            <section v-else class="rounded-2xl border border-stone-200/80 bg-white p-4 shadow-xs sm:p-5">
                <!-- Clean Single Toolbar -->
                <div class="space-y-3 border-b border-stone-100 pb-4">
                    <!-- Row 1: Quick Filter Pills + Search -->
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <button
                                type="button"
                                @click="selectQuickFilter('all')"
                                class="rounded-full px-3 py-1.5 text-xs font-bold transition-colors"
                                :class="
                                    quickFilter === 'all' && starFilter === 'all'
                                        ? 'bg-stone-900 text-white'
                                        : 'bg-stone-100 text-stone-600 hover:bg-stone-200'
                                "
                            >
                                Semua ({{ stats.total_stored_reviews }})
                            </button>
                            <button
                                type="button"
                                @click="selectQuickFilter('complaints')"
                                class="rounded-full px-3 py-1.5 text-xs font-bold transition-colors"
                                :class="
                                    quickFilter === 'complaints' && starFilter === 'all'
                                        ? 'bg-rose-600 text-white'
                                        : 'bg-rose-50 text-rose-700 hover:bg-rose-100'
                                "
                            >
                                Keluhan 1–3★ ({{ stats.complaints_count }})
                            </button>
                            <button
                                type="button"
                                @click="selectQuickFilter('positive')"
                                class="rounded-full px-3 py-1.5 text-xs font-bold transition-colors"
                                :class="
                                    quickFilter === 'positive' && starFilter === 'all'
                                        ? 'bg-emerald-700 text-white'
                                        : 'bg-emerald-50 text-emerald-800 hover:bg-emerald-100'
                                "
                            >
                                Positif 4–5★ ({{ positiveCount }})
                            </button>
                        </div>

                        <div class="relative w-full sm:w-64">
                            <Search class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-stone-400" />
                            <input
                                v-model="searchQuery"
                                type="text"
                                @input="handleSearchInput"
                                placeholder="Cari kata kunci (parkir, kasir, AC)..."
                                class="h-9 w-full rounded-xl border border-stone-200 bg-stone-50 pr-8 pl-8 text-xs text-stone-800 placeholder:text-stone-400 focus:border-emerald-600 focus:bg-white focus:outline-none"
                            />
                            <button
                                v-if="searchQuery"
                                type="button"
                                @click="clearSearch"
                                class="absolute top-1/2 right-2.5 -translate-y-1/2 text-stone-400 hover:text-stone-600"
                                aria-label="Hapus pencarian"
                            >
                                <X class="h-3.5 w-3.5" />
                            </button>
                        </div>
                    </div>

                    <!-- Row 2: Secondary compact filters (Star, Source, Histogram Toggle) -->
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <div class="relative">
                                <select
                                    v-model="starFilter"
                                    @change="onStarSelectChange"
                                    aria-label="Filter bintang"
                                    class="h-8 appearance-none rounded-lg border border-stone-200 bg-white pr-7 pl-2.5 text-xs font-semibold text-stone-700 focus:border-emerald-600 focus:outline-none"
                                >
                                    <option value="all">Semua Bintang</option>
                                    <option v-for="star in [5, 4, 3, 2, 1]" :key="star" :value="String(star)">
                                        {{ star }} ★ ({{ ratingDistribution[star] || 0 }})
                                    </option>
                                </select>
                                <ChevronDown class="pointer-events-none absolute top-1/2 right-2 h-3.5 w-3.5 -translate-y-1/2 text-stone-400" />
                            </div>

                            <div class="relative">
                                <select
                                    v-model="sourceFilter"
                                    @change="onSourceSelectChange"
                                    aria-label="Filter sumber"
                                    class="h-8 appearance-none rounded-lg border border-stone-200 bg-white pr-7 pl-2.5 text-xs font-semibold text-stone-700 focus:border-emerald-600 focus:outline-none"
                                >
                                    <option value="all">Semua Sumber</option>
                                    <option value="google">Google ({{ stats.stored_google_count }})</option>
                                    <option value="internal">Scan QR ({{ stats.internal_feedback_count }})</option>
                                </select>
                                <ChevronDown class="pointer-events-none absolute top-1/2 right-2 h-3.5 w-3.5 -translate-y-1/2 text-stone-400" />
                            </div>

                            <button
                                type="button"
                                @click="showDistribution = !showDistribution"
                                class="inline-flex h-8 items-center gap-1.5 rounded-lg border px-2.5 text-xs font-semibold transition-colors"
                                :class="
                                    showDistribution
                                        ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                                        : 'border-stone-200 bg-white text-stone-600 hover:bg-stone-50'
                                "
                            >
                                <BarChart3 class="h-3.5 w-3.5" />
                                <span>Sebaran Bintang</span>
                            </button>

                            <button
                                v-if="hasActiveFilter"
                                type="button"
                                @click="resetFilters"
                                class="text-xs font-semibold text-rose-600 hover:underline"
                            >
                                Reset filter
                            </button>
                        </div>

                        <span v-if="totalFilteredReviews > 0" class="text-[11px] font-medium text-stone-400">
                            Menampilkan {{ reviews.from || 1 }}–{{ reviews.to || reviewItems.length }} dari {{ totalFilteredReviews }} ulasan
                        </span>
                    </div>

                    <!-- Collapsible Inline Star Distribution -->
                    <div
                        v-if="showDistribution"
                        class="rounded-xl border border-stone-200/70 bg-stone-50/70 p-3.5"
                    >
                        <div class="grid grid-cols-1 gap-1.5 sm:grid-cols-5 sm:gap-3">
                            <button
                                v-for="star in [5, 4, 3, 2, 1]"
                                :key="star"
                                type="button"
                                @click="selectStarFromChart(star)"
                                class="flex items-center gap-2 rounded-lg border px-2.5 py-2 text-left transition-colors sm:flex-col sm:items-stretch sm:gap-1.5"
                                :class="
                                    starFilter === String(star)
                                        ? 'border-emerald-300 bg-emerald-50'
                                        : 'border-stone-200/80 bg-white hover:bg-stone-50'
                                "
                            >
                                <div class="flex w-12 shrink-0 items-center justify-between sm:w-full">
                                    <span class="inline-flex items-center gap-1 font-mono text-xs font-bold text-stone-800">
                                        {{ star }}
                                        <Star class="h-3 w-3 fill-amber-400 text-amber-400" />
                                    </span>
                                    <span class="font-mono text-xs font-bold text-stone-600">
                                        {{ ratingDistribution[star] || 0 }}
                                    </span>
                                </div>
                                <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-stone-100 sm:flex-none">
                                    <div
                                        class="h-full rounded-full transition-all"
                                        :class="star >= 4 ? 'bg-emerald-500' : star === 3 ? 'bg-amber-400' : 'bg-rose-500'"
                                        :style="{ width: `${starBarPct(star)}%` }"
                                    />
                                </div>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Review List Body -->
                <div
                    v-if="reviewItems.length === 0"
                    class="py-12 text-center text-sm text-stone-500"
                >
                    <template v-if="stats.total_stored_reviews === 0">
                        Belum ada ulasan tersimpan. Klik <strong>Tarik Ulasan</strong> atau <strong>Impor</strong> di atas untuk memulai.
                    </template>
                    <template v-else>
                        Tidak ada ulasan yang cocok dengan filter ini.
                        <button
                            type="button"
                            @click="resetFilters"
                            class="ml-1 font-bold text-emerald-700 hover:underline"
                        >
                            Tampilkan semua
                        </button>
                    </template>
                </div>

                <div v-else class="mt-4 space-y-3">
                    <article
                        v-for="review in reviewItems"
                        :key="review.id"
                        class="rounded-xl border p-4 transition-colors"
                        :class="
                            review.rating <= 2
                                ? 'border-rose-200/80 bg-rose-50/20'
                                : review.rating === 3
                                  ? 'border-amber-200/70 bg-amber-50/15'
                                  : 'border-stone-200/70 bg-white'
                        "
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex min-w-0 items-center gap-3">
                                <div class="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-full bg-stone-100 text-xs font-bold text-stone-700">
                                    <img
                                        v-if="review.author_photo_url"
                                        :src="review.author_photo_url"
                                        :alt="review.author_name"
                                        class="h-full w-full object-cover"
                                    />
                                    <span v-else>{{ review.author_name.charAt(0).toUpperCase() }}</span>
                                </div>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="truncate text-sm font-bold text-stone-900">
                                            {{ review.author_name }}
                                        </span>
                                        <span
                                            class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                            :class="
                                                review.origin === 'google'
                                                    ? 'bg-stone-100 text-stone-600'
                                                    : 'bg-emerald-50 text-emerald-700'
                                            "
                                        >
                                            <GoogleIcon v-if="review.origin === 'google'" class="h-2.5 w-2.5" />
                                            {{ review.origin === 'google' ? 'Google' : 'Scan QR' }}
                                        </span>
                                    </div>
                                    <div class="mt-0.5 flex items-center gap-2">
                                        <div class="flex items-center gap-0.5">
                                            <Star
                                                v-for="n in 5"
                                                :key="n"
                                                class="h-3.5 w-3.5"
                                                :class="n <= review.rating ? 'fill-amber-400 text-amber-400' : 'text-stone-200'"
                                            />
                                        </div>
                                        <span class="text-[11px] text-stone-400">{{ review.time_label }}</span>
                                    </div>
                                </div>
                            </div>

                            <button
                                v-if="review.can_delete"
                                type="button"
                                @click="deleteReview(review)"
                                title="Hapus ulasan"
                                class="rounded-lg p-1.5 text-stone-400 transition-colors hover:bg-rose-50 hover:text-rose-600"
                            >
                                <Trash2 class="h-3.5 w-3.5" />
                            </button>
                        </div>

                        <div v-if="review.comment" class="mt-3 text-sm leading-relaxed text-stone-700">
                            <p>
                                {{
                                    isLongComment(review.comment) && !expandedComments[review.id]
                                        ? `${review.comment.slice(0, 220).trim()}…`
                                        : review.comment
                                }}
                            </p>
                            <button
                                v-if="isLongComment(review.comment)"
                                type="button"
                                @click="toggleCommentExpand(review.id)"
                                class="mt-1 text-xs font-semibold text-emerald-700 hover:underline"
                            >
                                {{ expandedComments[review.id] ? 'Ringkas' : 'Baca selengkapnya' }}
                            </button>
                        </div>
                        <p v-else class="mt-2.5 text-xs italic text-stone-400">
                            Rating bintang tanpa komentar teks.
                        </p>

                        <div
                            v-if="review.owner_reply"
                            class="mt-3 rounded-lg border-l-2 border-emerald-500 bg-stone-50 px-3 py-2 text-xs text-stone-600"
                        >
                            <span class="font-bold text-stone-800">Balasan Anda:</span>
                            {{ review.owner_reply }}
                        </div>
                    </article>

                    <!-- Server Pagination -->
                    <div
                        v-if="reviews.last_page > 1"
                        class="flex flex-wrap items-center justify-between gap-3 border-t border-stone-100 pt-4"
                    >
                        <span class="text-xs font-medium text-stone-500">
                            Halaman {{ reviews.current_page }} dari {{ reviews.last_page }} ({{ totalFilteredReviews }} ulasan)
                        </span>
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                :disabled="!reviews.prev_page_url"
                                @click="goToReviewsPage(reviews.prev_page_url)"
                                class="inline-flex items-center gap-1 rounded-xl border border-stone-200 bg-white px-3.5 py-2 text-xs font-bold text-stone-700 shadow-2xs transition-colors hover:bg-stone-50 disabled:cursor-not-allowed disabled:opacity-45"
                            >
                                <ChevronLeft class="h-3.5 w-3.5" />
                                <span>Sebelumnya</span>
                            </button>
                            <button
                                type="button"
                                :disabled="!reviews.next_page_url"
                                @click="goToReviewsPage(reviews.next_page_url)"
                                class="inline-flex items-center gap-1 rounded-xl border border-stone-200 bg-white px-3.5 py-2 text-xs font-bold text-stone-700 shadow-2xs transition-colors hover:bg-stone-50 disabled:cursor-not-allowed disabled:opacity-45"
                            >
                                <span>Berikutnya</span>
                                <ChevronRight class="h-3.5 w-3.5" />
                            </button>
                        </div>
                    </div>
                </div>
            </section>
        </template>

        <!-- Modals (Secondary & Technical Flows) -->
        <ReviewSettingsModal
            v-if="selectedBusiness"
            :show="showSettingsModal"
            :business="selectedBusiness"
            :provider-status="providerStatus"
            :engine-status="engineStatus"
            v-model:selected-provider="selectedProvider"
            v-model:selected-engine="selectedEngine"
            :syncing="syncing || isSyncQueuedOrRunning"
            :analyzing="analyzing || isAnalysisQueuedOrRunning"
            :disconnecting="disconnecting"
            :has-reviews="stats.total_stored_reviews > 0"
            @close="showSettingsModal = false"
            @sync="syncGoogleReviews"
            @analyze="runAnalysis"
            @disconnect="disconnectGoogleBusiness"
        />

        <ReviewImportModal
            v-if="selectedBusiness"
            :show="showImportModal"
            :business="selectedBusiness"
            @close="showImportModal = false"
        />
    </AppLayout>
</template>
