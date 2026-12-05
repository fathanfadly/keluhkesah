<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import QrScannerModal from '@/Components/QrScannerModal.vue';
import BrandLogo from '@/Components/BrandLogo.vue';
import {
    LayoutDashboard,
    Store,
    Plus,
    LogOut,
    QrCode,
    CheckCircle2,
    AlertCircle,
    X,
    Menu,
    MessageSquareWarning,
    ReceiptText,
    ScanLine,
    SlidersHorizontal,
} from 'lucide-vue-next';

const page = usePage();
const user = computed(() => page.props.auth?.user);
const site = computed(() => page.props.site || {});
const brandName = computed(() => site.value.brand_name || page.props.appName || 'Keluh Kesah');
const isStaff = computed(() => Boolean(user.value?.is_staff));
const isAdmin = computed(() => Boolean(user.value?.is_admin));
const isDemo = computed(() => Boolean(user.value?.is_demo));
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);

const dismissedFlash = ref(false);
const mobileMenuOpen = ref(false);
const showScannerModal = ref(false);

watch([flashSuccess, flashError], () => {
    dismissedFlash.value = false;
});

const currentPath = computed(() => page.url.split('?')[0]);

const adminNavItems = computed(() => {
    const items = [
        { href: '/admin', label: 'Dashboard', icon: LayoutDashboard, exact: true },
        { href: '/admin/businesses', label: 'Usaha Terinput', icon: Store, exact: false },
        { href: '/admin/sales', label: 'Penjualan', icon: ReceiptText, exact: false, extraPrefixes: ['/admin/marketplace'] },
        { href: '/admin/qr-cards', label: 'Stok QR', icon: QrCode, exact: false },
    ];
    if (isAdmin.value) {
        items.push({ href: '/admin/settings', label: 'Pengaturan', icon: SlidersHorizontal, exact: false });
    }
    return items;
});

const customerNavItems = [
    { href: '/dashboard', label: 'Dashboard', icon: LayoutDashboard, exact: true },
    { href: '/businesses', label: 'Usaha Saya', icon: Store, exact: false },
    { href: '/reviews', label: 'Ulasan', icon: MessageSquareWarning, exact: false },
];

const navItems = computed(() => (isStaff.value ? adminNavItems.value : customerNavItems));

const isNavActive = (item) => {
    if (item.exact) {
        return currentPath.value === item.href;
    }
    if (currentPath.value.startsWith(item.href)) {
        return true;
    }
    if (Array.isArray(item.extraPrefixes)) {
        return item.extraPrefixes.some((p) => currentPath.value.startsWith(p));
    }
    return false;
};

const logout = () => {
    router.post('/logout');
};

const exitDemoToRegister = () => {
    router.post('/demo/exit-to-register');
};
</script>

<template>
    <div class="min-h-screen bg-[#FAFAF8] text-stone-900">
        <!-- Isolated Demo Mode Top Notice Bar -->
        <div
            v-if="isDemo"
            class="no-print border-b border-amber-300/80 bg-[#061912] px-4 py-2.5 text-xs text-[#EFE7D6] sm:px-6"
        >
            <div class="mx-auto flex max-w-6xl flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-md bg-amber-400 px-1.5 py-0.5 text-[10px] font-extrabold tracking-wider text-stone-950 uppercase">
                        Mode Demo Pribadi
                    </span>
                    <span class="text-emerald-100/90">
                        Ruang coba khusus untuk Anda (terhapus otomatis 24 jam). Unduhan PDF &amp; QR aktif hanya tersedia untuk akun permanen berbayar.
                    </span>
                </div>
                <button
                    type="button"
                    @click="exitDemoToRegister"
                    class="inline-flex shrink-0 items-center justify-center rounded-lg bg-[#EFE7D6] px-3 py-1.5 text-[11px] font-extrabold text-[#061912] transition-colors hover:bg-white"
                >
                    Buat Akun Permanen &amp; Aktifkan QR →
                </button>
            </div>
        </div>

        <!-- Top Navigation (Clearly separated for Admin vs Customer) -->
        <header class="no-print sticky top-0 z-30 border-b border-stone-200/80 bg-white/95 backdrop-blur-md">
            <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
                <div class="flex min-w-0 items-center gap-6">
                    <Link :href="isStaff ? '/admin' : '/dashboard'" class="group flex shrink-0 items-center gap-2.5">
                        <BrandLogo size-class="h-9 w-9 transition-transform group-hover:scale-105" />
                        <div class="flex flex-col leading-tight">
                            <div class="flex items-center gap-1.5">
                                <span class="text-[15px] font-extrabold tracking-tight whitespace-nowrap text-stone-950">
                                    {{ brandName }}
                                </span>
                                <span
                                    v-if="isStaff"
                                    class="rounded-md bg-stone-900 px-1.5 py-0.5 text-[9px] font-extrabold tracking-wider text-emerald-400 uppercase"
                                >
                                    Admin
                                </span>
                                <span
                                    v-else-if="isDemo"
                                    class="rounded-md bg-amber-100 px-1.5 py-0.5 text-[9px] font-extrabold tracking-wider text-amber-900 uppercase ring-1 ring-amber-300"
                                >
                                    Demo
                                </span>
                            </div>
                            <span class="text-[11px] font-medium whitespace-nowrap text-stone-500">
                                {{ isStaff ? 'Panel Operasional & Data' : isDemo ? 'Pratinjau Mode Demo' : 'Dashboard Usaha' }}
                            </span>
                        </div>
                    </Link>

                    <nav class="hidden items-center gap-1 lg:flex">
                        <Link
                            v-for="item in navItems"
                            :key="item.href"
                            :href="item.href"
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-2 text-[13px] font-medium whitespace-nowrap transition-colors"
                            :class="
                                isNavActive(item)
                                    ? isStaff
                                        ? 'bg-stone-900 font-semibold text-white'
                                        : 'bg-emerald-50 font-semibold text-emerald-800'
                                    : 'text-stone-600 hover:bg-stone-100 hover:text-stone-900'
                            "
                        >
                            <component
                                :is="item.icon"
                                class="h-4 w-4 shrink-0"
                                :class="isNavActive(item) && isStaff ? 'text-emerald-400' : ''"
                            />
                            <span>{{ item.label }}</span>
                        </Link>
                    </nav>
                </div>

                <!-- Right Desktop Actions -->
                <div class="hidden shrink-0 items-center gap-3 lg:flex">
                    <button
                        v-if="isStaff"
                        type="button"
                        @click="showScannerModal = true"
                        class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-xl bg-emerald-700 px-3.5 text-xs font-bold whitespace-nowrap text-white shadow-xs transition-colors hover:bg-emerald-800"
                    >
                        <ScanLine class="h-4 w-4 shrink-0" />
                        <span>Scan QR</span>
                    </button>

                    <Link
                        v-else
                        href="/businesses/create"
                        class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-xl bg-emerald-700 px-3.5 text-xs font-bold whitespace-nowrap text-white shadow-xs transition-colors hover:bg-emerald-800"
                    >
                        <Plus class="h-3.5 w-3.5 shrink-0" />
                        <span>Usaha Baru</span>
                    </Link>

                    <div class="h-5 w-px bg-stone-200" />

                    <div class="flex items-center gap-2.5">
                        <div class="max-w-[160px] text-right leading-tight">
                            <div class="truncate text-xs font-bold text-stone-900">{{ user?.name }}</div>
                            <div class="truncate text-[11px] text-stone-500">{{ user?.email }}</div>
                        </div>
                        <button
                            type="button"
                            @click="logout"
                            title="Keluar"
                            class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-stone-200 text-stone-500 transition-colors hover:border-rose-200 hover:bg-rose-50 hover:text-rose-700"
                        >
                            <LogOut class="h-4 w-4" />
                        </button>
                    </div>
                </div>

                <!-- Mobile / Tablet Right Controls -->
                <div class="flex items-center gap-2 lg:hidden">
                    <button
                        v-if="isStaff"
                        type="button"
                        @click="showScannerModal = true"
                        class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-emerald-700 px-3 text-xs font-bold text-white shadow-xs"
                    >
                        <ScanLine class="h-4 w-4" />
                        <span>Scan QR</span>
                    </button>

                    <button
                        type="button"
                        @click="mobileMenuOpen = !mobileMenuOpen"
                        class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-stone-200 text-stone-700"
                        aria-label="Toggle Menu"
                    >
                        <Menu v-if="!mobileMenuOpen" class="h-5 w-5" />
                        <X v-else class="h-5 w-5" />
                    </button>
                </div>
            </div>

            <!-- Mobile / Tablet Nav Drawer -->
            <div v-if="mobileMenuOpen" class="border-t border-stone-200 bg-white px-4 py-3 lg:hidden">
                <div class="flex flex-col gap-1">
                    <Link
                        v-for="item in navItems"
                        :key="`m-${item.href}`"
                        :href="item.href"
                        @click="mobileMenuOpen = false"
                        class="flex items-center gap-2 rounded-lg px-3 py-2.5 text-sm font-medium"
                        :class="
                            isNavActive(item)
                                ? isStaff
                                    ? 'bg-stone-900 font-semibold text-white'
                                    : 'bg-emerald-50 font-semibold text-emerald-800'
                                : 'text-stone-700'
                        "
                    >
                        <component
                            :is="item.icon"
                            class="h-4 w-4"
                            :class="isNavActive(item) && isStaff ? 'text-emerald-400' : ''"
                        />
                        <span>{{ item.label }}</span>
                    </Link>

                    <Link
                        v-if="!isStaff"
                        href="/businesses/create"
                        @click="mobileMenuOpen = false"
                        class="mt-1.5 flex items-center justify-center gap-2 rounded-xl bg-emerald-700 px-3 py-2.5 text-sm font-semibold text-white"
                    >
                        <Plus class="h-4 w-4" />
                        Daftarkan Usaha Baru
                    </Link>

                    <div class="mt-3 flex items-center justify-between border-t border-stone-100 pt-3">
                        <div class="min-w-0 text-xs text-stone-600">
                            <div class="truncate font-semibold text-stone-900">{{ user?.name }}</div>
                            <div class="truncate">{{ user?.email }}</div>
                        </div>
                        <button
                            type="button"
                            @click="logout"
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-stone-200 px-3 py-1.5 text-xs font-medium text-rose-700 hover:bg-rose-50"
                        >
                            <LogOut class="h-3.5 w-3.5" />
                            Keluar
                        </button>
                    </div>
                </div>
            </div>
        </header>

        <!-- Flash Banner -->
        <div
            v-if="!dismissedFlash && (flashSuccess || flashError)"
            class="no-print mx-auto max-w-6xl px-4 pt-5 sm:px-6"
        >
            <div
                class="flex items-start justify-between gap-3 rounded-xl border px-4 py-3 text-sm shadow-xs"
                :class="
                    flashError
                        ? 'border-rose-200 bg-rose-50 text-rose-900'
                        : 'border-emerald-200 bg-emerald-50 text-emerald-950'
                "
            >
                <div class="flex items-start gap-2.5">
                    <AlertCircle v-if="flashError" class="mt-0.5 h-4 w-4 shrink-0 text-rose-600" />
                    <CheckCircle2 v-else class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
                    <p class="font-medium">{{ flashError || flashSuccess }}</p>
                </div>
                <button
                    type="button"
                    @click="dismissedFlash = true"
                    class="rounded-md p-0.5 opacity-60 transition-opacity hover:opacity-100"
                    aria-label="Tutup notifikasi"
                >
                    <X class="h-4 w-4" />
                </button>
            </div>
        </div>

        <!-- Main Content -->
        <main class="mx-auto max-w-6xl px-4 py-7 sm:px-6 sm:py-9">
            <slot />
        </main>

        <!-- Global Camera QR Scanner Modal (for Staff Door-to-Door Activation) -->
        <QrScannerModal v-if="isStaff" :show="showScannerModal" @close="showScannerModal = false" />
    </div>
</template>
