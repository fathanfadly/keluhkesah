<script setup>
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import BusinessForm from '@/Components/BusinessForm.vue';
import { ArrowLeft } from 'lucide-vue-next';

const props = defineProps({
    business: { type: Object, required: true },
    categories: { type: Array, required: true },
    brandColors: { type: Array, required: true },
    hasPlacesApi: { type: Boolean, default: false },
});

const page = usePage();
const isStaff = computed(() => Boolean(page.props.auth?.user?.is_staff));
const backToQrHref = computed(() =>
    isStaff.value ? `/admin/businesses/${props.business.id}/qr` : `/businesses/${props.business.id}/qr`,
);
const cancelHref = computed(() => (isStaff.value ? '/admin/businesses' : '/businesses'));

const form = useForm({
    _method: 'PUT',
    name: props.business.name ?? '',
    slug: props.business.slug ?? '',
    category: props.business.category ?? props.categories[0],
    address: props.business.address ?? '',
    phone: props.business.phone ?? '',
    google_place_id: props.business.google_place_id ?? '',
    google_review_url: props.business.google_review_url ?? '',
    welcome_message: props.business.welcome_message ?? '',
    brand_color: props.business.brand_color ?? '#0F766E',
    redirect_mode: props.business.redirect_mode ?? 'landing',
    is_active: Boolean(props.business.is_active),
    background: null,
    remove_background: false,
});

const submit = () => {
    form.post(`/businesses/${props.business.id}`, {
        forceFormData: true,
    });
};
</script>

<template>
    <Head :title="`Edit ${business.name}`" />

    <AppLayout>
        <div class="mb-7">
            <Link
                :href="backToQrHref"
                class="mb-3 inline-flex items-center gap-1.5 text-xs font-semibold text-stone-500 hover:text-stone-900"
            >
                <ArrowLeft class="h-3.5 w-3.5" />
                Kembali ke QR & Stand
            </Link>
            <h1 class="text-2xl font-extrabold tracking-tight text-stone-950 sm:text-3xl">
                Edit Profil Usaha
            </h1>
            <p class="mt-1 text-sm text-stone-600">
                Perbarui informasi usaha, link Google Review, atau background Stand QR.
            </p>
        </div>

        <BusinessForm
            :form="form"
            :categories="categories"
            :brand-colors="brandColors"
            :has-places-api="hasPlacesApi"
            :is-edit="true"
            :existing-background-url="business.background_url"
            :cancel-href="cancelHref"
            submit-label="Simpan Perubahan"
            @submit="submit"
        />
    </AppLayout>
</template>
