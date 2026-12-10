<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import Pagination from '@/Components/Pagination.vue';

const props = defineProps({
    filters: {
        type: Object,
        required: true,
    },
    periodLabel: {
        type: String,
        required: true,
    },
    periodOptions: {
        type: Array,
        default: () => [],
    },
    weekOptions: {
        type: Array,
        default: () => [],
    },
    kpi: {
        type: Object,
        required: true,
    },
    divisionCards: {
        type: Array,
        default: () => [],
    },
    weeklySeries: {
        type: Array,
        default: () => [],
    },
    monthlySeries: {
        type: Array,
        default: () => [],
    },
    units: {
        type: Array,
        default: () => [],
    },
});

const local = ref({
    mode: props.filters.mode || 'monthly',
    period: props.filters.period || '',
    week: props.filters.week || '',
    division: props.filters.division || 'all',
    status: props.filters.status || 'all',
    search: props.filters.search || '',
});

watch(
    () => props.filters,
    (next) => {
        local.value = {
            mode: next.mode || 'monthly',
            period: next.period || '',
            week: next.week || '',
            division: next.division || 'all',
            status: next.status || 'all',
            search: next.search || '',
        };
    },
    { deep: true }
);

const chartTab = ref('weekly');
const chartsReady = ref(false);
const currentPage = ref(1);
const perPage = 15;

const triggerChartAnimation = () => {
    chartsReady.value = false;
    requestAnimationFrame(() => {
        requestAnimationFrame(() => {
            chartsReady.value = true;
        });
    });
};

onMounted(() => {
    triggerChartAnimation();
});

const switchChartTab = (tab) => {
    if (chartTab.value === tab) return;
    chartTab.value = tab;
    triggerChartAnimation();
};

const applyFilters = (overrides = {}) => {
    const merged = { ...local.value, ...overrides };
    local.value = merged;
    currentPage.value = 1;

    const params = {
        mode: merged.mode,
        period: merged.period || undefined,
        week: merged.mode === 'weekly' && merged.week ? merged.week : undefined,
        division: merged.division !== 'all' ? merged.division : undefined,
        status: merged.status !== 'all' ? merged.status : undefined,
        search: merged.search.trim() || undefined,
    };

    router.get(route('audit-checklists.dashboard'), params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const switchMode = (nextMode) => {
    applyFilters({
        mode: nextMode,
        week: nextMode === 'monthly' ? '' : local.value.week,
    });
};

const toggleDivision = (key) => {
    applyFilters({
        division: local.value.division === key ? 'all' : key,
    });
};

const selectStatus = (st) => {
    applyFilters({ status: st });
};

const jumpToWeek = (weekNum) => {
    applyFilters({
        mode: 'weekly',
        week: local.value.mode === 'weekly' && local.value.week === String(weekNum) ? '' : String(weekNum),
    });
};

const resetFilters = () => {
    applyFilters({
        mode: 'monthly',
        week: '',
        division: 'all',
        status: 'all',
        search: '',
    });
};

const hasActiveFilter = computed(
    () =>
        local.value.mode === 'weekly' ||
        local.value.division !== 'all' ||
        local.value.status !== 'all' ||
        local.value.search.trim() !== ''
);

const paginatedUnits = computed(() => {
    const start = (currentPage.value - 1) * perPage;
    return props.units.slice(start, start + perPage);
});

watch(
    () => props.units.length,
    () => {
        currentPage.value = 1;
    }
);

const formatPct = (val) =>
    `${Number(val || 0).toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;

const weeklyMax = computed(() =>
    Math.max(1, ...props.weeklySeries.map((w) => Number(w.completed || 0)))
);

const monthlyMax = computed(() =>
    Math.max(1, ...props.monthlySeries.map((m) => Number(m.completed || 0)))
);

const activeTemplateId = computed(() => {
    if (local.value.division === 'all') return 'all';
    const card = props.divisionCards.find((c) => c.key === local.value.division);
    return card?.template_id ? String(card.template_id) : 'all';
});

const excelDownloadUrl = computed(() =>
    route('audit-checklists.export-matrix-excel', {
        template_id: activeTemplateId.value,
        period: local.value.period || undefined,
    })
);

const createUrlForUnit = (unit) => {
    const params = {};
    if (unit.template_id) params.template_id = unit.template_id;
    if (unit.target_type === 'business_entity' && unit.business_entity_id) {
        params.business_entity_id = unit.business_entity_id;
    } else if (unit.store_id) {
        params.store_id = unit.store_id;
    }
    return route('audit-checklists.create', params);
};
</script>

<template>
    <Head title="Form Ceklis Audit — Monitoring" />

    <AppLayout title="Form Ceklis Audit">
        <div class="space-y-4">
            <!-- Header + Toolbar -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">
                        Form Ceklis Audit
                    </h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Monitoring cakupan mingguan &amp; bulanan — {{ periodLabel }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <a
                        :href="excelDownloadUrl"
                        class="px-3.5 py-2 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-800 hover:bg-gray-50 transition-colors"
                    >
                        Export Rekap Excel
                    </a>

                    <Link
                        :href="route('audit-checklists.create')"
                        class="px-3.5 py-2 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors"
                    >
                        + Isi Form Ceklis
                    </Link>
                </div>
            </div>

            <!-- Sub-navigation Tabs inside Form Ceklis Audit -->
            <div class="border-b border-gray-200 flex items-center gap-6 text-xs">
                <Link
                    :href="route('audit-checklists.index')"
                    class="py-2.5 border-b-2 border-transparent font-medium text-gray-500 hover:text-gray-900 -mb-px transition-colors"
                >
                    Daftar Ceklis
                </Link>
                <span class="py-2.5 border-b-2 border-blue-600 font-semibold text-gray-900 -mb-px">
                    Monitoring &amp; Laporan
                </span>
            </div>

            <!-- Single Filter Bar + Unified Monochrome KPI Strip -->
            <div class="bg-white rounded-lg border border-gray-200 overflow-hidden">
                <div class="px-3.5 py-2.5 border-b border-gray-100 flex flex-wrap items-center gap-2">
                    <div class="inline-flex rounded-md border border-gray-200 bg-gray-50 p-0.5 text-xs">
                        <button
                            type="button"
                            @click="switchMode('monthly')"
                            class="px-2.5 py-1 rounded font-medium transition-colors cursor-pointer"
                            :class="local.mode === 'monthly' ? 'bg-white text-gray-900 shadow-2xs' : 'text-gray-500 hover:text-gray-800'"
                        >
                            Bulanan
                        </button>
                        <button
                            type="button"
                            @click="switchMode('weekly')"
                            class="px-2.5 py-1 rounded font-medium transition-colors cursor-pointer"
                            :class="local.mode === 'weekly' ? 'bg-white text-gray-900 shadow-2xs' : 'text-gray-500 hover:text-gray-800'"
                        >
                            Mingguan
                        </button>
                    </div>

                    <select
                        v-model="local.period"
                        @change="applyFilters()"
                        class="h-8 text-xs rounded-md border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                    >
                        <option v-for="p in periodOptions" :key="p.value" :value="p.value">
                            {{ p.label }}
                        </option>
                    </select>

                    <select
                        v-if="local.mode === 'weekly'"
                        v-model="local.week"
                        @change="applyFilters()"
                        class="h-8 text-xs rounded-md border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                    >
                        <option value="">Semua Minggu</option>
                        <option v-for="w in weekOptions" :key="w.value" :value="w.value">
                            {{ w.label }}
                        </option>
                    </select>

                    <select
                        v-model="local.division"
                        @change="applyFilters()"
                        class="h-8 text-xs rounded-md border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                    >
                        <option value="all">Semua Divisi</option>
                        <option value="finance">Audit Finance</option>
                        <option value="retail_hp">Retail — Toko HP</option>
                        <option value="retail_ev">Retail — Auto EV</option>
                        <option value="distribusi">Audit Distribusi</option>
                    </select>

                    <input
                        v-model="local.search"
                        type="text"
                        placeholder="Cari unit..."
                        @keyup.enter="applyFilters()"
                        class="h-8 w-full sm:w-44 text-xs rounded-md border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500 sm:ml-auto"
                    />

                    <button
                        v-if="hasActiveFilter"
                        type="button"
                        @click="resetFilters"
                        class="h-8 px-2 text-xs text-gray-500 hover:text-gray-900 underline cursor-pointer"
                    >
                        Reset
                    </button>
                </div>

                <!-- Unified 4-metric Strip (Monochrome) -->
                <div class="grid grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-gray-200">
                    <div class="px-4 py-3">
                        <div class="text-[11px] text-gray-500">Total Unit</div>
                        <div class="text-lg font-semibold text-gray-900 tabular-nums mt-0.5">{{ kpi.target_units }}</div>
                    </div>
                    <div class="px-4 py-3">
                        <div class="text-[11px] text-gray-500">Sudah Diceklis</div>
                        <div class="flex items-baseline gap-2 mt-0.5 tabular-nums">
                            <span class="text-lg font-semibold text-gray-900">{{ kpi.completed_units }}</span>
                            <span class="text-xs text-gray-500">{{ formatPct(kpi.coverage_pct) }}</span>
                        </div>
                    </div>
                    <div class="px-4 py-3">
                        <div class="text-[11px] text-gray-500">Belum Diceklis</div>
                        <div class="flex items-baseline gap-2 mt-0.5 tabular-nums">
                            <span class="text-lg font-semibold" :class="kpi.pending_units > 0 ? 'text-red-600' : 'text-gray-900'">
                                {{ kpi.pending_units }}
                            </span>
                            <span v-if="kpi.draft_units > 0" class="text-xs text-gray-400">· {{ kpi.draft_units }} draft</span>
                        </div>
                    </div>
                    <div class="px-4 py-3">
                        <div class="text-[11px] text-gray-500">Rata Kepatuhan</div>
                        <div class="text-lg font-semibold text-gray-900 tabular-nums mt-0.5">{{ formatPct(kpi.avg_compliance) }}</div>
                    </div>
                </div>
            </div>

            <!-- 1 Clean Split Card: Per Divisi + Realisasi Mingguan/Bulanan -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
                <!-- Left 5 cols: Per Divisi -->
                <section class="lg:col-span-5 bg-white rounded-lg border border-gray-200 p-4">
                    <div class="flex items-center justify-between mb-3">
                        <h2 class="text-xs font-semibold text-gray-900">Per Divisi</h2>
                        <span class="text-[11px] text-gray-400">Klik untuk filter</span>
                    </div>

                    <div class="space-y-2.5">
                        <button
                            v-for="(card, idx) in divisionCards"
                            :key="card.key"
                            type="button"
                            @click="toggleDivision(card.key)"
                            class="w-full text-left p-2.5 rounded-md border transition-colors cursor-pointer"
                            :class="local.division === card.key
                                ? 'border-blue-500 bg-blue-50/40'
                                : 'border-gray-100 hover:border-gray-300'"
                        >
                            <div class="flex items-center justify-between text-xs mb-1.5">
                                <span class="font-medium text-gray-900">{{ card.label }}</span>
                                <span class="tabular-nums text-gray-600">
                                    <strong class="text-gray-900 font-semibold">{{ card.completed_count }}</strong>/{{ card.target_count }}
                                    <span class="text-gray-400 ml-1">({{ formatPct(card.coverage_pct) }})</span>
                                </span>
                            </div>
                            <div class="w-full h-1.5 bg-gray-100 rounded-full overflow-hidden">
                                <div
                                    class="h-full bg-blue-600 rounded-full transition-all duration-700 ease-out"
                                    :style="{
                                        width: chartsReady ? `${Math.min(100, card.coverage_pct)}%` : '0%',
                                        transitionDelay: `${idx * 70}ms`,
                                    }"
                                ></div>
                            </div>
                        </button>
                    </div>
                </section>

                <!-- Right 7 cols: Realisasi Mingguan / Bulanan -->
                <section class="lg:col-span-7 bg-white rounded-lg border border-gray-200 p-4 flex flex-col justify-between">
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <h2 class="text-xs font-semibold text-gray-900">
                            {{ chartTab === 'weekly' ? 'Realisasi Mingguan' : 'Tren 6 Bulan' }}
                        </h2>

                        <div class="inline-flex rounded border border-gray-200 bg-gray-50 p-0.5 text-[11px]">
                            <button
                                type="button"
                                @click="switchChartTab('weekly')"
                                class="px-2.5 py-0.5 rounded font-medium cursor-pointer"
                                :class="chartTab === 'weekly' ? 'bg-white text-gray-900 shadow-2xs' : 'text-gray-500 hover:text-gray-800'"
                            >
                                Mingguan
                            </button>
                            <button
                                type="button"
                                @click="switchChartTab('monthly')"
                                class="px-2.5 py-0.5 rounded font-medium cursor-pointer"
                                :class="chartTab === 'monthly' ? 'bg-white text-gray-900 shadow-2xs' : 'text-gray-500 hover:text-gray-800'"
                            >
                                Bulanan
                            </button>
                        </div>
                    </div>

                    <!-- Weekly Bars -->
                    <div v-if="chartTab === 'weekly'">
                        <div class="grid grid-cols-5 gap-3 items-end h-40 border-b border-gray-200 pb-1">
                            <button
                                v-for="(w, idx) in weeklySeries"
                                :key="w.week"
                                type="button"
                                @click="jumpToWeek(w.week)"
                                class="group flex flex-col items-center justify-end h-full cursor-pointer"
                                :title="`${w.range_label}: ${w.completed} ceklis`"
                            >
                                <span
                                    class="text-[11px] font-semibold text-gray-700 tabular-nums mb-1 transition-opacity duration-500"
                                    :class="chartsReady ? 'opacity-100' : 'opacity-0'"
                                    :style="{ transitionDelay: `${idx * 60 + 180}ms` }"
                                >
                                    {{ w.completed }}
                                </span>
                                <div class="w-full max-w-[36px] flex-1 flex items-end justify-center">
                                    <div
                                        class="w-full rounded-t transition-all duration-700 ease-out"
                                        :class="local.mode === 'weekly' && local.week === w.week
                                            ? 'bg-blue-700'
                                            : 'bg-blue-600/85 group-hover:bg-blue-700'"
                                        :style="{
                                            height: chartsReady
                                                ? (w.completed > 0 ? `${Math.max(8, Math.round((w.completed / weeklyMax) * 100))}%` : '2px')
                                                : '0%',
                                            backgroundColor: w.completed === 0 ? '#E2E8F0' : undefined,
                                            transitionDelay: `${idx * 60}ms`,
                                        }"
                                    ></div>
                                </div>
                            </button>
                        </div>
                        <div class="grid grid-cols-5 gap-3 pt-2 text-center">
                            <div v-for="w in weeklySeries" :key="`lbl-${w.week}`">
                                <div class="text-[11px] font-medium text-gray-800">{{ w.label }}</div>
                                <div class="text-[10px] text-gray-400">{{ w.range_label }}</div>
                            </div>
                        </div>
                    </div>

                    <!-- Monthly Bars -->
                    <div v-else>
                        <div class="grid grid-cols-6 gap-2 items-end h-40 border-b border-gray-200 pb-1">
                            <div
                                v-for="(m, idx) in monthlySeries"
                                :key="m.period"
                                class="flex flex-col items-center justify-end h-full"
                            >
                                <span
                                    class="text-[11px] font-semibold text-gray-700 tabular-nums mb-1 transition-opacity duration-500"
                                    :class="chartsReady ? 'opacity-100' : 'opacity-0'"
                                    :style="{ transitionDelay: `${idx * 55 + 180}ms` }"
                                >
                                    {{ m.completed }}
                                </span>
                                <div class="w-full max-w-[34px] flex-1 flex items-end justify-center">
                                    <div
                                        class="w-full rounded-t transition-all duration-700 ease-out"
                                        :class="local.period === m.period ? 'bg-blue-700' : 'bg-blue-600/80'"
                                        :style="{
                                            height: chartsReady
                                                ? (m.completed > 0 ? `${Math.max(8, Math.round((m.completed / monthlyMax) * 100))}%` : '2px')
                                                : '0%',
                                            backgroundColor: m.completed === 0 ? '#E2E8F0' : undefined,
                                            transitionDelay: `${idx * 55}ms`,
                                        }"
                                    ></div>
                                </div>
                            </div>
                        </div>
                        <div class="grid grid-cols-6 gap-2 pt-2 text-center">
                            <div v-for="m in monthlySeries" :key="`ml-${m.period}`" class="min-w-0">
                                <div class="text-[11px] font-medium text-gray-700 truncate">{{ m.label }}</div>
                                <div class="text-[10px] text-gray-400 tabular-nums">{{ formatPct(m.avg_compliance) }}</div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <!-- Calm Monochrome Status List -->
            <div class="bg-white rounded-lg border border-gray-200 overflow-hidden">
                <!-- Minimalist Underline Tabs -->
                <div class="px-4 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-5 text-xs -mb-px">
                        <button
                            type="button"
                            @click="selectStatus('all')"
                            class="py-3 border-b-2 font-medium transition-colors cursor-pointer"
                            :class="local.status === 'all' ? 'border-blue-600 text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-800'"
                        >
                            Semua <span class="text-gray-400 tabular-nums">({{ kpi.target_units }})</span>
                        </button>
                        <button
                            type="button"
                            @click="selectStatus('pending')"
                            class="py-3 border-b-2 font-medium transition-colors cursor-pointer"
                            :class="local.status === 'pending' ? 'border-blue-600 text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-800'"
                        >
                            Belum <span class="tabular-nums" :class="kpi.pending_units > 0 ? 'text-red-600' : 'text-gray-400'">({{ kpi.pending_units }})</span>
                        </button>
                        <button
                            type="button"
                            @click="selectStatus('completed')"
                            class="py-3 border-b-2 font-medium transition-colors cursor-pointer"
                            :class="local.status === 'completed' ? 'border-blue-600 text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-800'"
                        >
                            Sudah <span class="text-gray-400 tabular-nums">({{ kpi.completed_units }})</span>
                        </button>
                        <button
                            type="button"
                            @click="selectStatus('draft')"
                            class="py-3 border-b-2 font-medium transition-colors cursor-pointer"
                            :class="local.status === 'draft' ? 'border-blue-600 text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-800'"
                        >
                            Draft <span class="text-gray-400 tabular-nums">({{ kpi.draft_units }})</span>
                        </button>
                    </div>
                </div>

                <div v-if="!units.length" class="p-8 text-center text-xs text-gray-500">
                    Tidak ada unit.
                </div>

                <template v-else>
                    <!-- Mobile Cards -->
                    <div class="md:hidden divide-y divide-gray-100">
                        <div v-for="u in paginatedUnits" :key="`mu-${u.uid}`" class="p-3.5 space-y-1.5 text-xs">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="font-medium text-gray-900">
                                        {{ u.name }}
                                        <span class="text-gray-400 font-normal">({{ u.code }})</span>
                                    </div>
                                    <div class="text-[11px] text-gray-500 mt-0.5">{{ u.division_label }}</div>
                                </div>
                                <span
                                    v-if="u.status === 'PENDING'"
                                    class="text-[11px] font-medium text-red-600 shrink-0"
                                >
                                    Belum
                                </span>
                                <span
                                    v-else-if="u.status === 'DRAFT'"
                                    class="text-[11px] font-medium text-gray-500 shrink-0"
                                >
                                    Draft
                                </span>
                                <span
                                    v-else
                                    class="text-[11px] font-medium text-gray-900 shrink-0"
                                >
                                    ✓ Sudah
                                </span>
                            </div>

                            <div class="flex items-center justify-between text-[11px] text-gray-500 pt-1">
                                <span>{{ u.check_date_display || '—' }}</span>
                                <span class="tabular-nums font-medium text-gray-800">
                                    {{ u.compliance_score !== null ? formatPct(u.compliance_score) : '—' }}
                                </span>
                            </div>

                            <div class="pt-0.5">
                                <Link
                                    v-if="u.status === 'PENDING'"
                                    :href="createUrlForUnit(u)"
                                    class="text-xs font-medium text-blue-600 hover:underline"
                                >
                                    + Isi Ceklis
                                </Link>
                                <Link
                                    v-else
                                    :href="route('audit-checklists.show', u.checklist_id)"
                                    class="text-xs font-medium text-gray-700 hover:text-gray-950 underline"
                                >
                                    Detail
                                </Link>
                            </div>
                        </div>
                    </div>

                    <!-- Desktop Table (Calm Monochrome) -->
                    <div class="hidden md:block overflow-x-auto">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead class="bg-slate-50 text-slate-600 uppercase text-[11px] font-semibold tracking-wider border-b border-gray-200">
                                <tr>
                                    <th class="px-4 py-2.5 whitespace-nowrap">Divisi</th>
                                    <th class="px-4 py-2.5">Unit / Badan Usaha</th>
                                    <th class="px-4 py-2.5 text-center whitespace-nowrap">Status</th>
                                    <th class="px-4 py-2.5 whitespace-nowrap">Tanggal</th>
                                    <th class="px-4 py-2.5">Auditor</th>
                                    <th class="px-4 py-2.5 text-right whitespace-nowrap">Kepatuhan</th>
                                    <th class="px-4 py-2.5 text-right whitespace-nowrap">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="u in paginatedUnits" :key="u.uid" class="hover:bg-gray-50/70">
                                    <td class="px-4 py-2.5 whitespace-nowrap text-gray-500">
                                        {{ u.division_label }}
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <span class="font-medium text-gray-900">{{ u.name }}</span>
                                        <span class="text-gray-400 ml-1 tabular-nums">({{ u.code }})</span>
                                    </td>
                                    <td class="px-4 py-2.5 text-center whitespace-nowrap">
                                        <span
                                            v-if="u.status === 'PENDING'"
                                            class="text-xs font-medium text-red-600"
                                        >
                                            Belum
                                        </span>
                                        <span
                                            v-else-if="u.status === 'DRAFT'"
                                            class="text-xs text-gray-500"
                                        >
                                            Draft
                                        </span>
                                        <span
                                            v-else
                                            class="text-xs font-medium text-gray-900"
                                        >
                                            ✓ Sudah
                                        </span>
                                    </td>
                                    <td class="px-4 py-2.5 whitespace-nowrap text-gray-500 tabular-nums">
                                        {{ u.check_date_display || '—' }}
                                    </td>
                                    <td class="px-4 py-2.5 text-gray-600 max-w-[160px] truncate">
                                        {{ u.auditor_name || '—' }}
                                    </td>
                                    <td class="px-4 py-2.5 text-right whitespace-nowrap tabular-nums font-medium text-gray-900">
                                        {{ u.compliance_score !== null ? formatPct(u.compliance_score) : '—' }}
                                    </td>
                                    <td class="px-4 py-2.5 text-right whitespace-nowrap">
                                        <Link
                                            v-if="u.status === 'PENDING'"
                                            :href="createUrlForUnit(u)"
                                            class="text-xs font-medium text-blue-600 hover:underline"
                                        >
                                            + Isi Ceklis
                                        </Link>
                                        <Link
                                            v-else
                                            :href="route('audit-checklists.show', u.checklist_id)"
                                            class="text-xs font-medium text-gray-700 hover:text-gray-950 underline underline-offset-2"
                                        >
                                            Detail
                                        </Link>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div v-if="units.length > perPage" class="px-4 py-2.5 border-t border-gray-200 bg-gray-50">
                        <Pagination
                            :current-page="currentPage"
                            :per-page="perPage"
                            :total-items="units.length"
                            @update:current-page="currentPage = $event"
                        />
                    </div>
                </template>
            </div>
        </div>
    </AppLayout>
</template>
