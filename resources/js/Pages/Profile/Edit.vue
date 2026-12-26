<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    User as UserIcon,
    Mail,
    Phone,
    Lock,
    KeyRound,
    Save,
    ShieldAlert,
    Sparkles,
    QrCode,
} from 'lucide-vue-next';

const props = defineProps({
    profile: { type: Object, required: true },
});

const profileForm = useForm({
    name: props.profile.name || '',
    email: props.profile.email || '',
    phone: props.profile.phone || '',
});

const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const submitProfile = () => {
    profileForm.put('/profile', {
        preserveScroll: true,
    });
};

const submitPassword = () => {
    passwordForm.put('/profile/password', {
        preserveScroll: true,
        onSuccess: () => passwordForm.reset(),
        onError: () => passwordForm.reset('current_password', 'password', 'password_confirmation'),
    });
};

const exitDemoToRegister = () => {
    router.post('/demo/exit-to-register');
};
</script>

<template>
    <AppLayout>
        <Head title="Pengaturan Akun" />

        <div class="mx-auto max-w-3xl space-y-6">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-stone-950">Pengaturan Akun</h1>
                <p class="mt-1 text-sm text-stone-600">
                    Kelola informasi profil, nomor WhatsApp, dan keamanan kata sandi akun Anda.
                </p>
            </div>

            <!-- Demo Account Guard Banner -->
            <div
                v-if="profile.is_demo"
                class="flex flex-col gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-start gap-2.5 text-xs text-amber-950">
                    <ShieldAlert class="mt-0.5 h-4 w-4 shrink-0 text-amber-700" />
                    <div>
                        <div class="font-bold">Akun Demo Sementara</div>
                        <p class="mt-0.5 text-amber-900/80">
                            Profil dan kata sandi tidak dapat diubah pada akun demo. Daftar akun permanen gratis untuk menyimpan data usaha Anda.
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    @click="exitDemoToRegister"
                    class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-xl bg-[#26463B] px-4 py-2 text-xs font-bold text-white hover:bg-emerald-800"
                >
                    <Sparkles class="h-3.5 w-3.5 text-[#F2EBE0]" />
                    <span>Buat Akun Permanen</span>
                </button>
            </div>

            <!-- Account Summary Strip -->
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div class="rounded-2xl border border-stone-200/80 bg-white p-4 shadow-2xs">
                    <div class="text-xs font-medium text-stone-500">Bergabung Sejak</div>
                    <div class="mt-1 text-sm font-bold text-stone-900">
                        {{ profile.created_at_formatted || '—' }}
                    </div>
                </div>
                <div class="rounded-2xl border border-stone-200/80 bg-white p-4 shadow-2xs">
                    <div class="flex items-center justify-between text-xs font-medium text-stone-500">
                        <span>Sisa Kuota Barcode Usaha</span>
                        <QrCode class="h-4 w-4 text-emerald-700" />
                    </div>
                    <div class="mt-1 text-sm font-bold text-stone-900">
                        {{ profile.digital_qr_quota }} slot tersedia
                        <span v-if="profile.digital_qr_quota_total > 0" class="font-normal text-stone-500">
                            (dari total {{ profile.digital_qr_quota_total }})
                        </span>
                    </div>
                </div>
            </div>

            <!-- Profile Details Card -->
            <section class="rounded-2xl border border-stone-200/90 bg-white p-5 shadow-2xs sm:p-6">
                <div class="mb-4 border-b border-stone-100 pb-3">
                    <h2 class="text-base font-extrabold text-stone-950">Informasi Profil</h2>
                    <p class="mt-0.5 text-xs text-stone-500">
                        Data ini digunakan pada invoice pesanan, handoff WhatsApp, dan notifikasi akun.
                    </p>
                </div>

                <form @submit.prevent="submitProfile" class="space-y-4">
                    <div>
                        <label class="mb-1.5 block text-xs font-bold text-stone-800">Nama Lengkap</label>
                        <div class="relative">
                            <UserIcon class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-stone-400" />
                            <input
                                v-model="profileForm.name"
                                type="text"
                                :disabled="profile.is_demo"
                                class="w-full rounded-xl border border-stone-300 bg-white py-2.5 pr-3.5 pl-10 text-sm text-stone-900 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none disabled:bg-stone-50 disabled:text-stone-400"
                                required
                            />
                        </div>
                        <p v-if="profileForm.errors.name" class="mt-1 text-xs font-medium text-rose-600">
                            {{ profileForm.errors.name }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1.5 block text-xs font-bold text-stone-800">Email</label>
                            <div class="relative">
                                <Mail class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-stone-400" />
                                <input
                                    v-model="profileForm.email"
                                    type="email"
                                    :disabled="profile.is_demo"
                                    class="w-full rounded-xl border border-stone-300 bg-white py-2.5 pr-3.5 pl-10 text-sm text-stone-900 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none disabled:bg-stone-50 disabled:text-stone-400"
                                    required
                                />
                            </div>
                            <p v-if="profileForm.errors.email" class="mt-1 text-xs font-medium text-rose-600">
                                {{ profileForm.errors.email }}
                            </p>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-bold text-stone-800">Nomor WhatsApp</label>
                            <div class="relative">
                                <Phone class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-stone-400" />
                                <input
                                    v-model="profileForm.phone"
                                    type="text"
                                    :disabled="profile.is_demo"
                                    placeholder="0812xxxxxxxx"
                                    class="w-full rounded-xl border border-stone-300 bg-white py-2.5 pr-3.5 pl-10 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none disabled:bg-stone-50 disabled:text-stone-400"
                                />
                            </div>
                            <p v-if="profileForm.errors.phone" class="mt-1 text-xs font-medium text-rose-600">
                                {{ profileForm.errors.phone }}
                            </p>
                        </div>
                    </div>

                    <div class="flex justify-end pt-1">
                        <button
                            type="submit"
                            :disabled="profileForm.processing || profile.is_demo"
                            class="inline-flex items-center gap-2 rounded-xl bg-emerald-700 px-4 py-2.5 text-xs font-bold text-white shadow-xs transition-colors hover:bg-emerald-800 disabled:opacity-50"
                        >
                            <Save class="h-3.5 w-3.5" />
                            <span>{{ profileForm.processing ? 'Menyimpan...' : 'Simpan Profil' }}</span>
                        </button>
                    </div>
                </form>
            </section>

            <!-- Update Password Card -->
            <section class="rounded-2xl border border-stone-200/90 bg-white p-5 shadow-2xs sm:p-6">
                <div class="mb-4 border-b border-stone-100 pb-3">
                    <h2 class="text-base font-extrabold text-stone-950">Ganti Kata Sandi</h2>
                    <p class="mt-0.5 text-xs text-stone-500">
                        Gunakan kata sandi yang kuat dan unik minimal 8 karakter.
                    </p>
                </div>

                <form @submit.prevent="submitPassword" class="space-y-4">
                    <div>
                        <label class="mb-1.5 block text-xs font-bold text-stone-800">Kata Sandi Saat Ini</label>
                        <div class="relative">
                            <Lock class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-stone-400" />
                            <input
                                v-model="passwordForm.current_password"
                                type="password"
                                autocomplete="current-password"
                                :disabled="profile.is_demo"
                                placeholder="••••••••"
                                class="w-full rounded-xl border border-stone-300 bg-white py-2.5 pr-3.5 pl-10 text-sm text-stone-900 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none disabled:bg-stone-50 disabled:text-stone-400"
                                required
                            />
                        </div>
                        <p v-if="passwordForm.errors.current_password" class="mt-1 text-xs font-medium text-rose-600">
                            {{ passwordForm.errors.current_password }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1.5 block text-xs font-bold text-stone-800">Kata Sandi Baru</label>
                            <div class="relative">
                                <KeyRound class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-stone-400" />
                                <input
                                    v-model="passwordForm.password"
                                    type="password"
                                    autocomplete="new-password"
                                    :disabled="profile.is_demo"
                                    placeholder="Minimal 8 karakter"
                                    class="w-full rounded-xl border border-stone-300 bg-white py-2.5 pr-3.5 pl-10 text-sm text-stone-900 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none disabled:bg-stone-50 disabled:text-stone-400"
                                    required
                                />
                            </div>
                            <p v-if="passwordForm.errors.password" class="mt-1 text-xs font-medium text-rose-600">
                                {{ passwordForm.errors.password }}
                            </p>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-bold text-stone-800">Konfirmasi Kata Sandi Baru</label>
                            <div class="relative">
                                <KeyRound class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-stone-400" />
                                <input
                                    v-model="passwordForm.password_confirmation"
                                    type="password"
                                    autocomplete="new-password"
                                    :disabled="profile.is_demo"
                                    placeholder="Ulangi kata sandi baru"
                                    class="w-full rounded-xl border border-stone-300 bg-white py-2.5 pr-3.5 pl-10 text-sm text-stone-900 focus:border-emerald-600 focus:ring-2 focus:ring-emerald-600/20 focus:outline-none disabled:bg-stone-50 disabled:text-stone-400"
                                    required
                                />
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-end pt-1">
                        <button
                            type="submit"
                            :disabled="passwordForm.processing || profile.is_demo"
                            class="inline-flex items-center gap-2 rounded-xl bg-stone-900 px-4 py-2.5 text-xs font-bold text-white shadow-xs transition-colors hover:bg-stone-800 disabled:opacity-50"
                        >
                            <Lock class="h-3.5 w-3.5" />
                            <span>{{ passwordForm.processing ? 'Memperbarui...' : 'Perbarui Kata Sandi' }}</span>
                        </button>
                    </div>
                </form>
            </section>
        </div>
    </AppLayout>
</template>
