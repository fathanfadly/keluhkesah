<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { ArrowLeft, FileText, ShieldCheck, RefreshCw, MessageCircle, Mail, MapPin } from 'lucide-vue-next';
import BrandLogo from '@/Components/BrandLogo.vue';

const props = defineProps({
    docType: { type: String, required: true }, // 'terms' | 'privacy' | 'refund'
    updatedDate: { type: String, default: '' },
    plans: { type: Array, default: () => [] },
});

const page = usePage();
const site = computed(() => page.props.site || {});
const brandName = computed(() => (site.value.brand_name || '').trim() || 'Keluh Kesah');
const domainDisplay = computed(() => (site.value.domain_display || '').trim() || 'keluhkesah.my.id');
const contactEmail = computed(() => (site.value.contact_email || '').trim());
const contactAddress = computed(() => (site.value.contact_address || '').trim());
const sanitizedWhatsapp = computed(() => String(site.value.whatsapp_admin || '').replace(/\D+/g, ''));
const whatsappHref = computed(() =>
    sanitizedWhatsapp.value.length >= 9 ? `https://wa.me/${sanitizedWhatsapp.value}` : null,
);

const formatRupiah = (amount) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(amount || 0));

const docMeta = computed(() => {
    if (props.docType === 'privacy') {
        return {
            title: 'Kebijakan Privasi',
            subtitle: `Bagaimana ${brandName.value} mengumpulkan, menyimpan, dan melindungi data akun serta masukan pelanggan usaha Anda.`,
            icon: ShieldCheck,
        };
    }

    if (props.docType === 'refund') {
        return {
            title: 'Kebijakan Pengembalian Dana & Pengiriman',
            subtitle: `Ketentuan aktivasi produk digital, pengiriman Stand Akrilik + NFC, garansi cetak, dan pengembalian dana di ${brandName.value}.`,
            icon: RefreshCw,
        };
    }

    return {
        title: 'Syarat & Ketentuan Layanan',
        subtitle: `Ketentuan penggunaan platform QR & NFC ulasan pelanggan ${brandName.value} (${domainDisplay.value}).`,
        icon: FileText,
    };
});

const tabs = [
    { type: 'terms', label: 'Syarat & Ketentuan', href: '/syarat-ketentuan' },
    { type: 'privacy', label: 'Kebijakan Privasi', href: '/kebijakan-privasi' },
    { type: 'refund', label: 'Pengembalian & Pengiriman', href: '/kebijakan-pengembalian' },
];
</script>

<template>
    <Head :title="docMeta.title" />

    <div class="min-h-screen bg-[#FAFAF8] text-stone-900">
        <!-- Header -->
        <header class="sticky top-0 z-20 border-b border-stone-200/80 bg-[#FAFAF8]/90 backdrop-blur-md">
            <div class="mx-auto flex h-16 max-w-4xl items-center justify-between gap-3 px-4 sm:px-6">
                <Link href="/" class="flex min-w-0 items-center gap-2.5">
                    <BrandLogo size-class="h-8 w-8 shrink-0" />
                    <span class="truncate text-sm font-extrabold tracking-tight text-stone-950 sm:text-base">
                        {{ brandName }}
                    </span>
                </Link>

                <Link
                    href="/"
                    class="inline-flex items-center gap-1.5 rounded-full border border-stone-200 bg-white px-3.5 py-1.5 text-xs font-semibold text-stone-700 transition-colors hover:bg-stone-100 hover:text-stone-950"
                >
                    <ArrowLeft class="h-3.5 w-3.5" />
                    <span>Kembali ke Beranda</span>
                </Link>
            </div>
        </header>

        <main class="mx-auto max-w-4xl px-4 py-10 sm:px-6 sm:py-14">
            <!-- Legal Navigation Tabs -->
            <nav aria-label="Dokumen legal" class="mb-6 flex flex-wrap gap-2">
                <Link
                    v-for="tab in tabs"
                    :key="tab.type"
                    :href="tab.href"
                    class="rounded-full px-4 py-2 text-xs font-semibold transition-colors"
                    :class="
                        docType === tab.type
                            ? 'bg-[#26463B] text-[#F2EBE0] shadow-xs'
                            : 'border border-stone-200 bg-white text-stone-700 hover:bg-stone-100'
                    "
                >
                    {{ tab.label }}
                </Link>
            </nav>

            <!-- Document Card -->
            <article class="rounded-3xl border border-stone-200/90 bg-white p-6 shadow-xs sm:p-10">
                <div class="border-b border-stone-100 pb-6">
                    <div class="inline-flex h-11 w-11 items-center justify-center rounded-2xl bg-emerald-50 text-[#26463B]">
                        <component :is="docMeta.icon" class="h-5 w-5" />
                    </div>
                    <h1 class="mt-4 text-2xl font-extrabold tracking-tight text-stone-950 sm:text-3xl">
                        {{ docMeta.title }}
                    </h1>
                    <p class="mt-2 text-sm leading-relaxed text-stone-600">
                        {{ docMeta.subtitle }}
                    </p>
                    <p v-if="updatedDate" class="mt-3 text-xs font-medium text-stone-400">
                        Berlaku untuk layanan {{ domainDisplay }} · Diperbarui {{ updatedDate }}
                    </p>
                </div>

                <!-- TERMS & CONDITIONS -->
                <div v-if="docType === 'terms'" class="mt-7 space-y-6 text-sm leading-relaxed text-stone-700">
                    <section>
                        <h2 class="text-base font-bold text-stone-950">1. Ruang Lingkup Layanan</h2>
                        <p class="mt-2">
                            <strong>{{ brandName }}</strong> ({{ domainDisplay }}) adalah platform digital untuk membantu pemilik usaha membuat halaman QR Code dan/atau Stand Akrilik + NFC ulasan pelanggan yang terhubung langsung ke profil Google Maps usaha, beserta dashboard pencatatan masukan privat dan statistik pemindaian.
                        </p>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-stone-950">2. Pendaftaran &amp; Akun Pemilik Usaha</h2>
                        <ul class="mt-2 list-disc space-y-1.5 pl-5">
                            <li>Pengguna bertanggung jawab atas kebenaran data usaha, tautan Google Maps, dan keamanan kredensial akun masing-masing.</li>
                            <li>Pengguna dilarang menggunakan layanan untuk konten ilegal, penipuan, pemalsuan identitas bisnis pihak lain, atau pelanggaran hukum yang berlaku di Republik Indonesia.</li>
                        </ul>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-stone-950">3. Paket Layanan &amp; Pembayaran</h2>
                        <p class="mt-2">
                            Seluruh paket bersifat <strong>sekali bayar (tanpa biaya langganan bulanan)</strong> sesuai harga yang tertera pada halaman pembelian dan invoice resmi. Pembayaran diproses secara aman melalui payment gateway resmi yang terintegrasi maupun transfer terverifikasi.
                        </p>
                        <div v-if="plans.length" class="mt-3 rounded-2xl border border-stone-200/80 bg-[#FAFAF8] p-4">
                            <p class="text-xs font-bold tracking-wide text-stone-500 uppercase">Daftar Paket Aktif Saat Ini</p>
                            <ul class="mt-2 space-y-1.5 text-xs text-stone-700">
                                <li v-for="(plan, i) in plans" :key="i" class="flex flex-wrap justify-between gap-2">
                                    <span class="font-semibold text-stone-900">{{ plan.name }} (Kuota {{ plan.quota }} usaha)</span>
                                    <span class="font-mono font-bold text-[#26463B]">{{ formatRupiah(plan.price) }}</span>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-stone-950">4. Aktivasi Digital &amp; Pemenuhan Produk Fisik</h2>
                        <ul class="mt-2 list-disc space-y-1.5 pl-5">
                            <li><strong>Paket PDF Siap Print (Digital):</strong> QR aktif dan file PDF siap cetak langsung tersedia di dashboard segera setelah pembayaran terkonfirmasi lunas.</li>
                            <li><strong>Paket Stand Akrilik + NFC (Fisik):</strong> QR digital langsung aktif di dashboard, sementara produksi dan pengiriman fisik dilakukan sesuai alamat yang diisi saat checkout.</li>
                        </ul>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-stone-950">5. Ketersediaan Layanan &amp; Batasan Tanggung Jawab</h2>
                        <p class="mt-2">
                            {{ brandName }} bukan bagian dari Google LLC. Tampilan dan kebijakan moderasi ulasan di Google Maps tunduk sepenuhnya pada ketentuan Google. {{ brandName }} berkomitmen menjaga uptime sistem sebaik mungkin dan menyediakan bantuan teknis melalui kontak resmi kami.
                        </p>
                    </section>
                </div>

                <!-- PRIVACY POLICY -->
                <div v-else-if="docType === 'privacy'" class="mt-7 space-y-6 text-sm leading-relaxed text-stone-700">
                    <section>
                        <h2 class="text-base font-bold text-stone-950">1. Data yang Kami Kumpulkan</h2>
                        <ul class="mt-2 list-disc space-y-1.5 pl-5">
                            <li><strong>Data Akun Pemilik Usaha:</strong> nama, alamat email, nomor WhatsApp/telepon, informasi usaha (nama toko, kategori, tautan Google Maps), serta alamat pengiriman jika memesan Stand Akrilik + NFC.</li>
                            <li><strong>Data Transaksi:</strong> nomor pesanan, nama paket, nominal pembayaran, dan status transaksi. Kami <strong>tidak pernah menyimpan</strong> data kartu kredit, PIN, atau kredensial perbankan Anda — seluruh pemrosesan pembayaran ditangani oleh penyedia pembayaran resmi.</li>
                            <li><strong>Data Interaksi Pelanggan:</strong> rating, komentar/masukan privat yang dikirim sukarela oleh pelanggan usaha, serta statistik agregat pemindaian QR (waktu &amp; jenis perangkat).</li>
                        </ul>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-stone-950">2. Penggunaan Data</h2>
                        <p class="mt-2">
                            Data digunakan secara ketat untuk mengoperasikan halaman QR ulasan usaha Anda, menerbitkan invoice, memproses pengiriman produk fisik, menampilkan analitik di dashboard pemilik usaha, dan memberikan dukungan pelanggan.
                        </p>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-stone-950">3. Perlindungan &amp; Kerahasiaan Data</h2>
                        <p class="mt-2">
                            Seluruh komunikasi website dilindungi enkripsi HTTPS (TLS). Kami tidak menjual atau menyewakan data pribadi pemilik usaha maupun pelanggan Anda kepada pihak ketiga mana pun.
                        </p>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-stone-950">4. Hak Pengguna &amp; Penghapusan Data</h2>
                        <p class="mt-2">
                            Pemilik usaha dapat memperbarui profil usaha kapan saja melalui dashboard, atau menghubungi tim kami untuk meminta koreksi maupun penghapusan akun beserta data terkait.
                        </p>
                    </section>
                </div>

                <!-- REFUND & SHIPPING POLICY -->
                <div v-else class="mt-7 space-y-6 text-sm leading-relaxed text-stone-700">
                    <section>
                        <h2 class="text-base font-bold text-stone-950">1. Waktu Aktivasi &amp; Pengiriman</h2>
                        <ul class="mt-2 list-disc space-y-1.5 pl-5">
                            <li><strong>Produk Digital (PDF Siap Print):</strong> aktif secara otomatis (instan) setelah pembayaran dinyatakan berhasil (<em>settlement/paid</em>).</li>
                            <li><strong>Produk Fisik (Stand Akrilik + NFC):</strong> estimasi produksi 1–3 hari kerja setelah pembayaran lunas, dilanjutkan pengiriman melalui ekspedisi (nomor resi dikirim via dashboard dan/atau WhatsApp admin).</li>
                        </ul>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-stone-950">2. Kebijakan Pengembalian Dana (Refund)</h2>
                        <ul class="mt-2 list-disc space-y-1.5 pl-5">
                            <li><strong>Pembayaran Ganda / Kesalahan Sistem:</strong> apabila terjadi pendebetan ganda pada pesanan yang sama atau kegagalan sistem yang menyebabkan paket tidak dapat diaktifkan dalam 2×24 jam, dana akan dikembalikan 100% dalam 3–7 hari kerja.</li>
                            <li><strong>Produk Digital yang Sudah Diaktifkan:</strong> untuk paket PDF digital yang sudah berhasil aktif dan terbuka akses unduhnya, transaksi bersifat final dan tidak dapat dibatalkan, kecuali terjadi gangguan teknis permanen dari sisi layanan kami.</li>
                            <li><strong>Pembatalan Pesanan Fisik:</strong> dapat diajukan sebelum status pesanan masuk tahap produksi/pengiriman dengan menghubungi WhatsApp admin kami.</li>
                        </ul>
                    </section>

                    <section>
                        <h2 class="text-base font-bold text-stone-950">3. Garansi Penggantian Stand Akrilik + NFC</h2>
                        <p class="mt-2">
                            Apabila Stand Akrilik + NFC yang diterima pecah/rusak saat pengiriman atau chip NFC tidak terbaca, kami memberikan <strong>penggantian unit baru gratis</strong>. Cukup kirimkan foto/video unboxing maksimal 3×24 jam setelah paket diterima ke kontak resmi di bawah.
                        </p>
                    </section>
                </div>

                <!-- Official Contact Box -->
                <div class="mt-8 rounded-2xl border border-stone-200/80 bg-[#FAFAF8] p-5">
                    <p class="text-xs font-bold tracking-wider text-[#26463B] uppercase">Kontak Layanan Pelanggan {{ brandName }}</p>
                    <div class="mt-3 flex flex-wrap gap-x-6 gap-y-2.5 text-xs text-stone-700">
                        <a
                            v-if="whatsappHref"
                            :href="whatsappHref"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1.5 font-semibold text-[#26463B] hover:underline"
                        >
                            <MessageCircle class="h-4 w-4 shrink-0" />
                            <span>WhatsApp: +{{ sanitizedWhatsapp }}</span>
                        </a>
                        <a
                            v-if="contactEmail"
                            :href="`mailto:${contactEmail}`"
                            class="inline-flex items-center gap-1.5 font-semibold text-stone-800 hover:underline"
                        >
                            <Mail class="h-4 w-4 shrink-0 text-stone-500" />
                            <span>{{ contactEmail }}</span>
                        </a>
                        <span v-if="contactAddress" class="inline-flex items-center gap-1.5 text-stone-600">
                            <MapPin class="h-4 w-4 shrink-0 text-stone-500" />
                            <span>{{ contactAddress }}</span>
                        </span>
                    </div>
                </div>
            </article>
        </main>
    </div>
</template>
