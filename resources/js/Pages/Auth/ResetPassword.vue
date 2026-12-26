<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, KeyRound, Lock } from 'lucide-vue-next';
import BrandLogo from '@/Components/BrandLogo.vue';

const props = defineProps({
    token: { type: String, required: true },
    email: { type: String, default: '' },
});

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post('/reset-password', {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <div class="flex min-h-screen flex-col items-center justify-center bg-[#FAFAFA] px-4 py-12">
        <Head title="Atur Ulang Kata Sandi" />

        <div class="w-full max-w-md">
            <div class="mb-7 text-center">
                <Link href="/" class="inline-flex items-center gap-2.5">
                    <BrandLogo size-class="h-11 w-11" />
                    <span class="text-2xl font-extrabold tracking-tight text-stone-950">
                        {{ $page.props.site?.brand_name || $page.props.appName }}
                    </span>
                </Link>
                <h1 class="mt-5 text-2xl font-extrabold text-stone-950">Buat Kata Sandi Baru</h1>
                <p class="mt-1.5 text-sm text-stone-600">
                    Masukkan kata sandi baru minimal 8 karakter untuk mengamankan akun Anda.
                </p>
            </div>

            <div class="rounded-2xl border border-stone-200/90 bg-white p-5 shadow-sm sm:p-7">
                <form @submit.prevent="submit" class="space-y-4">
                    <div>
                        <label class="mb-1.5 block text-sm font-semibold text-stone-800">Email</label>
                        <input
                            v-model="form.email"
                            type="email"
                            autocomplete="email"
                            class="w-full rounded-xl border border-stone-300 bg-white px-3.5 py-2.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                            required
                        />
                        <p v-if="form.errors.email" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.email }}
                        </p>
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-semibold text-stone-800">Kata Sandi Baru</label>
                        <div class="relative">
                            <Lock class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-stone-400" />
                            <input
                                v-model="form.password"
                                type="password"
                                autocomplete="new-password"
                                placeholder="Minimal 8 karakter"
                                class="w-full rounded-xl border border-stone-300 bg-white py-2.5 pr-3.5 pl-10 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                                required
                            />
                        </div>
                        <p v-if="form.errors.password" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.password }}
                        </p>
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-semibold text-stone-800">Konfirmasi Kata Sandi Baru</label>
                        <div class="relative">
                            <KeyRound class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-stone-400" />
                            <input
                                v-model="form.password_confirmation"
                                type="password"
                                autocomplete="new-password"
                                placeholder="Ulangi kata sandi baru"
                                class="w-full rounded-xl border border-stone-300 bg-white py-2.5 pr-3.5 pl-10 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                                required
                            />
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white shadow-sm transition-colors hover:bg-emerald-800 disabled:opacity-60"
                    >
                        <span>{{ form.processing ? 'Menyimpan...' : 'Simpan Kata Sandi Baru' }}</span>
                    </button>
                </form>

                <div class="mt-6 text-center">
                    <Link
                        href="/login"
                        class="inline-flex items-center gap-1.5 text-sm font-semibold text-stone-600 hover:text-emerald-700"
                    >
                        <ArrowLeft class="h-4 w-4" />
                        <span>Kembali ke Halaman Masuk</span>
                    </Link>
                </div>
            </div>
        </div>
    </div>
</template>
