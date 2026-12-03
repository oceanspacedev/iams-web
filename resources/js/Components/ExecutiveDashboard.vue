<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import StatusBadge from '@/Components/StatusBadge.vue';
import SeverityBadge from '@/Components/SeverityBadge.vue';
import Pagination from '@/Components/Pagination.vue';

const props = defineProps({
    routePrefix: {
        type: String,
        required: true, // 'admin.' or 'coordinator.'
    },
    filters: {
        type: Object,
        default: () => ({ period: '', category_id: '', business_entity: '', status: '' }),
    },
    filter_options: {
        type: Object,
        default: () => ({ periods: [], categories: [], entities: [] }),
    },
    stats: {
        type: Object,
        required: true,
    },
    by_entity: {
        type: Array,
        default: () => [],
    },
    follow_up_findings: {
        type: Array,
        default: () => [],
    },
    recent_audits: {
        type: Array,
        default: () => [],
    },
});

const localFilters = ref({
    period: props.filters?.period || '',
    category_id: props.filters?.category_id || '',
    business_entity: props.filters?.business_entity || '',
    status: props.filters?.status || '',
});

watch(
    () => props.filters,
    (next) => {
        localFilters.value = {
            period: next?.period || '',
            category_id: next?.category_id || '',
            business_entity: next?.business_entity || '',
            status: next?.status || '',
        };
    },
    { deep: true }
);

const buildQueryParams = (overrides = {}) => {
    const merged = { ...localFilters.value, ...overrides };
    const params = {};
    if (merged.period) params.period = merged.period;
    if (merged.category_id) params.category_id = merged.category_id;
    if (merged.business_entity) params.business_entity = merged.business_entity;
    if (merged.status) params.status = merged.status;
    return params;
};

const applyFilters = () => {
    router.get(route(`${props.routePrefix}dashboard`), buildQueryParams(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const resetFilters = () => {
    localFilters.value = { period: '', category_id: '', business_entity: '', status: '' };
    applyFilters();
};

const toggleEntityFilter = (entityValue) => {
    localFilters.value.business_entity =
        localFilters.value.business_entity === entityValue ? '' : entityValue;
    applyFilters();
};

const toggleStatusFilter = (statusValue) => {
    localFilters.value.status =
        localFilters.value.status === statusValue ? '' : statusValue;
    applyFilters();
};

const hasActiveFilter = computed(() =>
    Boolean(
        localFilters.value.period ||
            localFilters.value.category_id ||
            localFilters.value.business_entity ||
            localFilters.value.status
    )
);

const exportAllUrl = computed(() =>
    route(`${props.routePrefix}dashboard.export`, buildQueryParams())
);

const exportFollowUpUrl = computed(() =>
    route(
        `${props.routePrefix}dashboard.export`,
        buildQueryParams(localFilters.value.status ? {} : { status: 'UNCLOSED' })
    )
);

// Pagination for follow-up list
const currentPage = ref(1);
const perPage = 8;

watch(
    () => props.follow_up_findings,
    () => {
        currentPage.value = 1;
    }
);

const paginatedFollowUp = computed(() => {
    const start = (currentPage.value - 1) * perPage;
    return (props.follow_up_findings || []).slice(start, start + perPage);
});

// Status Donut Diagram
const DONUT_RADIUS = 52;
const DONUT_CIRCUMFERENCE = 2 * Math.PI * DONUT_RADIUS;
const hoveredStatus = ref(null);
const chartsReady = ref(false);
const barIntroDone = ref(false);

onMounted(() => {
    requestAnimationFrame(() => {
        requestAnimationFrame(() => {
            chartsReady.value = true;
            setTimeout(() => {
                barIntroDone.value = true;
            }, 900);
        });
    });
});

const progressCombined = computed(
    () =>
        Number(props.stats.in_progress_findings || 0) +
        Number(props.stats.waiting_verification || 0) +
        Number(props.stats.verified_findings || 0)
);

const donutSegments = computed(() => {
    const open = Number(props.stats.open_findings || 0);
    const progress = progressCombined.value;
    const closed = Number(props.stats.closed_findings || 0);
    const total = open + progress + closed;

    const raw = [
        { key: 'OPEN', label: 'Open', count: open, color: '#dc2626' },
        { key: 'IN_PROGRESS', label: 'Progress', count: progress, color: '#d97706' },
        { key: 'CLOSED', label: 'Closed', count: closed, color: '#059669' },
    ];

    let accumulated = 0;
    return raw.map((item) => {
        const ratio = total > 0 ? item.count / total : 0;
        const seg = {
            ...item,
            percent: total > 0 ? Math.round((item.count / total) * 100) : 0,
            dashArray: `${ratio * DONUT_CIRCUMFERENCE} ${DONUT_CIRCUMFERENCE}`,
            dashOffset: -accumulated * DONUT_CIRCUMFERENCE,
        };
        accumulated += ratio;
        return seg;
    });
});

const activeDonutSegment = computed(
    () => donutSegments.value.find((s) => s.key === hoveredStatus.value) || null
);

// Vertical Bar Chart per Business Entity
const hoveredEntity = ref(null);
const entityScrollContainer = ref(null);

const entityChartMax = computed(() => {
    const rawMax = Math.max(...(props.by_entity || []).map((e) => Number(e.total || 0)), 1);
    if (rawMax <= 4) return rawMax;
    if (rawMax <= 10) return Math.ceil(rawMax / 2) * 2;
    const step = Math.ceil(rawMax / 5 / 5) * 5 || Math.ceil(rawMax / 5);
    return step * 5;
});

const entityYTicks = computed(() => {
    const max = entityChartMax.value;
    if (max <= 4) {
        return Array.from({ length: max + 1 }, (_, i) => max - i);
    }
    const intervals = max <= 10 ? 2 : 5;
    const step = max / intervals;
    return Array.from({ length: intervals + 1 }, (_, i) => Math.round(max - step * i));
});

const needsEntityHorizontalScroll = computed(() => (props.by_entity || []).length > 8);

const entityVerticalMinWidth = computed(() => {
    const count = (props.by_entity || []).length;
    return count > 8 ? `${count * 76}px` : '100%';
});

const scrollEntityChart = (direction) => {
    if (!entityScrollContainer.value) return;
    entityScrollContainer.value.scrollBy({
        left: direction * 280,
        behavior: 'smooth',
    });
};

const selectedEntityLabel = computed(() => {
    if (!localFilters.value.business_entity) return '';
    const match = (props.filter_options?.entities || []).find(
        (e) => e.value === localFilters.value.business_entity
    );
    return match ? match.label : localFilters.value.business_entity;
});

const formatRupiah = (number) => {
    if (!number) return 'Rp 0';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(number);
};

const deadlineMeta = (f) => {
    if (f.status === 'CLOSED') {
        return { text: 'Selesai', cls: 'text-emerald-600 font-medium' };
    }
    if (f.severity === 'CONTINUOUS') {
        return { text: 'Dalam monitoring', cls: 'text-purple-600 font-medium' };
    }
    if (f.days_remaining === null || f.days_remaining === undefined) {
        return { text: 'Belum ada tenggat', cls: 'text-gray-400' };
    }
    if (f.days_remaining < 0) {
        return { text: `${Math.abs(f.days_remaining)} hari terlewat`, cls: 'text-rose-600 font-semibold' };
    }
    if (f.days_remaining === 0) {
        return { text: 'Tenggat hari ini', cls: 'text-amber-600 font-semibold' };
    }
    return { text: `Sisa ${f.days_remaining} hari`, cls: 'text-gray-500' };
};
</script>

<template>
    <!-- Header -->
    <div class="mb-2.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
        <div>
            <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">
                Enterprise Audit Dashboard
            </h1>
            <p class="text-xs text-gray-500 mt-0.5">
                Ringkasan temuan per badan usaha, kategori audit, dan progres tindak lanjut
            </p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            <Link
                :href="route(`${routePrefix}audits.create`)"
                class="inline-flex h-8 w-full sm:w-auto items-center justify-center rounded bg-blue-600 px-3.5 text-xs font-medium text-white hover:bg-blue-700 transition-colors shadow-xs whitespace-nowrap"
            >
                + Buat Audit Baru
            </Link>
        </div>
    </div>

    <!-- Compact Single-Row Filter & Export Toolbar -->
    <div class="mb-3 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-2">
        <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-2">
            <select
                id="dash-filter-period"
                v-model="localFilters.period"
                @change="applyFilters"
                aria-label="Filter Bulan"
                class="h-8 w-full sm:w-36 py-1 pl-2.5 pr-7 text-xs rounded border-gray-300 bg-white text-gray-700 shadow-2xs focus:border-blue-500 focus:ring-blue-500"
            >
                <option value="">Semua Bulan</option>
                <option v-for="p in filter_options.periods" :key="p.value" :value="p.value">
                    {{ p.label }}
                </option>
            </select>

            <select
                id="dash-filter-category"
                v-model="localFilters.category_id"
                @change="applyFilters"
                aria-label="Kategori Audit"
                class="h-8 w-full sm:w-44 py-1 pl-2.5 pr-7 text-xs rounded border-gray-300 bg-white text-gray-700 shadow-2xs focus:border-blue-500 focus:ring-blue-500"
            >
                <option value="">Semua Kategori</option>
                <option v-for="cat in filter_options.categories" :key="cat.id" :value="String(cat.id)">
                    {{ cat.name }}
                </option>
            </select>

            <select
                id="dash-filter-entity"
                v-model="localFilters.business_entity"
                @change="applyFilters"
                aria-label="Badan Usaha"
                class="h-8 w-full sm:w-48 py-1 pl-2.5 pr-7 text-xs rounded border-gray-300 bg-white text-gray-700 shadow-2xs focus:border-blue-500 focus:ring-blue-500"
            >
                <option value="">Semua Badan Usaha</option>
                <option v-for="ent in filter_options.entities" :key="ent.value" :value="ent.value">
                    {{ ent.label }}
                </option>
            </select>

            <select
                id="dash-filter-status"
                v-model="localFilters.status"
                @change="applyFilters"
                aria-label="Status Temuan"
                class="h-8 w-full sm:w-40 py-1 pl-2.5 pr-7 text-xs rounded border-gray-300 bg-white text-gray-700 shadow-2xs focus:border-blue-500 focus:ring-blue-500"
            >
                <option value="">Semua Status</option>
                <option value="OPEN">Open</option>
                <option value="IN_PROGRESS">In Progress</option>
                <option value="WAITING_VERIFICATION">Waiting Verification</option>
                <option value="VERIFIED">Verified</option>
                <option value="CLOSED">Closed</option>
                <option value="OVERDUE">Overdue (Lewat Deadline)</option>
                <option value="UNCLOSED">Belum Closed</option>
            </select>

            <button
                v-if="hasActiveFilter"
                type="button"
                @click="resetFilters"
                class="col-span-2 sm:col-span-1 inline-flex h-8 items-center justify-center rounded border border-gray-300 bg-white px-3 text-xs font-medium text-red-600 hover:bg-red-50 transition-colors shrink-0 cursor-pointer shadow-2xs"
            >
                Reset Filter
            </button>
        </div>

        <div class="flex items-center justify-end gap-2 shrink-0">
            <a
                :href="exportAllUrl"
                class="inline-flex h-8 w-full sm:w-auto items-center justify-center rounded border border-gray-300 bg-white px-3.5 text-xs font-medium text-gray-700 hover:bg-gray-50 transition-colors shadow-2xs whitespace-nowrap"
                title="Unduh file Excel sesuai filter yang sedang aktif"
            >
                Download Excel
            </a>
        </div>
    </div>

    <!-- KPI Summary Grid (All 8 cards in 1 single row on laptop/desktop 100% zoom) -->
    <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-2 xl:gap-2.5 mb-3.5 w-full">
        <div class="bg-white p-2.5 xl:p-3 rounded border border-gray-200 flex flex-col justify-between min-w-0">
            <div class="text-[9.5px] xl:text-[10px] font-medium text-gray-500 uppercase tracking-wide truncate">Total Audits</div>
            <div class="h-6 flex items-center text-lg xl:text-xl font-bold text-gray-900 mt-0.5 tabular-nums leading-none">{{ stats.total_audits }}</div>
            <div class="text-[9.5px] xl:text-[10px] text-gray-400 mt-1 truncate tabular-nums">{{ stats.active_audits }} aktif</div>
        </div>

        <div class="bg-white p-2.5 xl:p-3 rounded border border-gray-200 flex flex-col justify-between min-w-0">
            <div class="text-[9.5px] xl:text-[10px] font-medium text-gray-500 uppercase tracking-wide truncate">Total Findings</div>
            <div class="h-6 flex items-center text-lg xl:text-xl font-bold text-gray-900 mt-0.5 tabular-nums leading-none">{{ stats.total_findings }}</div>
            <div class="text-[9.5px] xl:text-[10px] text-gray-400 mt-1 truncate tabular-nums">{{ stats.closing_rate }}% closed</div>
        </div>

        <button
            type="button"
            @click="toggleStatusFilter('OPEN')"
            class="bg-white p-2.5 xl:p-3 rounded border flex flex-col justify-between items-stretch text-left min-w-0 transition-colors cursor-pointer"
            :class="localFilters.status === 'OPEN' ? 'border-blue-500 ring-1 ring-blue-200' : 'border-gray-200 hover:border-gray-300'"
        >
            <div class="text-[9.5px] xl:text-[10px] font-medium text-gray-500 uppercase tracking-wide truncate">Open</div>
            <div class="h-6 flex items-center text-lg xl:text-xl font-bold text-gray-900 mt-0.5 tabular-nums leading-none">{{ stats.open_findings }}</div>
            <div class="text-[9.5px] xl:text-[10px] mt-1 truncate tabular-nums" :class="stats.overdue_findings > 0 ? 'text-red-600 font-medium' : 'text-gray-400'">
                {{ stats.overdue_findings }} overdue
            </div>
        </button>

        <button
            type="button"
            @click="toggleStatusFilter('IN_PROGRESS')"
            class="bg-white p-2.5 xl:p-3 rounded border flex flex-col justify-between items-stretch text-left min-w-0 transition-colors cursor-pointer"
            :class="localFilters.status === 'IN_PROGRESS' ? 'border-blue-500 ring-1 ring-blue-200' : 'border-gray-200 hover:border-gray-300'"
        >
            <div class="text-[9.5px] xl:text-[10px] font-medium text-gray-500 uppercase tracking-wide truncate">In Progress</div>
            <div class="h-6 flex items-center text-lg xl:text-xl font-bold text-gray-900 mt-0.5 tabular-nums leading-none">{{ stats.in_progress_findings }}</div>
            <div class="text-[9.5px] xl:text-[10px] text-gray-400 mt-1 truncate">Berjalan</div>
        </button>

        <button
            type="button"
            @click="toggleStatusFilter('WAITING_VERIFICATION')"
            class="bg-white p-2.5 xl:p-3 rounded border flex flex-col justify-between items-stretch text-left min-w-0 transition-colors cursor-pointer"
            :class="localFilters.status === 'WAITING_VERIFICATION' ? 'border-blue-500 ring-1 ring-blue-200' : 'border-gray-200 hover:border-gray-300'"
        >
            <div class="text-[9.5px] xl:text-[10px] font-medium text-gray-500 uppercase tracking-wide truncate">Waiting Verify</div>
            <div class="h-6 flex items-center text-lg xl:text-xl font-bold text-gray-900 mt-0.5 tabular-nums leading-none">{{ stats.waiting_verification }}</div>
            <div class="text-[9.5px] xl:text-[10px] text-gray-400 mt-1 truncate">Menunggu cek</div>
        </button>

        <button
            type="button"
            @click="toggleStatusFilter('CLOSED')"
            class="bg-white p-2.5 xl:p-3 rounded border flex flex-col justify-between items-stretch text-left min-w-0 transition-colors cursor-pointer"
            :class="localFilters.status === 'CLOSED' ? 'border-blue-500 ring-1 ring-blue-200' : 'border-gray-200 hover:border-gray-300'"
        >
            <div class="text-[9.5px] xl:text-[10px] font-medium text-gray-500 uppercase tracking-wide truncate">Closed (All)</div>
            <div class="h-6 flex items-center text-lg xl:text-xl font-bold text-gray-900 mt-0.5 tabular-nums leading-none">{{ stats.closed_findings }}</div>
            <div class="text-[9.5px] xl:text-[10px] text-gray-400 mt-1 truncate tabular-nums tracking-tight" :title="`On Time: ${stats.closed_on_time ?? 0} | Overdue: ${stats.closed_overdue ?? 0}`">
                Tepat {{ stats.closed_on_time ?? 0 }} · Telat {{ stats.closed_overdue ?? 0 }}
            </div>
        </button>

        <div class="bg-white p-2.5 xl:p-3 rounded border border-gray-200 flex flex-col justify-between min-w-0" :title="`Nilai Barang Hilang: ${formatRupiah(stats.total_loss_amount)}`">
            <div class="text-[9.5px] xl:text-[10px] font-medium text-gray-500 uppercase tracking-wide truncate">Total NBH</div>
            <div class="h-6 flex items-center mt-0.5 min-w-0">
                <span class="block w-full text-[11px] xl:text-[12.5px] font-bold text-gray-900 tracking-tight truncate tabular-nums leading-none">{{ formatRupiah(stats.total_loss_amount) }}</span>
            </div>
            <div class="text-[9.5px] xl:text-[10px] text-gray-400 mt-1 truncate">Barang Hilang</div>
        </div>

        <div class="bg-white p-2.5 xl:p-3 rounded border border-gray-200 flex flex-col justify-between min-w-0" :title="`Nilai Barang Lebih: ${formatRupiah(stats.total_surplus_amount)}`">
            <div class="text-[9.5px] xl:text-[10px] font-medium text-gray-500 uppercase tracking-wide truncate">Total NBL</div>
            <div class="h-6 flex items-center mt-0.5 min-w-0">
                <span class="block w-full text-[11px] xl:text-[12.5px] font-bold text-gray-900 tracking-tight truncate tabular-nums leading-none">{{ formatRupiah(stats.total_surplus_amount) }}</span>
            </div>
            <div class="text-[9.5px] xl:text-[10px] text-gray-400 mt-1 truncate">Barang Lebih</div>
        </div>
    </div>

    <!-- Diagrams Row (4:8 asymmetric proportion calibrated cleanly for 100% viewport) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 mb-4">
        <!-- Left: Status Donut Diagram -->
        <section class="lg:col-span-4 bg-white rounded border border-gray-200 p-4 shadow-2xs flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between gap-2 mb-2.5">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900">Status Temuan</h2>
                        <p class="text-[11px] text-gray-500">Proporsi penyelesaian temuan</p>
                    </div>
                    <span class="text-xs font-semibold text-gray-500 tabular-nums">
                        {{ stats.total_findings }} total
                    </span>
                </div>

                <!-- Compact Horizontal Legend -->
                <div class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 mb-3 text-[11px]">
                    <button
                        v-for="seg in donutSegments"
                        :key="seg.key"
                        type="button"
                        @click="toggleStatusFilter(seg.key)"
                        @mouseenter="hoveredStatus = seg.key"
                        @mouseleave="hoveredStatus = null"
                        class="inline-flex items-center gap-1.5 rounded px-1.5 py-0.5 transition-colors cursor-pointer"
                        :class="hoveredStatus === seg.key || localFilters.status === seg.key ? 'bg-gray-100 text-gray-900 font-medium' : 'text-gray-600'"
                    >
                        <span class="h-2 w-2 rounded-full shrink-0" :style="{ backgroundColor: seg.color }"></span>
                        <span>{{ seg.label }}</span>
                        <span class="font-semibold tabular-nums text-gray-800">{{ seg.count }}</span>
                    </button>
                </div>

                <!-- Crisp SVG Donut Chart -->
                <div class="flex items-center justify-center py-1">
                    <div class="relative h-36 w-36">
                        <svg viewBox="0 0 140 140" class="h-full w-full -rotate-90" aria-label="Diagram status temuan">
                            <circle
                                cx="70"
                                cy="70"
                                :r="DONUT_RADIUS"
                                fill="none"
                                stroke="#f1f5f9"
                                stroke-width="18"
                            />
                            <circle
                                v-for="(seg, sIdx) in donutSegments.filter((s) => s.count > 0)"
                                :key="seg.key"
                                cx="70"
                                cy="70"
                                :r="DONUT_RADIUS"
                                fill="none"
                                :stroke="seg.color"
                                :stroke-width="hoveredStatus === seg.key ? 21 : 18"
                                :stroke-dasharray="chartsReady ? seg.dashArray : `0 ${DONUT_CIRCUMFERENCE}`"
                                :stroke-dashoffset="chartsReady ? seg.dashOffset : 0"
                                :style="{ transitionDelay: !barIntroDone ? `${sIdx * 90}ms` : '0ms' }"
                                class="donut-slice cursor-pointer"
                                :class="hoveredStatus && hoveredStatus !== seg.key ? 'opacity-30' : 'opacity-100'"
                                @mouseenter="hoveredStatus = seg.key"
                                @mouseleave="hoveredStatus = null"
                                @click="toggleStatusFilter(seg.key)"
                            />
                        </svg>
                        <div
                            class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center px-3 transition-all duration-300"
                            :class="chartsReady ? 'opacity-100 scale-100' : 'opacity-0 scale-95'"
                        >
                            <span class="text-xl font-bold text-gray-900 leading-none tabular-nums">
                                {{ activeDonutSegment ? activeDonutSegment.percent + '%' : stats.closing_rate + '%' }}
                            </span>
                            <span class="mt-1 text-[10.5px] text-gray-500">
                                {{ activeDonutSegment ? `${activeDonutSegment.label} (${activeDonutSegment.count})` : 'Closing Rate' }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-3 pt-2.5 border-t border-gray-100 flex items-center justify-between text-[11px] text-gray-500">
                <span>On Time: <strong class="text-gray-800 tabular-nums">{{ stats.closed_on_time }}</strong></span>
                <span>Overdue Closed: <strong class="text-gray-800 tabular-nums">{{ stats.closed_overdue }}</strong></span>
            </div>
        </section>

        <!-- Right: Vertical Bar Diagram per Business Entity -->
        <section class="lg:col-span-8 bg-white rounded border border-gray-200 p-4 shadow-2xs flex flex-col justify-between">
            <div>
                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900">Jumlah Temuan per Badan Usaha</h2>
                        <p class="text-[11px] text-gray-500">Diurutkan terbanyak · klik batang untuk filter badan usaha</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            v-if="localFilters.business_entity"
                            type="button"
                            @click="toggleEntityFilter(localFilters.business_entity)"
                            class="inline-flex items-center gap-1.5 rounded border border-blue-200 bg-blue-50 px-2.5 py-1 text-[11px] font-medium text-blue-700 hover:bg-blue-100 cursor-pointer"
                        >
                            <span>{{ selectedEntityLabel }}</span>
                            <span aria-hidden="true">×</span>
                        </button>
                        <div v-if="needsEntityHorizontalScroll" class="inline-flex items-center gap-1">
                            <button
                                type="button"
                                @click="scrollEntityChart(-1)"
                                title="Geser kiri"
                                class="h-6 w-6 inline-flex items-center justify-center rounded border border-gray-200 bg-white text-gray-600 hover:bg-gray-50 hover:text-gray-900 text-xs cursor-pointer"
                            >
                                ‹
                            </button>
                            <button
                                type="button"
                                @click="scrollEntityChart(1)"
                                title="Geser kanan"
                                class="h-6 w-6 inline-flex items-center justify-center rounded border border-gray-200 bg-white text-gray-600 hover:bg-gray-50 hover:text-gray-900 text-xs cursor-pointer"
                            >
                                ›
                            </button>
                        </div>
                        <span class="inline-flex items-center gap-1.5 text-[11px] text-gray-500 pl-1">
                            <span class="h-2.5 w-2.5 rounded-sm bg-blue-600"></span>
                            Total Temuan
                        </span>
                    </div>
                </div>

                <!-- Vertical Bar Chart (Sticky Y-Axis + Clean Horizontal Scroll with Readable Labels) -->
                <div v-if="by_entity.length" class="w-full">
                    <div class="flex w-full gap-2 pb-1">
                        <!-- Sticky Y-Axis Ticks -->
                        <div class="flex h-40 w-7 shrink-0 flex-col justify-between text-right text-[10.5px] tabular-nums text-gray-400 select-none mt-7">
                            <span v-for="tick in entityYTicks" :key="'ytick-' + tick" class="leading-none">
                                {{ tick }}
                            </span>
                        </div>

                        <!-- Horizontally Scrollable Plot Area & Full X-Axis Labels -->
                        <div ref="entityScrollContainer" class="entity-chart-scroll flex-1 min-w-0 overflow-x-auto pb-1.5">
                            <div class="pt-7" :style="{ minWidth: entityVerticalMinWidth }">
                                <div class="relative h-40 border-b border-l border-gray-200">
                                    <!-- Horizontal Gridlines -->
                                    <div class="pointer-events-none absolute inset-0 flex flex-col justify-between">
                                        <div
                                            v-for="(tick, idx) in entityYTicks"
                                            :key="'ygrid-' + tick"
                                            class="w-full"
                                            :class="idx === entityYTicks.length - 1 ? '' : 'border-t border-gray-100'"
                                        ></div>
                                    </div>

                                    <!-- Vertical Bars -->
                                    <div class="relative z-10 flex h-full items-end gap-1.5 px-2">
                                        <div
                                            v-for="(item, idx) in by_entity"
                                            :key="item.name"
                                            class="group relative flex h-full flex-1 min-w-0 items-end justify-center cursor-pointer"
                                            @mouseenter="hoveredEntity = item.name"
                                            @mouseleave="hoveredEntity = null"
                                            @click="toggleEntityFilter(item.value)"
                                        >
                                            <!-- Bar -->
                                            <div
                                                class="chart-bar relative w-7 sm:w-8 rounded-t"
                                                :class="[
                                                    localFilters.business_entity === item.value
                                                        ? 'bg-blue-700'
                                                        : 'bg-blue-600 group-hover:bg-blue-700',
                                                    hoveredEntity && hoveredEntity !== item.name ? 'opacity-35' : 'opacity-100'
                                                ]"
                                                :style="{
                                                    height: chartsReady ? Math.max((item.total / entityChartMax) * 100, 3) + '%' : '0%',
                                                    transitionDelay: !barIntroDone ? `${idx * 35}ms` : '0ms',
                                                }"
                                            >
                                                <!-- Value directly above bar -->
                                                <span
                                                    v-if="hoveredEntity !== item.name || (item.total / entityChartMax) >= 0.72"
                                                    class="absolute -top-4 left-1/2 -translate-x-1/2 whitespace-nowrap text-[10.5px] font-semibold tabular-nums text-gray-700 transition-opacity duration-300"
                                                    :class="chartsReady ? 'opacity-100' : 'opacity-0'"
                                                >
                                                    {{ item.total }}
                                                </span>

                                                <!-- Floating Dark Tooltip on Hover (edge-aware & height-aware, never clips) -->
                                                <div
                                                    v-if="hoveredEntity === item.name"
                                                    class="pointer-events-none absolute z-30 whitespace-nowrap rounded-md bg-gray-900 px-2.5 py-1.5 text-left text-[11px] text-white shadow-lg"
                                                    :class="[
                                                        (item.total / entityChartMax) >= 0.72 ? 'top-2' : 'bottom-full mb-1.5',
                                                        idx === by_entity.length - 1 && by_entity.length > 1
                                                            ? 'right-0 chart-tooltip-edge'
                                                            : idx === 0 && by_entity.length > 2
                                                            ? 'left-0 chart-tooltip-edge'
                                                            : 'left-1/2 chart-tooltip-center'
                                                    ]"
                                                >
                                                    <div class="font-semibold text-white">{{ item.name }}</div>
                                                    <div class="mt-0.5 text-gray-300 tabular-nums">
                                                        Total <strong class="text-white">{{ item.total }}</strong> · Open {{ item.open }} · Progress {{ item.progress }} · Closed {{ item.closed }}
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- X-Axis Centered Multi-Line Entity Labels -->
                                <div class="mt-1.5 flex items-start gap-1.5 px-2 pb-1">
                                    <button
                                        v-for="item in by_entity"
                                        :key="'xlabel-' + item.name"
                                        type="button"
                                        @click="toggleEntityFilter(item.value)"
                                        @mouseenter="hoveredEntity = item.name"
                                        @mouseleave="hoveredEntity = null"
                                        class="flex-1 min-w-0 text-center cursor-pointer px-0.5"
                                        :title="`${item.name} (${item.total} temuan)`"
                                    >
                                        <span
                                            class="block text-[10px] leading-[1.22] break-words transition-colors"
                                            :class="
                                                localFilters.business_entity === item.value || hoveredEntity === item.name
                                                    ? 'text-blue-700 font-semibold'
                                                    : 'text-gray-600 font-medium'
                                            "
                                        >
                                            {{ item.name }}
                                        </span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-else class="py-12 text-center text-xs text-gray-400">
                    Belum ada data temuan untuk filter yang dipilih.
                </div>
            </div>

            <div class="mt-3 pt-3 border-t border-gray-100 flex flex-wrap items-center justify-between gap-2 text-[11px] text-gray-500">
                <span v-if="by_entity.length">
                    {{ by_entity.length }} badan usaha · Terbanyak:
                    <strong class="text-gray-800">{{ by_entity[0].name }}</strong> ({{ by_entity[0].total }} temuan)
                </span>
                <span v-else>Tidak ada data badan usaha</span>
                <span class="tabular-nums text-gray-400">Total terfilter: {{ stats.total_findings }} temuan</span>
            </div>
        </section>
    </div>

    <!-- Daftar Temuan Perlu Tindak Lanjut -->
    <section class="bg-white rounded-lg border border-gray-200 shadow-2xs overflow-hidden mb-5">
        <div class="px-4 py-3.5 sm:px-5 border-b border-gray-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
            <div class="flex items-center gap-2.5 flex-wrap">
                <h2 class="text-sm font-semibold text-gray-900">
                    {{ localFilters.status ? 'Daftar Temuan Sesuai Filter' : 'Temuan Perlu Tindak Lanjut' }}
                </h2>
                <span class="inline-flex items-center rounded px-2 py-0.5 text-xs font-medium tabular-nums bg-slate-100 text-slate-700 border border-slate-200">
                    {{ follow_up_findings.length }} Temuan
                </span>
            </div>

            <div class="flex items-center gap-3 shrink-0">
                <a
                    :href="exportFollowUpUrl"
                    class="inline-flex h-8 items-center justify-center rounded border border-gray-300 bg-white px-3 text-xs font-medium text-gray-700 hover:bg-gray-50 transition-colors whitespace-nowrap"
                >
                    Download Daftar
                </a>
                <Link
                    :href="route(`${routePrefix}findings.index`)"
                    class="text-xs font-medium text-blue-600 hover:text-blue-800 whitespace-nowrap"
                >
                    Semua Temuan →
                </Link>
            </div>
        </div>

        <div v-if="follow_up_findings.length === 0" class="px-5 py-10 text-center text-xs text-gray-500">
            Tidak ada temuan yang perlu ditindaklanjuti pada filter yang dipilih.
        </div>

        <template v-else>
            <!-- Mobile Card View -->
            <div class="block md:hidden divide-y divide-gray-200">
                <div
                    v-for="f in paginatedFollowUp"
                    :key="'m-fu-' + f.id"
                    class="p-4 space-y-2 text-xs"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-medium text-gray-900">{{ f.store_name }}</div>
                            <div class="text-gray-500 mt-0.5">{{ f.business_entity }}</div>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <SeverityBadge :severity="f.severity" />
                            <StatusBadge :status="f.status" />
                        </div>
                    </div>

                    <p class="text-gray-800 leading-relaxed line-clamp-2">{{ f.finding }}</p>

                    <div class="flex items-center justify-between pt-2 border-t border-gray-100 text-gray-500 tabular-nums">
                        <div>
                            <span v-if="f.deadline">{{ f.deadline }} · </span>
                            <span :class="deadlineMeta(f).cls">{{ deadlineMeta(f).text }}</span>
                        </div>
                        <Link
                            :href="route(`${routePrefix}findings.show`, f.id)"
                            class="text-blue-600 hover:text-blue-800 font-medium hover:underline"
                        >
                            Review
                        </Link>
                    </div>
                </div>
            </div>

            <!-- Desktop Clean Table View -->
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-700 uppercase text-[11px] font-semibold tracking-wider border-b border-gray-200">
                        <tr>
                            <th class="px-4 py-3 whitespace-nowrap w-[15%]">No. Audit</th>
                            <th class="px-4 py-3 w-[20%] min-w-[170px]">Unit & Badan Usaha</th>
                            <th class="px-4 py-3 w-[33%] min-w-[240px]">Ringkasan Temuan</th>
                            <th class="px-4 py-3 whitespace-nowrap w-[13%]">Tenggat</th>
                            <th class="px-4 py-3 whitespace-nowrap text-center w-[7%]">Severity</th>
                            <th class="px-4 py-3 whitespace-nowrap text-center w-[7%]">Status</th>
                            <th class="px-4 py-3 whitespace-nowrap text-right w-[5%]">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        <tr
                            v-for="f in paginatedFollowUp"
                            :key="f.id"
                            class="hover:bg-slate-50/70 transition-colors"
                        >
                            <td class="px-4 py-3 align-top whitespace-nowrap">
                                <Link
                                    :href="route(`${routePrefix}audits.show`, f.audit_id)"
                                    class="font-semibold text-gray-900 hover:text-blue-600 tabular-nums"
                                >
                                    {{ f.audit_number }}
                                </Link>
                                <div class="text-gray-400 tabular-nums mt-0.5">{{ f.audit_date }}</div>
                            </td>
                            <td class="px-4 py-3 align-top">
                                <div class="font-medium text-gray-900">{{ f.store_name }}</div>
                                <div class="text-gray-500 mt-0.5 leading-relaxed">{{ f.business_entity }}</div>
                            </td>
                            <td class="px-4 py-3 align-top">
                                <p class="text-gray-800 leading-relaxed line-clamp-2" :title="f.finding">
                                    {{ f.finding }}
                                </p>
                                <div class="text-gray-400 mt-0.5">{{ f.category_name }}</div>
                            </td>
                            <td class="px-4 py-3 align-top whitespace-nowrap tabular-nums">
                                <div class="text-gray-800">{{ f.deadline || '—' }}</div>
                                <div class="mt-0.5" :class="deadlineMeta(f).cls">
                                    {{ deadlineMeta(f).text }}
                                </div>
                            </td>
                            <td class="px-4 py-3 align-top whitespace-nowrap text-center">
                                <SeverityBadge :severity="f.severity" />
                            </td>
                            <td class="px-4 py-3 align-top whitespace-nowrap text-center">
                                <StatusBadge :status="f.status" />
                            </td>
                            <td class="px-4 py-3 align-top whitespace-nowrap text-right">
                                <Link
                                    :href="route(`${routePrefix}findings.show`, f.id)"
                                    class="text-blue-600 hover:text-blue-800 font-medium hover:underline"
                                >
                                    Review
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>

        <Pagination
            v-if="follow_up_findings.length > perPage"
            :current-page="currentPage"
            :per-page="perPage"
            :total-items="follow_up_findings.length"
            @update:current-page="currentPage = $event"
        />
    </section>

    <!-- Audit Terbaru -->
    <section class="bg-white rounded-lg border border-gray-200 shadow-2xs overflow-hidden">
        <div class="px-4 py-3.5 sm:px-5 border-b border-gray-200 flex items-center justify-between">
            <div>
                <h2 class="text-sm font-semibold text-gray-900">Audit Terbaru</h2>
                <p class="text-xs text-gray-500">Penugasan audit sesuai filter aktif</p>
            </div>
            <Link :href="route(`${routePrefix}audits.index`)" class="text-xs font-medium text-blue-600 hover:text-blue-800">
                Semua Audit →
            </Link>
        </div>

        <div v-if="recent_audits.length === 0" class="px-5 py-10 text-center text-xs text-gray-500">
            Belum ada data audit untuk filter ini.
        </div>

        <template v-else>
            <!-- Mobile Card View -->
            <div class="block md:hidden divide-y divide-gray-200">
                <div
                    v-for="a in recent_audits"
                    :key="'m-ra-' + a.id"
                    class="p-4 space-y-2 text-xs"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-medium text-gray-900">{{ a.store }}</div>
                            <div class="text-gray-500 mt-0.5">{{ a.business_entity }}</div>
                        </div>
                        <StatusBadge :status="a.status" />
                    </div>
                    <div class="flex items-center justify-between text-gray-500 pt-1.5 border-t border-gray-100 tabular-nums">
                        <Link :href="route(`${routePrefix}audits.show`, a.id)" class="font-semibold text-blue-600 hover:underline">
                            {{ a.audit_number }}
                        </Link>
                        <span>{{ a.audit_date }} · {{ a.findings_count }} temuan</span>
                    </div>
                </div>
            </div>

            <!-- Desktop Clean Table View -->
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-700 uppercase text-[11px] font-semibold tracking-wider border-b border-gray-200">
                        <tr>
                            <th class="px-4 py-3 whitespace-nowrap w-[18%]">No. Audit</th>
                            <th class="px-4 py-3 w-[28%]">Unit & Badan Usaha</th>
                            <th class="px-4 py-3 whitespace-nowrap w-[20%]">Kategori</th>
                            <th class="px-4 py-3 whitespace-nowrap w-[16%]">Auditor</th>
                            <th class="px-4 py-3 whitespace-nowrap text-center w-[9%]">Temuan</th>
                            <th class="px-4 py-3 whitespace-nowrap text-center w-[9%]">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        <tr v-for="a in recent_audits" :key="a.id" class="hover:bg-slate-50/70 transition-colors">
                            <td class="px-4 py-3 align-top whitespace-nowrap">
                                <Link :href="route(`${routePrefix}audits.show`, a.id)" class="font-semibold text-gray-900 hover:text-blue-600 tabular-nums">
                                    {{ a.audit_number }}
                                </Link>
                                <div class="text-gray-400 tabular-nums mt-0.5">{{ a.audit_date }}</div>
                            </td>
                            <td class="px-4 py-3 align-top">
                                <div class="font-medium text-gray-900">{{ a.store }}</div>
                                <div class="text-gray-500 mt-0.5 leading-relaxed">{{ a.business_entity }}</div>
                            </td>
                            <td class="px-4 py-3 align-top text-gray-700 whitespace-nowrap">{{ a.category }}</td>
                            <td class="px-4 py-3 align-top text-gray-700 whitespace-nowrap">{{ a.auditor }}</td>
                            <td class="px-4 py-3 align-top text-center tabular-nums text-gray-700">{{ a.findings_count }} temuan</td>
                            <td class="px-4 py-3 align-top whitespace-nowrap text-center"><StatusBadge :status="a.status" /></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </section>
</template>

<style scoped>
.donut-slice {
    transition:
        stroke-dasharray 800ms cubic-bezier(0.22, 1, 0.36, 1),
        stroke-dashoffset 800ms cubic-bezier(0.22, 1, 0.36, 1),
        stroke-width 200ms ease,
        opacity 180ms ease;
}

.chart-bar {
    transition:
        height 680ms cubic-bezier(0.22, 1, 0.36, 1),
        width 680ms cubic-bezier(0.22, 1, 0.36, 1),
        background-color 180ms ease,
        opacity 180ms ease;
}

.chart-tooltip-center {
    transform: translateX(-50%);
    animation: chartTooltipPopCenter 160ms cubic-bezier(0.22, 1, 0.36, 1) forwards;
}

.chart-tooltip-edge {
    animation: chartTooltipPopEdge 160ms cubic-bezier(0.22, 1, 0.36, 1) forwards;
}

@keyframes chartTooltipPopCenter {
    from {
        opacity: 0;
        transform: translate(-50%, 6px);
    }
    to {
        opacity: 1;
        transform: translate(-50%, 0);
    }
}

@keyframes chartTooltipPopEdge {
    from {
        opacity: 0;
        transform: translateY(6px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.entity-chart-scroll {
    scrollbar-width: thin;
    scrollbar-color: #d1d5db transparent;
}

.entity-chart-scroll::-webkit-scrollbar {
    height: 6px;
}

.entity-chart-scroll::-webkit-scrollbar-track {
    background: transparent;
}

.entity-chart-scroll::-webkit-scrollbar-thumb {
    background-color: #d1d5db;
    border-radius: 9999px;
}

.entity-chart-scroll::-webkit-scrollbar-thumb:hover {
    background-color: #9ca3af;
}

@media (prefers-reduced-motion: reduce) {
    .donut-slice,
    .chart-bar,
    .chart-tooltip-center,
    .chart-tooltip-edge {
        transition: none !important;
        animation: none !important;
    }
}
</style>
