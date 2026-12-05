<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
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
    ChevronDown,
    Globe,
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
const userMenuOpen = ref(false);
const showScannerModal = ref(false);
const userMenuRef = ref(null);

watch([flashSuccess, flashError], () => {
    dismissedFlash.value = false;
});

const currentPath = computed(() => page.url.split('?')[0]);

watch(currentPath, () => {
    mobileMenuOpen.value = false;
    userMenuOpen.value = false;
});

const userInitials = computed(() => {
    const raw = (user.value?.name || user.value?.email || 'U').trim();
    const parts = raw.split(/\s+/).filter(Boolean);
    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }
    return raw.slice(0, 2).toUpperCase();
});

const userShortName = computed(() => {
    const raw = (user.value?.name || '').trim();
    if (!raw) return 'Akun';
    return raw.split(/\s+/)[0];
});

const roleLabel = computed(() => {
    if (isAdmin.value) return 'Administrator';
    if (isStaff.value) return 'Tim Operasional';
    if (isDemo.value) return 'Akun Demo Pribadi';
    return 'Pemilik Usaha';
});

const adminNavItems = computed(() => {
    const items = [
        { href: '/admin', label: 'Dashboard', icon: LayoutDashboard, exact: true },
        { href: '/admin/businesses', label: 'Usaha', icon: Store, exact: false },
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

const handleDocumentClick = (event) => {
    if (userMenuOpen.value && userMenuRef.value && !userMenuRef.value.contains(event.target)) {
        userMenuOpen.value = false;
    }
};

const handleKeydown = (event) => {
    if (event.key === 'Escape') {
        userMenuOpen.value = false;
        mobileMenuOpen.value = false;
    }
};

onMounted(() => {
    document.addEventListener('click', handleDocumentClick);
    document.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleDocumentClick);
    document.removeEventListener('keydown', handleKeydown);
});

const logout = () => {
    userMenuOpen.value = false;
    mobileMenuOpen.value = false;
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
            class="no-print border-b border-amber-300/70 bg-[#061912] px-4 py-2 text-xs text-[#EFE7D6] sm:px-6"
        >
            <div class="mx-auto flex max-w-6xl flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-full bg-amber-400 px-2 py-0.5 text-[10px] font-extrabold tracking-wider text-stone-950 uppercase">
                        Mode Demo Pribadi
                    </span>
                    <span class="text-emerald-100/90">
                        Ruang coba khusus Anda (terhapus otomatis 24 jam). Unduhan PDF &amp; QR aktif hanya untuk akun permanen berbayar.
                    </span>
                </div>
                <button
                    type="button"
                    @click="exitDemoToRegister"
                    class="inline-flex shrink-0 items-center justify-center rounded-full bg-[#EFE7D6] px-3.5 py-1 text-[11px] font-extrabold text-[#061912] transition-colors hover:bg-white"
                >
                    Buat Akun Permanen →
                </button>
            </div>
        </div>

        <!-- Clean 3-Zone Top Navigation -->
        <header class="no-print sticky top-0 z-30 border-b border-stone-200/80 bg-white/90 backdrop-blur-md">
            <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-3 px-4 sm:px-6">
                <!-- Left: Compact Brand -->
                <Link :href="isStaff ? '/admin' : '/dashboard'" class="group flex shrink-0 items-center gap-2.5">
                    <BrandLogo size-class="h-8 w-8 transition-transform duration-200 group-hover:scale-105" />
                    <div class="flex items-center gap-2">
                        <span class="text-[15px] font-extrabold tracking-tight whitespace-nowrap text-stone-950">
                            {{ brandName }}
                        </span>
                        <span
                            v-if="isStaff"
                            class="rounded-full bg-[#061912] px-2 py-0.5 text-[10px] font-bold tracking-wider text-[#EFE7D6] uppercase"
                        >
                            {{ isAdmin ? 'Admin' : 'Staff' }}
                        </span>
                        <span
                            v-else-if="isDemo"
                            class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold tracking-wider text-amber-900 uppercase ring-1 ring-amber-300/80"
                        >
                            Demo
                        </span>
                    </div>
                </Link>

                <!-- Center: Balanced Segmented Nav Pill (Desktop) -->
                <nav
                    aria-label="Navigasi utama"
                    class="hidden items-center gap-0.5 rounded-full border border-stone-200/80 bg-stone-100/75 p-1 lg:flex"
                >
                    <Link
                        v-for="item in navItems"
                        :key="item.href"
                        :href="item.href"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-3 py-1.5 text-[13px] font-medium whitespace-nowrap transition-all"
                        :class="
                            isNavActive(item)
                                ? isStaff
                                    ? 'bg-[#061912] font-semibold text-white shadow-xs'
                                    : 'bg-white font-semibold text-emerald-800 shadow-xs ring-1 ring-stone-200/80'
                                : 'text-stone-600 hover:bg-white/75 hover:text-stone-950'
                        "
                    >
                        <component
                            :is="item.icon"
                            class="h-3.5 w-3.5 shrink-0"
                            :class="
                                isNavActive(item)
                                    ? isStaff
                                        ? 'text-emerald-400'
                                        : 'text-emerald-600'
                                    : 'text-stone-400'
                            "
                        />
                        <span>{{ item.label }}</span>
                    </Link>
                </nav>

                <!-- Right: Primary Action + Compact Account Dropdown (Desktop) -->
                <div class="hidden shrink-0 items-center gap-2 lg:flex">
                    <button
                        v-if="isStaff"
                        type="button"
                        @click="showScannerModal = true"
                        class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-full bg-emerald-700 px-3.5 text-xs font-bold whitespace-nowrap text-white shadow-xs transition-colors hover:bg-emerald-800"
                    >
                        <ScanLine class="h-3.5 w-3.5 shrink-0" />
                        <span>Scan QR</span>
                    </button>

                    <Link
                        v-else
                        href="/businesses/create"
                        class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-full bg-emerald-700 px-3.5 text-xs font-bold whitespace-nowrap text-white shadow-xs transition-colors hover:bg-emerald-800"
                    >
                        <Plus class="h-3.5 w-3.5 shrink-0" />
                        <span>Usaha Baru</span>
                    </Link>

                    <!-- Account Dropdown -->
                    <div ref="userMenuRef" class="relative">
                        <button
                            type="button"
                            @click="userMenuOpen = !userMenuOpen"
                            :aria-expanded="userMenuOpen"
                            aria-haspopup="menu"
                            class="inline-flex h-9 items-center gap-2 rounded-full border border-stone-200/90 bg-white pr-2.5 pl-1.5 text-xs font-semibold text-stone-800 transition-colors hover:border-stone-300 hover:bg-stone-50"
                        >
                            <span
                                class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-[10px] font-extrabold"
                                :class="
                                    isStaff
                                        ? 'bg-[#061912] text-[#EFE7D6]'
                                        : 'bg-emerald-100 text-emerald-800'
                                "
                            >
                                {{ userInitials }}
                            </span>
                            <span class="hidden max-w-[96px] truncate xl:inline">
                                {{ userShortName }}
                            </span>
                            <ChevronDown
                                class="h-3.5 w-3.5 shrink-0 text-stone-400 transition-transform duration-150"
                                :class="userMenuOpen ? 'rotate-180 text-stone-700' : ''"
                            />
                        </button>

                        <Transition
                            enter-active-class="transition duration-150 ease-out"
                            enter-from-class="translate-y-1 opacity-0 scale-95"
                            enter-to-class="translate-y-0 opacity-100 scale-100"
                            leave-active-class="transition duration-100 ease-in"
                            leave-from-class="translate-y-0 opacity-100 scale-100"
                            leave-to-class="translate-y-1 opacity-0 scale-95"
                        >
                            <div
                                v-if="userMenuOpen"
                                role="menu"
                                class="absolute right-0 mt-2 w-60 origin-top-right rounded-2xl border border-stone-200/90 bg-white p-1.5 shadow-xl shadow-stone-900/10"
                            >
                                <div class="rounded-xl bg-stone-50/90 px-3 py-2.5">
                                    <div class="truncate text-xs font-bold text-stone-950">{{ user?.name }}</div>
                                    <div class="mt-0.5 truncate text-[11px] text-stone-500">{{ user?.email }}</div>
                                    <span
                                        class="mt-1.5 inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold"
                                        :class="
                                            isStaff
                                                ? 'bg-[#061912] text-[#EFE7D6]'
                                                : isDemo
                                                  ? 'bg-amber-100 text-amber-900'
                                                  : 'bg-emerald-100 text-emerald-800'
                                        "
                                    >
                                        {{ roleLabel }}
                                    </span>
                                </div>

                                <div class="my-1.5 h-px bg-stone-100" />

                                <Link
                                    href="/"
                                    role="menuitem"
                                    @click="userMenuOpen = false"
                                    class="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-xs font-medium text-stone-700 transition-colors hover:bg-stone-100 hover:text-stone-950"
                                >
                                    <Globe class="h-3.5 w-3.5 text-stone-400" />
                                    <span>Lihat Halaman Depan</span>
                                </Link>

                                <button
                                    type="button"
                                    role="menuitem"
                                    @click="logout"
                                    class="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-xs font-semibold text-rose-700 transition-colors hover:bg-rose-50"
                                >
                                    <LogOut class="h-3.5 w-3.5" />
                                    <span>Keluar</span>
                                </button>
                            </div>
                        </Transition>
                    </div>
                </div>

                <!-- Mobile / Tablet Right Controls -->
                <div class="flex shrink-0 items-center gap-2 lg:hidden">
                    <button
                        v-if="isStaff"
                        type="button"
                        @click="showScannerModal = true"
                        class="inline-flex h-9 items-center gap-1.5 rounded-full bg-emerald-700 px-3 text-xs font-bold text-white shadow-xs"
                    >
                        <ScanLine class="h-3.5 w-3.5" />
                        <span>Scan QR</span>
                    </button>

                    <Link
                        v-else
                        href="/businesses/create"
                        class="inline-flex h-9 items-center gap-1 rounded-full bg-emerald-700 px-3 text-xs font-bold text-white shadow-xs"
                    >
                        <Plus class="h-3.5 w-3.5" />
                        <span>Usaha</span>
                    </Link>

                    <button
                        type="button"
                        @click="mobileMenuOpen = !mobileMenuOpen"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-stone-200 bg-white text-stone-700 transition-colors hover:bg-stone-50"
                        :aria-expanded="mobileMenuOpen"
                        aria-label="Toggle Menu"
                    >
                        <Menu v-if="!mobileMenuOpen" class="h-4 w-4" />
                        <X v-else class="h-4 w-4" />
                    </button>
                </div>
            </div>

            <!-- Mobile / Tablet Nav Drawer -->
            <div v-if="mobileMenuOpen" class="border-t border-stone-200/80 bg-white px-4 py-4 shadow-lg lg:hidden">
                <!-- Profile summary -->
                <div class="mb-3 flex items-center gap-3 rounded-xl border border-stone-200/70 bg-stone-50/80 px-3 py-2.5">
                    <span
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-extrabold"
                        :class="isStaff ? 'bg-[#061912] text-[#EFE7D6]' : 'bg-emerald-100 text-emerald-800'"
                    >
                        {{ userInitials }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="truncate text-xs font-bold text-stone-950">{{ user?.name }}</div>
                        <div class="truncate text-[11px] text-stone-500">{{ user?.email }}</div>
                    </div>
                    <span
                        class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold"
                        :class="isStaff ? 'bg-[#061912] text-[#EFE7D6]' : 'bg-emerald-100 text-emerald-800'"
                    >
                        {{ isAdmin ? 'Admin' : isStaff ? 'Staff' : isDemo ? 'Demo' : 'User' }}
                    </span>
                </div>

                <!-- Links -->
                <div class="flex flex-col gap-1">
                    <Link
                        v-for="item in navItems"
                        :key="`m-${item.href}`"
                        :href="item.href"
                        @click="mobileMenuOpen = false"
                        class="flex items-center gap-2.5 rounded-xl px-3.5 py-2.5 text-sm font-medium transition-colors"
                        :class="
                            isNavActive(item)
                                ? isStaff
                                    ? 'bg-[#061912] font-semibold text-white'
                                    : 'bg-emerald-50 font-semibold text-emerald-800'
                                : 'text-stone-700 hover:bg-stone-100'
                        "
                    >
                        <component
                            :is="item.icon"
                            class="h-4 w-4 shrink-0"
                            :class="isNavActive(item) && isStaff ? 'text-emerald-400' : ''"
                        />
                        <span>{{ item.label }}</span>
                    </Link>
                </div>

                <!-- Footer Actions -->
                <div class="mt-3 grid grid-cols-2 gap-2 border-t border-stone-100 pt-3">
                    <Link
                        href="/"
                        @click="mobileMenuOpen = false"
                        class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-stone-200 px-3 py-2 text-xs font-semibold text-stone-700 hover:bg-stone-50"
                    >
                        <Globe class="h-3.5 w-3.5 text-stone-400" />
                        Halaman Depan
                    </Link>
                    <button
                        type="button"
                        @click="logout"
                        class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50/60 px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50"
                    >
                        <LogOut class="h-3.5 w-3.5" />
                        Keluar
                    </button>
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
