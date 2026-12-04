<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import BusinessForm from '@/Components/BusinessForm.vue';
import { ArrowLeft } from 'lucide-vue-next';

const props = defineProps({
    categories: { type: Array, required: true },
    brandColors: { type: Array, required: true },
});

const form = useForm({
    name: '',
    category: props.categories[0] ?? 'Cafe & Restoran',
    address: '',
    phone: '',
    google_place_id: '',
    google_review_url: '',
    welcome_message: 'Terima kasih telah berkunjung! Bagikan pengalaman Anda di Google Review.',
    brand_color: '#0F766E',
    redirect_mode: 'landing',
    is_active: true,
    background: null,
});

const submit = () => {
    form.post('/businesses', {
        forceFormData: true,
    });
};
</script>

<template>
    <Head title="Daftarkan Usaha Baru" />

    <AppLayout>
        <div class="mb-7">
            <Link
                href="/businesses"
                class="mb-3 inline-flex items-center gap-1.5 text-xs font-semibold text-stone-500 hover:text-stone-900"
            >
                <ArrowLeft class="h-3.5 w-3.5" />
                Kembali ke Daftar Usaha
            </Link>
            <h1 class="text-2xl font-extrabold tracking-tight text-stone-950 sm:text-3xl">
                Daftarkan Usaha Baru
            </h1>
            <p class="mt-1 text-sm text-stone-600">
                Setelah disimpan, QR Code & stand meja review Google untuk usaha ini akan langsung dibuat otomatis.
            </p>
        </div>

        <BusinessForm
            :form="form"
            :categories="categories"
            :brand-colors="brandColors"
            submit-label="Daftarkan & Generate QR Code"
            @submit="submit"
        />
    </AppLayout>
</template>
