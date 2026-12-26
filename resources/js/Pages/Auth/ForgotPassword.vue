<script setup>
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, CheckCircle2, Mail, Send } from 'lucide-vue-next';
import BrandLogo from '@/Components/BrandLogo.vue';

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);

const form = useForm({
    email: '',
});

const submit = () => {
    form.post('/forgot-password', {
        preserveScroll: true,
    });
};
</script>

<template>
    <div class="flex min-h-screen flex-col items-center justify-center bg-[#FAFAFA] px-4 py-12">
        <Head title="Lupa Kata Sandi" />

        <div class="w-full max-w-md">
            <div class="mb-7 text-center">
                <Link href="/" class="inline-flex items-center gap-2.5">
                    <BrandLogo size-class="h-11 w-11" />
                    <span class="text-2xl font-extrabold tracking-tight text-stone-950">
                        {{ $page.props.site?.brand_name || $page.props.appName }}
                    </span>
                </Link>
                <h1 class="mt-5 text-2xl font-extrabold text-stone-950">Lupa Kata Sandi?</h1>
                <p class="mt-1.5 text-sm text-stone-600">
                    Masukkan email akun Anda, kami akan mengirimkan tautan untuk mengatur ulang kata sandi.
                </p>
            </div>

            <div class="rounded-2xl border border-stone-200/90 bg-white p-5 shadow-sm sm:p-7">
                <div
                    v-if="flashSuccess"
                    class="mb-4 flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-xs font-medium text-emerald-900"
                >
                    <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
                    <span>{{ flashSuccess }}</span>
                </div>

                <div
                    v-if="flashError"
                    class="mb-4 rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-xs font-medium text-rose-800"
                >
                    {{ flashError }}
                </div>

                <form @submit.prevent="submit" class="space-y-4">
                    <div>
                        <label class="mb-1.5 block text-sm font-semibold text-stone-800">Email Terdaftar</label>
                        <div class="relative">
                            <Mail class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-stone-400" />
                            <input
                                v-model="form.email"
                                type="email"
                                autocomplete="email"
                                placeholder="nama@usaha.com"
                                class="w-full rounded-xl border border-stone-300 bg-white py-2.5 pr-3.5 pl-10 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none"
                                required
                            />
                        </div>
                        <p v-if="form.errors.email" class="mt-1 text-xs font-medium text-rose-600">
                            {{ form.errors.email }}
                        </p>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white shadow-sm transition-colors hover:bg-emerald-800 disabled:opacity-60"
                    >
                        <Send class="h-4 w-4" />
                        <span>{{ form.processing ? 'Mengirim Tautan...' : 'Kirim Tautan Reset' }}</span>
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
