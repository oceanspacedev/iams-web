<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import MultiSelectDropdown from '@/Components/MultiSelectDropdown.vue';
import SearchableSelect from '@/Components/SearchableSelect.vue';

const props = defineProps({
    items: {
        type: Array,
        default: () => [],
    },
    summary: {
        type: Object,
        default: () => ({ total: 0, pending: 0, selesai: 0, total_nominal: 0 }),
    },
    filters: {
        type: Object,
        default: () => ({
            search: '',
            business_entity: '',
            status: '',
            so_result_type: '',
            sort_by: 'business_entity',
            sort_dir: 'asc',
        }),
    },
    options: {
        type: Object,
        default: () => ({
            businessEntities: [],
            entityCodes: {},
            maxNumbers: {},
            soResultTypes: [],
            stores: [],
            picSuggestions: [],
        }),
    },
    defaultPic: {
        type: String,
        default: '',
    },
    today: {
        type: String,
        default: '',
    },
});

const ROMAN_MONTHS = ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

const picOptions = computed(() =>
    (props.options.picSuggestions || []).map((name) => ({
        value: name,
        label: name,
    }))
);

const storeCodeOptions = computed(() =>
    (props.options.stores || []).map((st) => ({
        value: st.code,
        label: st.code,
        hint: st.name,
    }))
);

// --- Filters & Sorting ---
const search = ref(props.filters.search || '');
const businessEntity = ref(props.filters.business_entity || '');
const statusFilter = ref(props.filters.status || '');
const soResultFilter = ref(props.filters.so_result_type || '');
const sortValue = ref(`${props.filters.sort_by || 'business_entity'}|${props.filters.sort_dir || 'asc'}`);

const hasActiveFilter = computed(() =>
    Boolean(search.value || businessEntity.value || statusFilter.value || soResultFilter.value)
);

const buildFilterParams = () => {
    const [sort_by, sort_dir] = (sortValue.value || 'business_entity|asc').split('|');
    const params = {
        sort_by: sort_by || 'business_entity',
        sort_dir: sort_dir || 'asc',
    };
    if (search.value.trim()) params.search = search.value.trim();
    if (businessEntity.value) params.business_entity = businessEntity.value;
    if (statusFilter.value) params.status = statusFilter.value;
    if (soResultFilter.value) params.so_result_type = soResultFilter.value;
    return params;
};

const applyFilter = () => {
    currentPage.value = 1;
    router.get(route('bap-numbers.index'), buildFilterParams(), {
        preserveState: true,
        replace: true,
    });
};

const resetFilter = () => {
    search.value = '';
    businessEntity.value = '';
    statusFilter.value = '';
    soResultFilter.value = '';
    sortValue.value = 'business_entity|asc';
    currentPage.value = 1;
    router.get(route('bap-numbers.index'), {}, { preserveState: false });
};

const exportExcelUrl = computed(() => route('bap-numbers.export-excel', buildFilterParams()));

// --- Client-side Pagination ---
const perPage = 25;
const currentPage = ref(1);
const totalPages = computed(() => Math.max(1, Math.ceil(props.items.length / perPage)));
const paginatedItems = computed(() => {
    const start = (currentPage.value - 1) * perPage;
    return props.items.slice(start, start + perPage);
});
const pageRangeText = computed(() => {
    if (!props.items.length) return '0 data';
    const start = (currentPage.value - 1) * perPage + 1;
    const end = Math.min(currentPage.value * perPage, props.items.length);
    return `Menampilkan ${start}–${end} dari ${props.items.length} data`;
});

watch(
    () => props.items.length,
    () => {
        if (currentPage.value > totalPages.value) {
            currentPage.value = totalPages.value;
        }
    }
);

// --- Formatting Helpers ---
const formatRp = (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID');

const buildFormattedNumber = (num, entityName, dateStr) => {
    const seq = Number(num) || 1;
    const seqStr = String(seq).padStart(3, '0');
    const code = (props.options.entityCodes?.[entityName] || 'IA').toUpperCase();
    const parts = (dateStr || props.today || '').split('-');
    const year = parts[0] || String(new Date().getFullYear());
    const monthIdx = parseInt(parts[1] || String(new Date().getMonth() + 1), 10);
    const roman = ROMAN_MONTHS[monthIdx] || 'I';
    return `${seqStr}/INTERNAL AUDIT/${code}/${roman}/${year}`;
};

const suggestNextNumber = (entityName, dateStr) => {
    if (!entityName) return 1;
    const year = (dateStr || props.today || '').split('-')[0] || String(new Date().getFullYear());
    const key = `${entityName}|${year}`;
    return (Number(props.options.maxNumbers?.[key]) || 0) + 1;
};

// --- Modal Form (Create / Edit) ---
const modalOpen = ref(false);
const editingId = ref(null);
const existingAttachment = ref({ name: null, url: null });
const fileInputRef = ref(null);
const manualNumberEdited = ref(false);
const manualFormatEdited = ref(false);

const form = useForm({
    bap_date: props.today || new Date().toISOString().slice(0, 10),
    business_entities: [],
    bap_number: 1,
    formatted_bap_number: '',
    pic: props.defaultPic || '',
    store_code: '',
    purpose: '',
    so_result_types: [],
    nominal: 0,
    status: 'PENDING',
    attachment: null,
    remove_attachment: false,
});

const openCreateModal = () => {
    editingId.value = null;
    existingAttachment.value = { name: null, url: null };
    manualNumberEdited.value = false;
    manualFormatEdited.value = false;
    form.clearErrors();
    form.bap_date = props.today || new Date().toISOString().slice(0, 10);
    form.business_entities = [];
    form.bap_number = 1;
    form.formatted_bap_number = '';
    form.pic = props.defaultPic || '';
    form.store_code = '';
    form.purpose = '';
    form.so_result_types = [];
    form.nominal = 0;
    form.status = 'PENDING';
    form.attachment = null;
    form.remove_attachment = false;
    if (fileInputRef.value) fileInputRef.value.value = '';
    modalOpen.value = true;
};

const openEditModal = (item) => {
    editingId.value = item.id;
    existingAttachment.value = {
        name: item.attachment_name || null,
        url: item.attachment_url || null,
    };
    manualNumberEdited.value = true;
    manualFormatEdited.value = true;
    form.clearErrors();
    form.bap_date = item.bap_date || props.today;
    form.business_entities = Array.isArray(item.business_entities) ? [...item.business_entities] : [];
    form.bap_number = item.bap_number || 1;
    form.formatted_bap_number = item.formatted_bap_number || '';
    form.pic = item.pic || '';
    form.store_code = item.store_code || '';
    form.purpose = item.purpose || '';
    form.so_result_types = Array.isArray(item.so_result_types) ? [...item.so_result_types] : [];
    form.nominal = item.nominal ?? 0;
    form.status = item.status || 'PENDING';
    form.attachment = null;
    form.remove_attachment = false;
    if (fileInputRef.value) fileInputRef.value.value = '';
    modalOpen.value = true;
};

const closeModal = () => {
    modalOpen.value = false;
};

// Auto-update Nomer BAP & Format Penulisan BAP when creating a new entry
watch(
    () => [form.business_entities[0], form.bap_date],
    ([primaryEntity, bapDate]) => {
        if (!modalOpen.value || !primaryEntity) return;
        if (!editingId.value && !manualNumberEdited.value) {
            form.bap_number = suggestNextNumber(primaryEntity, bapDate);
        }
        if (!manualFormatEdited.value) {
            form.formatted_bap_number = buildFormattedNumber(form.bap_number, primaryEntity, bapDate);
        }
    }
);

watch(
    () => form.bap_number,
    (newNum) => {
        if (!modalOpen.value || !form.business_entities.length) return;
        if (!manualFormatEdited.value) {
            form.formatted_bap_number = buildFormattedNumber(newNum, form.business_entities[0], form.bap_date);
        }
    }
);

const regenerateFormat = () => {
    const primary = form.business_entities[0];
    if (!primary) return;
    if (!editingId.value && !form.bap_number) {
        form.bap_number = suggestNextNumber(primary, form.bap_date);
    }
    form.formatted_bap_number = buildFormattedNumber(form.bap_number, primary, form.bap_date);
    manualFormatEdited.value = false;
};

const handleFileChange = (event) => {
    const file = event.target?.files?.[0] || null;
    form.attachment = file;
    if (file) {
        form.remove_attachment = false;
    }
};

const clearSelectedFile = () => {
    form.attachment = null;
    if (fileInputRef.value) fileInputRef.value.value = '';
};

const submitForm = () => {
    const isEditing = Boolean(editingId.value);
    const url = isEditing
        ? route('bap-numbers.update', editingId.value)
        : route('bap-numbers.store');

    form.transform((d) => {
        const payload = {
            bap_date: d.bap_date,
            business_entities: JSON.stringify(d.business_entities || []),
            bap_number: d.bap_number,
            formatted_bap_number: d.formatted_bap_number,
            pic: d.pic,
            store_code: d.store_code || '',
            purpose: d.purpose,
            so_result_types: JSON.stringify(d.so_result_types || []),
            nominal: d.nominal === '' || d.nominal === null ? 0 : d.nominal,
            status: d.status,
            remove_attachment: d.remove_attachment ? 1 : 0,
        };
        if (d.attachment instanceof File) {
            payload.attachment = d.attachment;
        }
        if (isEditing) {
            payload._method = 'put';
        }
        return payload;
    }).post(url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            closeModal();
        },
    });
};

// --- Delete Confirmation ---
const confirmModal = ref({
    show: false,
    title: '',
    message: '',
    action: null,
});

const askDelete = (item) => {
    confirmModal.value = {
        show: true,
        title: 'Hapus Nomor BAP Audit',
        message: `Hapus data "${item.formatted_bap_number}" (${item.primary_business_entity})?`,
        action: () =>
            router.delete(route('bap-numbers.destroy', item.id), {
                preserveScroll: true,
            }),
    };
};

const handleConfirm = () => {
    if (confirmModal.value.action) {
        confirmModal.value.action();
    }
    confirmModal.value.show = false;
};
</script>

<template>
    <Head title="Nomor BAP Audit" />

    <AppLayout title="Nomor BAP Audit">
        <div class="space-y-4">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">
                        Nomor BAP Audit
                    </h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Register penomoran dan format penulisan BAP per badan usaha, lengkap dengan filter, urutan, dan ekspor Excel.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <a
                        :href="exportExcelUrl"
                        class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-800 hover:bg-gray-50 transition-colors"
                    >
                        <svg class="w-4 h-4 text-gray-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                        </svg>
                        Download Excel
                    </a>

                    <button
                        type="button"
                        @click="openCreateModal"
                        class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors cursor-pointer"
                    >
                        + Tambah Nomor BAP
                    </button>
                </div>
            </div>

            <!-- Compact Monochrome Summary Strip -->
            <div class="bg-white rounded-lg border border-gray-200 grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 sm:divide-x divide-gray-200">
                <div class="px-4 py-3">
                    <div class="text-[11px] text-gray-500 uppercase tracking-wide">Total Nomor BAP</div>
                    <div class="text-base font-semibold text-gray-900 tabular-nums mt-0.5">{{ summary.total }}</div>
                </div>
                <div class="px-4 py-3">
                    <div class="text-[11px] text-gray-500 uppercase tracking-wide">Pending</div>
                    <div class="text-base font-semibold text-gray-900 tabular-nums mt-0.5">{{ summary.pending }}</div>
                </div>
                <div class="px-4 py-3">
                    <div class="text-[11px] text-gray-500 uppercase tracking-wide">Selesai</div>
                    <div class="text-base font-semibold text-gray-900 tabular-nums mt-0.5">{{ summary.selesai }}</div>
                </div>
                <div class="px-4 py-3">
                    <div class="text-[11px] text-gray-500 uppercase tracking-wide">Total Nominal</div>
                    <div class="text-base font-semibold text-gray-900 tabular-nums mt-0.5">{{ formatRp(summary.total_nominal) }}</div>
                </div>
            </div>

            <!-- Filter & Sort Bar -->
            <div class="bg-white rounded-lg border border-gray-200 p-3.5 space-y-2.5">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5">
                    <div class="lg:col-span-4">
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Cari format BAP, badan usaha, PIC, kode gudang, keperluan..."
                            class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-gray-500 focus:ring-gray-500"
                            @keyup.enter="applyFilter"
                        />
                    </div>

                    <div class="lg:col-span-3">
                        <select
                            v-model="businessEntity"
                            class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-gray-500 focus:ring-gray-500"
                            @change="applyFilter"
                        >
                            <option value="">Semua Badan Usaha</option>
                            <option v-for="ent in options.businessEntities" :key="ent" :value="ent">
                                {{ ent }}
                            </option>
                        </select>
                    </div>

                    <div class="lg:col-span-2">
                        <select
                            v-model="soResultFilter"
                            class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-gray-500 focus:ring-gray-500"
                            @change="applyFilter"
                        >
                            <option value="">Semua Jenis Hasil SO</option>
                            <option v-for="so in options.soResultTypes" :key="so" :value="so">
                                {{ so }}
                            </option>
                        </select>
                    </div>

                    <div class="lg:col-span-1">
                        <select
                            v-model="statusFilter"
                            class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-gray-500 focus:ring-gray-500"
                            @change="applyFilter"
                        >
                            <option value="">Status</option>
                            <option value="PENDING">Pending</option>
                            <option value="SELESAI">Selesai</option>
                        </select>
                    </div>

                    <div class="lg:col-span-2">
                        <select
                            v-model="sortValue"
                            class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-gray-500 focus:ring-gray-500"
                            @change="applyFilter"
                        >
                            <option value="business_entity|asc">Urut: Badan Usaha (A–Z)</option>
                            <option value="business_entity|desc">Urut: Badan Usaha (Z–A)</option>
                            <option value="bap_date|desc">Urut: Tanggal Terbaru</option>
                            <option value="bap_date|asc">Urut: Tanggal Terlama</option>
                            <option value="bap_number|asc">Urut: Nomer BAP (1–9)</option>
                            <option value="bap_number|desc">Urut: Nomer BAP (9–1)</option>
                            <option value="nominal|desc">Urut: Nominal Tertinggi</option>
                        </select>
                    </div>
                </div>

                <div class="flex items-center justify-between text-[11px] text-gray-500">
                    <span>{{ pageRangeText }}</span>
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            @click="applyFilter"
                            class="px-3 py-1 text-xs font-medium rounded border border-gray-300 bg-white text-gray-800 hover:bg-gray-50 cursor-pointer"
                        >
                            Terapkan
                        </button>
                        <button
                            v-if="hasActiveFilter"
                            type="button"
                            @click="resetFilter"
                            class="text-xs text-gray-500 hover:text-gray-900 underline cursor-pointer"
                        >
                            Reset Filter
                        </button>
                    </div>
                </div>
            </div>

            <!-- Register Table -->
            <div class="bg-white rounded-lg border border-gray-200 overflow-hidden">
                <div v-if="!items.length" class="p-10 text-center space-y-2">
                    <div class="text-sm font-medium text-gray-900">Belum ada data Nomor BAP Audit</div>
                    <p class="text-xs text-gray-500">
                        Klik tombol <strong>+ Tambah Nomor BAP</strong> untuk mulai mencatat penomoran dan format penulisan BAP.
                    </p>
                </div>

                <template v-else>
                    <!-- Mobile Card View -->
                    <div class="md:hidden divide-y divide-gray-200">
                        <div v-for="item in paginatedItems" :key="`m-${item.id}`" class="p-3.5 space-y-2 text-xs bg-white">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="font-semibold text-gray-900 tabular-nums">{{ item.formatted_bap_number }}</div>
                                    <div class="text-[11px] text-gray-500 tabular-nums mt-0.5">
                                        {{ item.bap_date_display }} &bull; No. {{ item.bap_number }}
                                    </div>
                                </div>
                                <span
                                    class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium shrink-0"
                                    :class="item.status === 'SELESAI'
                                        ? 'bg-blue-50 text-blue-700 border border-blue-200'
                                        : 'bg-gray-100 text-gray-700 border border-gray-300'"
                                >
                                    {{ item.status_label }}
                                </span>
                            </div>

                            <div>
                                <div class="font-medium text-gray-900">
                                    {{ item.business_entities[0] || item.primary_business_entity }}
                                </div>
                                <div v-if="item.business_entities.length > 1" class="text-[11px] text-gray-500 mt-0.5">
                                    + {{ item.business_entities.slice(1).join(', ') }}
                                </div>
                                <div class="text-[11px] text-gray-600 mt-1">
                                    PIC: <span class="text-gray-800">{{ item.pic }}</span>
                                    <span v-if="item.store_code"> &bull; Gudang: {{ item.store_code }}</span>
                                </div>
                                <div class="text-xs text-gray-800 mt-1 leading-snug">
                                    {{ item.purpose }}
                                </div>
                            </div>

                            <div v-if="item.so_result_types.length" class="flex flex-wrap gap-1">
                                <span
                                    v-for="so in item.so_result_types"
                                    :key="`m-${item.id}-${so}`"
                                    class="inline-block px-1.5 py-0.5 text-[10px] font-medium rounded border border-gray-200 bg-gray-100 text-gray-700"
                                >
                                    {{ so }}
                                </span>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1.5 border-t border-gray-100">
                                <span class="font-semibold text-gray-900 tabular-nums">{{ formatRp(item.nominal) }}</span>
                                <a
                                    v-if="item.attachment_url && item.attachment_name"
                                    :href="item.attachment_url"
                                    target="_blank"
                                    rel="noopener"
                                    class="inline-flex items-center gap-1 text-[11px] text-blue-600 hover:underline max-w-[180px] truncate"
                                >
                                    {{ item.attachment_name }}
                                </a>
                            </div>

                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 pt-1">
                                <button
                                    type="button"
                                    @click="openEditModal(item)"
                                    class="text-xs font-medium text-gray-700 hover:text-gray-950 underline underline-offset-2 cursor-pointer"
                                >
                                    Edit
                                </button>
                                <button
                                    type="button"
                                    @click="askDelete(item)"
                                    class="text-xs font-medium text-red-600 hover:text-red-800 underline underline-offset-2 cursor-pointer"
                                >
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
                                <th class="px-3 py-2.5 whitespace-nowrap">Tanggal</th>
                                <th class="px-3 py-2.5 whitespace-nowrap">Badan Usaha</th>
                                <th class="px-3 py-2.5 text-center whitespace-nowrap">No.</th>
                                <th class="px-3 py-2.5 whitespace-nowrap">Format Penulisan BAP</th>
                                <th class="px-3 py-2.5 whitespace-nowrap">PIC</th>
                                <th class="px-3 py-2.5 whitespace-nowrap">Kode Gudang</th>
                                <th class="px-3 py-2.5">Keperluan</th>
                                <th class="px-3 py-2.5 whitespace-nowrap">Jenis Hasil SO</th>
                                <th class="px-3 py-2.5 text-right whitespace-nowrap">Nominal</th>
                                <th class="px-3 py-2.5 text-center whitespace-nowrap">Status</th>
                                <th class="px-3 py-2.5 whitespace-nowrap">Lampiran</th>
                                <th class="px-3 py-2.5 text-center whitespace-nowrap">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <tr
                                v-for="item in paginatedItems"
                                :key="item.id"
                                class="hover:bg-gray-50/80 transition-colors"
                            >
                                <td class="px-3 py-2.5 whitespace-nowrap tabular-nums text-gray-700 align-top">
                                    {{ item.bap_date_display }}
                                </td>
                                <td class="px-3 py-2.5 align-top min-w-[175px]">
                                    <div class="font-medium text-gray-900 leading-snug">
                                        {{ item.business_entities[0] || item.primary_business_entity }}
                                    </div>
                                    <div
                                        v-if="item.business_entities.length > 1"
                                        class="text-[11px] text-gray-500 mt-0.5 leading-snug"
                                    >
                                        + {{ item.business_entities.slice(1).join(', ') }}
                                    </div>
                                </td>
                                <td class="px-3 py-2.5 text-center whitespace-nowrap tabular-nums font-medium text-gray-900 align-top">
                                    {{ item.bap_number }}
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap tabular-nums font-medium text-gray-900 align-top">
                                    {{ item.formatted_bap_number }}
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap text-gray-800 align-top">
                                    {{ item.pic }}
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap text-gray-600 align-top">
                                    {{ item.store_code || '-' }}
                                </td>
                                <td class="px-3 py-2.5 text-gray-800 align-top min-w-[165px] max-w-[260px]">
                                    <div class="leading-snug">{{ item.purpose }}</div>
                                </td>
                                <td class="px-3 py-2.5 align-top min-w-[140px]">
                                    <div v-if="item.so_result_types.length" class="flex flex-wrap gap-1">
                                        <span
                                            v-for="so in item.so_result_types"
                                            :key="so"
                                            class="inline-block px-1.5 py-0.5 text-[10px] font-medium rounded border border-gray-200 bg-gray-100 text-gray-700"
                                        >
                                            {{ so }}
                                        </span>
                                    </div>
                                    <span v-else class="text-gray-400">-</span>
                                </td>
                                <td class="px-3 py-2.5 text-right whitespace-nowrap tabular-nums font-medium text-gray-900 align-top">
                                    {{ formatRp(item.nominal) }}
                                </td>
                                <td class="px-3 py-2.5 text-center whitespace-nowrap align-top">
                                    <span
                                        class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium"
                                        :class="item.status === 'SELESAI'
                                            ? 'bg-blue-50 text-blue-700 border border-blue-200'
                                            : 'bg-gray-100 text-gray-700 border border-gray-300'"
                                    >
                                        {{ item.status_label }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap align-top max-w-[160px]">
                                    <a
                                        v-if="item.attachment_url && item.attachment_name"
                                        :href="item.attachment_url"
                                        target="_blank"
                                        rel="noopener"
                                        :title="item.attachment_name"
                                        class="inline-flex items-center gap-1 text-gray-800 hover:text-gray-950 underline underline-offset-2 truncate max-w-[150px]"
                                    >
                                        <svg class="w-3.5 h-3.5 shrink-0 text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" />
                                        </svg>
                                        <span class="truncate">{{ item.attachment_name }}</span>
                                    </a>
                                    <span v-else class="text-gray-400">-</span>
                                </td>
                                <td class="px-3 py-2.5 text-center whitespace-nowrap align-top">
                                    <div class="inline-flex items-center justify-center gap-2">
                                        <button
                                            type="button"
                                            @click="openEditModal(item)"
                                            class="text-xs font-medium text-gray-700 hover:text-gray-950 underline underline-offset-2 cursor-pointer"
                                        >
                                            Edit
                                        </button>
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
                </template>

                <!-- Pagination Footer -->
                <div
                    v-if="totalPages > 1"
                    class="px-4 py-3 border-t border-gray-200 bg-gray-50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs text-gray-600"
                >
                    <span>Halaman {{ currentPage }} dari {{ totalPages }}</span>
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
        </div>

        <!-- Create / Edit Modal -->
        <div
            v-if="modalOpen"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs"
        >
            <div class="bg-white rounded-lg border border-gray-200 shadow-xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
                <!-- Modal Header -->
                <div class="px-5 py-3.5 border-b border-gray-200 flex items-center justify-between shrink-0">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900">
                            {{ editingId ? 'Edit Nomor BAP Audit' : 'Tambah Nomor BAP Audit' }}
                        </h2>
                        <p class="text-[11px] text-gray-500 mt-0.5">
                            Lengkapi detail penomoran dan format penulisan BAP. Lampiran bersifat opsional.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeModal"
                        class="p-1 text-gray-400 hover:text-gray-700 rounded cursor-pointer"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Modal Body -->
                <form @submit.prevent="submitForm" class="flex-1 overflow-y-auto p-5 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">
                                Tanggal <span class="text-red-500">*</span>
                            </label>
                            <input
                                v-model="form.bap_date"
                                type="date"
                                required
                                class="w-full h-9 text-xs rounded-lg border-gray-300 focus:border-gray-500 focus:ring-gray-500"
                            />
                            <p v-if="form.errors.bap_date" class="text-[11px] text-red-600 mt-1">{{ form.errors.bap_date }}</p>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">
                                Status <span class="text-red-500">*</span>
                            </label>
                            <select
                                v-model="form.status"
                                required
                                class="w-full h-9 text-xs rounded-lg border-gray-300 focus:border-gray-500 focus:ring-gray-500"
                            >
                                <option value="PENDING">Pending</option>
                                <option value="SELESAI">Selesai</option>
                            </select>
                            <p v-if="form.errors.status" class="text-[11px] text-red-600 mt-1">{{ form.errors.status }}</p>
                        </div>
                    </div>

                    <!-- Badan Usaha Multi-select (1-4) -->
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Badan Usaha <span class="text-red-500">*</span>
                            <span class="font-normal text-gray-500">(bisa pilih 1 sampai 4)</span>
                        </label>
                        <MultiSelectDropdown
                            v-model="form.business_entities"
                            :options="options.businessEntities"
                            :max="4"
                            placeholder="Pilih 1 hingga 4 Badan Usaha..."
                        />
                        <p class="text-[11px] text-gray-500 mt-1">
                            Badan usaha pertama yang dipilih menjadi acuan kode surat dan pengurutan per badan usaha.
                        </p>
                        <p v-if="form.errors.business_entities" class="text-[11px] text-red-600 mt-1">
                            {{ form.errors.business_entities }}
                        </p>
                    </div>

                    <!-- Nomer BAP & Format Penulisan BAP -->
                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-4">
                        <div class="sm:col-span-4">
                            <label class="block text-xs font-medium text-gray-700 mb-1">
                                Nomer BAP <span class="text-red-500">*</span>
                            </label>
                            <input
                                v-model.number="form.bap_number"
                                type="number"
                                min="1"
                                required
                                @input="manualNumberEdited = true"
                                class="w-full h-9 text-xs rounded-lg border-gray-300 tabular-nums focus:border-gray-500 focus:ring-gray-500"
                            />
                            <p v-if="form.errors.bap_number" class="text-[11px] text-red-600 mt-1">{{ form.errors.bap_number }}</p>
                        </div>

                        <div class="sm:col-span-8">
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-xs font-medium text-gray-700">
                                    Format Penulisan BAP <span class="text-red-500">*</span>
                                </label>
                                <button
                                    type="button"
                                    @click="regenerateFormat"
                                    :disabled="!form.business_entities.length"
                                    class="text-[11px] text-gray-600 hover:text-gray-900 underline disabled:opacity-40 cursor-pointer"
                                >
                                    Generate Otomatis
                                </button>
                            </div>
                            <input
                                v-model="form.formatted_bap_number"
                                type="text"
                                required
                                placeholder="001/INTERNAL AUDIT/CS/XII/2026"
                                @input="manualFormatEdited = true"
                                class="w-full h-9 text-xs rounded-lg border-gray-300 focus:border-gray-500 focus:ring-gray-500"
                            />
                            <p v-if="form.errors.formatted_bap_number" class="text-[11px] text-red-600 mt-1">
                                {{ form.errors.formatted_bap_number }}
                            </p>
                        </div>
                    </div>

                    <!-- PIC & Kode Gudang -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">
                                PIC <span class="text-red-500">*</span>
                            </label>
                            <SearchableSelect
                                v-model="form.pic"
                                :options="picOptions"
                                size="form"
                                allow-custom
                                placeholder="Pilih atau ketik nama PIC..."
                                search-placeholder="Cari atau ketik nama PIC..."
                            />
                            <p v-if="form.errors.pic" class="text-[11px] text-red-600 mt-1">{{ form.errors.pic }}</p>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">
                                Kode Gudang <span class="font-normal text-gray-400">(Opsional)</span>
                            </label>
                            <SearchableSelect
                                v-model="form.store_code"
                                :options="storeCodeOptions"
                                size="form"
                                allow-custom
                                clearable
                                placeholder="Pilih atau ketik kode gudang..."
                                search-placeholder="Cari kode atau nama unit..."
                            />
                            <p v-if="form.errors.store_code" class="text-[11px] text-red-600 mt-1">{{ form.errors.store_code }}</p>
                        </div>
                    </div>

                    <!-- Keperluan -->
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Keperluan <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="form.purpose"
                            type="text"
                            required
                            placeholder="Contoh: SO PEKANBARU / NBH GUDANG SALES / WRITE OFF"
                            class="w-full h-9 text-xs rounded-lg border-gray-300 focus:border-gray-500 focus:ring-gray-500"
                        />
                        <p v-if="form.errors.purpose" class="text-[11px] text-red-600 mt-1">{{ form.errors.purpose }}</p>
                    </div>

                    <!-- Jenis Hasil SO Multi-select -->
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Jenis Hasil SO
                            <span class="font-normal text-gray-500">(bisa pilih lebih dari 1)</span>
                        </label>
                        <MultiSelectDropdown
                            v-model="form.so_result_types"
                            :options="options.soResultTypes"
                            placeholder="Pilih Jenis Hasil SO (NBH, NBL, KOREKSI, ...)"
                        />
                        <p v-if="form.errors.so_result_types" class="text-[11px] text-red-600 mt-1">
                            {{ form.errors.so_result_types }}
                        </p>
                    </div>

                    <!-- Nominal -->
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Nominal (Rp)
                        </label>
                        <input
                            v-model="form.nominal"
                            type="number"
                            min="0"
                            step="1"
                            placeholder="0"
                            class="w-full h-9 text-xs tabular-nums rounded-lg border-gray-300 focus:border-gray-500 focus:ring-gray-500"
                        />
                        <p class="text-[11px] text-gray-500 mt-1 tabular-nums">
                            Pratinjau: <span class="font-medium text-gray-800">{{ formatRp(form.nominal) }}</span>
                        </p>
                        <p v-if="form.errors.nominal" class="text-[11px] text-red-600 mt-1">{{ form.errors.nominal }}</p>
                    </div>

                    <!-- Lampiran (Optional) -->
                    <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-3.5 space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="block text-xs font-medium text-gray-700">
                                Lampiran Dokumen <span class="font-normal text-gray-500">(Opsional — tidak wajib)</span>
                            </label>
                            <span class="text-[10px] text-gray-500">Excel, Word, PDF, Gambar (maks. 10 MB)</span>
                        </div>

                        <div
                            v-if="existingAttachment.name && !form.remove_attachment && !form.attachment"
                            class="flex items-center justify-between gap-2 bg-white border border-gray-200 rounded px-3 py-2 text-xs"
                        >
                            <a
                                :href="existingAttachment.url"
                                target="_blank"
                                rel="noopener"
                                class="text-gray-800 underline truncate"
                            >
                                {{ existingAttachment.name }}
                            </a>
                            <button
                                type="button"
                                @click="form.remove_attachment = true"
                                class="text-[11px] text-red-600 hover:text-red-800 shrink-0 cursor-pointer"
                            >
                                Hapus
                            </button>
                        </div>

                        <div class="flex items-center gap-2">
                            <input
                                ref="fileInputRef"
                                type="file"
                                accept=".xlsx,.xls,.doc,.docx,.pdf,.jpg,.jpeg,.png,.webp"
                                @change="handleFileChange"
                                class="block w-full text-xs text-gray-600 file:mr-3 file:py-1.5 file:px-3 file:rounded file:border file:border-gray-300 file:text-xs file:font-medium file:bg-white file:text-gray-700 hover:file:bg-gray-50"
                            />
                            <button
                                v-if="form.attachment"
                                type="button"
                                @click="clearSelectedFile"
                                class="text-[11px] text-gray-500 hover:text-gray-900 underline shrink-0 cursor-pointer"
                            >
                                Batal
                            </button>
                        </div>

                        <p v-if="form.errors.attachment" class="text-[11px] text-red-600">{{ form.errors.attachment }}</p>
                    </div>

                    <!-- Footer Actions -->
                    <div class="pt-3 border-t border-gray-200 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="closeModal"
                            class="px-3.5 py-2 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-4 py-2 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50 cursor-pointer"
                        >
                            {{ form.processing ? 'Menyimpan...' : (editingId ? 'Simpan Perubahan' : 'Simpan Nomor BAP') }}
                        </button>
                    </div>
                </form>
            </div>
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
