<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { X, Sparkles, ChevronDown } from 'lucide-vue-next';

const props = defineProps({
    show: { type: Boolean, default: false },
    business: { type: Object, required: true },
});

const emit = defineEmits(['close']);

const importTab = ref('sample'); // sample | single | bulk

const importForm = useForm({
    mode: 'sample',
    author_name: '',
    rating: 2,
    comment: '',
    relative_time: '',
    bulk_text: '',
    google_rating: '',
    google_reviews_total: '',
});

const submitImport = () => {
    if (!props.business) return;
    importForm.mode = importTab.value;
    importForm.post(`/businesses/${props.business.id}/reviews/import`, {
        preserveScroll: true,
        onSuccess: () => {
            emit('close');
            importForm.reset('author_name', 'comment', 'relative_time', 'bulk_text');
        },
    });
};
</script>

<template>
    <div
        v-if="show"
        class="fixed inset-0 z-50 flex items-end justify-center bg-stone-950/50 p-0 backdrop-blur-xs sm:items-center sm:p-4"
        @click.self="emit('close')"
    >
        <div
            class="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-t-2xl border border-stone-200 bg-white p-5 shadow-xl sm:rounded-2xl sm:p-6"
        >
            <div class="flex items-center justify-between border-b border-stone-100 pb-3">
                <div>
                    <h3 class="text-base font-extrabold text-stone-950">Tambah / Impor Ulasan</h3>
                    <p class="text-xs text-stone-500">Untuk {{ business.name }}</p>
                </div>
                <button
                    type="button"
                    @click="emit('close')"
                    class="rounded-lg p-1 text-stone-400 hover:bg-stone-100 hover:text-stone-700"
                    aria-label="Tutup modal impor"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <!-- Tabs -->
            <div class="mt-4 grid grid-cols-3 gap-1 rounded-xl bg-stone-100 p-1 sm:gap-1.5">
                <button
                    v-for="tab in [
                        { id: 'sample', label: 'Data Contoh' },
                        { id: 'single', label: 'Tambah 1' },
                        { id: 'bulk', label: 'Tempel Banyak' },
                    ]"
                    :key="tab.id"
                    type="button"
                    @click="importTab = tab.id"
                    class="rounded-lg px-2 py-1.5 text-xs font-bold transition-colors"
                    :class="importTab === tab.id ? 'bg-white text-stone-900 shadow-xs' : 'text-stone-600 hover:text-stone-900'"
                >
                    {{ tab.label }}
                </button>
            </div>

            <!-- Sample Tab -->
            <div v-if="importTab === 'sample'" class="mt-5">
                <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 text-xs leading-relaxed text-emerald-950">
                    Memuat <strong>8 contoh ulasan Google realistis</strong> (kombinasi bintang 1–5) dan langsung membuat <strong>Rangkuman Keluh Kesah</strong> agar Anda bisa melihat contoh tampilannya.
                </div>
                <div class="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <button
                        type="button"
                        @click="emit('close')"
                        class="rounded-xl border border-stone-200 px-4 py-2 text-xs font-semibold text-stone-700 hover:bg-stone-50"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="submitImport"
                        :disabled="importForm.processing"
                        class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-emerald-700 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-800 disabled:opacity-50"
                    >
                        <Sparkles class="h-3.5 w-3.5" />
                        {{ importForm.processing ? 'Memuat...' : 'Muat Data Contoh' }}
                    </button>
                </div>
            </div>

            <!-- Single Review Tab -->
            <form v-else-if="importTab === 'single'" @submit.prevent="submitImport" class="mt-4 space-y-3.5">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-stone-700">Nama Pelanggan</label>
                        <input
                            v-model="importForm.author_name"
                            type="text"
                            placeholder="Misal: Budi Santoso"
                            class="w-full rounded-xl border border-stone-200 px-3 py-2 text-xs focus:border-emerald-600 focus:outline-none"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-stone-700">Rating Bintang</label>
                        <div class="relative">
                            <select
                                v-model.number="importForm.rating"
                                class="w-full appearance-none rounded-xl border border-stone-200 bg-white py-2 pr-8 pl-3 text-xs font-semibold focus:border-emerald-600 focus:outline-none"
                            >
                                <option :value="1">1 ★ (Sangat Kurang)</option>
                                <option :value="2">2 ★ (Kurang)</option>
                                <option :value="3">3 ★ (Cukup)</option>
                                <option :value="4">4 ★ (Bagus)</option>
                                <option :value="5">5 ★ (Sangat Bagus)</option>
                            </select>
                            <ChevronDown class="pointer-events-none absolute top-1/2 right-2.5 h-3.5 w-3.5 -translate-y-1/2 text-stone-400" />
                        </div>
                    </div>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-semibold text-stone-700">Isi Komentar</label>
                    <textarea
                        v-model="importForm.comment"
                        rows="3"
                        placeholder="Tempel isi ulasan dari Google Maps..."
                        class="w-full rounded-xl border border-stone-200 px-3 py-2 text-xs focus:border-emerald-600 focus:outline-none"
                    />
                </div>

                <div class="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end">
                    <button
                        type="button"
                        @click="emit('close')"
                        class="rounded-xl border border-stone-200 px-4 py-2 text-xs font-semibold text-stone-700 hover:bg-stone-50"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        :disabled="importForm.processing"
                        class="rounded-xl bg-emerald-700 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-800 disabled:opacity-50"
                    >
                        {{ importForm.processing ? 'Menyimpan...' : 'Simpan & Rangkum' }}
                    </button>
                </div>
            </form>

            <!-- Bulk Paste Tab -->
            <form v-else @submit.prevent="submitImport" class="mt-4 space-y-3.5">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-stone-700">
                        Tempel Daftar Ulasan (<code class="text-[11px]">rating | nama | komentar</code> per baris)
                    </label>
                    <textarea
                        v-model="importForm.bulk_text"
                        rows="5"
                        placeholder="2 | Andi | Antrean kasir terlalu lama saat weekend&#10;3 | Sari | Rasa enak tapi parkir sempit&#10;5 | Rina | Tempat nyaman dan bersih!"
                        class="w-full rounded-xl border border-stone-200 p-3 font-mono text-xs focus:border-emerald-600 focus:outline-none"
                    />
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-[11px] font-semibold text-stone-600">
                            Rating Google (opsional)
                        </label>
                        <input
                            v-model="importForm.google_rating"
                            type="number"
                            step="0.1"
                            min="1"
                            max="5"
                            placeholder="Misal: 4.6"
                            class="w-full rounded-xl border border-stone-200 px-3 py-1.5 text-xs focus:border-emerald-600 focus:outline-none"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-semibold text-stone-600">
                            Total Ulasan Google (opsional)
                        </label>
                        <input
                            v-model="importForm.google_reviews_total"
                            type="number"
                            min="0"
                            placeholder="Misal: 240"
                            class="w-full rounded-xl border border-stone-200 px-3 py-1.5 text-xs focus:border-emerald-600 focus:outline-none"
                        />
                    </div>
                </div>

                <div class="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end">
                    <button
                        type="button"
                        @click="emit('close')"
                        class="rounded-xl border border-stone-200 px-4 py-2 text-xs font-semibold text-stone-700 hover:bg-stone-50"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        :disabled="importForm.processing"
                        class="rounded-xl bg-emerald-700 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-800 disabled:opacity-50"
                    >
                        {{ importForm.processing ? 'Mengimpor...' : 'Impor & Rangkum' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
