<script setup>
import { Head } from '@inertiajs/vue3';
import BrandLogo from '@/Components/BrandLogo.vue';

defineProps({
    businessName: { type: String, required: true },
});
</script>

<template>
    <Head :title="`${businessName} — Tidak Aktif`" />

    <div class="flex min-h-screen items-center justify-center bg-[#FAFAFA] px-4">
        <div class="w-full max-w-md rounded-3xl border border-stone-200 bg-white p-8 text-center shadow-sm">
            <div class="mx-auto flex justify-center">
                <BrandLogo size-class="h-14 w-14" />
            </div>
            <h1 class="mt-4 text-xl font-extrabold text-stone-900">{{ businessName }}</h1>
            <p class="mt-2 text-sm leading-relaxed text-stone-500">
                Halaman QR Review untuk usaha ini sedang dinonaktifkan sementara oleh pemilik usaha.
            </p>
        </div>
    </div>
</template>
