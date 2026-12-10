<script setup>
import { Head, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import BusinessEntityLetterhead from '@/Components/BusinessEntityLetterhead.vue';
import SearchableSelect from '@/Components/SearchableSelect.vue';
import { formatRupiah as formatCurrency } from '@/Utils/currency';

const props = defineProps({
    filters: {
        type: Object,
        required: true,
    },
    options: {
        type: Object,
        required: true,
    },
    compiled: {
        type: Object,
        default: null,
    },
});

const mode = ref(props.filters.mode || 'store_period');
const storeId = ref(props.filters.store_id ? String(props.filters.store_id) : '');
const startDate = ref(props.filters.start_date || '');
const endDate = ref(props.filters.end_date || '');
const auditId = ref(props.filters.audit_id ? String(props.filters.audit_id) : '');
const categoryId = ref(props.filters.category_id ? String(props.filters.category_id) : '');
const status = ref(props.filters.status || '');

const isCompiling = ref(false);
const showCustomize = ref(false);
const showScopeList = ref(false);

const customDocNumber = ref('');
const customConclusion = ref('');
const customAuditorSign = ref('');
const customReviewerSign = ref('');
const customAuditeeSigns = ref([{ role: 'Kepala Toko / Pimpinan Unit', name: '' }]);
const customEntityId = ref(props.filters.business_entity_id ? String(props.filters.business_entity_id) : '');

const addAuditeeSign = (presetRole = 'Kepala Gudang') => {
    customAuditeeSigns.value.push({ role: presetRole, name: '' });
};

const removeAuditeeSign = (idx) => {
    if (customAuditeeSigns.value.length > 1) {
        customAuditeeSigns.value.splice(idx, 1);
    }
};

const allApprovalSignatures = computed(() => {
    const items = [
        { roleLabel: 'Disusun Oleh (Tim Auditor),', name: customAuditorSign.value || '—' },
        { roleLabel: 'Diperiksa Oleh (Koordinator Audit),', name: customReviewerSign.value || '—' },
    ];
    for (const s of customAuditeeSigns.value) {
        const role = (s.role || '').trim() || 'Pimpinan Unit';
        const roleLabel = /^(diketahui|diterima)/i.test(role) ? `${role.replace(/,+$/, '')},` : `Diketahui / Diterima Oleh (${role}),`;
        items.push({ roleLabel, name: (s.name || '').trim() || '—' });
    }
    return items;
});

const hasCompiled = computed(() => Boolean(props.compiled && !props.compiled.empty));

const syncCustomFieldsFromCompiled = (data) => {
    if (!data || data.empty) {
        return;
    }
    customDocNumber.value = data.meta?.document_number || '';
    customConclusion.value = data.default_conclusion || '';
    customAuditorSign.value = data.meta?.auditors_label || '';
    customReviewerSign.value = data.meta?.coordinator_name || '';
    customAuditeeSigns.value = [{
        role: 'Kepala Toko / Pimpinan Unit',
        name: data.meta?.auditee_pic || 'Kepala Toko / Pimpinan Unit',
    }];
    customEntityId.value = data.meta?.entity?.id
        ? String(data.meta.entity.id)
        : (props.filters?.business_entity_id ? String(props.filters.business_entity_id) : '');
};

watch(
    () => props.compiled,
    (val) => {
        syncCustomFieldsFromCompiled(val);
    },
    { immediate: true }
);

watch(
    () => props.filters,
    (f) => {
        if (!f) return;
        mode.value = f.mode || 'store_period';
        storeId.value = f.store_id ? String(f.store_id) : '';
        startDate.value = f.start_date || '';
        endDate.value = f.end_date || '';
        auditId.value = f.audit_id ? String(f.audit_id) : '';
        categoryId.value = f.category_id ? String(f.category_id) : '';
        status.value = f.status || '';
    }
);

const storeOptions = computed(() =>
    (props.options.stores || []).map((s) => ({
        value: String(s.id),
        label: `${s.name} (${s.code})`,
        hint: `${s.audits_count} audit • ${s.findings_count} temuan`,
    }))
);

const auditOptions = computed(() =>
    (props.options.audits || []).map((a) => ({
        value: String(a.id),
        label: `${a.audit_number} — ${a.store_name}`,
        hint: `${a.audit_date_label} • ${a.category_name} • ${a.findings_count} temuan`,
    }))
);

const selectedStore = computed(() =>
    (props.options.stores || []).find((s) => String(s.id) === String(storeId.value)) || null
);

const availableDates = computed(() => selectedStore.value?.audit_dates || []);

const endDateOptions = computed(() => {
    if (!startDate.value) return availableDates.value;
    return availableDates.value.filter((d) => d >= startDate.value);
});

const handleStoreChange = (val) => {
    storeId.value = String(val || '');
    const store = (props.options.stores || []).find((s) => String(s.id) === storeId.value);
    if (store && store.audit_dates?.length) {
        startDate.value = store.audit_dates[0];
        endDate.value = store.audit_dates[store.audit_dates.length - 1];
    } else {
        startDate.value = '';
        endDate.value = '';
    }
};

watch(startDate, (newStart) => {
    if (newStart && endDate.value && endDate.value < newStart) {
        endDate.value = availableDates.value[availableDates.value.length - 1] || newStart;
    }
});

const canCompile = computed(() => {
    if (mode.value === 'audit') {
        return Boolean(auditId.value);
    }
    return Boolean(storeId.value);
});

const buildQueryParams = () => {
    const params = {
        mode: mode.value,
        compile: 1,
    };

    if (mode.value === 'audit') {
        if (auditId.value) params.audit_id = auditId.value;
    } else {
        if (storeId.value) params.store_id = storeId.value;
        if (startDate.value) params.start_date = startDate.value;
        if (endDate.value) params.end_date = endDate.value;
        if (categoryId.value) params.category_id = categoryId.value;
    }

    if (status.value) {
        params.status = status.value;
    }

    return params;
};

const compileLhp = () => {
    if (!canCompile.value) return;

    isCompiling.value = true;
    router.get(route('lhp.index'), buildQueryParams(), {
        preserveState: true,
        preserveScroll: true,
        onFinish: () => {
            isCompiling.value = false;
        },
    });
};

const quickOpenAudit = (audit) => {
    mode.value = 'audit';
    auditId.value = String(audit.id);
    status.value = '';
    isCompiling.value = true;
    router.get(
        route('lhp.index'),
        { mode: 'audit', audit_id: audit.id, compile: 1 },
        {
            preserveState: true,
            preserveScroll: false,
            onFinish: () => {
                isCompiling.value = false;
            },
        }
    );
};

const resetFilters = () => {
    router.get(route('lhp.index'), {}, { preserveState: false });
};

const entityOptions = computed(() => {
    const matchedIds = new Set((props.compiled?.meta?.matched_entities || []).map((e) => Number(e.id)));
    const all = props.options.entities || [];
    const matchedList = all.filter((e) => matchedIds.has(Number(e.id)));
    const otherList = all.filter((e) => !matchedIds.has(Number(e.id)));

    return [...matchedList, ...otherList].map((e) => ({
        value: String(e.id),
        label: e.legal_name || e.name,
        hint: matchedIds.has(Number(e.id)) ? `${e.letter_code} • Badan usaha unit` : e.letter_code,
    }));
});

const selectedKopEntity = computed(() => {
    const chosen = (props.options.entities || []).find((e) => String(e.id) === String(customEntityId.value));
    if (chosen) {
        return chosen;
    }

    if (props.compiled?.meta?.entity) {
        return props.compiled.meta.entity;
    }

    return {
        legal_name: 'INTERNAL AUDIT MANAGEMENT SYSTEM',
        address: props.compiled?.meta?.store?.business_entity && props.compiled.meta.store.business_entity !== '—'
            ? `Badan Usaha: ${props.compiled.meta.store.business_entity}`
            : '',
        phone: '',
        logo_url: null,
    };
});

const buildExportUrl = (routeName) => {
    if (!hasCompiled.value) return '#';
    const validSigns = customAuditeeSigns.value
        .map((s) => ({ role: (s.role || '').trim(), name: (s.name || '').trim() }))
        .filter((s) => s.role !== '' || s.name !== '');

    return route(routeName, {
        ...buildQueryParams(),
        business_entity_id: customEntityId.value || undefined,
        document_number: customDocNumber.value,
        conclusion: customConclusion.value,
        auditor_sign: customAuditorSign.value,
        reviewer_sign: customReviewerSign.value,
        auditee_sign: validSigns[0]?.name || '',
        auditee_signs: validSigns.length ? JSON.stringify(validSigns) : undefined,
    });
};

const exportExcelUrl = computed(() => buildExportUrl('lhp.export-excel'));
const exportPdfUrl = computed(() => buildExportUrl('lhp.export-pdf'));

const resetCustomConclusion = () => {
    if (props.compiled?.default_conclusion) {
        customConclusion.value = props.compiled.default_conclusion;
    }
};

const formatDateShort = (isoDate) => {
    if (!isoDate) return '—';
    const parts = isoDate.split('-');
    if (parts.length !== 3) return isoDate;
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    const m = parseInt(parts[1], 10) - 1;
    return `${parts[2]} ${months[m] || parts[1]} ${parts[0]}`;
};

const itemMetaNotes = (item) => {
    const parts = [];
    if (item.sop_code) parts.push(`SOP: ${item.sop_code}`);
    if (item.loss_amount > 0) parts.push(`NBH: ${formatCurrency(item.loss_amount)}`);
    if (item.surplus_amount > 0) parts.push(`NBL: ${formatCurrency(item.surplus_amount)}`);
    return parts.join('  •  ');
};

const auditStatusText = (val) => {
    const map = {
        PLANNED: 'Planned',
        IN_PROGRESS: 'In Progress',
        COMPLETED: 'Completed',
    };
    return map[val] || val || '—';
};

const storeTypeLabel = (type) => {
    const map = {
        toko: 'Toko Retail',
        gudang: 'Gudang',
        head_office: 'Head Office',
        gudang_salles: 'Gudang Sales',
        instansi: 'Instansi',
        afiliasi: 'Afiliasi',
        lainnya: 'Lainnya',
        hub: 'Hub',
    };
    return map[type] || (type || 'Unit');
};
</script>

<template>
    <Head title="Laporan Hasil Pemeriksaan (LHP)" />

    <AppLayout title="Laporan Hasil Pemeriksaan (LHP)">
        <div class="space-y-5">
            <!-- Top Page Header & Action Buttons -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 print:hidden">
                <div>
                    <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">
                        Laporan Hasil Pemeriksaan (LHP)
                    </h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Kompilasi laporan resmi per toko &amp; periode atau per nomor surat tugas.
                    </p>
                </div>

                <div v-if="hasCompiled" class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        @click="showCustomize = !showCustomize"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 transition-colors cursor-pointer"
                    >
                        {{ showCustomize ? 'Tutup Pengaturan TTD' : 'Atur Kop & TTD' }}
                    </button>

                    <a
                        :href="exportExcelUrl"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-800 hover:bg-gray-50 transition-colors"
                    >
                        <svg class="w-3.5 h-3.5 text-gray-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        Download Excel
                    </a>

                    <a
                        :href="exportPdfUrl"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        Download PDF
                    </a>
                </div>
            </div>

            <!-- Filter Bar -->
            <div class="bg-white rounded-lg border border-gray-200 p-4 space-y-3.5 print:hidden">
                <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-gray-100">
                    <div class="inline-flex p-0.5 bg-gray-100 rounded-md">
                        <button
                            type="button"
                            @click="mode = 'store_period'"
                            class="px-3 py-1 text-xs font-medium rounded transition-colors cursor-pointer"
                            :class="mode === 'store_period'
                                ? 'bg-white text-gray-900 shadow-2xs'
                                : 'text-gray-600 hover:text-gray-900'"
                        >
                            Rekap Toko &amp; Periode
                        </button>
                        <button
                            type="button"
                            @click="mode = 'audit'"
                            class="px-3 py-1 text-xs font-medium rounded transition-colors cursor-pointer"
                            :class="mode === 'audit'
                                ? 'bg-white text-gray-900 shadow-2xs'
                                : 'text-gray-600 hover:text-gray-900'"
                        >
                            Per No. Surat Tugas
                        </button>
                    </div>

                    <div class="flex items-center gap-3 text-[11px] text-gray-500">
                        <span>{{ options.stores?.length || 0 }} Toko • {{ options.audits?.length || 0 }} Audit</span>
                        <button
                            v-if="compiled"
                            type="button"
                            @click="resetFilters"
                            class="text-gray-700 hover:text-gray-900 underline cursor-pointer"
                        >
                            Reset
                        </button>
                    </div>
                </div>

                <!-- Mode 1: Store + Period -->
                <div v-if="mode === 'store_period'" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                    <div class="lg:col-span-4">
                        <label class="block text-[11px] font-medium text-gray-600 mb-1">
                            Toko / Gudang
                        </label>
                        <SearchableSelect
                            :model-value="storeId"
                            :options="storeOptions"
                            placeholder="Pilih Toko / Gudang..."
                            search-placeholder="Cari nama atau kode toko..."
                            size="sm"
                            @update:model-value="handleStoreChange"
                        />
                    </div>

                    <div class="lg:col-span-2">
                        <label for="lhp-start-date" class="block text-[11px] font-medium text-gray-600 mb-1">
                            Tanggal Mulai
                        </label>
                        <select
                            id="lhp-start-date"
                            v-model="startDate"
                            :disabled="!availableDates.length"
                            class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500 disabled:bg-gray-50 disabled:text-gray-400"
                        >
                            <option value="">{{ availableDates.length ? 'Semua Awal' : 'Pilih toko dulu' }}</option>
                            <option v-for="d in availableDates" :key="`start-${d}`" :value="d">
                                {{ formatDateShort(d) }}
                            </option>
                        </select>
                    </div>

                    <div class="lg:col-span-2">
                        <label for="lhp-end-date" class="block text-[11px] font-medium text-gray-600 mb-1">
                            Tanggal Akhir
                        </label>
                        <select
                            id="lhp-end-date"
                            v-model="endDate"
                            :disabled="!availableDates.length"
                            class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500 disabled:bg-gray-50 disabled:text-gray-400"
                        >
                            <option value="">{{ availableDates.length ? 'Semua Akhir' : 'Pilih toko dulu' }}</option>
                            <option v-for="d in endDateOptions" :key="`end-${d}`" :value="d">
                                {{ formatDateShort(d) }}
                            </option>
                        </select>
                    </div>

                    <div class="lg:col-span-2">
                        <label for="lhp-category-id" class="block text-[11px] font-medium text-gray-600 mb-1">
                            Divisi / Kategori
                        </label>
                        <select
                            id="lhp-category-id"
                            v-model="categoryId"
                            class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                        >
                            <option value="">Semua Kategori</option>
                            <option v-for="cat in options.categories" :key="cat.id" :value="String(cat.id)">
                                {{ cat.name }}
                            </option>
                        </select>
                    </div>

                    <div class="lg:col-span-2">
                        <label for="lhp-status-store" class="block text-[11px] font-medium text-gray-600 mb-1">
                            Status
                        </label>
                        <select
                            id="lhp-status-store"
                            v-model="status"
                            class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                        >
                            <option value="">Semua</option>
                            <option value="UNCLOSED">Belum Selesai</option>
                            <option value="OPEN">Open</option>
                            <option value="IN_PROGRESS">In Progress</option>
                            <option value="WAITING_VERIFICATION">Waiting Review</option>
                            <option value="CLOSED">Closed</option>
                        </select>
                    </div>
                </div>

                <!-- Mode 2: Single Audit -->
                <div v-else class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                    <div class="sm:col-span-9">
                        <label class="block text-[11px] font-medium text-gray-600 mb-1">
                            No. Surat Tugas Audit
                        </label>
                        <SearchableSelect
                            v-model="auditId"
                            :options="auditOptions"
                            placeholder="Pilih nomor surat tugas..."
                            search-placeholder="Cari nomor audit atau toko..."
                            size="sm"
                        />
                    </div>

                    <div class="sm:col-span-3">
                        <label for="lhp-status-audit" class="block text-[11px] font-medium text-gray-600 mb-1">
                            Status Temuan
                        </label>
                        <select
                            id="lhp-status-audit"
                            v-model="status"
                            class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                        >
                            <option value="">Semua Status</option>
                            <option value="UNCLOSED">Belum Selesai</option>
                            <option value="OPEN">Open</option>
                            <option value="IN_PROGRESS">In Progress</option>
                            <option value="WAITING_VERIFICATION">Waiting Review</option>
                            <option value="CLOSED">Closed</option>
                        </select>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                    <span class="text-[11px] text-gray-500">
                        <template v-if="mode === 'store_period' && selectedStore">
                            {{ availableDates.length }} tanggal audit tersedia untuk {{ selectedStore.name }}.
                        </template>
                        <template v-else-if="mode === 'audit' && auditId">
                            Surat tugas siap dikompilasi ke format LHP.
                        </template>
                        <template v-else>
                            Pilih {{ mode === 'audit' ? 'surat tugas' : 'toko & periode' }} lalu klik Kompilasi LHP.
                        </template>
                    </span>

                    <button
                        type="button"
                        :disabled="!canCompile || isCompiling"
                        @click="compileLhp"
                        class="px-4 py-1.5 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:bg-gray-300 disabled:cursor-not-allowed transition-colors cursor-pointer"
                    >
                        {{ isCompiling ? 'Memuat...' : 'Kompilasi LHP' }}
                    </button>
                </div>
            </div>

            <!-- Inline Customization Drawer -->
            <div
                v-if="hasCompiled && showCustomize"
                class="bg-white rounded-lg border border-gray-200 p-4 space-y-3 print:hidden"
            >
                <div class="flex items-center justify-between border-b border-gray-100 pb-2">
                    <span class="text-xs font-semibold text-gray-900">Pengaturan Kop, Kesimpulan &amp; Penandatangan</span>
                    <button
                        type="button"
                        @click="showCustomize = false"
                        class="text-xs text-gray-500 hover:text-gray-800 cursor-pointer"
                    >
                        Tutup
                    </button>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                    <div class="sm:col-span-2 lg:col-span-1">
                        <label class="block text-[11px] font-medium text-gray-600 mb-1">Kop Surat Badan Usaha</label>
                        <SearchableSelect
                            v-model="customEntityId"
                            :options="entityOptions"
                            placeholder="Pilih Badan Usaha..."
                            search-placeholder="Cari PT / CV / kode surat..."
                            empty-text="Badan usaha tidak ditemukan"
                        />
                        <p v-if="(compiled?.meta?.matched_entities?.length || 0) > 1" class="mt-1 text-[10px] text-gray-500">
                            Unit ini terdaftar pada {{ compiled.meta.matched_entities.length }} badan usaha.
                        </p>
                    </div>
                    <div>
                        <label for="lhp-doc-number" class="block text-[11px] font-medium text-gray-600 mb-1">Nomor LHP</label>
                        <input
                            id="lhp-doc-number"
                            v-model="customDocNumber"
                            type="text"
                            class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                        />
                    </div>
                    <div>
                        <label for="lhp-auditor-sign" class="block text-[11px] font-medium text-gray-600 mb-1">Disusun Oleh (Auditor)</label>
                        <input
                            id="lhp-auditor-sign"
                            v-model="customAuditorSign"
                            type="text"
                            class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                        />
                    </div>
                    <div>
                        <label for="lhp-reviewer-sign" class="block text-[11px] font-medium text-gray-600 mb-1">Diperiksa Oleh (Koordinator)</label>
                        <input
                            id="lhp-reviewer-sign"
                            v-model="customReviewerSign"
                            type="text"
                            class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                        />
                    </div>
                </div>

                <!-- Multi-Signer Pimpinan Unit (Kepala Toko / Kepala Gudang / Kepala Divisi) -->
                <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-3 space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="text-[11px] font-semibold text-gray-800">
                                Penandatangan Pimpinan Unit (Bisa &gt; 1: Kepala Toko / Kepala Gudang / Kepala Divisi)
                            </div>
                            <div class="text-[10px] text-gray-500">
                                Untuk beban NBH banyak, cukup masukkan perwakilan pimpinan unit terkait di sini.
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <button
                                type="button"
                                @click="addAuditeeSign('Kepala Gudang')"
                                class="px-2.5 py-1 text-[11px] font-medium rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                            >
                                + Kepala Gudang
                            </button>
                            <button
                                type="button"
                                @click="addAuditeeSign('Kepala Divisi')"
                                class="px-2.5 py-1 text-[11px] font-medium rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                            >
                                + Kepala Divisi
                            </button>
                            <button
                                type="button"
                                @click="addAuditeeSign('Kepala Toko')"
                                class="px-2.5 py-1 text-[11px] font-medium rounded bg-blue-600 text-white hover:bg-blue-700 cursor-pointer"
                            >
                                + Tambah Pimpinan
                            </button>
                        </div>
                    </div>

                    <datalist id="lhp-pimpinan-roles">
                        <option value="Kepala Toko" />
                        <option value="Kepala Gudang" />
                        <option value="Kepala Divisi" />
                        <option value="Pimpinan Unit" />
                    </datalist>

                    <div class="space-y-2">
                        <div
                            v-for="(signer, idx) in customAuditeeSigns"
                            :key="idx"
                            class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center"
                        >
                            <div class="sm:col-span-5">
                                <input
                                    v-model="signer.role"
                                    type="text"
                                    list="lhp-pimpinan-roles"
                                    placeholder="Jabatan (mis. Kepala Toko / Kepala Gudang)"
                                    class="w-full h-8 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                                />
                            </div>
                            <div class="sm:col-span-6">
                                <input
                                    v-model="signer.name"
                                    type="text"
                                    placeholder="Nama penandatangan..."
                                    class="w-full h-8 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                                />
                            </div>
                            <div class="sm:col-span-1 flex justify-end">
                                <button
                                    v-if="customAuditeeSigns.length > 1"
                                    type="button"
                                    @click="removeAuditeeSign(idx)"
                                    title="Hapus penandatangan"
                                    class="px-2 py-1 text-gray-400 hover:text-red-600 cursor-pointer"
                                >
                                    ✕
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label for="lhp-conclusion" class="block text-[11px] font-medium text-gray-600">Catatan &amp; Kesimpulan Audit</label>
                        <button
                            type="button"
                            @click="resetCustomConclusion"
                            class="text-[11px] text-gray-600 hover:text-gray-900 underline cursor-pointer"
                        >
                            Isi Otomatis
                        </button>
                    </div>
                    <textarea
                        id="lhp-conclusion"
                        v-model="customConclusion"
                        rows="3"
                        class="w-full rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                    ></textarea>
                </div>
            </div>

            <!-- INITIAL STATE: Quick Audit Picker -->
            <div v-if="!compiled" class="bg-white rounded-lg border border-gray-200 overflow-hidden print:hidden">
                <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between">
                    <div>
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-700">Audit Terbaru</h3>
                        <p class="text-[11px] text-gray-500 mt-0.5">Klik "Lihat LHP" untuk membuka pratinjau laporan secara langsung.</p>
                    </div>
                    <span class="text-[11px] text-gray-500">{{ options.recentAudits?.length || 0 }} surat tugas</span>
                </div>

                <div v-if="!options.recentAudits?.length" class="p-8 text-center text-xs text-gray-500">
                    Belum ada data audit tersedia.
                </div>

                <table v-else class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-700 uppercase text-[11px] font-semibold tracking-wider border-b border-gray-200">
                        <tr>
                            <th class="px-5 py-2.5">No. Surat Tugas</th>
                            <th class="px-5 py-2.5">Toko / Unit</th>
                            <th class="px-5 py-2.5">Divisi / Kategori</th>
                            <th class="px-5 py-2.5">Tanggal</th>
                            <th class="px-5 py-2.5 text-center">Temuan</th>
                            <th class="px-5 py-2.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="audit in options.recentAudits" :key="audit.id" class="hover:bg-gray-50/60">
                            <td class="px-5 py-3 font-medium text-gray-900">
                                {{ audit.audit_number }}
                                <span class="block text-[11px] font-normal text-gray-500">{{ auditStatusText(audit.status) }}</span>
                            </td>
                            <td class="px-5 py-3 text-gray-800">
                                {{ audit.store_name }}
                                <span class="text-gray-400">({{ audit.store_code }})</span>
                            </td>
                            <td class="px-5 py-3 text-gray-600">{{ audit.category_name }}</td>
                            <td class="px-5 py-3 text-gray-600 whitespace-nowrap">{{ audit.audit_date_label }}</td>
                            <td class="px-5 py-3 text-center text-gray-700">
                                {{ audit.findings_count }} ({{ audit.closed_count }} closed)
                            </td>
                            <td class="px-5 py-3 text-right">
                                <button
                                    type="button"
                                    @click="quickOpenAudit(audit)"
                                    class="px-3 py-1 rounded border border-gray-300 bg-white text-xs font-medium text-gray-800 hover:bg-blue-600 hover:text-white hover:border-blue-600 transition-colors cursor-pointer"
                                >
                                    Lihat LHP
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- EMPTY MATCH STATE -->
            <div v-else-if="compiled.empty" class="bg-white rounded-lg border border-gray-200 p-8 text-center space-y-2 print:hidden">
                <div class="text-sm font-semibold text-gray-900">Data Audit Tidak Ditemukan</div>
                <p class="text-xs text-gray-500">{{ compiled.reason }}</p>
            </div>

            <!-- ================= CLEAN FORMAL AUDIT REPORT PAPER ================= -->
            <template v-else>
                <div class="bg-white text-gray-900 rounded-lg border border-gray-200 p-6 sm:p-10 space-y-7 print:border-0 print:p-0 print:rounded-none">
                    <!-- Letterhead / Kop Badan Usaha -->
                    <header class="space-y-4">
                        <BusinessEntityLetterhead :entity="selectedKopEntity" />

                        <div class="text-center space-y-1 pt-0.5 pb-3 border-b border-gray-300">
                            <h2 class="text-base sm:text-lg font-bold tracking-tight uppercase text-gray-900">
                                {{ compiled.meta.title }}
                            </h2>
                            <div class="text-xs text-gray-700">
                                Nomor: <span class="font-semibold text-gray-900">{{ customDocNumber }}</span>
                                <span class="mx-2 text-gray-300">|</span>
                                Periode: <span class="font-medium text-gray-900">{{ compiled.meta.period_label }}</span>
                                <span class="mx-2 text-gray-300">|</span>
                                Tanggal Cetak: {{ compiled.meta.generated_at }}
                            </div>
                        </div>

                        <!-- Clean 2-Column Metadata Grid -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-10 gap-y-1.5 text-xs border-b border-gray-200 pb-4">
                            <div class="space-y-1">
                                <div class="flex">
                                    <span class="w-32 shrink-0 text-gray-500">Toko / Unit</span>
                                    <span class="text-gray-400 mr-2">:</span>
                                    <span class="font-semibold text-gray-900">{{ compiled.meta.store.name }} ({{ compiled.meta.store.code }})</span>
                                </div>
                                <div class="flex">
                                    <span class="w-32 shrink-0 text-gray-500">Tipe Unit</span>
                                    <span class="text-gray-400 mr-2">:</span>
                                    <span class="text-gray-800">{{ storeTypeLabel(compiled.meta.store.type) }}</span>
                                </div>
                                <div class="flex">
                                    <span class="w-32 shrink-0 text-gray-500">Area / Regional</span>
                                    <span class="text-gray-400 mr-2">:</span>
                                    <span class="text-gray-800">{{ compiled.meta.store.area }} / {{ compiled.meta.store.regional }}</span>
                                </div>
                                <div class="flex">
                                    <span class="w-32 shrink-0 text-gray-500">Periode Audit</span>
                                    <span class="text-gray-400 mr-2">:</span>
                                    <span class="font-medium text-gray-900">{{ compiled.meta.period_label }}</span>
                                </div>
                            </div>

                            <div class="space-y-1">
                                <div class="flex">
                                    <span class="w-32 shrink-0 text-gray-500">Divisi / Kategori</span>
                                    <span class="text-gray-400 mr-2">:</span>
                                    <span class="font-medium text-gray-900">{{ compiled.meta.categories_label }}</span>
                                </div>
                                <div class="flex">
                                    <span class="w-32 shrink-0 text-gray-500">Jenis Audit</span>
                                    <span class="text-gray-400 mr-2">:</span>
                                    <span class="text-gray-800">{{ compiled.meta.audit_types_label }}</span>
                                </div>
                                <div class="flex">
                                    <span class="w-32 shrink-0 text-gray-500">Tim Auditor</span>
                                    <span class="text-gray-400 mr-2">:</span>
                                    <span class="text-gray-800">{{ compiled.meta.auditors_label }}</span>
                                </div>
                                <div class="flex">
                                    <span class="w-32 shrink-0 text-gray-500">No. Surat Tugas</span>
                                    <span class="text-gray-400 mr-2">:</span>
                                    <span class="text-gray-800">{{ compiled.audits_included.map((a) => a.audit_number).join(', ') }}</span>
                                </div>
                            </div>
                        </div>
                    </header>

                    <!-- SECTION I: RINGKASAN HASIL PEMERIKSAAN -->
                    <section class="space-y-2.5 print:break-inside-avoid">
                        <div class="flex items-center justify-between border-b border-gray-300 pb-1.5">
                            <h2 class="text-xs font-bold uppercase tracking-wider text-gray-900">
                                I. Ringkasan Hasil Pemeriksaan
                            </h2>
                            <button
                                v-if="compiled.audits_included.length > 1"
                                type="button"
                                @click="showScopeList = !showScopeList"
                                class="text-[11px] text-gray-600 hover:text-gray-900 underline print:hidden cursor-pointer"
                            >
                                {{ showScopeList ? 'Sembunyikan Daftar Audit' : `Lihat ${compiled.audits_included.length} Surat Tugas` }}
                            </button>
                        </div>

                        <div v-if="showScopeList && compiled.audits_included.length > 1" class="border border-gray-200 rounded overflow-hidden print:hidden">
                            <table class="w-full text-left text-[11px]">
                                <thead class="bg-gray-50 text-gray-600 uppercase border-b border-gray-200">
                                    <tr>
                                        <th class="px-3 py-2 font-medium">No. Surat Tugas</th>
                                        <th class="px-3 py-2 font-medium">Tanggal</th>
                                        <th class="px-3 py-2 font-medium">Kategori</th>
                                        <th class="px-3 py-2 font-medium">Jenis</th>
                                        <th class="px-3 py-2 font-medium">Auditor</th>
                                        <th class="px-3 py-2 font-medium text-center">Temuan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr v-for="a in compiled.audits_included" :key="a.id">
                                        <td class="px-3 py-1.5 font-medium text-gray-900">{{ a.audit_number }}</td>
                                        <td class="px-3 py-1.5 text-gray-600">{{ a.audit_date }}</td>
                                        <td class="px-3 py-1.5 text-gray-700">{{ a.category_name }}</td>
                                        <td class="px-3 py-1.5 text-gray-600">{{ a.audit_type }}</td>
                                        <td class="px-3 py-1.5 text-gray-700">{{ a.auditors_label }}</td>
                                        <td class="px-3 py-1.5 text-center">{{ a.findings_count }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Monochrome Flat Summary Table -->
                        <div class="grid grid-cols-2 lg:grid-cols-4 border border-gray-200 divide-y sm:divide-y-0 sm:divide-x divide-gray-200 text-xs">
                            <div class="p-3">
                                <div class="text-[11px] text-gray-500">Cakupan Pemeriksaan</div>
                                <div class="text-sm font-semibold text-gray-900 mt-0.5">
                                    {{ compiled.summary.scopes_count }} Ruang Lingkup
                                </div>
                                <div class="text-[11px] text-gray-500 mt-0.5">
                                    {{ compiled.summary.audits_count }} surat tugas audit
                                </div>
                            </div>

                            <div class="p-3">
                                <div class="text-[11px] text-gray-500">Total Temuan &amp; Status</div>
                                <div class="text-sm font-semibold text-gray-900 mt-0.5">
                                    {{ compiled.summary.total_findings }} Temuan ({{ compiled.summary.completion_rate }}% Closed)
                                </div>
                                <div class="text-[11px] text-gray-500 mt-0.5">
                                    Closed: {{ compiled.summary.by_status.closed }} • Open/Progres: {{ compiled.summary.total_findings - compiled.summary.by_status.closed }}
                                </div>
                            </div>

                            <div class="p-3">
                                <div class="text-[11px] text-gray-500">Tingkat Risiko (Severity)</div>
                                <div class="text-xs font-medium text-gray-900 mt-1">
                                    Major: {{ compiled.summary.by_severity.major }} • Medium: {{ compiled.summary.by_severity.medium }}
                                </div>
                                <div class="text-[11px] text-gray-500 mt-0.5">
                                    Minor: {{ compiled.summary.by_severity.minor }} • Continuous: {{ compiled.summary.by_severity.continuous }} • Kesesuaian: {{ compiled.summary.by_severity.kesesuaian ?? 0 }}
                                </div>
                            </div>

                            <div class="p-3">
                                <div class="text-[11px] text-gray-500">Dampak Finansial</div>
                                <div class="text-xs font-medium text-gray-900 mt-1">
                                    NBH: {{ formatCurrency(compiled.summary.total_loss) }}
                                </div>
                                <div class="text-[11px] text-gray-600 mt-0.5">
                                    NBL: {{ formatCurrency(compiled.summary.total_surplus) }}
                                </div>
                            </div>
                        </div>
                    </section>

                    <!-- SECTION II: RINCIAN TEMUAN PEMERIKSAAN (ONE UNIFIED TABLE) -->
                    <section class="space-y-2.5">
                        <div class="flex items-center justify-between border-b border-gray-300 pb-1.5">
                            <h2 class="text-xs font-bold uppercase tracking-wider text-gray-900">
                                II. Rincian Temuan Pemeriksaan
                            </h2>
                            <span class="text-[11px] text-gray-500">
                                {{ compiled.groups.length }} Ruang Lingkup • {{ compiled.summary.total_findings }} Temuan
                            </span>
                        </div>

                        <div v-if="!compiled.groups.length" class="border border-gray-200 p-6 text-center text-xs text-gray-500">
                            Tidak ada temuan tercatat sesuai filter saat ini.
                        </div>

                        <template v-else>
                            <!-- Mobile Stacked Cards (Hidden on Desktop & Print) -->
                            <div class="md:hidden print:hidden space-y-3">
                                <div
                                    v-for="group in compiled.groups"
                                    :key="`m-grp-${group.index}-${group.scope_name}`"
                                    class="border border-gray-300 rounded overflow-hidden"
                                >
                                    <div class="px-3 py-2 bg-gray-100 border-b border-gray-300 flex items-center justify-between gap-2">
                                        <span class="text-[11px] font-bold uppercase tracking-wide text-gray-900">
                                            {{ group.index }}. {{ group.scope_name }}
                                        </span>
                                        <span class="text-[11px] text-gray-500 shrink-0">
                                            {{ group.findings_count }} temuan ({{ group.closed_count }} closed)
                                        </span>
                                    </div>

                                    <div class="divide-y divide-gray-200 bg-white">
                                        <div
                                            v-for="item in group.items"
                                            :key="`m-item-${item.id}`"
                                            class="p-3 space-y-2 text-xs"
                                        >
                                            <div class="flex items-start justify-between gap-2">
                                                <div class="text-[11px] text-gray-500 tabular-nums">
                                                    <span class="font-bold text-gray-900 mr-1">#{{ item.no }}</span>
                                                    {{ item.audit_date_label }}
                                                    <span v-if="compiled.summary.audits_count > 1"> &bull; {{ item.audit_number }}</span>
                                                </div>
                                                <div class="flex items-center gap-1.5 shrink-0 text-[11px]">
                                                    <span :class="item.severity === 'MAJOR' || item.severity === 'CRITICAL' ? 'font-semibold text-gray-900' : 'text-gray-700'">
                                                        {{ item.severity_label }}
                                                    </span>
                                                    <span class="text-gray-300">|</span>
                                                    <span class="font-medium text-gray-800">{{ item.status_label }}</span>
                                                </div>
                                            </div>

                                            <div class="space-y-1">
                                                <div class="text-[10px] font-semibold uppercase tracking-wide text-gray-500">Uraian Temuan</div>
                                                <p class="text-gray-900 leading-relaxed whitespace-pre-line break-words [overflow-wrap:anywhere]">
                                                    {{ item.finding_text }}
                                                </p>
                                                <div v-if="itemMetaNotes(item)" class="text-[11px] text-gray-500">
                                                    {{ itemMetaNotes(item) }}
                                                </div>
                                            </div>

                                            <div class="grid grid-cols-1 gap-1.5 text-[11px] bg-gray-50 p-2 rounded border border-gray-100">
                                                <div>
                                                    <span class="font-semibold text-gray-600">Opini: </span>
                                                    <span class="text-gray-800 whitespace-pre-line break-words">{{ item.auditor_opinion || '—' }}</span>
                                                </div>
                                                <div>
                                                    <span class="font-semibold text-gray-600">Rekomendasi: </span>
                                                    <span class="text-gray-800 whitespace-pre-line break-words">{{ item.recommendation || '—' }}</span>
                                                </div>
                                            </div>

                                            <div class="text-[11px] space-y-0.5 pt-1 border-t border-gray-100">
                                                <div>
                                                    <span class="font-semibold text-gray-600">Tindak Lanjut: </span>
                                                    <span v-if="item.action_plan" class="text-gray-800 whitespace-pre-line break-words">{{ item.action_plan }}</span>
                                                    <span v-else class="italic text-gray-400">Belum diisi</span>
                                                </div>
                                                <div v-if="item.pic || item.deadline_label" class="text-[10px] text-gray-500">
                                                    <span v-if="item.pic">PIC: {{ item.pic }}</span>
                                                    <span v-if="item.pic && item.deadline_label"> • </span>
                                                    <span v-if="item.deadline_label" :class="item.is_overdue ? 'font-semibold text-gray-900' : ''">
                                                        Target: {{ item.deadline_label }}{{ item.is_overdue ? ' (Terlambat)' : '' }}
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Desktop & Print Table -->
                            <div class="hidden md:block print:block overflow-x-auto border border-gray-300">
                                <table class="min-w-[840px] w-full table-fixed text-left border-collapse text-xs">
                                <thead class="bg-gray-100 text-gray-800 border-b border-gray-300 text-[11px] uppercase tracking-wide">
                                    <tr>
                                        <th class="px-3 py-2.5 w-[5%] text-center font-semibold border-r border-gray-200">No</th>
                                        <th class="px-3 py-2.5 w-[10%] text-center font-semibold border-r border-gray-200">Tanggal</th>
                                        <th class="px-3 py-2.5 w-[27%] font-semibold border-r border-gray-200">Uraian Temuan</th>
                                        <th class="px-3 py-2.5 w-[24%] font-semibold border-r border-gray-200">Opini &amp; Rekomendasi</th>
                                        <th class="px-3 py-2.5 w-[8%] text-center font-semibold border-r border-gray-200">Severity</th>
                                        <th class="px-3 py-2.5 w-[18%] font-semibold border-r border-gray-200">Tindak Lanjut</th>
                                        <th class="px-3 py-2.5 w-[8%] text-center font-semibold">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template v-for="group in compiled.groups" :key="`${group.index}-${group.scope_name}`">
                                        <!-- Calm Gray Section Divider Row -->
                                        <tr class="bg-gray-50 border-y border-gray-300">
                                            <td colspan="7" class="px-3 py-2">
                                                <div class="flex items-center justify-between gap-2">
                                                    <span class="text-[11px] font-bold uppercase tracking-wide text-gray-900">
                                                        {{ group.index }}. {{ group.scope_name }}
                                                    </span>
                                                    <span class="text-[11px] text-gray-500">
                                                        {{ group.findings_count }} temuan ({{ group.closed_count }} closed)
                                                    </span>
                                                </div>
                                            </td>
                                        </tr>

                                        <!-- Finding Rows -->
                                        <tr
                                            v-for="item in group.items"
                                            :key="item.id"
                                            class="align-top border-b border-gray-200 last:border-b-0 print:break-inside-avoid"
                                        >
                                            <td class="px-2.5 py-2.5 text-center text-gray-700 font-medium border-r border-gray-200">
                                                {{ item.no }}
                                            </td>

                                            <td class="px-2.5 py-2.5 text-center border-r border-gray-200">
                                                <div class="text-gray-800 whitespace-nowrap">{{ item.audit_date_label }}</div>
                                                <div v-if="compiled.summary.audits_count > 1" class="text-[10px] text-gray-500 mt-0.5 break-words [overflow-wrap:anywhere]">
                                                    {{ item.audit_number }}
                                                </div>
                                            </td>

                                            <td class="px-3 py-2.5 border-r border-gray-200 space-y-1">
                                                <p class="text-gray-900 leading-relaxed whitespace-pre-line break-words [overflow-wrap:anywhere]">
                                                    {{ item.finding_text }}
                                                </p>
                                                <div v-if="itemMetaNotes(item)" class="text-[11px] text-gray-500 pt-0.5">
                                                    {{ itemMetaNotes(item) }}
                                                </div>
                                            </td>

                                            <td class="px-3 py-2.5 border-r border-gray-200 space-y-1.5 text-[11px] leading-relaxed">
                                                <div>
                                                    <span class="font-semibold text-gray-600">Opini:</span>
                                                    <p class="text-gray-800 whitespace-pre-line break-words [overflow-wrap:anywhere]">{{ item.auditor_opinion || '—' }}</p>
                                                </div>
                                                <div>
                                                    <span class="font-semibold text-gray-600">Rekomendasi:</span>
                                                    <p class="text-gray-800 whitespace-pre-line break-words [overflow-wrap:anywhere]">{{ item.recommendation || '—' }}</p>
                                                </div>
                                            </td>

                                            <td class="px-2 py-2.5 text-center border-r border-gray-200 whitespace-nowrap">
                                                <span :class="item.severity === 'MAJOR' || item.severity === 'CRITICAL' ? 'font-semibold text-gray-900' : 'text-gray-700'">
                                                    {{ item.severity_label }}
                                                </span>
                                            </td>

                                            <td class="px-3 py-2.5 border-r border-gray-200 space-y-1 text-[11px] leading-relaxed">
                                                <p v-if="item.action_plan" class="text-gray-800 whitespace-pre-line break-words [overflow-wrap:anywhere]">
                                                    {{ item.action_plan }}
                                                </p>
                                                <p v-else class="italic text-gray-400">Belum diisi</p>
                                                <div v-if="item.pic || item.deadline_label" class="text-[10px] text-gray-500 break-words [overflow-wrap:anywhere]">
                                                    <span v-if="item.pic">PIC: {{ item.pic }}</span>
                                                    <span v-if="item.pic && item.deadline_label"> • </span>
                                                    <span v-if="item.deadline_label" :class="item.is_overdue ? 'font-semibold text-gray-900' : ''">
                                                        Target: {{ item.deadline_label }}{{ item.is_overdue ? ' (Terlambat)' : '' }}
                                                    </span>
                                                </div>
                                            </td>

                                            <td class="px-2 py-2.5 text-center text-gray-800 whitespace-nowrap">
                                                {{ item.status_label }}
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                            </div>
                        </template>
                    </section>

                    <!-- SECTION III: KESIMPULAN AUDIT -->
                    <section class="space-y-2 print:break-inside-avoid">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-gray-900 border-b border-gray-300 pb-1.5">
                            III. Catatan &amp; Kesimpulan Audit
                        </h2>
                        <p class="text-xs text-gray-800 leading-relaxed whitespace-pre-line pl-3 border-l-2 border-gray-300">
                            {{ customConclusion }}
                        </p>
                    </section>

                    <!-- SECTION IV: LEMBAR PENGESAHAN -->
                    <section class="space-y-4 pt-2 print:break-inside-avoid">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-gray-900 border-b border-gray-300 pb-1.5">
                            IV. Lembar Pengesahan
                        </h2>

                        <div
                            class="grid gap-6 text-center text-xs pt-1"
                            :class="allApprovalSignatures.length >= 4 ? 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-4' : 'grid-cols-1 sm:grid-cols-3'"
                        >
                            <div v-for="(sig, idx) in allApprovalSignatures" :key="idx">
                                <div class="text-[11px] text-gray-600">{{ sig.roleLabel }}</div>
                                <div class="h-20"></div>
                                <div class="w-4/5 mx-auto border-b border-gray-400"></div>
                                <div class="font-semibold text-gray-900 mt-1.5">{{ sig.name }}</div>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- Optional Attached Signed LHP/BAP Archive Strip -->
                <div
                    v-if="compiled.signed_documents?.length"
                    class="bg-white rounded-lg border border-gray-200 p-4 space-y-2.5 print:hidden"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-gray-900">Dokumen Bertanda Tangan Terunggah ({{ compiled.signed_documents.length }})</span>
                    </div>
                    <div class="divide-y divide-gray-100 border border-gray-200 rounded">
                        <div
                            v-for="doc in compiled.signed_documents"
                            :key="doc.id"
                            class="px-3.5 py-2.5 flex items-center justify-between gap-3 text-xs"
                        >
                            <div class="min-w-0">
                                <span class="font-semibold text-gray-800 mr-1.5">[{{ doc.document_type }}]</span>
                                <span class="text-gray-900">{{ doc.title }}</span>
                                <span class="text-gray-400 ml-2 text-[11px]">({{ doc.audit_number }} • {{ doc.created_at }})</span>
                            </div>
                            <a
                                v-if="doc.file_url"
                                :href="doc.file_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="shrink-0 text-xs font-medium text-gray-700 hover:text-gray-900 underline"
                            >
                                Buka File
                            </a>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
