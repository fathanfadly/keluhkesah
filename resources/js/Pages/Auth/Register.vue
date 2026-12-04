<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { QrCode, ArrowRight } from 'lucide-vue-next';

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post('/register', {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <Head title="Daftar Akun Usaha" />

    <div class="flex min-h-screen flex-col items-center justify-center bg-[#FAFAF8] px-4 py-12">
        <div class="w-full max-w-md">
            <div class="mb-7 text-center">
                <Link href="/" class="inline-flex items-center gap-2.5">
                    <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-emerald-700 text-white shadow-sm">
                        <QrCode class="h-6 w-6" />
                    </div>
                    <span class="text-2xl font-extrabold tracking-tight text-stone-950">Keluh Kesah</span>
                </Link>
                <h1 class="mt-5 text-2xl font-extrabold text-stone-950">Buat Akun Pemilik Usaha</h1>
                <p class="mt-1.5 text-sm text-stone-600">
                    Daftar gratis, lalu langsung daftarkan usaha Anda untuk mendapatkan QR Code Google Review.
                </p>
            </div>

            <div class="rounded-2xl border border-stone-200/90 bg-white p-7 shadow-sm">
                <form @submit.prevent="submit" class="space-y-4">
                    <div>
                        <label class="mb-1.5 block text-sm font-semibold text-stone-800">Nama Lengkap</label>
                        <input
                            v-model="form.name"
                            type="text"
                            autocomplete="name"
                            placeholder="Budi Santoso"
                            class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                            required
                        />
                        <p v-if="form.errors.name" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.name }}
                        </p>
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-semibold text-stone-800">Email</label>
                        <input
                            v-model="form.email"
                            type="email"
                            autocomplete="email"
                            placeholder="nama@usaha.com"
                            class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                            required
                        />
                        <p v-if="form.errors.email" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.email }}
                        </p>
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-semibold text-stone-800">Kata Sandi</label>
                        <input
                            v-model="form.password"
                            type="password"
                            autocomplete="new-password"
                            placeholder="Minimal 8 karakter"
                            class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                            required
                        />
                        <p v-if="form.errors.password" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.password }}
                        </p>
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-semibold text-stone-800">Konfirmasi Kata Sandi</label>
                        <input
                            v-model="form.password_confirmation"
                            type="password"
                            autocomplete="new-password"
                            placeholder="Ulangi kata sandi"
                            class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                            required
                        />
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white shadow-sm transition-colors hover:bg-emerald-800 disabled:opacity-60"
                    >
                        <span>{{ form.processing ? 'Membuat Akun...' : 'Daftar & Mulai' }}</span>
                        <ArrowRight class="h-4 w-4" />
                    </button>
                </form>

                <p class="mt-6 text-center text-sm text-stone-600">
                    Sudah punya akun?
                    <Link href="/login" class="font-bold text-emerald-700 hover:underline">
                        Masuk di sini
                    </Link>
                </p>
            </div>
        </div>
    </div>
</template>
