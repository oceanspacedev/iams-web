<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';

const props = defineProps({
    checklists: {
        type: Array,
        default: () => [],
    },
    summary: {
        type: Object,
        default: () => ({ total: 0, completed: 0, draft: 0, avg_compliance: 0 }),
    },
    filters: {
        type: Object,
        default: () => ({ search: '', template_id: '', store_id: '', status: '' }),
    },
    templates: {
        type: Array,
        default: () => [],
    },
    stores: {
        type: Array,
        default: () => [],
    },
    canManageMasters: {
        type: Boolean,
        default: false,
    },
});

const search = ref(props.filters.search || '');
const templateId = ref(props.filters.template_id || '');
const storeId = ref(props.filters.store_id || '');
const statusFilter = ref(props.filters.status || '');

const hasActiveFilter = computed(() =>
    Boolean(search.value || templateId.value || storeId.value || statusFilter.value)
);

const applyFilter = () => {
    currentPage.value = 1;
    router.get(
        route('audit-checklists.index'),
        {
            search: search.value.trim() || undefined,
            template_id: templateId.value || undefined,
            store_id: storeId.value || undefined,
            status: statusFilter.value || undefined,
        },
        { preserveState: true, replace: true }
    );
};

const resetFilter = () => {
    search.value = '';
    templateId.value = '';
    storeId.value = '';
    statusFilter.value = '';
    currentPage.value = 1;
    router.get(route('audit-checklists.index'), {}, { preserveState: false });
};

const perPage = 20;
const currentPage = ref(1);
const totalPages = computed(() => Math.max(1, Math.ceil(props.checklists.length / perPage)));
const paginated = computed(() => {
    const start = (currentPage.value - 1) * perPage;
    return props.checklists.slice(start, start + perPage);
});

watch(
    () => props.checklists.length,
    () => {
        if (currentPage.value > totalPages.value) currentPage.value = totalPages.value;
    }
);

const formatScore = (val) => `${Number(val || 0).toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;

const confirmModal = ref({
    show: false,
    title: '',
    message: '',
    action: null,
});

const askDelete = (item) => {
    confirmModal.value = {
        show: true,
        title: 'Hapus Form Ceklis Audit',
        message: `Hapus arsip ceklis "${item.checklist_number}" untuk ${item.store_name}?`,
        action: () =>
            router.delete(route('audit-checklists.destroy', item.id), {
                preserveScroll: true,
            }),
    };
};

const handleConfirm = () => {
    if (confirmModal.value.action) confirmModal.value.action();
    confirmModal.value.show = false;
};
</script>

<template>
    <Head title="Form Ceklis Audit" />

    <AppLayout title="Form Ceklis Audit">
        <div class="space-y-4">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">
                        Form Ceklis Audit
                    </h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Isi ceklis pemeriksaan lapangan, pantau skor kepatuhan, dan unduh hasil dalam format Excel atau PDF.
                    </p>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <Link
                        v-if="canManageMasters"
                        :href="route('admin.checklist-masters.index')"
                        class="inline-flex items-center justify-center px-3.5 py-2 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-800 hover:bg-gray-50 transition-colors"
                    >
                        Kelola Template
                    </Link>

                    <Link
                        v-if="templates.length"
                        :href="route('audit-checklists.create')"
                        class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors"
                    >
                        + Isi Form Ceklis
                    </Link>
                </div>
            </div>

            <!-- When no templates exist yet, guide the user clearly -->
            <div
                v-if="!templates.length && !checklists.length"
                class="bg-white rounded-lg border border-gray-200 p-8 sm:p-10 text-center space-y-3"
            >
                <div class="text-sm font-semibold text-gray-900">Template Form Ceklis Belum Tersedia</div>
                <p class="text-xs text-gray-500 max-w-md mx-auto">
                    Buat template dan daftar pertanyaan terlebih dahulu di menu <strong>Form Ceklis</strong> (Master Data), setelah itu auditor bisa langsung mengisi Form Ceklis Audit di sini.
                </p>
                <div v-if="canManageMasters" class="pt-1">
                    <Link
                        :href="route('admin.checklist-masters.index')"
                        class="inline-flex items-center justify-center gap-1.5 px-4 py-2 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors"
                    >
                        Buat Template Ceklis
                    </Link>
                </div>
            </div>

            <template v-else>
                <!-- Compact Summary Strip -->
                <div class="bg-white rounded-lg border border-gray-200 grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 sm:divide-x divide-gray-200">
                    <div class="px-4 py-3">
                        <div class="text-[11px] text-gray-500 uppercase tracking-wide">Total Ceklis</div>
                        <div class="text-base font-semibold text-gray-900 tabular-nums mt-0.5">{{ summary.total }}</div>
                    </div>
                    <div class="px-4 py-3">
                        <div class="text-[11px] text-gray-500 uppercase tracking-wide">Selesai</div>
                        <div class="text-base font-semibold text-gray-900 tabular-nums mt-0.5">{{ summary.completed }}</div>
                    </div>
                    <div class="px-4 py-3">
                        <div class="text-[11px] text-gray-500 uppercase tracking-wide">Draft</div>
                        <div class="text-base font-semibold text-gray-900 tabular-nums mt-0.5">{{ summary.draft }}</div>
                    </div>
                    <div class="px-4 py-3">
                        <div class="text-[11px] text-gray-500 uppercase tracking-wide">Rata-Rata Kepatuhan</div>
                        <div class="text-base font-semibold text-gray-900 tabular-nums mt-0.5">{{ formatScore(summary.avg_compliance) }}</div>
                    </div>
                </div>

                <!-- Filter Bar -->
                <div class="bg-white rounded-lg border border-gray-200 p-3.5">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5">
                        <div class="lg:col-span-4">
                            <input
                                v-model="search"
                                type="text"
                                placeholder="Cari nomor ceklis, toko/unit, auditor, atau PIC..."
                                class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                                @keyup.enter="applyFilter"
                            />
                        </div>

                        <div class="lg:col-span-3">
                            <select
                                v-model="templateId"
                                class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                                @change="applyFilter"
                            >
                                <option value="">Semua Template</option>
                                <option v-for="tpl in templates" :key="tpl.id" :value="String(tpl.id)">
                                    {{ tpl.name }}
                                </option>
                            </select>
                        </div>

                        <div class="lg:col-span-3">
                            <select
                                v-model="storeId"
                                class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                                @change="applyFilter"
                            >
                                <option value="">Semua Unit / Toko / Gudang</option>
                                <option v-for="st in stores" :key="st.id" :value="String(st.id)">
                                    {{ st.name }} ({{ st.code }})
                                </option>
                            </select>
                        </div>

                        <div class="lg:col-span-2 flex items-center gap-2">
                            <select
                                v-model="statusFilter"
                                class="flex-1 h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                                @change="applyFilter"
                            >
                                <option value="">Semua Status</option>
                                <option value="COMPLETED">Selesai</option>
                                <option value="DRAFT">Draft</option>
                            </select>

                            <button
                                v-if="hasActiveFilter"
                                type="button"
                                @click="resetFilter"
                                class="text-xs text-gray-500 hover:text-gray-900 underline shrink-0 cursor-pointer"
                            >
                                Reset
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Checklist Archive Table -->
                <div class="bg-white rounded-lg border border-gray-200 overflow-hidden">
                    <div v-if="!checklists.length" class="p-10 text-center space-y-2">
                        <div class="text-sm font-medium text-gray-900">Belum ada hasil Form Ceklis Audit</div>
                        <p class="text-xs text-gray-500">
                            Klik <strong>+ Isi Form Ceklis</strong> di kanan atas untuk mulai pemeriksaan baru.
                        </p>
                    </div>

                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead class="bg-slate-50 text-slate-700 uppercase text-[11px] font-semibold tracking-wider border-b border-gray-200">
                                <tr>
                                    <th class="px-4 py-3 whitespace-nowrap">No. Ceklis &amp; Tanggal</th>
                                    <th class="px-4 py-3 whitespace-nowrap">Template</th>
                                    <th class="px-4 py-3">Unit / Lokasi</th>
                                    <th class="px-4 py-3 whitespace-nowrap">Auditor</th>
                                    <th class="px-4 py-3 text-center whitespace-nowrap">Ringkasan Item</th>
                                    <th class="px-4 py-3 text-right whitespace-nowrap">Kepatuhan</th>
                                    <th class="px-4 py-3 text-center whitespace-nowrap">Status</th>
                                    <th class="px-4 py-3 text-center whitespace-nowrap">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white">
                                <tr
                                    v-for="item in paginated"
                                    :key="item.id"
                                    class="hover:bg-gray-50/80 transition-colors"
                                >
                                    <td class="px-4 py-3 whitespace-nowrap align-top">
                                        <Link
                                            :href="route('audit-checklists.show', item.id)"
                                            class="font-semibold text-blue-600 hover:underline tabular-nums"
                                        >
                                            {{ item.checklist_number }}
                                        </Link>
                                        <div class="text-[11px] text-gray-500 mt-0.5 tabular-nums">
                                            {{ item.check_date_display }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap align-top text-gray-800 font-medium">
                                        {{ item.template_name }}
                                    </td>
                                    <td class="px-4 py-3 align-top min-w-[180px]">
                                        <div class="font-medium text-gray-900">
                                            {{ item.store_name }}
                                            <span v-if="item.store_code" class="text-gray-400 font-normal">({{ item.store_code }})</span>
                                        </div>
                                        <div v-if="item.business_entity" class="text-[11px] text-gray-500 mt-0.5">
                                            {{ item.business_entity }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap align-top text-gray-800">
                                        <div>{{ item.auditor_name }}</div>
                                        <div v-if="item.auditee_pic" class="text-[11px] text-gray-500 mt-0.5">
                                            PIC: {{ item.auditee_pic }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap align-top tabular-nums">
                                        <div class="text-gray-900">
                                            ✓ {{ item.verified_count }}
                                            <span class="text-gray-300 mx-1">|</span>
                                            <span :class="item.not_verified_count > 0 ? 'text-red-600 font-semibold' : 'text-gray-500'">
                                                ✗ {{ item.not_verified_count }}
                                            </span>
                                            <span class="text-gray-300 mx-1">|</span>
                                            <span class="text-gray-500">N/A {{ item.na_count }}</span>
                                        </div>
                                        <div class="text-[11px] text-gray-400 mt-0.5">
                                            {{ item.answered_items }}/{{ item.total_items }} terisi
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap align-top tabular-nums font-semibold text-gray-900">
                                        {{ formatScore(item.compliance_score) }}
                                    </td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap align-top">
                                        <span
                                            class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium"
                                            :class="item.status === 'COMPLETED'
                                                ? 'bg-blue-50 text-blue-700 border border-blue-200'
                                                : 'bg-gray-100 text-gray-700 border border-gray-300'"
                                        >
                                            {{ item.status_label }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap align-top">
                                        <div class="inline-flex items-center justify-center gap-2">
                                            <Link
                                                :href="route('audit-checklists.show', item.id)"
                                                class="text-xs font-medium text-blue-600 hover:text-blue-800 underline underline-offset-2"
                                            >
                                                Detail
                                            </Link>
                                            <span class="text-gray-300">|</span>
                                            <Link
                                                :href="route('audit-checklists.edit', item.id)"
                                                class="text-xs font-medium text-gray-700 hover:text-gray-950 underline underline-offset-2"
                                            >
                                                Edit
                                            </Link>
                                            <span class="text-gray-300">|</span>
                                            <a
                                                :href="route('audit-checklists.export-pdf', item.id)"
                                                class="text-xs font-medium text-gray-700 hover:text-gray-950 underline underline-offset-2"
                                            >
                                                PDF
                                            </a>
                                            <span class="text-gray-300">|</span>
                                            <button
                                                type="button"
                                                @click="askDelete(item)"
                                                class="text-xs font-medium text-red-600 hover:text-red-800 underline underline-offset-2 cursor-pointer"
                                            >
                                                Hapus
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div
                        v-if="totalPages > 1"
                        class="px-4 py-3 border-t border-gray-200 bg-gray-50 flex items-center justify-between text-xs text-gray-600"
                    >
                        <span>Halaman {{ currentPage }} dari {{ totalPages }} ({{ checklists.length }} data)</span>
                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                :disabled="currentPage <= 1"
                                @click="currentPage--"
                                class="px-2.5 py-1 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 disabled:opacity-40 cursor-pointer"
                            >
                                Sebelumnya
                            </button>
                            <button
                                type="button"
                                :disabled="currentPage >= totalPages"
                                @click="currentPage++"
                                class="px-2.5 py-1 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 disabled:opacity-40 cursor-pointer"
                            >
                                Berikutnya
                            </button>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <ConfirmModal
            :show="confirmModal.show"
            :title="confirmModal.title"
            :message="confirmModal.message"
            confirm-text="Ya, Hapus"
            type="danger"
            @confirm="handleConfirm"
            @close="confirmModal.show = false"
        />
    </AppLayout>
</template>
