<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { BarChart3, ShoppingBag, QrCode } from 'lucide-vue-next';

const page = usePage();
const currentPath = computed(() => page.url.split('?')[0]);

const tabs = [
    {
        href: '/admin',
        label: 'Ringkasan & Transaksi',
        icon: BarChart3,
        active: () => currentPath.value === '/admin',
    },
    {
        href: '/admin/marketplace/create',
        label: 'Order Marketplace',
        icon: ShoppingBag,
        active: () => currentPath.value.startsWith('/admin/marketplace'),
    },
    {
        href: '/admin/qr-cards',
        label: 'Stok Smart QR',
        icon: QrCode,
        active: () => currentPath.value.startsWith('/admin/qr-cards'),
    },
];
</script>

<template>
    <div class="mb-6 flex items-center overflow-x-auto pb-0.5">
        <div class="inline-flex items-center gap-1 rounded-xl border border-stone-200/90 bg-white p-1 shadow-2xs">
            <Link
                v-for="tab in tabs"
                :key="tab.href"
                :href="tab.href"
                class="inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-xs font-semibold whitespace-nowrap transition-all"
                :class="
                    tab.active()
                        ? 'bg-stone-900 text-white shadow-xs'
                        : 'text-stone-600 hover:bg-stone-100 hover:text-stone-950'
                "
            >
                <component
                    :is="tab.icon"
                    class="h-3.5 w-3.5 shrink-0"
                    :class="tab.active() ? 'text-emerald-400' : 'text-stone-400'"
                />
                <span>{{ tab.label }}</span>
            </Link>
        </div>
    </div>
</template>
