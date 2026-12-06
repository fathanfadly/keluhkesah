<script setup>
import { Head, Link } from '@inertiajs/vue3';
import GoogleIcon from '@/Components/GoogleIcon.vue';
import { ArrowLeft, Printer, Star } from 'lucide-vue-next';

defineProps({
    batch: { type: String, default: 'all' },
    onlyUnclaimed: { type: Boolean, default: true },
    requireActivationPin: { type: Boolean, default: false },
    cards: { type: Array, default: () => [] },
});

const printPage = () => window.print();
</script>

<template>
    <Head :title="`Cetak Batch Smart QR (${batch})`" />

    <div class="min-h-screen bg-stone-100 px-4 py-8 print:bg-white print:p-0">
        <!-- Toolbar (Hidden on Print) -->
        <div class="no-print mx-auto mb-8 flex max-w-5xl flex-wrap items-center justify-between gap-4 rounded-2xl border border-stone-200 bg-white p-5 shadow-xs">
            <div>
                <Link
                    href="/admin/qr-cards"
                    class="mb-1 inline-flex items-center gap-1.5 text-xs font-semibold text-stone-500 hover:text-stone-900"
                >
                    <ArrowLeft class="h-3.5 w-3.5" />
                    Kembali ke Stok Smart QR
                </Link>
                <h1 class="text-xl font-extrabold text-stone-950">
                    Cetak Kartu Stand Barcode QR ({{ cards.length }} Kartu)
                </h1>
                <p class="text-xs text-stone-600">
                    Cetak dan bawa saat penawaran Door-to-Door. Begitu di-scan pertama kali, halaman aktivasi langsung terbuka.
                </p>
            </div>

            <button
                type="button"
                @click="printPage"
                class="inline-flex items-center gap-2 rounded-xl bg-emerald-700 px-5 py-3 text-xs font-extrabold text-white shadow-sm hover:bg-emerald-800"
            >
                <Printer class="h-4 w-4" />
                Cetak Sekarang (A4 / PDF)
            </button>
        </div>

        <div class="mx-auto max-w-5xl space-y-10 print:max-w-none">
            <!-- SECTION 1: FRONT TABLETOP STAND CARDS -->
            <div>
                <h2 class="no-print mb-4 text-xs font-extrabold tracking-wider text-stone-500 uppercase">
                    Kartu Stand QR Siap Bawa (4 Kartu per Halaman A4)
                </h2>
                <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 print:grid-cols-2 print:gap-4">
                    <div
                        v-for="card in cards"
                        :key="`front-${card.id}`"
                        class="break-inside-avoid overflow-hidden rounded-3xl border border-stone-300 bg-white text-center shadow-xs print:shadow-none"
                    >
                        <div class="grid h-2 grid-cols-4">
                            <div class="bg-[#4285F4]" />
                            <div class="bg-[#EA4335]" />
                            <div class="bg-[#FBBC05]" />
                            <div class="bg-[#34A853]" />
                        </div>

                        <div class="px-6 py-6">
                            <div class="inline-flex items-center gap-2 rounded-full border border-stone-200 bg-stone-50 px-3.5 py-1.5 text-xs font-extrabold text-stone-900">
                                <GoogleIcon class="h-4 w-4 shrink-0" />
                                <span>Beri Kami Ulasan di Google</span>
                            </div>

                            <div class="my-3 flex items-center justify-center gap-1">
                                <Star v-for="n in 5" :key="n" class="h-5 w-5 fill-amber-400 text-amber-400" />
                            </div>

                            <div class="mx-auto inline-flex items-center justify-center rounded-2xl border-2 border-stone-900 bg-white p-3">
                                <div class="h-44 w-44 [&>svg]:h-full [&>svg]:w-full" v-html="card.qr_svg" />
                            </div>

                            <p class="mt-3.5 text-sm font-extrabold text-stone-950">
                                Scan QR dengan Kamera HP Anda
                            </p>
                            <p class="mt-0.5 text-[11px] text-stone-500">
                                Masukan jujur Anda membantu kami melayani lebih baik setiap hari.
                            </p>

                            <div class="mt-4 flex items-center justify-between border-t border-stone-100 pt-2.5 font-mono text-[10px] text-stone-400">
                                <span>{{ $page.props.site?.domain_display || '' }}</span>
                                <span class="font-bold text-stone-600">{{ card.code }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 2: OPTIONAL BACK STICKERS (Only if PIN mode enabled) -->
            <div v-if="requireActivationPin" class="print:break-before-page">
                <h2 class="no-print mb-4 text-xs font-extrabold tracking-wider text-stone-500 uppercase">
                    Stiker Belakang Stand (Kode & PIN Aktivasi)
                </h2>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 print:grid-cols-3">
                    <div
                        v-for="card in cards"
                        :key="`back-${card.id}`"
                        class="break-inside-avoid rounded-2xl border border-dashed border-stone-400 bg-white p-4 text-center"
                    >
                        <div class="text-[10px] font-bold tracking-wider text-stone-500 uppercase">
                            Stiker Belakang Stand · {{ $page.props.site?.brand_name || $page.props.appName }}
                        </div>
                        <div class="mt-1 font-mono text-xs font-extrabold text-stone-900">
                            ID: {{ card.code }}
                        </div>
                        <div class="mt-2 rounded-xl bg-stone-100 py-1.5 font-mono text-base font-extrabold tracking-widest text-stone-950">
                            PIN: {{ card.pin }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
