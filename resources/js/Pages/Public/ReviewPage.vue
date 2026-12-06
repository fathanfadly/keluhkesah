<script setup>
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import GoogleIcon from '@/Components/GoogleIcon.vue';
import BrandLogo from '@/Components/BrandLogo.vue';
import {
    Star,
    MapPin,
    ExternalLink,
    CheckCircle2,
    Send,
    Copy,
    Sparkles,
} from 'lucide-vue-next';

const props = defineProps({
    business: { type: Object, required: true },
    scanId: { type: Number, default: null },
    isPreview: { type: Boolean, default: false },
});

const selectedRating = ref(0);
const hoverRating = ref(0);
const reviewerName = ref('');
const comment = ref('');
const submitting = ref(false);
const submittedState = ref(null); // 'google' | 'feedback' | null
const copiedComment = ref(false);

const activeStars = computed(() => hoverRating.value || selectedRating.value);

const ratingLabel = computed(() => {
    const labels = {
        1: 'Perlu Banyak Perbaikan',
        2: 'Kurang Memuaskan',
        3: 'Cukup Baik',
        4: 'Bagus & Memuaskan',
        5: 'Luar Biasa! Sangat Direkomendasikan',
    };
    return labels[activeStars.value] || 'Ketuk bintang untuk memberi penilaian';
});

const getCsrfToken = () => {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : '';
};

const openGoogleDirect = async () => {
    if (!props.business.resolved_google_review_url) return;

    try {
        await fetch(`/r/${props.business.slug}/google-click`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': getCsrfToken(),
            },
            body: JSON.stringify({
                scan_id: props.scanId,
                is_preview: props.isPreview,
            }),
        });
    } catch {
        // Always prioritize redirecting customer to Google even if tracking fails
    }

    window.location.href = props.business.resolved_google_review_url;
};

const submitAndContinue = async (goToGoogle) => {
    if (selectedRating.value < 1 || submitting.value) return;
    submitting.value = true;

    // Copy typed review text so customer can simply paste it on Google Review!
    if (goToGoogle && comment.value.trim()) {
        try {
            await navigator.clipboard.writeText(comment.value.trim());
            copiedComment.value = true;
        } catch {
            // Clipboard optional
        }
    }

    try {
        await fetch(`/r/${props.business.slug}/feedback`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': getCsrfToken(),
            },
            body: JSON.stringify({
                rating: selectedRating.value,
                reviewer_name: reviewerName.value || null,
                comment: comment.value || null,
                scan_id: props.scanId,
                redirect_to_google: goToGoogle,
                is_preview: props.isPreview,
            }),
        });
    } catch {
        // Proceed gracefully
    } finally {
        submitting.value = false;
    }

    if (goToGoogle && props.business.resolved_google_review_url) {
        submittedState.value = 'google';
        setTimeout(() => {
            window.location.href = props.business.resolved_google_review_url;
        }, 700);
    } else {
        submittedState.value = 'feedback';
    }
};
</script>

<template>
    <Head :title="`Review ${business.name}`" />

    <div class="flex min-h-screen flex-col items-center justify-center bg-[#FAFAFA] px-4 py-8">
        <!-- Preview Mode Banner -->
        <div
            v-if="isPreview"
            class="mb-4 w-full max-w-md rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 text-center text-xs font-semibold text-amber-900"
        >
            Mode Pratinjau — Scan & ulasan pada mode ini tidak menambah statistik.
        </div>

        <main class="w-full max-w-md overflow-hidden rounded-[2rem] border border-stone-200/90 bg-white shadow-xl shadow-stone-900/8">
            <!-- Custom Background Header Banner OR Brand Accent Strip -->
            <div v-if="business.background_url" class="relative h-32 w-full overflow-hidden">
                <img
                    :src="business.background_url"
                    :alt="business.name"
                    class="h-full w-full object-cover"
                />
                <div class="absolute inset-0 bg-gradient-to-t from-black/55 via-black/15 to-transparent" />
            </div>
            <div v-else class="h-3 w-full" :style="{ backgroundColor: business.brand_color }" />

            <div class="p-6 sm:p-8">
                <!-- Business Header -->
                <div class="text-center">
                    <span class="inline-block rounded-full bg-stone-100 px-3 py-0.5 text-[11px] font-semibold text-stone-600">
                        {{ business.category }}
                    </span>

                    <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-stone-950">
                        {{ business.name }}
                    </h1>

                    <p
                        v-if="business.address"
                        class="mt-1 inline-flex items-center justify-center gap-1 text-xs text-stone-500"
                    >
                        <MapPin class="h-3.5 w-3.5 shrink-0" />
                        <span>{{ business.address }}</span>
                    </p>

                    <p class="mt-4 text-sm leading-relaxed text-stone-600">
                        {{ business.welcome_message || 'Terima kasih sudah berkunjung! Bagikan pengalaman Anda di Google Review.' }}
                    </p>
                </div>

                <!-- Submitted State: Redirecting to Google -->
                <div v-if="submittedState === 'google'" class="mt-7 rounded-2xl border border-emerald-200 bg-emerald-50/70 p-6 text-center">
                    <CheckCircle2 class="mx-auto h-10 w-10 text-emerald-600" />
                    <h2 class="mt-3 text-base font-extrabold text-emerald-950">
                        Mengarahkan ke Google Review...
                    </h2>
                    <p v-if="copiedComment" class="mt-1.5 inline-flex items-center gap-1.5 rounded-lg bg-white px-3 py-1.5 text-xs font-semibold text-emerald-800 shadow-xs">
                        <Copy class="h-3.5 w-3.5" />
                        Teks ulasan Anda sudah disalin — tinggal tempel (paste) di Google!
                    </p>
                    <a
                        v-if="business.resolved_google_review_url"
                        :href="business.resolved_google_review_url"
                        class="mt-4 inline-flex items-center gap-2 rounded-xl bg-emerald-700 px-4 py-2.5 text-xs font-bold text-white hover:bg-emerald-800"
                    >
                        Buka Google Review Sekarang
                        <ExternalLink class="h-3.5 w-3.5" />
                    </a>
                </div>

                <!-- Submitted State: Internal Feedback Saved -->
                <div v-else-if="submittedState === 'feedback'" class="mt-7 rounded-2xl border border-stone-200 bg-stone-50 p-6 text-center">
                    <CheckCircle2 class="mx-auto h-10 w-10 text-emerald-600" />
                    <h2 class="mt-3 text-base font-extrabold text-stone-950">
                        Terima Kasih Atas Masukan Anda!
                    </h2>
                    <p class="mt-1.5 text-xs leading-relaxed text-stone-600">
                        Masukan Anda telah diterima oleh tim {{ business.name }} untuk meningkatkan pelayanan kami.
                    </p>
                    <button
                        v-if="business.resolved_google_review_url"
                        type="button"
                        @click="openGoogleDirect"
                        class="mt-4 inline-flex items-center gap-2 rounded-xl border border-stone-300 bg-white px-4 py-2.5 text-xs font-bold text-stone-800 hover:bg-stone-100"
                    >
                        <GoogleIcon class="h-4 w-4" />
                        Tetap Tulis Review di Google
                        <ExternalLink class="h-3.5 w-3.5 text-stone-400" />
                    </button>
                </div>

                <!-- Interactive Rating & Review Flow -->
                <div v-else class="mt-6">
                    <!-- Star Selector -->
                    <div class="rounded-2xl border border-stone-200/80 bg-stone-50/70 p-5 text-center">
                        <p class="text-xs font-bold tracking-wide text-stone-700 uppercase">
                            Bagaimana Pengalaman Anda?
                        </p>

                        <div class="mt-3.5 flex items-center justify-center gap-1 sm:gap-2">
                            <button
                                v-for="star in 5"
                                :key="star"
                                type="button"
                                @mouseenter="hoverRating = star"
                                @mouseleave="hoverRating = 0"
                                @click="selectedRating = star"
                                :aria-label="`Beri ${star} bintang`"
                                class="rounded-xl p-1 transition-transform hover:scale-115 active:scale-95 focus:outline-none"
                            >
                                <Star
                                    class="h-8 w-8 transition-colors sm:h-10 sm:w-10"
                                    :class="
                                        star <= activeStars
                                            ? 'fill-amber-400 text-amber-400 drop-shadow-xs'
                                            : 'text-stone-300 hover:text-amber-300'
                                    "
                                />
                            </button>
                        </div>

                        <p
                            class="mt-2.5 text-xs font-semibold transition-colors"
                            :class="activeStars ? 'text-stone-900' : 'text-stone-500'"
                        >
                            {{ ratingLabel }}
                        </p>
                    </div>

                    <!-- Expanded Form after selecting a star -->
                    <div v-if="selectedRating > 0" class="mt-4 space-y-3">
                        <div>
                            <input
                                v-model="reviewerName"
                                type="text"
                                placeholder="Nama Anda (opsional)"
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                            />
                        </div>

                        <div>
                            <textarea
                                v-model="comment"
                                rows="3"
                                :placeholder="
                                    selectedRating >= 4
                                        ? 'Tulis kesan singkat Anda (opsional — akan otomatis disalin untuk ditempel di Google Review)...'
                                        : 'Ceritakan apa yang bisa kami perbaiki (opsional)...'
                                "
                                class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                            />
                            <p v-if="selectedRating >= 4 && comment.trim()" class="mt-1 flex items-center gap-1 text-[11px] text-emerald-700">
                                <Sparkles class="h-3 w-3" />
                                Ulasan otomatis disalin saat lanjut ke Google Review.
                            </p>
                        </div>

                        <!-- Primary Action for 4-5 stars: Go to Google Review -->
                        <template v-if="selectedRating >= 4">
                            <button
                                type="button"
                                :disabled="submitting || !business.resolved_google_review_url"
                                @click="submitAndContinue(true)"
                                class="flex w-full items-center justify-center gap-2.5 rounded-xl px-5 py-3.5 text-sm font-bold text-white shadow-md transition-opacity hover:opacity-95 disabled:opacity-60"
                                :style="{ backgroundColor: business.brand_color }"
                            >
                                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-white">
                                    <GoogleIcon class="h-4 w-4" />
                                </span>
                                <span>{{ submitting ? 'Membuka Google...' : 'Lanjut Tulis Review di Google' }}</span>
                                <ExternalLink class="h-4 w-4" />
                            </button>
                        </template>

                        <!-- Helpful Dual Actions for 1-3 stars (never blocks Google Review!) -->
                        <template v-else>
                            <button
                                type="button"
                                :disabled="submitting"
                                @click="submitAndContinue(false)"
                                class="flex w-full items-center justify-center gap-2 rounded-xl bg-stone-900 px-5 py-3 text-sm font-bold text-white shadow-sm hover:bg-stone-800 disabled:opacity-60"
                            >
                                <Send class="h-4 w-4" />
                                <span>{{ submitting ? 'Mengirim...' : 'Kirim Masukan ke Pemilik Usaha' }}</span>
                            </button>

                            <button
                                v-if="business.resolved_google_review_url"
                                type="button"
                                :disabled="submitting"
                                @click="submitAndContinue(true)"
                                class="flex w-full items-center justify-center gap-2 rounded-xl border border-stone-300 bg-white px-4 py-2.5 text-xs font-bold text-stone-700 hover:bg-stone-50"
                            >
                                <GoogleIcon class="h-4 w-4" />
                                <span>Atau Lanjut Tulis Review di Google</span>
                                <ExternalLink class="h-3.5 w-3.5 text-stone-400" />
                            </button>
                        </template>
                    </div>

                    <!-- Always-available Direct Google Review Shortcut -->
                    <div v-if="selectedRating === 0 && business.resolved_google_review_url" class="mt-5">
                        <button
                            type="button"
                            @click="openGoogleDirect"
                            class="flex w-full items-center justify-center gap-2.5 rounded-xl px-5 py-3.5 text-sm font-bold text-white shadow-md transition-opacity hover:opacity-95"
                            :style="{ backgroundColor: business.brand_color }"
                        >
                            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-white">
                                <GoogleIcon class="h-4 w-4" />
                            </span>
                            <span>Langsung Review di Google</span>
                            <ExternalLink class="h-4 w-4" />
                        </button>
                    </div>
                </div>
            </div>
        </main>

        <div class="mt-6 flex items-center justify-center gap-1.5 text-[11px] font-medium text-stone-400">
            <BrandLogo size-class="h-4 w-4" />
            <span>Didukung oleh <span class="font-bold text-stone-500">{{ $page.props.site?.brand_name || $page.props.appName }}</span></span>
        </div>
    </div>
</template>
