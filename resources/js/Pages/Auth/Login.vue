<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { QrCode, ArrowRight, Sparkles } from 'lucide-vue-next';

const form = useForm({
    email: '',
    password: '',
    remember: true,
});

const fillDemo = () => {
    form.email = 'demo@keluhkesah.my.id';
    form.password = 'password';
};

const submit = () => {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <Head title="Masuk" />

    <div class="flex min-h-screen flex-col items-center justify-center bg-[#FAFAF8] px-4 py-12">
        <div class="w-full max-w-md">
            <div class="mb-7 text-center">
                <Link href="/" class="inline-flex items-center gap-2.5">
                    <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-emerald-700 text-white shadow-sm">
                        <QrCode class="h-6 w-6" />
                    </div>
                    <span class="text-2xl font-extrabold tracking-tight text-stone-950">Keluh Kesah</span>
                </Link>
                <h1 class="mt-5 text-2xl font-extrabold text-stone-950">Masuk ke Dashboard Usaha</h1>
                <p class="mt-1.5 text-sm text-stone-600">
                    Kelola usaha, unduh QR Code, dan pantau ulasan serta keluh kesah pelanggan Anda.
                </p>
            </div>

            <div class="rounded-2xl border border-stone-200/90 bg-white p-5 shadow-sm sm:p-7">
                <!-- Quick Demo Helper -->
                <div class="mb-5 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-200 bg-emerald-50/70 px-3.5 py-2.5 text-xs">
                    <div class="min-w-0 text-emerald-950">
                        <span class="font-bold">Akun Demo:</span>
                        <span class="ml-1 font-mono break-all">demo@keluhkesah.my.id</span>
                    </div>
                    <button
                        type="button"
                        @click="fillDemo"
                        class="inline-flex shrink-0 items-center gap-1 rounded-lg bg-emerald-700 px-2.5 py-1.5 text-[11px] font-semibold text-white hover:bg-emerald-800"
                    >
                        <Sparkles class="h-3 w-3" />
                        Isi Otomatis
                    </button>
                </div>

                <form @submit.prevent="submit" class="space-y-4">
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
                            autocomplete="current-password"
                            placeholder="••••••••"
                            class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                            required
                        />
                        <p v-if="form.errors.password" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.password }}
                        </p>
                    </div>

                    <label class="flex items-center gap-2 text-xs font-medium text-stone-600">
                        <input
                            v-model="form.remember"
                            type="checkbox"
                            class="h-4 w-4 rounded border-stone-300 text-emerald-700 focus:ring-emerald-600"
                        />
                        Ingat saya di perangkat ini
                    </label>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white shadow-sm transition-colors hover:bg-emerald-800 disabled:opacity-60"
                    >
                        <span>{{ form.processing ? 'Memproses...' : 'Masuk' }}</span>
                        <ArrowRight class="h-4 w-4" />
                    </button>
                </form>

                <p class="mt-6 text-center text-sm text-stone-600">
                    Belum punya akun?
                    <Link href="/register" class="font-bold text-emerald-700 hover:underline">
                        Daftar gratis sekarang
                    </Link>
                </p>
            </div>
        </div>
    </div>
</template>
