<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import SearchableSelect from '@/Components/SearchableSelect.vue';
import SeverityBadge from '@/Components/SeverityBadge.vue';
import { formatRupiah } from '@/Utils/currency';
import StatusBadge from '@/Components/StatusBadge.vue';
import StatusMultiSelect from '@/Components/StatusMultiSelect.vue';
import Pagination from '@/Components/Pagination.vue';

const props = defineProps({
    findings: {
        type: Array,
        default: () => [],
    },
    audits: {
        type: Array,
        default: () => [],
    },
    categories: {
        type: Array,
        default: () => [],
    },
    stores: {
        type: Array,
        default: () => [],
    },
    periods: {
        type: Array,
        default: () => [],
    },
    monitoringCategory: {
        type: String,
        default: null,
    },
    categoryScoped: {
        type: Boolean,
        default: false,
    },
});

const showCreateFindingModal = ref(false);
const selectedAuditId = ref(props.audits[0]?.id ? String(props.audits[0].id) : '');

const auditOptions = computed(() =>
    props.audits.map((a) => ({
        value: String(a.id),
        label: `${a.audit_number} — ${a.store}`,
        hint: a.category,
    }))
);

const goToCreateFinding = () => {
    if (!selectedAuditId.value) return;
    showCreateFindingModal.value = false;
    router.visit(route('auditor.findings.create', selectedAuditId.value));
};

const searchQuery = ref('');
const statusFilter = ref('');
const severityFilter = ref('');
const storeFilter = ref('');
const periodFilter = ref('');
const currentPage = ref(1);

const STATUS_OPTIONS = [
    { value: 'OPEN', label: 'Open', shortLabel: 'Open' },
    { value: 'PROGRESS', label: 'On Progress', shortLabel: 'On Progress' },
    { value: 'IN_PROGRESS', label: 'In Progress', shortLabel: 'In Progress' },
    { value: 'REVIEW', label: 'Review', shortLabel: 'Review' },
    { value: 'CLOSED', label: 'Closed', shortLabel: 'Closed' },
];

const exportUrl = computed(() => {
    const params = {};
    if (storeFilter.value) params.store_id = storeFilter.value;
    if (periodFilter.value) params.period = periodFilter.value;
    if (statusFilter.value) params.status = statusFilter.value;
    if (severityFilter.value) params.severity = severityFilter.value;
    if (searchQuery.value.trim()) params.search = searchQuery.value.trim();
    return route('auditor.findings.export', params);
});

const exportButtonLabel = computed(() => {
    const selected = (statusFilter.value || '').split(',').map((s) => s.trim()).filter(Boolean);
    if (!selected.length) return 'Download Rekap Temuan';
    const map = new Map(STATUS_OPTIONS.map((o) => [o.value, o.shortLabel]));
    const names = selected.map((v) => map.get(v) || v);
    const label = names.length <= 2 ? names.join(', ') : `${names[0]}, ${names[1]} +${names.length - 2}`;
    return `Download Rekap (${label})`;
});

const matchesSingleStatus = (f, st) => {
    if (st === 'PROGRESS') return ['IN_PROGRESS', 'WAITING_VERIFICATION', 'VERIFIED'].includes(f.status);
    if (st === 'REVIEW') return f.status === 'WAITING_VERIFICATION' || f.status === 'REVIEW';
    return f.status === st;
};

const filteredFindings = computed(() => {
    const selectedStatuses = (statusFilter.value || '').split(',').map((s) => s.trim()).filter(Boolean);
    return props.findings.filter((f) => {
        const query = searchQuery.value.toLowerCase().trim();
        const matchesSearch =
            !query ||
            (f.finding && f.finding.toLowerCase().includes(query)) ||
            (f.store && f.store.toLowerCase().includes(query)) ||
            (f.category && f.category.toLowerCase().includes(query)) ||
            (f.audit_number && f.audit_number.toLowerCase().includes(query));

        const matchesStatus = !selectedStatuses.length
            ? true
            : selectedStatuses.some((st) => matchesSingleStatus(f, st));

        const matchesSeverity = !severityFilter.value || f.severity === severityFilter.value;
        const matchesStore = !storeFilter.value || String(f.store_id) === storeFilter.value;
        const matchesPeriod = !periodFilter.value || f.period === periodFilter.value;

        return matchesSearch && matchesStatus && matchesSeverity && matchesStore && matchesPeriod;
    });
});

watch([searchQuery, statusFilter, severityFilter, storeFilter, periodFilter], () => {
    currentPage.value = 1;
});

const paginatedFindings = computed(() => {
    const start = (currentPage.value - 1) * 10;
    return filteredFindings.value.slice(start, start + 10);
});

const storeOptions = computed(() => [
    { value: '', label: 'Semua Toko' },
    ...props.stores.map((s) => ({ value: String(s.id), label: s.name, hint: s.code })),
]);
const periodOptions = computed(() => [{ value: '', label: 'Semua Bulan' }, ...props.periods]);
</script>

<template>
    <AppLayout title="Findings">
        <Head title="Findings — Staff Audit" />

        <!-- Header -->
        <div class="mb-4 sm:mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 sm:gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">Monitoring Temuan (Findings)</h1>
                    <span
                        v-if="monitoringCategory"
                        class="px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 text-[11px] font-medium"
                    >
                        {{ monitoringCategory }}
                    </span>
                </div>
                <p class="text-xs text-gray-500 mt-1">
                    Pantau status temuan, nominal selisih, dan tindak lanjut ({{ filteredFindings.length }} Temuan terdaftar)
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <a
                    :href="exportUrl"
                    class="inline-flex h-8 items-center justify-center rounded border border-gray-300 bg-white px-3.5 text-xs font-medium text-gray-700 shadow-xs transition-colors hover:bg-gray-50 whitespace-nowrap"
                    title="Unduh file Excel rekap temuan sesuai filter aktif"
                >
                    {{ exportButtonLabel }}
                </a>
                <button
                    v-if="audits.length > 0"
                    type="button"
                    @click="showCreateFindingModal = true"
                    class="inline-flex h-8 items-center justify-center rounded bg-blue-600 px-3.5 text-xs font-medium text-white shadow-xs transition-colors hover:bg-blue-700 whitespace-nowrap cursor-pointer"
                >
                    + Tambah Finding
                </button>
            </div>
        </div>

        <div
            v-if="categoryScoped && !monitoringCategory"
            class="mb-4 rounded-lg border border-amber-200 bg-amber-50/80 px-4 py-2.5 text-xs text-amber-800"
        >
            Kategori audit akun Anda belum diatur Admin — saat ini menampilkan temuan dari penugasan pribadi. Hubungi Admin untuk menetapkan kategori divisi di menu Users agar semua temuan divisi tampil.
        </div>

        <!-- Filter Bar -->
        <div class="bg-white p-3 sm:p-3.5 rounded-lg border border-gray-200 shadow-2xs mb-4 sm:mb-5 text-xs">
            <div class="flex flex-col lg:flex-row items-stretch lg:items-center gap-2.5">
                <div class="relative flex-1 min-w-0">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari temuan, toko, kategori, atau no. audit..."
                        class="w-full h-8 pl-9 pr-4 py-1.5 text-xs rounded border-gray-300 focus:border-slate-500 focus:ring-slate-500 bg-white"
                    />
                </div>

                <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-2 shrink-0">
                    <SearchableSelect
                        v-model="storeFilter"
                        :options="storeOptions"
                        size="sm"
                        aria-label="Toko"
                        class="w-full sm:w-44"
                    />
                    <SearchableSelect
                        v-model="periodFilter"
                        :options="periodOptions"
                        size="sm"
                        aria-label="Bulan"
                        class="w-full sm:w-36"
                    />
                    <StatusMultiSelect
                        v-model="statusFilter"
                        :options="STATUS_OPTIONS"
                        placeholder="Semua Status"
                        size="sm"
                        class="w-full sm:w-44"
                    />
                    <select
                        v-model="severityFilter"
                        class="w-full sm:w-36 h-8 py-1.5 pl-2.5 pr-7 text-xs rounded border-gray-300 focus:border-slate-500 focus:ring-slate-500 bg-white"
                    >
                        <option value="">Semua Severity</option>
                        <option value="MINOR">Minor</option>
                        <option value="MEDIUM">Medium</option>
                        <option value="MAJOR">Major</option>
                        <option value="CONTINUOUS">Continuous</option>
                        <option value="KESESUAIAN">Kesesuaian</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Clean Dual View (Mobile Cards vs Desktop Table) -->
        <div class="bg-white rounded-lg border border-gray-200 shadow-2xs overflow-hidden">
            <!-- 1. MOBILE CARD VIEW -->
            <div class="block md:hidden divide-y divide-gray-200">
                <div v-if="filteredFindings.length === 0" class="p-8 text-center text-gray-400 text-xs">
                    Tidak ada temuan yang sesuai filter.
                </div>
                <div
                    v-for="f in paginatedFindings"
                    :key="'m-finding-' + f.id"
                    class="p-4 space-y-2.5"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-semibold text-gray-900 text-xs">{{ f.store }}</div>
                            <div class="tabular-nums text-[10px] text-gray-400 mt-0.5">{{ f.audit_number }}</div>
                        </div>
                        <StatusBadge :status="f.status" />
                    </div>

                    <div class="flex items-center flex-wrap gap-1.5">
                        <span class="text-[10px] font-medium text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded border border-slate-200">
                            {{ f.category }}
                        </span>
                        <SeverityBadge :severity="f.severity" />
                        <span
                            v-if="f.has_action_plan"
                            class="inline-block px-2 py-0.5 rounded text-[10px] font-medium bg-emerald-50 text-emerald-700 border border-emerald-200 ml-auto"
                        >
                            Action Plan Ada
                        </span>
                        <span
                            v-else
                            class="inline-block px-2 py-0.5 rounded text-[10px] font-medium bg-amber-50 text-amber-800 border border-amber-200 ml-auto"
                        >
                            Belum Ada Action Plan
                        </span>
                    </div>

                    <div class="text-xs text-gray-800 leading-relaxed line-clamp-2">
                        {{ f.finding }}
                    </div>

                    <div class="flex items-center justify-between text-[11px] text-gray-600 pt-1.5 border-t border-gray-100">
                        <span>Tanggal: <strong class="text-gray-800 font-medium">{{ f.created_at }}</strong></span>
                        <span v-if="f.loss_amount > 0 || f.surplus_amount > 0" class="tabular-nums text-[11px] font-semibold text-slate-700 text-right">
                            <span v-if="f.loss_amount > 0">NBH {{ formatRupiah(f.loss_amount) }}</span>
                            <span v-if="f.loss_amount > 0 && f.surplus_amount > 0" class="text-gray-300"> · </span>
                            <span v-if="f.surplus_amount > 0">NBL {{ formatRupiah(f.surplus_amount) }}</span>
                        </span>
                    </div>

                    <div class="pt-2 flex justify-end border-t border-gray-100">
                        <Link
                            :href="route('auditor.findings.show', f.id)"
                            class="px-3 py-1 rounded bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 font-medium text-xs"
                        >
                            Detail
                        </Link>
                    </div>
                </div>
            </div>

            <!-- 2. DESKTOP TABLE VIEW -->
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-700 uppercase text-[11px] font-semibold tracking-wider border-b border-gray-200">
                        <tr>
                            <th class="px-3.5 py-3 whitespace-nowrap">Audit & Toko</th>
                            <th class="px-3.5 py-3 min-w-[240px]">Uraian Temuan</th>
                            <th class="px-3 py-3 whitespace-nowrap text-center">Severity</th>
                            <th class="px-3 py-3 whitespace-nowrap text-center">Tindak Lanjut</th>
                            <th class="px-2.5 py-2 whitespace-nowrap text-center">
                                <select
                                    v-model="statusFilter"
                                    aria-label="Filter kolom status"
                                    class="h-6 py-0 pl-1.5 pr-6 text-[11px] font-semibold uppercase tracking-wider rounded border transition-colors cursor-pointer focus:outline-none focus:ring-1 focus:ring-blue-500"
                                    :class="
                                        statusFilter
                                            ? 'border-blue-200 bg-blue-50 text-blue-700'
                                            : 'border-transparent bg-transparent text-slate-700 hover:border-gray-300 hover:bg-white'
                                    "
                                >
                                    <option value="">Status</option>
                                    <option value="OPEN">Open</option>
                                    <option value="CLOSED">Closed</option>
                                    <option value="REVIEW">Review</option>
                                </select>
                            </th>
                            <th class="px-3.5 py-3 whitespace-nowrap text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        <tr v-if="filteredFindings.length === 0">
                            <td colspan="6" class="px-4 py-10 text-center text-gray-500">
                                Tidak ada temuan yang sesuai filter.
                            </td>
                        </tr>
                        <tr
                            v-for="f in paginatedFindings"
                            :key="f.id"
                            class="hover:bg-slate-50/70 transition-colors"
                        >
                            <td class="px-3.5 py-3 align-top">
                                <div class="tabular-nums font-semibold text-slate-800 whitespace-nowrap">{{ f.audit_number }}</div>
                                <div class="text-xs text-gray-900 font-medium mt-0.5 max-w-[200px] leading-snug">{{ f.store }}</div>
                                <div class="text-[11px] text-gray-400 mt-0.5">{{ f.created_at }}</div>
                            </td>

                            <td class="px-3.5 py-3 align-top">
                                <div class="text-[11px] font-medium text-slate-500 mb-0.5">
                                    {{ f.category }}
                                </div>
                                <div class="text-gray-900 leading-relaxed font-normal line-clamp-3">{{ f.finding }}</div>
                                <div v-if="f.loss_amount > 0 || f.surplus_amount > 0" class="text-[11px] text-slate-600 tabular-nums mt-1 font-medium">
                                    <span v-if="f.loss_amount > 0">NBH: {{ formatRupiah(f.loss_amount) }}</span>
                                    <span v-if="f.loss_amount > 0 && f.surplus_amount > 0" class="text-gray-300"> · </span>
                                    <span v-if="f.surplus_amount > 0">NBL: {{ formatRupiah(f.surplus_amount) }}</span>
                                </div>
                            </td>

                            <td class="px-3 py-3 align-top whitespace-nowrap text-center">
                                <SeverityBadge :severity="f.severity" />
                            </td>

                            <td class="px-3 py-3 align-top whitespace-nowrap text-center">
                                <div v-if="f.has_action_plan" class="inline-flex flex-col items-center">
                                    <span class="inline-block px-2 py-0.5 rounded text-[11px] font-medium bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        Terisi
                                    </span>
                                    <span v-if="f.action_plan_due" class="text-[10px] text-gray-500 mt-1 tabular-nums">
                                        Due: {{ f.action_plan_due }}
                                    </span>
                                </div>
                                <span
                                    v-else
                                    class="inline-block px-2 py-0.5 rounded text-[11px] font-medium bg-amber-50 text-amber-800 border border-amber-200"
                                >
                                    Belum Diisi
                                </span>
                            </td>

                            <td class="px-2.5 py-3 align-top whitespace-nowrap text-center">
                                <StatusBadge :status="f.status" />
                            </td>

                            <td class="px-3.5 py-3 align-top whitespace-nowrap text-right">
                                <Link
                                    :href="route('auditor.findings.show', f.id)"
                                    class="text-slate-600 hover:text-slate-900 font-medium hover:underline text-xs"
                                >
                                    Detail
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Footer -->
            <Pagination
                :current-page="currentPage"
                :per-page="10"
                :total-items="filteredFindings.length"
                @update:current-page="currentPage = $event"
            />
        </div>

        <!-- Modal Pilih Surat Tugas Audit untuk Input Finding Baru -->
        <div
            v-if="showCreateFindingModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
            @click.self="showCreateFindingModal = false"
        >
            <div class="w-full max-w-md rounded-lg bg-white border border-gray-200 shadow-xl overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between bg-slate-50">
                    <h3 class="text-sm font-semibold text-gray-900">Pilih Surat Tugas Audit</h3>
                    <button
                        type="button"
                        @click="showCreateFindingModal = false"
                        class="text-gray-400 hover:text-gray-600 cursor-pointer"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="p-5 space-y-4 text-xs">
                    <p class="text-gray-600 leading-relaxed">
                        Pilih audit penugasan Anda yang akan ditambahkan temuan baru.
                    </p>

                    <div>
                        <label class="block text-gray-700 font-semibold mb-1.5">Surat Tugas Audit</label>
                        <SearchableSelect
                            v-model="selectedAuditId"
                            :options="auditOptions"
                            placeholder="Cari atau pilih nomor surat tugas / toko..."
                        />
                    </div>
                </div>

                <div class="px-5 py-3 bg-gray-50 border-t border-gray-200 flex items-center justify-end gap-2">
                    <button
                        type="button"
                        @click="showCreateFindingModal = false"
                        class="px-3 py-1.5 text-xs font-medium text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50 cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="goToCreateFinding"
                        :disabled="!selectedAuditId"
                        class="px-3.5 py-1.5 text-xs font-medium text-white bg-blue-600 rounded hover:bg-blue-700 disabled:opacity-50 cursor-pointer"
                    >
                        Lanjut Input Finding
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
