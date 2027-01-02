<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import Pagination from '@/Components/Pagination.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';

const props = defineProps({
    audits: {
        type: Array,
        default: () => [],
    },
    categories: {
        type: Array,
        default: () => [],
    },
});

const MONTH_OPTIONS = [
    { value: '1', label: 'Januari' },
    { value: '2', label: 'Februari' },
    { value: '3', label: 'Maret' },
    { value: '4', label: 'April' },
    { value: '5', label: 'Mei' },
    { value: '6', label: 'Juni' },
    { value: '7', label: 'Juli' },
    { value: '8', label: 'Agustus' },
    { value: '9', label: 'September' },
    { value: '10', label: 'Oktober' },
    { value: '11', label: 'November' },
    { value: '12', label: 'Desember' },
];

const searchQuery = ref('');
const statusFilter = ref('');
const categoryFilter = ref('');
const auditTypeFilter = ref('');
const dateFrom = ref('');
const dateTo = ref('');
const monthFilter = ref('');
const yearFilter = ref('');
const findingsFilter = ref('');
const findingsSort = ref(''); // '' | 'desc' | 'asc'
const currentPage = ref(1);

const toggleFindingsSort = () => {
    if (findingsSort.value === '') findingsSort.value = 'desc';
    else if (findingsSort.value === 'desc') findingsSort.value = 'asc';
    else findingsSort.value = '';
};

const availableYears = computed(() => {
    const years = new Set([String(new Date().getFullYear())]);
    for (const a of props.audits || []) {
        const raw = String(a.audit_date_raw || '');
        if (/^\d{4}-/.test(raw)) years.add(raw.slice(0, 4));
    }
    return Array.from(years).sort((a, b) => b.localeCompare(a));
});

const hasActiveFilter = computed(() =>
    Boolean(
        searchQuery.value.trim() ||
        statusFilter.value ||
        categoryFilter.value ||
        auditTypeFilter.value ||
        dateFrom.value ||
        dateTo.value ||
        monthFilter.value ||
        yearFilter.value ||
        findingsFilter.value ||
        findingsSort.value
    )
);

const onDateRangeChange = () => {
    if (dateFrom.value || dateTo.value) {
        monthFilter.value = '';
        yearFilter.value = '';
    }
};

const onPeriodChange = () => {
    if (monthFilter.value || yearFilter.value) {
        dateFrom.value = '';
        dateTo.value = '';
    }
};

const resetFilters = () => {
    searchQuery.value = '';
    statusFilter.value = '';
    categoryFilter.value = '';
    auditTypeFilter.value = '';
    dateFrom.value = '';
    dateTo.value = '';
    monthFilter.value = '';
    yearFilter.value = '';
    findingsFilter.value = '';
    findingsSort.value = '';
};

const auditTypeOptions = computed(() => {
    const types = new Set();
    const selectedCatId = categoryFilter.value ? String(categoryFilter.value) : '';

    for (const c of props.categories || []) {
        if (selectedCatId && String(c.id) !== selectedCatId) continue;
        if (Array.isArray(c.audit_types)) {
            for (const t of c.audit_types) {
                const clean = String(t || '').trim();
                if (clean) types.add(clean);
            }
        }
    }

    for (const a of props.audits || []) {
        if (selectedCatId && String(a.category_id || '') !== selectedCatId) continue;
        const clean = String(a.audit_type || '').trim();
        if (clean) types.add(clean);
    }

    return Array.from(types).sort((a, b) => a.localeCompare(b, 'id'));
});

watch(categoryFilter, () => {
    if (auditTypeFilter.value && !auditTypeOptions.value.includes(auditTypeFilter.value)) {
        auditTypeFilter.value = '';
    }
});

const filteredAudits = computed(() => {
    let fromBound = dateFrom.value || '';
    let toBound = dateTo.value || '';
    if (fromBound && toBound && fromBound > toBound) {
        [fromBound, toBound] = [toBound, fromBound];
    }

    const list = props.audits.filter((a) => {
        const query = searchQuery.value.toLowerCase().trim();
        const matchesSearch =
            !query ||
            (a.audit_number && a.audit_number.toLowerCase().includes(query)) ||
            (a.title && a.title.toLowerCase().includes(query)) ||
            (a.store && a.store.toLowerCase().includes(query)) ||
            (a.store_code && a.store_code.toLowerCase().includes(query)) ||
            (a.auditor && a.auditor.toLowerCase().includes(query)) ||
            (a.category && a.category.toLowerCase().includes(query)) ||
            (a.audit_type && a.audit_type.toLowerCase().includes(query));

        const matchesStatus = !statusFilter.value || a.status === statusFilter.value;
        const matchesCategory = !categoryFilter.value || a.category_id == categoryFilter.value || a.category === categoryFilter.value;
        const matchesAuditType = !auditTypeFilter.value || (a.audit_type || '').trim().toLowerCase() === auditTypeFilter.value.trim().toLowerCase();

        const rawDate = String(a.audit_date_raw || '');
        const matchesDateFrom = !fromBound || (rawDate && rawDate >= fromBound);
        const matchesDateTo = !toBound || (rawDate && rawDate <= toBound);

        let matchesPeriod = true;
        if (monthFilter.value || yearFilter.value) {
            if (!/^\d{4}-\d{2}-\d{2}$/.test(rawDate)) {
                matchesPeriod = false;
            } else {
                const [yr, mo] = rawDate.split('-');
                if (yearFilter.value && yr !== String(yearFilter.value)) matchesPeriod = false;
                if (monthFilter.value && parseInt(mo, 10) !== parseInt(monthFilter.value, 10)) matchesPeriod = false;
            }
        }

        const findingsCount = Number(a.findings_count || 0);
        const matchesFindings =
            !findingsFilter.value ||
            (findingsFilter.value === 'with_findings' && findingsCount > 0) ||
            (findingsFilter.value === 'without_findings' && findingsCount === 0);

        return matchesSearch && matchesStatus && matchesCategory && matchesAuditType && matchesDateFrom && matchesDateTo && matchesPeriod && matchesFindings;
    });

    if (findingsSort.value === 'desc') {
        return [...list].sort((a, b) => Number(b.findings_count || 0) - Number(a.findings_count || 0));
    }
    if (findingsSort.value === 'asc') {
        return [...list].sort((a, b) => Number(a.findings_count || 0) - Number(b.findings_count || 0));
    }
    return list;
});

watch([searchQuery, statusFilter, categoryFilter, auditTypeFilter, dateFrom, dateTo, monthFilter, yearFilter, findingsFilter, findingsSort], () => {
    currentPage.value = 1;
});

const paginatedAudits = computed(() => {
    const start = (currentPage.value - 1) * 10;
    return filteredAudits.value.slice(start, start + 10);
});

const confirmModal = ref({
    show: false,
    title: '',
    message: '',
    confirmText: '',
    type: 'primary',
    action: null,
});

const openConfirm = (config) => {
    confirmModal.value = {
        show: true,
        title: config.title || 'Konfirmasi Tindakan',
        message: config.message || 'Apakah Anda yakin ingin melanjutkan?',
        confirmText: config.confirmText || 'Ya, Lanjutkan',
        type: config.type || 'primary',
        action: config.action,
    };
};

const handleConfirm = () => {
    if (confirmModal.value.action) {
        confirmModal.value.action();
    }
    confirmModal.value.show = false;
};

const deleteAudit = (audit) => {
    openConfirm({
        title: 'Hapus Surat Tugas Audit',
        message: `Apakah Anda yakin ingin menghapus jadwal audit ${audit.audit_number} (${audit.store})?`,
        confirmText: 'Ya, Hapus Audit',
        type: 'danger',
        action: () => router.delete(route('coordinator.audits.destroy', audit.id)),
    });
};
</script>

<template>
    <AppLayout title="Jadwal & Penugasan Audit">
        <Head title="Manajemen Audits — Koordinator" />

        <!-- Header -->
        <div class="mb-4 sm:mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 sm:gap-4">
            <div>
                <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">Jadwal & Penugasan Audit</h1>
                <p class="text-xs text-gray-500 mt-1">Kelola dan jadwalkan pemeriksaan audit untuk staff audit</p>
            </div>

            <div class="flex items-center gap-3">
                <span class="text-xs text-gray-500 tabular-nums hidden sm:inline">
                    {{ filteredAudits.length }} Audit terdaftar
                </span>
                <Link
                    :href="route('coordinator.audits.create')"
                    class="inline-flex items-center justify-center w-full sm:w-auto gap-1.5 px-3.5 py-2 text-xs font-medium rounded bg-blue-600 text-white hover:bg-blue-700 transition-colors shadow-xs cursor-pointer"
                >
                    + Jadwalkan Audit Baru
                </Link>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="bg-white p-3 sm:p-3.5 rounded-lg border border-gray-200 shadow-2xs mb-4 sm:mb-5 text-xs space-y-2.5">
            <!-- Row 1: Search, Kategori, Jenis Audit, Status -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-center">
                <div class="relative sm:col-span-2 lg:col-span-5">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari no. audit, nama toko, auditor, kategori, jenis audit..."
                        class="w-full h-9 pl-9 pr-3 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500 bg-white"
                    />
                </div>

                <div class="lg:col-span-3">
                    <select
                        v-model="categoryFilter"
                        class="w-full h-9 px-3 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500 bg-white font-medium"
                    >
                        <option value="">Semua Kategori Audit</option>
                        <option v-for="c in categories" :key="c.id" :value="c.id">
                            {{ c.name }}
                        </option>
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <select
                        v-model="auditTypeFilter"
                        class="w-full h-9 px-3 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500 bg-white"
                    >
                        <option value="">Semua Jenis Audit</option>
                        <option v-for="t in auditTypeOptions" :key="t" :value="t">
                            {{ t }}
                        </option>
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <select
                        v-model="statusFilter"
                        class="w-full h-9 px-3 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500 bg-white"
                    >
                        <option value="">Semua Status</option>
                        <option value="PLANNED">Terjadwal (Planned)</option>
                        <option value="IN_PROGRESS">Berlangsung (In Progress)</option>
                        <option value="COMPLETED">Selesai (Completed)</option>
                        <option value="CLOSED">Ditutup (Closed)</option>
                    </select>
                </div>
            </div>

            <!-- Row 2: Rentang Tanggal + Periode (Bulan & Tahun) + Temuan + Reset -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-center">
                <div class="sm:col-span-2 lg:col-span-4">
                    <div class="flex items-center h-9 rounded-lg border border-gray-300 bg-white overflow-hidden focus-within:border-blue-500 focus-within:ring-1 focus-within:ring-blue-500">
                        <span class="pl-2.5 pr-1.5 text-[11px] font-medium text-gray-500 shrink-0">Tanggal</span>
                        <input
                            v-model="dateFrom"
                            type="date"
                            aria-label="Dari Tanggal"
                            title="Dari Tanggal Audit"
                            class="w-full min-w-0 h-full px-1.5 text-xs border-0 bg-transparent focus:ring-0 tabular-nums text-gray-700"
                            @change="onDateRangeChange"
                        />
                        <span class="text-[11px] text-gray-400 shrink-0 px-0.5">–</span>
                        <input
                            v-model="dateTo"
                            type="date"
                            aria-label="Sampai Tanggal"
                            title="Sampai Tanggal Audit"
                            class="w-full min-w-0 h-full px-1.5 text-xs border-0 bg-transparent focus:ring-0 tabular-nums text-gray-700"
                            @change="onDateRangeChange"
                        />
                    </div>
                </div>

                <div class="lg:col-span-2">
                    <select
                        v-model="monthFilter"
                        aria-label="Periode Bulan"
                        class="w-full h-9 px-3 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500 bg-white"
                        @change="onPeriodChange"
                    >
                        <option value="">Semua Bulan</option>
                        <option v-for="m in MONTH_OPTIONS" :key="'m-' + m.value" :value="m.value">
                            {{ m.label }}
                        </option>
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <select
                        v-model="yearFilter"
                        aria-label="Periode Tahun"
                        class="w-full h-9 px-3 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500 bg-white tabular-nums"
                        @change="onPeriodChange"
                    >
                        <option value="">Semua Tahun</option>
                        <option v-for="yr in availableYears" :key="'yr-' + yr" :value="yr">
                            {{ yr }}
                        </option>
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <select
                        v-model="findingsFilter"
                        aria-label="Filter Temuan"
                        class="w-full h-9 px-3 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500 bg-white"
                    >
                        <option value="">Semua Temuan</option>
                        <option value="with_findings">Ada Temuan (&gt; 0)</option>
                        <option value="without_findings">Tanpa Temuan (0)</option>
                    </select>
                </div>

                <div class="lg:col-span-2 flex items-center justify-end">
                    <button
                        v-if="hasActiveFilter"
                        type="button"
                        @click="resetFilters"
                        class="w-full h-9 px-3 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-600 hover:text-gray-900 hover:bg-gray-50 transition-colors cursor-pointer"
                    >
                        Reset Filter
                    </button>
                </div>
            </div>
        </div>

        <!-- Clean Dual View (Mobile Cards vs Desktop Table) -->
        <div class="bg-white rounded-lg border border-gray-200 shadow-2xs overflow-hidden">
            
            <!-- 1. MOBILE & TABLET CARD VIEW (Visible below lg breakpoint) -->
            <div class="block lg:hidden divide-y divide-gray-200">
                <div v-if="filteredAudits.length === 0" class="p-8 text-center text-gray-400 text-xs">
                    Tidak ada data audit yang sesuai filter.
                </div>
                <div
                    v-for="audit in paginatedAudits"
                    :key="'m-audit-' + audit.id"
                    class="p-4 space-y-2.5"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-semibold text-gray-900 text-xs break-words">{{ audit.store }}</div>
                            <div class="text-[10px] text-gray-400 tabular-nums mt-0.5">{{ audit.store_code }}</div>
                        </div>
                        <StatusBadge :status="audit.status" />
                    </div>

                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <Link
                                :href="route('coordinator.audits.show', audit.id)"
                                class="tabular-nums text-xs font-semibold text-blue-600 hover:underline break-all"
                            >
                                {{ audit.audit_number }}
                            </Link>
                            <div v-if="audit.title" class="text-[11px] text-gray-500 mt-0.5">{{ audit.title }}</div>
                        </div>
                        <div class="flex flex-col items-end gap-0.5 shrink-0">
                            <span
                                class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold border"
                                :class="{
                                    'bg-emerald-50 text-emerald-800 border-emerald-200': audit.category && audit.category.includes('Retail'),
                                    'bg-amber-50 text-amber-800 border-amber-200': audit.category && audit.category.includes('Finance'),
                                    'bg-indigo-50 text-indigo-800 border-indigo-200': audit.category && audit.category.includes('Distribusi'),
                                    'bg-sky-50 text-sky-800 border-sky-200': audit.category && audit.category.includes('Virtual'),
                                    'bg-slate-100 text-slate-700 border-slate-200': !audit.category || audit.category === '—'
                                }"
                            >
                                {{ audit.category || '—' }}
                            </span>
                            <span v-if="audit.audit_type" class="text-[10px] text-blue-700 font-medium">{{ audit.audit_type }}</span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between text-[11px] text-gray-600 pt-1.5 border-t border-gray-100">
                        <span>Lead: <strong class="text-gray-800 font-medium">{{ audit.auditor }}</strong></span>
                        <span class="tabular-nums text-gray-500 text-[10px]">{{ audit.audit_date }}</span>
                    </div>

                    <div class="pt-2 flex flex-wrap items-center justify-between gap-2 border-t border-gray-100">
                        <span class="inline-block px-2 py-0.5 rounded text-[10px] font-medium bg-slate-100 text-slate-700 border border-slate-200">
                            {{ audit.findings_count }} temuan
                        </span>
                        <div class="flex flex-wrap items-center justify-end gap-1.5">
                            <Link
                                :href="route('coordinator.findings.create', audit.id)"
                                class="px-2.5 py-1 rounded bg-blue-600 hover:bg-blue-700 text-white font-medium text-[11px]"
                            >
                                + Finding
                            </Link>
                            <Link
                                :href="route('coordinator.audits.show', audit.id)"
                                class="px-2.5 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium text-[11px]"
                            >
                                Detail
                            </Link>
                            <Link
                                :href="route('coordinator.audits.edit', audit.id)"
                                class="px-2.5 py-1 rounded bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 font-medium text-[11px]"
                            >
                                Edit
                            </Link>
                            <button
                                @click="deleteAudit(audit)"
                                class="px-2.5 py-1 rounded bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 font-medium text-[11px]"
                            >
                                Hapus
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. DESKTOP TABLE VIEW (Compact columns to prevent horizontal clipping at 90%/laptop width) -->
            <div class="hidden lg:block overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-700 uppercase text-[11px] font-semibold tracking-wider border-b border-gray-200">
                        <tr>
                            <th class="pl-4 pr-3 py-3">No. Surat Tugas</th>
                            <th class="px-3 py-3 whitespace-nowrap">Kategori Audit</th>
                            <th class="px-3 py-3">Toko &amp; Lokasi</th>
                            <th class="px-3 py-3 whitespace-nowrap">Staff Audit</th>
                            <th class="px-3 py-3 whitespace-nowrap">Tanggal</th>
                            <th class="px-3 py-3 whitespace-nowrap text-center">
                                <button
                                    type="button"
                                    @click="toggleFindingsSort"
                                    class="inline-flex items-center gap-1 uppercase tracking-wider hover:text-blue-600 transition-colors cursor-pointer"
                                    :class="findingsSort ? 'text-blue-600' : 'text-slate-700'"
                                    title="Klik untuk urutkan berdasarkan jumlah temuan"
                                >
                                    <span>Temuan</span>
                                    <span class="text-[10px]">{{ findingsSort === 'desc' ? '↓' : (findingsSort === 'asc' ? '↑' : '↕') }}</span>
                                </button>
                            </th>
                            <th class="px-3 py-3 whitespace-nowrap text-center">Status</th>
                            <th class="pl-3 pr-4 py-3 whitespace-nowrap text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        <tr v-if="filteredAudits.length === 0">
                            <td colspan="8" class="px-4 py-10 text-center text-gray-500">
                                Tidak ada data audit yang sesuai filter.
                            </td>
                        </tr>
                        <tr
                            v-for="audit in paginatedAudits"
                            :key="audit.id"
                            class="hover:bg-slate-50/70 transition-colors"
                        >
                            <td class="pl-4 pr-3 py-3 align-middle max-w-[230px]">
                                <Link
                                    :href="route('coordinator.audits.show', audit.id)"
                                    class="inline-block tabular-nums font-semibold text-slate-800 hover:text-blue-600 transition-colors break-words"
                                >
                                    {{ audit.audit_number }}
                                </Link>
                                <div v-if="audit.title" class="text-[11px] text-gray-500 mt-0.5 leading-snug line-clamp-2" :title="audit.title">
                                    {{ audit.title }}
                                </div>
                            </td>

                            <td class="px-3 py-3 align-middle whitespace-nowrap">
                                <span
                                    class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold leading-tight border"
                                    :class="{
                                        'bg-emerald-50 text-emerald-800 border-emerald-200': audit.category && audit.category.includes('Retail'),
                                        'bg-amber-50 text-amber-800 border-amber-200': audit.category && audit.category.includes('Finance'),
                                        'bg-indigo-50 text-indigo-800 border-indigo-200': audit.category && audit.category.includes('Distribusi'),
                                        'bg-sky-50 text-sky-800 border-sky-200': audit.category && audit.category.includes('Virtual'),
                                        'bg-slate-100 text-slate-700 border-slate-200': !audit.category || audit.category === '—'
                                    }"
                                >
                                    {{ audit.category || '—' }}
                                </span>
                                <div v-if="audit.audit_type" class="text-[11px] text-blue-700 font-medium mt-1 leading-tight">
                                    {{ audit.audit_type }}
                                </div>
                            </td>

                            <td class="px-3 py-3 align-middle max-w-[180px] xl:max-w-[210px]">
                                <div class="font-medium text-gray-900 leading-snug">{{ audit.store }}</div>
                                <div class="text-[11px] text-gray-500 tabular-nums mt-0.5">{{ audit.store_code }}</div>
                            </td>

                            <td class="px-3 py-3 align-middle whitespace-nowrap font-medium text-gray-800">
                                {{ audit.auditor }}
                            </td>

                            <td class="px-3 py-3 align-middle whitespace-nowrap text-gray-600 tabular-nums text-[11px]">
                                {{ audit.audit_date }}
                            </td>

                            <td class="px-3 py-3 align-middle whitespace-nowrap text-center">
                                <span class="inline-block px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 text-slate-700 border border-slate-200">
                                    {{ audit.findings_count }} temuan
                                </span>
                            </td>

                            <td class="px-3 py-3 align-middle whitespace-nowrap text-center">
                                <StatusBadge :status="audit.status" />
                            </td>

                            <td class="pl-3 pr-4 py-3 align-middle whitespace-nowrap text-center">
                                <div class="inline-flex flex-col xl:flex-row items-center justify-center gap-1 xl:gap-1.5 text-[11px]">
                                    <div class="inline-flex items-center gap-1.5">
                                        <Link
                                            :href="route('coordinator.findings.create', audit.id)"
                                            class="text-blue-600 hover:text-blue-800 font-semibold hover:underline"
                                        >
                                            + Finding
                                        </Link>
                                        <span class="text-slate-300">|</span>
                                        <Link
                                            :href="route('coordinator.audits.show', audit.id)"
                                            class="text-slate-600 hover:text-slate-900 font-medium hover:underline"
                                        >
                                            Detail
                                        </Link>
                                    </div>
                                    <span class="hidden xl:inline text-slate-300">|</span>
                                    <div class="inline-flex items-center gap-1.5">
                                        <Link
                                            :href="route('coordinator.audits.edit', audit.id)"
                                            class="text-slate-600 hover:text-slate-900 font-medium hover:underline"
                                        >
                                            Edit
                                        </Link>
                                        <span class="text-slate-300">|</span>
                                        <button
                                            @click="deleteAudit(audit)"
                                            class="text-red-600 hover:text-red-800 font-medium hover:underline cursor-pointer"
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Footer -->
            <Pagination
                :current-page="currentPage"
                :per-page="10"
                :total-items="filteredAudits.length"
                @update:current-page="currentPage = $event"
            />
        </div>

        <!-- Modern Action Confirmation Modal -->
        <ConfirmModal
            :show="confirmModal.show"
            :title="confirmModal.title"
            :message="confirmModal.message"
            :confirm-text="confirmModal.confirmText"
            :type="confirmModal.type"
            @confirm="handleConfirm"
            @close="confirmModal.show = false"
        />
    </AppLayout>
</template>
