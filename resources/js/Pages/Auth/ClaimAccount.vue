<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { QrCode, ShieldCheck, Store, ArrowRight } from 'lucide-vue-next';

const props = defineProps({
    token: { type: String, required: true },
    customer: { type: Object, required: true },
});

const form = useForm({
    name: props.customer.name || '',
    email: props.customer.email || '',
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(`/claim-account/${props.token}`);
};
</script>

<template>
    <Head title="Aktivasi Akun Dashboard — Keluh Kesah" />

    <div class="flex min-h-screen flex-col items-center justify-center bg-[#FAFAF8] px-4 py-8 sm:py-12">
        <div class="w-full max-w-md">
            <div class="mb-6 flex flex-col items-center text-center">
                <Link href="/" class="inline-flex items-center gap-2.5">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-emerald-700 text-white shadow-sm">
                        <QrCode class="h-6 w-6" />
                    </div>
                    <span class="text-2xl font-extrabold tracking-tight text-stone-950">Keluh Kesah</span>
                </Link>

                <div class="mt-3.5 inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-3.5 py-1 text-xs font-bold text-emerald-900">
                    <ShieldCheck class="h-3.5 w-3.5 shrink-0 text-emerald-700" />
                    <span>QR Usaha Anda Sudah Aktif!</span>
                </div>

                <h1 class="mt-3.5 text-2xl font-extrabold text-stone-950">
                    Klaim Akun Dashboard Anda
                </h1>
                <p class="mt-1 text-xs leading-relaxed text-stone-600 sm:text-sm">
                    Atur email & kata sandi Anda untuk memantau statistik scan, rating, dan keluh kesah pelanggan.
                </p>
            </div>

            <div class="rounded-2xl border border-stone-200/90 bg-white p-5 shadow-sm sm:p-7">
                <!-- Linked Businesses Badge -->
                <div
                    v-if="customer.businesses?.length"
                    class="mb-5 rounded-xl border border-stone-200 bg-stone-50 px-3.5 py-2.5 text-xs"
                >
                    <div class="flex items-center gap-1.5 font-bold text-stone-700">
                        <Store class="h-3.5 w-3.5 shrink-0 text-emerald-700" />
                        <span>Usaha Terhubung:</span>
                    </div>
                    <div class="mt-1 font-extrabold text-stone-950">
                        {{ customer.businesses.join(', ') }}
                    </div>
                </div>

                <form @submit.prevent="submit" class="space-y-4">
                    <div>
                        <label class="mb-1.5 block text-xs font-semibold text-stone-800">Nama Lengkap</label>
                        <input
                            v-model="form.name"
                            type="text"
                            class="h-11 w-full rounded-xl border border-stone-300 bg-white px-3.5 text-sm text-stone-900 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                            required
                        />
                        <p v-if="form.errors.name" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.name }}
                        </p>
                    </div>

                    <div>
                        <label class="mb-1.5 block text-xs font-semibold text-stone-800">Email Login Anda *</label>
                        <input
                            v-model="form.email"
                            type="email"
                            placeholder="nama@gmail.com"
                            class="h-11 w-full rounded-xl border border-stone-300 bg-white px-3.5 text-sm text-stone-900 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                            required
                        />
                        <p v-if="form.errors.email" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.email }}
                        </p>
                    </div>

                    <div>
                        <label class="mb-1.5 block text-xs font-semibold text-stone-800">Buat Kata Sandi Baru *</label>
                        <input
                            v-model="form.password"
                            type="password"
                            placeholder="Minimal 8 karakter"
                            class="h-11 w-full rounded-xl border border-stone-300 bg-white px-3.5 text-sm text-stone-900 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                            required
                        />
                        <p v-if="form.errors.password" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.password }}
                        </p>
                    </div>

                    <div>
                        <label class="mb-1.5 block text-xs font-semibold text-stone-800">Ulangi Kata Sandi *</label>
                        <input
                            v-model="form.password_confirmation"
                            type="password"
                            placeholder="Ketik ulang kata sandi"
                            class="h-11 w-full rounded-xl border border-stone-300 bg-white px-3.5 text-sm text-stone-900 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/15 focus:outline-none"
                            required
                        />
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-5 text-sm font-extrabold text-white shadow-sm hover:bg-emerald-800 disabled:opacity-60"
                    >
                        <span>{{ form.processing ? 'Menyimpan...' : 'Simpan & Masuk ke Dashboard' }}</span>
                        <ArrowRight class="h-4 w-4 shrink-0" />
                    </button>
                </form>
            </div>
        </div>
    </div>
</template>
