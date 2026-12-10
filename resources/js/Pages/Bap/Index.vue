<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';

const props = defineProps({
    baps: {
        type: Array,
        default: () => [],
    },
    entities: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({ search: '', business_entity_id: '' }),
    },
});

const search = ref(props.filters.search || '');
const businessEntityId = ref(props.filters.business_entity_id || '');

const applyFilter = () => {
    router.get(
        route('bap.index'),
        {
            search: search.value || undefined,
            business_entity_id: businessEntityId.value || undefined,
        },
        { preserveState: true, replace: true }
    );
};

const resetFilter = () => {
    search.value = '';
    businessEntityId.value = '';
    router.get(route('bap.index'), {}, { preserveState: false });
};

const confirmModal = ref({
    show: false,
    title: '',
    message: '',
    action: null,
});

const askDelete = (bap) => {
    confirmModal.value = {
        show: true,
        title: 'Hapus Berita Acara Pemeriksaan',
        message: `Apakah Anda yakin ingin menghapus BAP "${bap.number}"?`,
        action: () => router.delete(route('bap.destroy', bap.id), { preserveScroll: true }),
    };
};

const handleConfirm = () => {
    if (confirmModal.value.action) {
        confirmModal.value.action();
    }
    confirmModal.value.show = false;
};

const formatRp = (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID');
</script>

<template>
    <Head title="Berita Acara Pemeriksaan (BAP)" />

    <AppLayout title="Berita Acara Pemeriksaan (BAP)">
        <div class="space-y-5">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">
                        Berita Acara Pemeriksaan (BAP)
                    </h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Arsip dan pembuatan surat resmi BAP dengan kop surat sesuai masing-masing badan usaha.
                    </p>
                </div>

                <Link
                    :href="route('bap.create')"
                    class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors shrink-0"
                >
                    + Buat BAP Baru
                </Link>
            </div>

            <!-- Filter Bar -->
            <div class="bg-white rounded-lg border border-gray-200 p-3.5 flex flex-col sm:flex-row sm:items-center gap-2.5">
                <div class="flex-1">
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Cari nomor BAP, toko, perihal, atau auditor..."
                        class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-gray-500 focus:ring-gray-500"
                        @keyup.enter="applyFilter"
                    />
                </div>

                <div class="w-full sm:w-56">
                    <select
                        v-model="businessEntityId"
                        class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-gray-500 focus:ring-gray-500"
                        @change="applyFilter"
                    >
                        <option value="">Semua Badan Usaha</option>
                        <option v-for="ent in entities" :key="ent.id" :value="String(ent.id)">
                            {{ ent.name }}
                        </option>
                    </select>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="applyFilter"
                        class="h-9 px-3.5 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-800 hover:bg-gray-50 cursor-pointer"
                    >
                        Cari
                    </button>
                    <button
                        v-if="search || businessEntityId"
                        type="button"
                        @click="resetFilter"
                        class="h-9 px-2.5 text-xs text-gray-500 hover:text-gray-900 underline cursor-pointer"
                    >
                        Reset
                    </button>
                </div>
            </div>

            <!-- BAP Archive Table -->
            <div class="bg-white rounded-lg border border-gray-200 overflow-hidden">
                <div v-if="!baps.length" class="p-10 text-center space-y-2">
                    <div class="text-sm font-medium text-gray-900">Belum ada Berita Acara Pemeriksaan</div>
                    <p class="text-xs text-gray-500">
                        Klik tombol <strong>+ Buat BAP Baru</strong> untuk menyusun surat BAP dengan kop badan usaha.
                    </p>
                </div>

                <template v-else>
                    <!-- Mobile Card View -->
                    <div class="md:hidden divide-y divide-gray-200">
                        <div v-for="item in baps" :key="`m-${item.id}`" class="p-3.5 space-y-2 text-xs">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="font-semibold text-gray-900 tabular-nums">{{ item.number }}</div>
                                    <div class="text-[11px] text-gray-500 mt-0.5">{{ item.bap_date_label }} &bull; {{ item.business_entity_name }}</div>
                                </div>
                                <span class="text-[11px] text-gray-600 tabular-nums shrink-0">{{ item.responsibles_count }} PJ</span>
                            </div>

                            <div>
                                <div class="font-medium text-gray-900">{{ item.location_label }}</div>
                                <div class="text-[11px] text-gray-500 mt-0.5">
                                    {{ item.subject }}
                                    <span v-if="item.audit_number" class="text-gray-400"> • {{ item.audit_number }}</span>
                                </div>
                            </div>

                            <div class="flex items-center justify-between pt-1.5 border-t border-gray-100">
                                <span class="text-[11px] text-gray-500">Nilai Barang Hilang:</span>
                                <span class="font-semibold text-gray-900 tabular-nums">{{ item.total_loss > 0 ? formatRp(item.total_loss) : '—' }}</span>
                            </div>

                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 pt-1">
                                <Link :href="route('bap.show', item.id)" class="text-gray-800 hover:text-black font-medium underline underline-offset-2">
                                    Detail
                                </Link>
                                <a :href="route('bap.export-pdf', item.id)" class="text-gray-700 hover:text-black font-medium underline underline-offset-2">
                                    PDF
                                </a>
                                <Link :href="route('bap.edit', item.id)" class="text-gray-600 hover:text-black font-medium underline underline-offset-2">
                                    Edit
                                </Link>
                                <button type="button" @click="askDelete(item)" class="text-red-600 hover:text-red-800 font-medium underline underline-offset-2 cursor-pointer">
                                    Hapus
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Desktop Table View -->
                    <div class="hidden md:block overflow-x-auto">
                        <table class="w-full text-left text-xs border-collapse">
                        <thead class="bg-slate-50 text-slate-700 uppercase text-[11px] font-semibold tracking-wider border-b border-gray-200">
                            <tr>
                                <th class="px-4 py-3">No. BAP &amp; Tanggal</th>
                                <th class="px-4 py-3">Badan Usaha</th>
                                <th class="px-4 py-3">Toko &amp; Perihal</th>
                                <th class="px-4 py-3 text-right whitespace-nowrap">Nilai Barang Hilang</th>
                                <th class="px-4 py-3 text-center whitespace-nowrap">Penanggung Jawab</th>
                                <th class="px-4 py-3 text-center whitespace-nowrap w-48">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 bg-white">
                            <tr v-for="item in baps" :key="item.id" class="hover:bg-gray-50/70 transition-colors">
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="font-semibold text-gray-900">{{ item.number }}</div>
                                    <div class="text-[11px] text-gray-500 mt-0.5">{{ item.bap_date_label }}</div>
                                </td>
                                <td class="px-4 py-3 text-gray-800">
                                    {{ item.business_entity_name }}
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-gray-900">{{ item.location_label }}</div>
                                    <div class="text-[11px] text-gray-500 mt-0.5">
                                        {{ item.subject }}
                                        <span v-if="item.audit_number" class="text-gray-400"> • {{ item.audit_number }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right font-medium text-gray-900 tabular-nums whitespace-nowrap">
                                    {{ item.total_loss > 0 ? formatRp(item.total_loss) : '—' }}
                                </td>
                                <td class="px-4 py-3 text-center text-gray-600 tabular-nums">
                                    {{ item.responsibles_count }} orang
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <div class="inline-flex items-center justify-center gap-2">
                                        <Link
                                            :href="route('bap.show', item.id)"
                                            class="text-gray-800 hover:text-black font-medium hover:underline"
                                        >
                                            Detail
                                        </Link>
                                        <span class="text-gray-300">|</span>
                                        <a
                                            :href="route('bap.export-pdf', item.id)"
                                            class="text-gray-700 hover:text-black font-medium hover:underline"
                                        >
                                            PDF
                                        </a>
                                        <span class="text-gray-300">|</span>
                                        <Link
                                            :href="route('bap.edit', item.id)"
                                            class="text-gray-600 hover:text-black font-medium hover:underline"
                                        >
                                            Edit
                                        </Link>
                                        <span class="text-gray-300">|</span>
                                        <button
                                            type="button"
                                            @click="askDelete(item)"
                                            class="text-red-600 hover:text-red-800 font-medium hover:underline cursor-pointer"
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    </div>
                </template>
            </div>
        </div>

        <ConfirmModal
            :show="confirmModal.show"
            :title="confirmModal.title"
            :message="confirmModal.message"
            confirm-text="Ya, Hapus BAP"
            type="danger"
            @confirm="handleConfirm"
            @close="confirmModal.show = false"
        />
    </AppLayout>
</template>
