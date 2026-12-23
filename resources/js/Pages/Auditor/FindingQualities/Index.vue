<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import SeverityBadge from '@/Components/SeverityBadge.vue';
import { formatRupiah } from '@/Utils/currency';
import Pagination from '@/Components/Pagination.vue';
import { qualityCategoryColor } from '@/Utils/qualityCategoryColors';

const props = defineProps({
    qualityFindings: {
        type: Array,
        default: () => [],
    },
    stats: {
        type: Object,
        default: () => ({}),
    },
    categories: {
        type: Object,
        default: () => ({}),
    },
    selectedCategory: {
        type: String,
        default: '',
    },
    filters: {
        type: Object,
        default: () => ({
            search: '',
            month: '',
            year: '',
            category: '',
        }),
    },
    availableYears: {
        type: Array,
        default: () => [],
    },
    routePrefix: {
        type: String,
        default: '',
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

const page = usePage();
const currentPrefix = computed(() => {
    if (props.routePrefix) return props.routePrefix;
    if (typeof route === 'function' && route().current('coordinator.*')) return 'coordinator.';
    if (typeof route === 'function' && route().current('auditor.*')) return 'auditor.';
    return (page.props.auth?.user?.roles || []).includes('auditor') ? 'auditor.' : 'coordinator.';
});

const currentPage = ref(1);
const searchInput = ref(props.filters?.search || '');
const monthFilter = ref(props.filters?.month || '');
const yearFilter = ref(props.filters?.year || '');
const categoryFilter = ref(props.filters?.category || props.selectedCategory || '');

const activeFilterCount = computed(() => {
    let count = 0;
    if (searchInput.value.trim()) count++;
    if (monthFilter.value) count++;
    if (yearFilter.value) count++;
    if (categoryFilter.value) count++;
    return count;
});

const hasActiveFilter = computed(() => activeFilterCount.value > 0);
const filterPanelOpen = ref(hasActiveFilter.value);

const buildQueryParams = (overrides = {}) => {
    const merged = {
        search: searchInput.value.trim(),
        month: monthFilter.value,
        year: yearFilter.value,
        category: categoryFilter.value,
        ...overrides,
    };

    const params = {};
    if (merged.search) params.search = merged.search;
    if (merged.month) params.month = merged.month;
    if (merged.year) params.year = merged.year;
    if (merged.category) params.category = merged.category;
    return params;
};

const applyFilters = (overrides = {}) => {
    currentPage.value = 1;
    router.get(
        route(`${currentPrefix.value}finding-qualities.index`),
        buildQueryParams(overrides),
        { preserveState: true, replace: true }
    );
};

let searchTimer = null;
const onSearchInput = () => {
    if (searchTimer) clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        applyFilters();
    }, 350);
};

const filterByCategory = (categoryKey) => {
    const nextCategory = categoryKey === categoryFilter.value ? '' : categoryKey;
    categoryFilter.value = nextCategory;
    applyFilters({ category: nextCategory });
};

const resetFilters = () => {
    if (searchTimer) clearTimeout(searchTimer);
    searchInput.value = '';
    monthFilter.value = '';
    yearFilter.value = '';
    categoryFilter.value = '';
    applyFilters({ search: '', month: '', year: '', category: '' });
};

const exportExcelUrl = computed(() =>
    route(`${currentPrefix.value}finding-qualities.export-excel`, buildQueryParams())
);

const activeFilterLabels = computed(() => {
    const labels = [];
    if (monthFilter.value || yearFilter.value) {
        const mLabel = MONTH_OPTIONS.find((m) => m.value === String(monthFilter.value))?.label;
        if (mLabel && yearFilter.value) {
            labels.push(`Periode: ${mLabel} ${yearFilter.value}`);
        } else if (mLabel) {
            labels.push(`Bulan: ${mLabel}`);
        } else if (yearFilter.value) {
            labels.push(`Tahun: ${yearFilter.value}`);
        }
    }
    if (categoryFilter.value) {
        labels.push(`Kategori: ${props.categories[categoryFilter.value]?.label || categoryFilter.value}`);
    }
    if (searchInput.value.trim()) {
        labels.push(`Cari: "${searchInput.value.trim()}"`);
    }
    return labels;
});

watch(
    () => props.filters,
    (next) => {
        if (!next) return;
        searchInput.value = next.search || '';
        monthFilter.value = next.month || '';
        yearFilter.value = next.year || '';
        categoryFilter.value = next.category || '';
        currentPage.value = 1;
    },
    { deep: true }
);

const paginatedQualityFindings = computed(() => {
    const start = (currentPage.value - 1) * 10;
    return props.qualityFindings.slice(start, start + 10);
});
const categoryColor = qualityCategoryColor;
</script>

<template>
    <AppLayout title="Laporan Finding Quality">
        <Head title="Laporan Finding Quality" />

        <!-- Header -->
        <div class="mb-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">Laporan Finding Quality</h1>
                <p class="text-xs text-gray-500 mt-1">
                    Monitoring dan eskalasi temuan audit berdampak tinggi (High-Impact Audit Findings)
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <button
                    type="button"
                    @click="filterPanelOpen = !filterPanelOpen"
                    class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium rounded-lg border transition-colors cursor-pointer"
                    :class="filterPanelOpen || hasActiveFilter
                        ? 'border-blue-300 bg-blue-50/70 text-blue-700 hover:bg-blue-50'
                        : 'border-gray-300 bg-white text-gray-800 hover:bg-gray-50'"
                >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
                    </svg>
                    <span>Filter</span>
                    <span
                        v-if="activeFilterCount > 0"
                        class="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 text-[10px] font-semibold rounded-full bg-blue-600 text-white tabular-nums"
                    >
                        {{ activeFilterCount }}
                    </span>
                </button>

                <a
                    :href="exportExcelUrl"
                    class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-800 hover:bg-gray-50 transition-colors"
                >
                    <svg class="w-4 h-4 text-gray-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                    </svg>
                    Download Excel
                </a>

                <Link
                    :href="route(`${currentPrefix}finding-qualities.create`)"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors shadow-xs"
                >
                    + Buat Laporan Baru
                </Link>
            </div>
        </div>

        <!-- Collapsible Filter & Search Bar -->
        <div v-if="filterPanelOpen" class="mb-5 bg-white rounded-lg border border-gray-200 p-3">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-center">
                <div class="sm:col-span-2 lg:col-span-5 relative">
                    <input
                        v-model="searchInput"
                        type="text"
                        placeholder="Cari judul, no. audit, toko/unit, pelapor, root cause..."
                        class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white pr-8 focus:border-blue-500 focus:ring-blue-500"
                        @input="onSearchInput"
                        @keyup.enter="applyFilters()"
                    />
                    <button
                        v-if="searchInput"
                        type="button"
                        @click="searchInput = ''; applyFilters({ search: '' })"
                        class="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-700 text-xs cursor-pointer"
                        title="Hapus pencarian"
                    >
                        ✕
                    </button>
                </div>

                <div class="lg:col-span-2">
                    <select
                        v-model="monthFilter"
                        aria-label="Filter Bulan"
                        class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                        @change="applyFilters()"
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
                        aria-label="Filter Tahun"
                        class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                        @change="applyFilters()"
                    >
                        <option value="">Semua Tahun</option>
                        <option v-for="yr in availableYears" :key="'yr-' + yr" :value="String(yr)">
                            {{ yr }}
                        </option>
                    </select>
                </div>

                <div class="lg:col-span-3 flex items-center gap-2">
                    <select
                        v-model="categoryFilter"
                        aria-label="Filter Kategori"
                        class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                        @change="applyFilters()"
                    >
                        <option value="">Semua Kategori</option>
                        <option v-for="(cat, key) in categories" :key="'opt-' + key" :value="key">
                            {{ cat.label || cat.title }}
                        </option>
                    </select>

                    <button
                        v-if="hasActiveFilter"
                        type="button"
                        @click="resetFilters"
                        class="h-9 px-3 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-600 hover:text-gray-900 hover:bg-gray-50 transition-colors shrink-0 cursor-pointer"
                    >
                        Reset
                    </button>
                </div>
            </div>
        </div>

        <!-- 4 Kategori Finding Quality (klik untuk filter) -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mb-6">
            <button
                v-for="(cat, key) in categories"
                :key="key"
                type="button"
                @click="filterByCategory(key)"
                class="flex flex-col text-left p-4 rounded-lg border transition-colors text-xs cursor-pointer select-none"
                :class="categoryFilter === key ? categoryColor(key).selected : categoryColor(key).card"
            >
                <div class="font-medium truncate" :class="categoryColor(key).label" :title="cat.label || cat.title">
                    {{ cat.label || cat.title }}
                </div>
                <div class="mt-2 flex items-baseline gap-1.5">
                    <span class="text-2xl font-semibold text-gray-900 tabular-nums leading-tight">{{ stats[key] || 0 }}</span>
                    <span class="text-gray-500">temuan</span>
                </div>
                <p class="mt-1 text-[11px] leading-relaxed line-clamp-2" :class="categoryColor(key).desc" :title="cat.description">
                    {{ cat.description }}
                </p>
            </button>
        </div>

        <!-- Active Filter Indicator -->
        <div v-if="hasActiveFilter" class="mb-4 flex flex-wrap items-center justify-between gap-2 bg-slate-50 px-4 py-2 rounded-lg text-xs text-slate-700 border border-slate-200">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-slate-500">Filter aktif:</span>
                <span
                    v-for="(lbl, idx) in activeFilterLabels"
                    :key="'af-' + idx"
                    class="inline-flex items-center px-2 py-0.5 rounded bg-white border border-slate-200 font-medium text-slate-800"
                >
                    {{ lbl }}
                </span>
                <span class="text-slate-500">· <strong class="text-slate-800 tabular-nums">{{ qualityFindings.length }}</strong> hasil</span>
            </div>
            <button
                type="button"
                @click="resetFilters"
                class="text-blue-600 hover:text-blue-800 font-medium text-xs cursor-pointer"
            >
                Reset Filter ✕
            </button>
        </div>

        <!-- Clean Table / List of Quality Findings with 10-Item Pagination -->
        <div v-if="qualityFindings.length === 0" class="bg-white rounded-lg border border-gray-200 p-12 text-center text-xs text-gray-500">
            <p class="font-medium text-gray-700">
                {{ hasActiveFilter ? 'Tidak ada laporan Finding Quality yang cocok dengan filter.' : 'Belum ada data laporan Finding Quality.' }}
            </p>
            <p class="text-gray-400 mt-1">
                {{ hasActiveFilter ? 'Coba ubah periode bulan/tahun, kategori, atau kata kunci pencarian.' : 'Klik tombol "Buat Laporan Baru" di atas untuk menambahkan temuan berkualitas tinggi.' }}
            </p>
        </div>

        <div v-else class="space-y-3">
            <div
                v-for="item in paginatedQualityFindings"
                :key="item.id"
                class="bg-white rounded-lg border border-gray-200 p-4 shadow-2xs hover:border-gray-300 transition-colors"
            >
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-3 mb-3 border-b border-gray-100">
                    <div class="flex items-center flex-wrap gap-2 text-xs">
                        <template v-if="item.quality_categories && item.quality_categories.length">
                            <span
                                v-for="catKey in item.quality_categories"
                                :key="catKey"
                                class="inline-flex items-center gap-1.5 font-medium text-gray-800 px-2 py-0.5 rounded border border-gray-200"
                            >
                                <span class="w-1.5 h-1.5 rounded-full" :class="categoryColor(catKey).dot"></span>
                                {{ categories[catKey]?.label || catKey }}
                            </span>
                        </template>
                        <span v-else class="inline-flex items-center gap-1.5 font-medium text-gray-800 px-2 py-0.5 rounded border border-gray-200">
                            <span class="w-1.5 h-1.5 rounded-full" :class="categoryColor(item.quality_category).dot"></span>
                            {{ categories[item.quality_category]?.label || item.quality_category }}
                        </span>
                        <span class="tabular-nums text-gray-700 bg-gray-50 px-2 py-0.5 rounded border border-gray-200">
                            {{ item.audit.audit_number }}
                        </span>
                        <span class="text-gray-500">• {{ item.audit.store_name }} ({{ item.audit.store_code }})</span>
                    </div>

                    <Link
                        :href="route(`${currentPrefix}finding-qualities.show`, item.id)"
                        class="inline-flex items-center px-2.5 py-1 text-xs font-medium rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 transition-colors"
                    >
                        Lihat Laporan →
                    </Link>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-5 text-xs">
                    <div class="md:col-span-2 space-y-2">
                        <div>
                            <h3 class="text-sm font-semibold text-gray-900">{{ item.title }}</h3>
                        </div>

                        <div class="text-gray-700 bg-gray-50 p-2.5 rounded border border-gray-100 line-clamp-2">
                            {{ item.finding.finding }}
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1 text-[11px]">
                            <div>
                                <span class="text-gray-500 font-medium">Root Cause: </span>
                                <span class="text-gray-800">{{ item.root_cause }}</span>
                            </div>
                            <div>
                                <span class="text-gray-500 font-medium">Rekomendasi: </span>
                                <span class="text-gray-800">{{ item.recommendation }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="border-t md:border-t-0 md:border-l md:border-gray-100 md:pl-5 space-y-2">
                        <div>
                            <div class="text-[11px] text-gray-500 font-medium">Nilai Dampak / Kerugian</div>
                            <div class="text-sm font-semibold text-gray-900 tabular-nums mt-0.5">
                                {{ formatRupiah(item.impact_amount || item.finding.loss_amount) }}
                            </div>
                        </div>

                        <div>
                            <div class="text-[11px] text-gray-500 font-medium">Severity Finding</div>
                            <div class="mt-1">
                                <SeverityBadge :severity="item.finding.severity" :show-timeline="true" />
                            </div>
                        </div>

                        <div class="pt-2 border-t border-gray-100 text-[11px] text-gray-400 space-y-0.5">
                            <div>Pelapor: <span class="text-gray-700">{{ item.reported_by }}</span></div>
                            <div>Tanggal: <span class="tabular-nums text-gray-600">{{ item.created_at }}</span></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pagination Footer -->
            <Pagination
                :current-page="currentPage"
                :per-page="10"
                :total-items="qualityFindings.length"
                @update:current-page="currentPage = $event"
            />
        </div>
    </AppLayout>
</template>
