<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowRight, CheckCircle2, Sparkles } from 'lucide-vue-next';
import BrandLogo from '@/Components/BrandLogo.vue';

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);

const form = useForm({
    email: '',
    password: '',
    remember: true,
});

const startingDemo = ref(false);

const startIsolatedDemo = () => {
    if (startingDemo.value) return;
    startingDemo.value = true;
    router.post(
        '/demo/start',
        {},
        {
            onFinish: () => {
                startingDemo.value = false;
            },
        },
    );
};

const submit = () => {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <Head title="Masuk" />

    <div class="flex min-h-screen flex-col items-center justify-center bg-[#FAFAFA] px-4 py-12">
        <div class="w-full max-w-md">
            <div class="mb-7 text-center">
                <Link href="/" class="inline-flex items-center gap-2.5">
                    <BrandLogo size-class="h-11 w-11" />
                    <span class="text-2xl font-extrabold tracking-tight text-stone-950">{{ $page.props.site?.brand_name || $page.props.appName }}</span>
                </Link>
                <h1 class="mt-5 text-2xl font-extrabold text-stone-950">Masuk ke Dashboard Usaha</h1>
                <p class="mt-1.5 text-sm text-stone-600">
                    Kelola usaha, unduh QR Code, dan pantau ulasan serta keluh kesah pelanggan Anda.
                </p>
            </div>

            <div class="rounded-2xl border border-stone-200/90 bg-white p-5 shadow-sm sm:p-7">
                <div
                    v-if="flashSuccess"
                    class="mb-4 flex items-start gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-xs font-medium text-emerald-900"
                >
                    <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
                    <span>{{ flashSuccess }}</span>
                </div>

                <div
                    v-if="flashError"
                    class="mb-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs font-medium text-rose-800"
                >
                    {{ flashError }}
                </div>

                <!-- Isolated Per-User Demo Trigger -->
                <div class="mb-5 flex flex-col gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50/70 p-3.5 text-xs sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0 text-emerald-950">
                        <div class="font-bold">Ingin lihat tampilan dashboard dulu?</div>
                        <p class="mt-0.5 text-[11px] leading-relaxed text-emerald-900/80">
                            Coba ruang demo pribadi khusus untuk Anda (tanpa berbagi akun, QR &amp; PDF terkunci hingga berlangganan).
                        </p>
                    </div>
                    <button
                        type="button"
                        :disabled="startingDemo"
                        @click="startIsolatedDemo"
                        class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-lg bg-[#26463B] px-3 py-2 text-[11px] font-bold text-white transition-colors hover:bg-emerald-800 disabled:opacity-60"
                    >
                        <Sparkles class="h-3.5 w-3.5 text-[#F2EBE0]" />
                        {{ startingDemo ? 'Menyiapkan...' : 'Coba Demo' }}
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
                        <div class="mb-1.5 flex items-center justify-between gap-2">
                            <label class="block text-sm font-semibold text-stone-800">Kata Sandi</label>
                            <Link
                                href="/forgot-password"
                                class="text-xs font-semibold text-emerald-700 hover:underline"
                            >
                                Lupa kata sandi?
                            </Link>
                        </div>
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
