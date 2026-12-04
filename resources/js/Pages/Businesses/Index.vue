<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    Plus,
    QrCode,
    Pencil,
    Trash2,
    ExternalLink,
    Copy,
    Check,
    Search,
    Star,
    ScanLine,
    Sparkles,
} from 'lucide-vue-next';

const props = defineProps({
    businesses: { type: Array, required: true },
});

const query = ref('');
const copiedId = ref(null);

const filteredBusinesses = computed(() => {
    const q = query.value.trim().toLowerCase();
    if (!q) return props.businesses;
    return props.businesses.filter(
        (b) =>
            b.name.toLowerCase().includes(q) ||
            b.category.toLowerCase().includes(q) ||
            b.slug.toLowerCase().includes(q),
    );
});

const copyLink = async (biz) => {
    try {
        await navigator.clipboard.writeText(biz.public_review_url);
        copiedId.value = biz.id;
        setTimeout(() => {
            if (copiedId.value === biz.id) copiedId.value = null;
        }, 1800);
    } catch {
        // Fallback ignored
    }
};

const deleteBusiness = (biz) => {
    if (!window.confirm(`Hapus usaha "${biz.name}" beserta seluruh data scan & QR-nya?`)) {
        return;
    }
    router.delete(`/businesses/${biz.id}`);
};
</script>

<template>
    <Head title="Usaha Saya" />

    <AppLayout>
        <div class="mb-7 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-stone-950 sm:text-3xl">
                    Daftar Usaha Saya
                </h1>
                <p class="mt-1 text-sm text-stone-600">
                    Kelola profil usaha, tautan Google Review, dan QR Code untuk setiap cabang Anda.
                </p>
            </div>
            <Link
                href="/businesses/create"
                class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-emerald-800 sm:w-auto"
            >
                <Plus class="h-4 w-4" />
                Daftarkan Usaha Baru
            </Link>
        </div>

        <!-- Search bar -->
        <div v-if="businesses.length > 0" class="mb-6 max-w-md">
            <div class="relative">
                <Search class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-stone-400" />
                <input
                    v-model="query"
                    type="text"
                    placeholder="Cari nama usaha, kategori, atau slug..."
                    class="w-full rounded-xl border border-stone-200 bg-white py-2.5 pr-4 pl-10 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                />
            </div>
        </div>

        <!-- Empty State -->
        <div
            v-if="businesses.length === 0"
            class="rounded-2xl border border-dashed border-stone-300 bg-white px-4 py-16 text-center shadow-xs"
        >
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-700">
                <QrCode class="h-7 w-7" />
            </div>
            <h2 class="mt-4 text-lg font-extrabold text-stone-950">Belum Ada Usaha Terdaftar</h2>
            <p class="mx-auto mt-1.5 max-w-sm text-sm text-stone-500">
                Daftarkan usaha Anda sekarang untuk otomatis menghasilkan QR Code & stand meja review Google.
            </p>
            <Link
                href="/businesses/create"
                class="mt-6 inline-flex items-center gap-2 rounded-xl bg-emerald-700 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-800"
            >
                <Plus class="h-4 w-4" />
                Daftarkan Usaha Pertama
            </Link>
        </div>

        <!-- Businesses Grid -->
        <div v-else class="grid grid-cols-1 gap-5 md:grid-cols-2">
            <article
                v-for="biz in filteredBusinesses"
                :key="biz.id"
                class="flex flex-col justify-between rounded-2xl border border-stone-200/90 bg-white p-4 shadow-xs transition-shadow hover:shadow-md sm:p-5"
            >
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-3.5">
                            <div
                                class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-2xl text-lg font-extrabold text-white shadow-xs"
                                :style="{ backgroundColor: biz.brand_color }"
                            >
                                <img
                                    v-if="biz.logo_url"
                                    :src="biz.logo_url"
                                    :alt="biz.name"
                                    class="h-full w-full object-cover"
                                />
                                <span v-else>{{ biz.name.charAt(0).toUpperCase() }}</span>
                            </div>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <h2 class="truncate text-base font-extrabold text-stone-950">{{ biz.name }}</h2>
                                    <span
                                        v-if="biz.is_unlocked === false"
                                        class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-900 uppercase"
                                    >
                                        {{ biz.payment_status === 'pending_verification' ? 'Verifikasi Bayar' : 'Belum Dibayar' }}
                                    </span>
                                    <span
                                        v-else
                                        class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase"
                                        :class="
                                            biz.is_active
                                                ? 'bg-emerald-50 text-emerald-700'
                                                : 'bg-stone-100 text-stone-500'
                                        "
                                    >
                                        {{ biz.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                    <span
                                        v-if="biz.smart_qr_code"
                                        class="rounded-full bg-stone-900 px-2 py-0.5 font-mono text-[10px] font-bold text-white"
                                    >
                                        {{ biz.smart_qr_code }}
                                    </span>
                                </div>
                                <p class="truncate text-xs font-medium text-stone-500">{{ biz.category }}</p>
                            </div>
                        </div>
                    </div>

                    <!-- Public Scan URL box -->
                    <div class="mt-4 flex items-center justify-between gap-2 rounded-xl border border-stone-200/80 bg-stone-50 px-3 py-2">
                        <span class="min-w-0 flex-1 truncate font-mono text-xs text-stone-700">
                            {{ biz.public_review_url }}
                        </span>
                        <div class="flex shrink-0 items-center gap-1">
                            <button
                                type="button"
                                @click="copyLink(biz)"
                                class="inline-flex items-center gap-1 rounded-lg bg-white px-2 py-1 text-[11px] font-semibold text-stone-700 ring-1 ring-stone-200 hover:bg-stone-100"
                            >
                                <Check v-if="copiedId === biz.id" class="h-3 w-3 text-emerald-600" />
                                <Copy v-else class="h-3 w-3" />
                                {{ copiedId === biz.id ? 'Disalin' : 'Salin' }}
                            </button>
                            <a
                                :href="`${biz.public_review_url}?preview=1`"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-white text-stone-600 ring-1 ring-stone-200 hover:bg-stone-100"
                                title="Buka Pratinjau"
                            >
                                <ExternalLink class="h-3.5 w-3.5" />
                            </a>
                        </div>
                    </div>

                    <!-- Stats Mini Row -->
                    <div class="mt-4 grid grid-cols-3 gap-2 text-center">
                        <div class="rounded-xl bg-stone-50 py-2.5">
                            <div class="flex items-center justify-center gap-1 font-mono text-base font-bold text-stone-900">
                                <ScanLine class="h-3.5 w-3.5 text-stone-400" />
                                {{ biz.scans_count }}
                            </div>
                            <div class="text-[11px] font-medium text-stone-500">Scan QR</div>
                        </div>
                        <div class="rounded-xl bg-emerald-50/60 py-2.5">
                            <div class="font-mono text-base font-bold text-emerald-800">
                                {{ biz.google_clicks_count }}
                            </div>
                            <div class="text-[11px] font-medium text-emerald-700">Klik Google</div>
                        </div>
                        <div class="rounded-xl bg-amber-50/70 py-2.5">
                            <div class="flex items-center justify-center gap-1 font-mono text-base font-bold text-stone-900">
                                <Star class="h-3.5 w-3.5 fill-amber-400 text-amber-400" />
                                {{ biz.avg_rating ?? '—' }}
                            </div>
                            <div class="text-[11px] font-medium text-stone-500">Rating</div>
                        </div>
                    </div>
                </div>

                <!-- Card Actions -->
                <div class="mt-5 flex flex-col gap-2 border-t border-stone-100 pt-4 sm:flex-row sm:items-center sm:justify-between">
                    <Link
                        :href="`/businesses/${biz.id}/qr`"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-3.5 py-2.5 text-xs font-bold text-white transition-colors hover:bg-emerald-800 sm:w-auto sm:flex-1 sm:py-2"
                    >
                        <QrCode class="h-4 w-4" />
                        Lihat QR & Cetak Stand
                    </Link>

                    <div class="flex items-center gap-1.5">
                        <Link
                            :href="`/reviews?business=${biz.id}`"
                            class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3 py-2 text-xs font-semibold text-stone-700 hover:bg-stone-50 sm:flex-none"
                        >
                            <Sparkles class="h-3.5 w-3.5 text-emerald-700" />
                            Ulasan
                        </Link>
                        <Link
                            :href="`/businesses/${biz.id}/edit`"
                            class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3 py-2 text-xs font-semibold text-stone-700 hover:bg-stone-50 sm:flex-none"
                        >
                            <Pencil class="h-3.5 w-3.5" />
                            Edit
                        </Link>
                        <button
                            type="button"
                            @click="deleteBusiness(biz)"
                            class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-stone-200 text-stone-500 hover:border-rose-200 hover:bg-rose-50 hover:text-rose-700"
                            title="Hapus Usaha"
                        >
                            <Trash2 class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>
            </article>
        </div>
    </AppLayout>
</template>
