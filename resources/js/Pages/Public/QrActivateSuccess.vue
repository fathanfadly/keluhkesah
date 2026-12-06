<script setup>
import { ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import {
    CheckCircle2,
    ExternalLink,
    Copy,
    Check,
    MessageCircle,
    QrCode,
    KeyRound,
    ArrowRight,
} from 'lucide-vue-next';
import BrandLogo from '@/Components/BrandLogo.vue';

const props = defineProps({
    handoff: { type: Object, required: true },
    isStaff: { type: Boolean, default: false },
});

const copiedKey = ref('');

const copyText = async (key, value) => {
    if (!value) return;
    try {
        await navigator.clipboard.writeText(value);
        copiedKey.value = key;
        setTimeout(() => {
            if (copiedKey.value === key) copiedKey.value = '';
        }, 1800);
    } catch {
        // Ignore clipboard errors
    }
};
</script>

<template>
    <Head :title="`Stand QR ${handoff.code} Aktif!`" />

    <div class="min-h-screen bg-[#FAFAFA] px-4 py-6 sm:py-10">
        <div class="mx-auto w-full max-w-lg space-y-5">
            <div class="flex justify-center">
                <Link href="/" class="inline-flex items-center gap-2">
                    <BrandLogo size-class="h-8 w-8" />
                    <span class="text-base font-extrabold tracking-tight text-stone-950">{{ $page.props.site?.brand_name || $page.props.appName }}</span>
                </Link>
            </div>
            <div class="flex flex-col items-center rounded-3xl border border-emerald-200 bg-white p-5 text-center shadow-sm sm:p-7">
                <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-emerald-100 text-emerald-700">
                    <CheckCircle2 class="h-8 w-8" />
                </div>

                <div class="mt-3.5 inline-flex items-center gap-1.5 rounded-full bg-stone-900 px-3.5 py-1 font-mono text-xs font-bold text-white">
                    <QrCode class="h-3.5 w-3.5 shrink-0 text-emerald-400" />
                    <span>{{ handoff.code }} • AKTIF</span>
                </div>

                <h1 class="mt-3 text-xl font-extrabold text-stone-950 sm:text-2xl">
                    {{ handoff.business_name }} Siap Menerima Review!
                </h1>
                <p class="mt-1.5 text-xs leading-relaxed text-stone-600 sm:text-sm">
                    Stand QR fisik Anda sekarang sudah terhubung ke Google Review. Silakan tes scan ulang dari HP pemilik usaha sekarang juga!
                </p>

                <!-- Primary Test Scan Button -->
                <div class="mt-5 flex w-full flex-col gap-2.5 sm:flex-row sm:justify-center">
                    <a
                        :href="handoff.scan_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 text-xs font-extrabold text-white shadow-sm hover:bg-emerald-800 sm:w-auto"
                    >
                        <span>Tes Buka Halaman Scan QR</span>
                        <ExternalLink class="h-3.5 w-3.5 shrink-0" />
                    </a>

                    <a
                        v-if="handoff.whatsapp_url"
                        :href="handoff.whatsapp_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-[#25D366] px-5 text-xs font-extrabold text-stone-950 shadow-sm hover:brightness-95 sm:w-auto"
                    >
                        <MessageCircle class="h-4 w-4 shrink-0" />
                        <span>Kirim Akses ke WhatsApp Pemilik</span>
                    </a>
                </div>
            </div>

            <!-- Account Claim & Links Card -->
            <div class="space-y-4 rounded-2xl border border-stone-200 bg-white p-5 shadow-xs sm:p-6">
                <div v-if="handoff.claim_url">
                    <label class="flex items-start gap-1.5 text-xs font-extrabold tracking-wide text-stone-700 uppercase sm:items-center">
                        <KeyRound class="mt-0.5 h-3.5 w-3.5 shrink-0 text-amber-600 sm:mt-0" />
                        <span>Link Klaim Akun Dashboard Pemilik (Tanpa Password Awal)</span>
                    </label>
                    <p class="mt-1 text-[11px] leading-relaxed text-stone-500">
                        Pemilik cukup membuka link ini untuk mengatur email & password sendiri serta memantau grafik keluh kesah pelanggan.
                    </p>
                    <div class="mt-2.5 flex items-center gap-2">
                        <input
                            :value="handoff.claim_url"
                            readonly
                            class="h-10 min-w-0 flex-1 rounded-xl border border-stone-200 bg-stone-50 px-3 font-mono text-xs text-stone-800"
                        />
                        <button
                            type="button"
                            @click="copyText('claim', handoff.claim_url)"
                            class="inline-flex h-10 shrink-0 items-center gap-1.5 rounded-xl bg-stone-900 px-3.5 text-xs font-bold text-white hover:bg-stone-800"
                        >
                            <Check v-if="copiedKey === 'claim'" class="h-3.5 w-3.5 text-emerald-400" />
                            <Copy v-else class="h-3.5 w-3.5" />
                            <span>{{ copiedKey === 'claim' ? 'Tersalin' : 'Salin' }}</span>
                        </button>
                    </div>
                    <div v-if="!isStaff" class="mt-3">
                        <Link
                            :href="handoff.claim_url"
                            class="inline-flex items-center gap-1.5 text-xs font-extrabold text-emerald-700 hover:underline"
                        >
                            <span>Atau langsung atur password & masuk ke Dashboard sekarang</span>
                            <ArrowRight class="h-3.5 w-3.5 shrink-0" />
                        </Link>
                    </div>
                </div>

                <div class="border-t border-stone-100 pt-3.5">
                    <label class="text-xs font-bold text-stone-600">Link Scan QR Publik</label>
                    <div class="mt-1.5 flex items-center gap-2">
                        <input
                            :value="handoff.scan_url"
                            readonly
                            class="h-10 min-w-0 flex-1 rounded-xl border border-stone-200 bg-stone-50 px-3 font-mono text-xs text-stone-700"
                        />
                        <button
                            type="button"
                            @click="copyText('scan', handoff.scan_url)"
                            class="inline-flex h-10 shrink-0 items-center gap-1.5 rounded-xl border border-stone-300 bg-white px-3.5 text-xs font-semibold text-stone-700 hover:bg-stone-50"
                        >
                            <Check v-if="copiedKey === 'scan'" class="h-3.5 w-3.5 text-emerald-600" />
                            <Copy v-else class="h-3.5 w-3.5" />
                            <span>{{ copiedKey === 'scan' ? 'Tersalin' : 'Salin' }}</span>
                        </button>
                    </div>
                </div>

                <div v-if="isStaff" class="flex flex-col gap-2.5 border-t border-stone-100 pt-4 sm:flex-row sm:items-center sm:justify-between">
                    <Link
                        href="/admin/qr-cards"
                        class="text-xs font-bold text-stone-600 hover:text-stone-950"
                    >
                        ← Kembali ke Stok Smart QR
                    </Link>
                    <Link
                        :href="`/admin/businesses/${handoff.business_id}/qr`"
                        class="text-xs font-bold text-emerald-700 hover:underline"
                    >
                        Buka Konfigurasi Usaha →
                    </Link>
                </div>
            </div>
        </div>
    </div>
</template>
