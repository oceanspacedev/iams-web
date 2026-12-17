<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import SearchableSelect from '@/Components/SearchableSelect.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import StatusMultiSelect from '@/Components/StatusMultiSelect.vue';
import { formatRupiah } from '@/Utils/currency';
import SeverityBadge from '@/Components/SeverityBadge.vue';
import Pagination from '@/Components/Pagination.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';

const props = defineProps({
    findings: {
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
});

const searchQuery = ref('');
const statusFilter = ref('');
const severityFilter = ref('');
const categoryFilter = ref('');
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
    if (categoryFilter.value) params.category = categoryFilter.value;
    if (searchQuery.value.trim()) params.search = searchQuery.value.trim();
    return route('admin.findings.export', params);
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
    if (st === 'REVIEW') return f.status === 'WAITING_VERIFICATION' || (!f.is_severity_locked && f.status !== 'CLOSED');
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
            (f.audit_number && f.audit_number.toLowerCase().includes(query));

        const matchesStatus = !selectedStatuses.length
            ? true
            : selectedStatuses.some((st) => matchesSingleStatus(f, st));
        const matchesSeverity = !severityFilter.value || f.severity === severityFilter.value;
        const matchesCategory = !categoryFilter.value || f.category === categoryFilter.value;
        const matchesStore = !storeFilter.value || String(f.store_id) === storeFilter.value;
        const matchesPeriod = !periodFilter.value || f.period === periodFilter.value;

        return matchesSearch && matchesStatus && matchesSeverity && matchesCategory && matchesStore && matchesPeriod;
    });
});

// Reset pagination when filter changes
watch([searchQuery, statusFilter, severityFilter, categoryFilter, storeFilter, periodFilter], () => {
    currentPage.value = 1;
});

const paginatedFindings = computed(() => {
    const start = (currentPage.value - 1) * 10;
    return filteredFindings.value.slice(start, start + 10);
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

const deleteFinding = (finding) => {
    openConfirm({
        title: 'Hapus Temuan Audit (Finding)',
        message: `Apakah Anda yakin ingin menghapus temuan "${finding.finding.substring(0, 50)}..."?`,
        confirmText: 'Ya, Hapus Temuan',
        type: 'danger',
        action: () => router.delete(route('admin.findings.destroy', finding.id)),
    });
};

const storeOptions = computed(() => [
    { value: '', label: 'Semua Toko' },
    ...props.stores.map((s) => ({ value: String(s.id), label: s.name, hint: s.code })),
]);
const periodOptions = computed(() => [{ value: '', label: 'Semua Bulan' }, ...props.periods]);
</script>

<template>
    <AppLayout title="Semua Temuan (Findings)">
        <Head title="Daftar Temuan — Admin" />

        <!-- Header -->
        <div class="mb-4 sm:mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 sm:gap-4">
            <div>
                <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">Daftar Seluruh Temuan Audit (Findings)</h1>
                <p class="text-xs text-gray-500 mt-1">Monitoring dan pengawasan temuan audit dari seluruh unit cabang toko retail ({{ filteredFindings.length }} Temuan terdaftar)</p>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <a
                    :href="exportUrl"
                    class="inline-flex h-8 items-center justify-center rounded bg-blue-600 px-3.5 text-xs font-medium text-white shadow-xs transition-colors hover:bg-blue-700 whitespace-nowrap"
                    title="Unduh file Excel rekap temuan sesuai filter aktif"
                >
                    {{ exportButtonLabel }}
                </a>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="bg-white p-3 sm:p-3.5 rounded-lg border border-gray-200 shadow-2xs mb-4 sm:mb-5 text-xs">
            <div class="flex flex-col xl:flex-row items-stretch xl:items-center gap-2.5">
                <div class="relative flex-1 min-w-0">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari temuan, toko, no. audit..."
                        class="w-full h-8 pl-9 pr-4 py-1.5 text-xs rounded border-gray-300 focus:border-slate-500 focus:ring-slate-500 bg-white"
                    />
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2.5 shrink-0">
                    <SearchableSelect
                        v-model="storeFilter"
                        :options="storeOptions"
                        size="sm"
                        aria-label="Toko"
                        class="w-full xl:w-44"
                    />
                    <SearchableSelect
                        v-model="periodFilter"
                        :options="periodOptions"
                        size="sm"
                        aria-label="Bulan"
                        class="w-full xl:w-36"
                    />
                    <select
                        v-model="categoryFilter"
                        class="w-full xl:w-44 h-8 py-1.5 px-3 text-xs rounded border-gray-300 focus:border-slate-500 focus:ring-slate-500 bg-white"
                    >
                        <option value="">Semua Kategori</option>
                        <option v-for="cat in categories" :key="cat.id" :value="cat.name">{{ cat.name }}</option>
                    </select>
                    <select
                        v-model="severityFilter"
                        class="w-full xl:w-36 h-8 py-1.5 px-3 text-xs rounded border-gray-300 focus:border-slate-500 focus:ring-slate-500 bg-white"
                    >
                        <option value="">Semua Severity</option>
                        <option value="MINOR">Minor</option>
                        <option value="MEDIUM">Medium</option>
                        <option value="MAJOR">Major</option>
                        <option value="CONTINUOUS">Continuous</option>
                        <option value="KESESUAIAN">Kesesuaian</option>
                    </select>
                    <StatusMultiSelect
                        v-model="statusFilter"
                        :options="STATUS_OPTIONS"
                        placeholder="Semua Status"
                        size="sm"
                        class="w-full xl:w-44"
                    />
                </div>
            </div>
        </div>

        <!-- Clean Dual View (Mobile Cards vs Desktop Table) -->
        <div class="bg-white rounded-lg border border-gray-200 shadow-2xs overflow-hidden">
            
            <!-- 1. MOBILE CARD VIEW (Visible on mobile screens) -->
            <div class="block md:hidden divide-y divide-gray-200">
                <div v-if="filteredFindings.length === 0" class="p-8 text-center text-gray-400 text-xs">
                    Tidak ada data temuan yang sesuai filter.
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

                    <div class="flex items-center gap-2">
                        <span class="text-[10px] font-medium text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded border border-slate-200">
                            {{ f.category }}
                        </span>
                        <SeverityBadge :severity="f.severity" />
                        <span v-if="f.loss_amount > 0 || f.surplus_amount > 0" class="tabular-nums text-[11px] font-semibold ml-auto text-right">
                            <span v-if="f.loss_amount > 0" class="text-red-700">NBH {{ formatRupiah(f.loss_amount) }}</span>
                            <span v-if="f.loss_amount > 0 && f.surplus_amount > 0" class="text-gray-300"> · </span>
                            <span v-if="f.surplus_amount > 0" class="text-blue-700">NBL {{ formatRupiah(f.surplus_amount) }}</span>
                        </span>
                    </div>

                    <div class="text-xs text-gray-800 leading-relaxed line-clamp-2">
                        {{ f.finding }}
                    </div>

                    <div v-if="f.action_plan" class="p-2 bg-slate-50 rounded border border-gray-100 text-[11px] space-y-1">
                        <div class="text-gray-700 line-clamp-1"><span class="font-medium text-gray-500">Plan:</span> {{ f.action_plan }}</div>
                        <div class="text-[10px] text-gray-400 tabular-nums">PIC: {{ f.pic || '—' }} | Target: {{ f.deadline || '—' }}</div>
                    </div>

                    <div class="pt-2 flex items-center justify-end gap-2 border-t border-gray-100">
                        <Link
                            :href="route('admin.findings.show', f.id)"
                            class="px-2.5 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium text-[11px]"
                        >
                            Detail
                        </Link>
                        <button
                            @click="deleteFinding(f)"
                            class="px-2.5 py-1 rounded bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 font-medium text-[11px]"
                        >
                            Hapus
                        </button>
                    </div>
                </div>
            </div>

            <!-- 2. DESKTOP TABLE VIEW (Visible on tablet & desktop) -->
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-700 uppercase text-[11px] font-semibold tracking-wider border-b border-gray-200">
                        <tr>
                            <th class="px-4 py-3 whitespace-nowrap w-44">No. Audit & Toko</th>
                            <th class="px-4 py-3 min-w-[240px]">Kategori & Temuan</th>
                            <th class="px-4 py-3 whitespace-nowrap text-center w-28">Severity</th>
                            <th class="px-4 py-3 whitespace-nowrap w-32">NBH</th>
                            <th class="px-4 py-3 whitespace-nowrap w-32">NBL</th>
                            <th class="px-4 py-3 min-w-[220px]">Komitmen Tindak Lanjut</th>
                            <th class="px-3 py-2 whitespace-nowrap text-center w-32">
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
                            <th class="px-4 py-3 whitespace-nowrap text-right w-32">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        <tr v-if="filteredFindings.length === 0">
                            <td colspan="8" class="px-4 py-10 text-center text-gray-500">
                                Tidak ada data temuan yang sesuai filter.
                            </td>
                        </tr>
                        <tr
                            v-for="f in paginatedFindings"
                            :key="f.id"
                            class="hover:bg-slate-50/70 transition-colors"
                        >
                            <td class="px-4 py-3 align-top whitespace-nowrap">
                                <Link
                                    :href="route('admin.audits.show', f.audit_id)"
                                    class="tabular-nums font-semibold text-slate-800 hover:text-blue-600 transition-colors"
                                >
                                    {{ f.audit_number }}
                                </Link>
                                <div class="text-xs text-gray-900 font-medium mt-0.5">{{ f.store }}</div>
                            </td>

                            <td class="px-4 py-3 align-top">
                                <div class="text-[11px] font-medium text-slate-500 mb-0.5">
                                    {{ f.category }}
                                </div>
                                <div class="text-gray-900 leading-relaxed font-normal line-clamp-3">{{ f.finding }}</div>
                            </td>

                            <td class="px-4 py-3 align-top whitespace-nowrap text-center">
                                <SeverityBadge :severity="f.severity" />
                            </td>

                            <td class="px-4 py-3 align-top whitespace-nowrap font-medium text-gray-900 tabular-nums text-[11px]">
                                {{ formatRupiah(f.loss_amount) }}
                            </td>

                            <td class="px-4 py-3 align-top whitespace-nowrap font-medium text-gray-900 tabular-nums text-[11px]">
                                {{ formatRupiah(f.surplus_amount) }}
                            </td>

                            <td class="px-4 py-3 align-top">
                                <div v-if="f.action_plan" class="space-y-0.5">
                                    <div class="text-gray-900 text-xs line-clamp-2 font-normal">{{ f.action_plan }}</div>
                                    <div class="text-[11px] text-gray-500 tabular-nums">PIC: {{ f.pic || '—' }} | Target: {{ f.deadline || '—' }}</div>
                                </div>
                                <div v-else class="text-gray-400 font-normal italic text-xs">Belum diisi</div>
                            </td>

                            <td class="px-4 py-3 align-top whitespace-nowrap text-center">
                                <StatusBadge :status="f.status" />
                            </td>

                            <td class="px-4 py-3 align-top whitespace-nowrap text-right">
                                <div class="inline-flex items-center gap-2">
                                    <Link
                                        :href="route('admin.findings.show', f.id)"
                                        class="text-slate-600 hover:text-slate-900 font-medium hover:underline text-xs"
                                    >
                                        Detail
                                    </Link>
                                    <span class="text-slate-300">|</span>
                                    <button
                                        @click="deleteFinding(f)"
                                        class="text-red-600 hover:text-red-800 font-medium hover:underline text-xs"
                                    >
                                        Hapus
                                    </button>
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
                :total-items="filteredFindings.length"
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
