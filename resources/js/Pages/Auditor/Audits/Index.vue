<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import Pagination from '@/Components/Pagination.vue';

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

    const list = props.audits.filter((audit) => {
        const query = searchQuery.value.toLowerCase().trim();
        const matchesSearch =
            !query ||
            (audit.audit_number && audit.audit_number.toLowerCase().includes(query)) ||
            (audit.title && audit.title.toLowerCase().includes(query)) ||
            (audit.store && audit.store.toLowerCase().includes(query)) ||
            (audit.store_code && audit.store_code.toLowerCase().includes(query)) ||
            (audit.store_area && audit.store_area.toLowerCase().includes(query)) ||
            (audit.category && audit.category.toLowerCase().includes(query)) ||
            (audit.audit_type && audit.audit_type.toLowerCase().includes(query));

        const matchesStatus = !statusFilter.value || audit.status === statusFilter.value;
        const matchesCategory = !categoryFilter.value || audit.category_id == categoryFilter.value || audit.category === categoryFilter.value;
        const matchesAuditType = !auditTypeFilter.value || (audit.audit_type || '').trim().toLowerCase() === auditTypeFilter.value.trim().toLowerCase();

        const rawDate = String(audit.audit_date_raw || '');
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

        const findingsCount = Number(audit.findings_count || 0);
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

const togglingAuditId = ref(null);

const isApprovalPending = (audit) => audit.closure_request?.status === 'PENDING';

const toggleRequestApproval = (audit) => {
    if (audit.status === 'CLOSED' || togglingAuditId.value === audit.id) return;
    togglingAuditId.value = audit.id;
    router.post(
        route('audits.request-approval.toggle', audit.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                togglingAuditId.value = null;
            },
        }
    );
};
</script>

<template>
    <AppLayout title="Penugasan Audit">
        <Head title="My Audits" />

        <!-- Header -->
        <div class="mb-4 sm:mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 sm:gap-4">
            <div>
                <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">Daftar Penugasan Audit</h1>
                <p class="text-xs text-gray-500 mt-1">Seluruh jadwal dan riwayat audit yang ditugaskan kepada Anda</p>
            </div>
            <div>
                <span class="text-xs text-gray-500 tabular-nums">
                    {{ filteredAudits.length }} Penugasan terdaftar
                </span>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="bg-white p-3 sm:p-3.5 rounded-lg border border-gray-200 shadow-2xs mb-4 sm:mb-5 text-xs space-y-2.5">
            <!-- Row 1: Search, Kategori, Jenis Audit, Status -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-center">
                <div class="sm:col-span-2 lg:col-span-5">
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari nomor audit, nama toko, kategori, jenis audit..."
                        class="w-full h-9 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500 px-3 bg-white"
                    />
                </div>
                <div class="lg:col-span-3">
                    <select
                        v-model="categoryFilter"
                        class="w-full h-9 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500 px-3 bg-white font-medium cursor-pointer"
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
                        class="w-full h-9 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500 px-3 bg-white cursor-pointer"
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
                        class="w-full h-9 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500 px-3 bg-white cursor-pointer"
                    >
                        <option value="">Semua Status</option>
                        <option value="PLANNED">Planned</option>
                        <option value="IN_PROGRESS">In Progress</option>
                        <option value="COMPLETED">Completed</option>
                        <option value="CLOSED">Closed</option>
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
                        class="w-full h-9 px-3 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500 bg-white cursor-pointer"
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
                        class="w-full h-9 px-3 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500 bg-white tabular-nums cursor-pointer"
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
                        class="w-full h-9 px-3 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500 bg-white cursor-pointer"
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
                    Tidak ada penugasan audit yang ditemukan.
                </div>
                <div
                    v-for="audit in paginatedAudits"
                    :key="'m-auditor-audit-' + audit.id"
                    class="p-4 space-y-2.5"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-semibold text-gray-900 text-xs">{{ audit.store }}</div>
                            <div class="text-[10px] text-gray-500 tabular-nums mt-0.5">{{ audit.store_area || audit.store_code }}</div>
                        </div>
                        <StatusBadge :status="audit.status" />
                    </div>

                    <div class="flex items-center justify-between gap-2">
                        <Link
                            :href="route('auditor.audits.show', audit.id)"
                            class="tabular-nums text-xs font-semibold text-blue-600 hover:underline"
                        >
                            {{ audit.audit_number }}
                        </Link>
                        <span
                            class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold border"
                            :class="{
                                'bg-emerald-50 text-emerald-800 border-emerald-200': audit.category && audit.category.includes('Retail'),
                                'bg-amber-50 text-amber-800 border-amber-200': audit.category && audit.category.includes('Finance'),
                                'bg-indigo-50 text-indigo-800 border-indigo-200': audit.category && audit.category.includes('Distribusi'),
                                'bg-slate-100 text-slate-700 border-slate-200': !audit.category || audit.category === '—'
                            }"
                        >
                            {{ audit.category || '—' }}
                        </span>
                    </div>

                    <div class="flex items-center justify-between text-[11px] text-gray-600 pt-1.5 border-t border-gray-100">
                        <span>Tanggal: <strong class="text-gray-800 font-medium tabular-nums text-[10px]">{{ audit.audit_date }}</strong></span>
                        <span class="inline-block px-2 py-0.5 rounded text-[10px] font-medium bg-slate-100 text-slate-700 border border-slate-200">
                            {{ audit.findings_count }} temuan
                        </span>
                    </div>

                    <div class="pt-2 flex items-center justify-between gap-2 border-t border-gray-100">
                        <button
                            v-if="audit.status !== 'CLOSED'"
                            type="button"
                            role="switch"
                            :aria-checked="isApprovalPending(audit)"
                            :disabled="togglingAuditId === audit.id"
                            @click="toggleRequestApproval(audit)"
                            class="inline-flex items-center gap-2 text-[11px] font-medium cursor-pointer disabled:opacity-60"
                            :class="isApprovalPending(audit) ? 'text-amber-700' : 'text-gray-600'"
                        >
                            <span
                                class="relative inline-flex h-5 w-9 shrink-0 items-center rounded-full transition-colors"
                                :class="isApprovalPending(audit) ? 'bg-blue-600' : 'bg-gray-300'"
                            >
                                <span
                                    class="inline-block h-3.5 w-3.5 transform rounded-full bg-white shadow-xs transition-transform"
                                    :class="isApprovalPending(audit) ? 'translate-x-4' : 'translate-x-0.5'"
                                />
                            </span>
                            <span>{{ isApprovalPending(audit) ? 'Menunggu Approval' : 'Request Approval' }}</span>
                        </button>
                        <span v-else class="text-[11px] font-medium text-emerald-700">Approved (Closed)</span>

                        <Link
                            :href="route('auditor.audits.show', audit.id)"
                            class="px-3 py-1 rounded bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 font-medium text-xs shrink-0"
                        >
                            Buka Audit →
                        </Link>
                    </div>
                </div>
            </div>

            <!-- 2. DESKTOP TABLE VIEW (Calibrated to fit cleanly at 100% zoom without horizontal clipping) -->
            <div class="hidden lg:block overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-700 uppercase text-[11px] font-semibold tracking-wider border-b border-gray-200">
                        <tr>
                            <th class="pl-3.5 pr-2 py-2.5">No. Surat Tugas</th>
                            <th class="px-2 py-2.5">Kategori</th>
                            <th class="px-2 py-2.5">Toko &amp; Lokasi</th>
                            <th class="px-2 py-2.5 whitespace-nowrap">Tanggal</th>
                            <th class="px-2 py-2.5 whitespace-nowrap text-center">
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
                            <th class="px-2 py-2.5 whitespace-nowrap text-center">Status</th>
                            <th class="pl-2 pr-3.5 py-2.5 whitespace-nowrap text-right w-[188px]">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        <tr v-if="filteredAudits.length === 0">
                            <td colspan="7" class="px-4 py-10 text-center text-gray-500">
                                Tidak ada penugasan audit yang ditemukan.
                            </td>
                        </tr>
                        <tr
                            v-for="audit in paginatedAudits"
                            :key="audit.id"
                            class="hover:bg-slate-50/70 transition-colors"
                        >
                            <td class="pl-3.5 pr-2 py-2.5 align-middle max-w-[175px]">
                                <Link
                                    :href="route('auditor.audits.show', audit.id)"
                                    class="inline-block tabular-nums font-semibold text-[11.5px] text-slate-800 hover:text-blue-600 transition-colors break-words"
                                >
                                    {{ audit.audit_number }}
                                </Link>
                                <div v-if="audit.title" class="text-[11px] text-gray-500 mt-0.5 leading-snug line-clamp-1" :title="audit.title">
                                    {{ audit.title }}
                                </div>
                            </td>

                            <td class="px-2 py-2.5 align-middle max-w-[165px]">
                                <span
                                    class="inline-flex items-center px-1.5 py-0.5 rounded text-[11px] font-semibold leading-tight border"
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
                                <div v-if="audit.audit_type" class="text-[10px] text-blue-700 font-medium mt-1 leading-tight truncate" :title="audit.audit_type">
                                    {{ audit.audit_type }}
                                </div>
                            </td>

                            <td class="px-2 py-2.5 align-middle max-w-[165px]">
                                <div class="font-medium text-[11.5px] text-gray-900 leading-snug line-clamp-2" :title="audit.store">{{ audit.store }}</div>
                                <div class="text-[11px] text-gray-500 tabular-nums mt-0.5 truncate">{{ audit.store_area || audit.store_code }}</div>
                            </td>

                            <td class="px-2 py-2.5 align-middle whitespace-nowrap text-gray-600 tabular-nums text-[11px]">
                                {{ audit.audit_date }}
                            </td>

                            <td class="px-2 py-2.5 align-middle whitespace-nowrap text-center">
                                <span class="inline-block px-1.5 py-0.5 rounded text-[11px] font-medium bg-slate-100 text-slate-700 border border-slate-200 tabular-nums">
                                    {{ audit.findings_count }} temuan
                                </span>
                            </td>

                            <td class="px-2 py-2.5 align-middle whitespace-nowrap text-center">
                                <StatusBadge :status="audit.status" />
                            </td>

                            <td class="pl-2 pr-3.5 py-2.5 align-middle whitespace-nowrap text-right">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <Link
                                        :href="route('auditor.audits.show', audit.id)"
                                        class="inline-flex h-7 items-center justify-center rounded border border-gray-200 bg-white px-2 text-[11px] font-medium text-gray-700 hover:border-blue-300 hover:bg-blue-50/60 hover:text-blue-700 transition-colors"
                                    >
                                        Buka
                                    </Link>

                                    <button
                                        v-if="audit.status !== 'CLOSED'"
                                        type="button"
                                        role="switch"
                                        :aria-checked="isApprovalPending(audit)"
                                        :disabled="togglingAuditId === audit.id"
                                        @click="toggleRequestApproval(audit)"
                                        :title="isApprovalPending(audit) ? 'Menunggu approval Koordinator (klik untuk batalkan)' : 'Kirim request approval Closed ke Koordinator (IAMS & WA)'"
                                        class="inline-flex h-7 w-[104px] items-center gap-1.5 rounded border px-2 text-[11px] font-medium transition-colors cursor-pointer disabled:opacity-60"
                                        :class="
                                            isApprovalPending(audit)
                                                ? 'border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100'
                                                : 'border-gray-200 bg-gray-50 text-gray-600 hover:bg-gray-100 hover:text-gray-900'
                                        "
                                    >
                                        <span
                                            class="relative inline-flex h-3.5 w-6 shrink-0 items-center rounded-full transition-colors"
                                            :class="isApprovalPending(audit) ? 'bg-blue-600' : 'bg-gray-300'"
                                        >
                                            <span
                                                class="inline-block h-2.5 w-2.5 transform rounded-full bg-white shadow-xs transition-transform"
                                                :class="isApprovalPending(audit) ? 'translate-x-3' : 'translate-x-0.5'"
                                            />
                                        </span>
                                        <span class="truncate">{{ isApprovalPending(audit) ? 'Pending' : 'Approval' }}</span>
                                    </button>
                                    <span
                                        v-else
                                        class="inline-flex h-7 w-[104px] items-center justify-center rounded border border-emerald-200 bg-emerald-50 px-2 text-[11px] font-medium text-emerald-700"
                                    >
                                        Approved
                                    </span>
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
    </AppLayout>
</template>
