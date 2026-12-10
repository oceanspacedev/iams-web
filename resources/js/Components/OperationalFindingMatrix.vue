<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import { formatRupiah } from '@/Utils/currency';

const props = defineProps({
    audit: {
        type: Object,
        required: true,
    },
    categories: {
        type: Array,
        default: () => [],
    },
    sops: {
        type: Array,
        default: () => [],
    },
    findingTemplates: {
        type: Array,
        default: () => [],
    },
    defaultTemplateKey: {
        type: String,
        default: null,
    },
    existingFindings: {
        type: Array,
        default: () => [],
    },
    currentPrefix: {
        type: String,
        default: 'auditor.',
    },
});

const activeTemplateKey = ref(
    props.defaultTemplateKey || props.findingTemplates[0]?.key || 'retail_csn'
);
const categoryId = ref(
    props.audit.category_id || (props.categories.length > 0 ? props.categories[0].id : '')
);

const buildRowFromTopic = (topic, index, isCustom = false, existing = null) => {
    if (existing) {
        return {
            uid: `row-${index}-${topic}-${existing.id}`,
            existing_finding_id: existing.id,
            is_severity_locked: Boolean(existing.is_severity_locked),
            isCustom,
            included: true,
            userSetStatus: true,
            finding_topic: existing.finding_topic || topic,
            status: existing.status === 'CLOSED' ? 'CLOSED' : 'OPEN',
            severity: existing.severity || 'MINOR',
            loss_amount: Number(existing.loss_amount || 0) > 0 ? String(Number(existing.loss_amount)) : '',
            surplus_amount: Number(existing.surplus_amount || 0) > 0 ? String(Number(existing.surplus_amount)) : '',
            finding: existing.finding || '',
            recommendation: existing.recommendation || '',
            auditor_opinion: existing.auditor_opinion || '',
            sop_id: existing.sop_id ? String(existing.sop_id) : '',
            showExtras: Boolean(existing.auditor_opinion || existing.sop_id),
        };
    }

    return {
        uid: `row-${index}-${topic}`,
        existing_finding_id: null,
        is_severity_locked: false,
        isCustom,
        included: false,
        userSetStatus: false,
        finding_topic: topic,
        status: 'OPEN',
        severity: 'MINOR',
        loss_amount: '',
        surplus_amount: '',
        finding: '',
        recommendation: '',
        auditor_opinion: '',
        sop_id: '',
        showExtras: false,
    };
};

const buildTemplateRows = (templateKey) => {
    const template = props.findingTemplates.find((t) => t.key === templateKey) || props.findingTemplates[0];
    if (!template) return [];

    const existingPool = [...props.existingFindings];
    const rows = template.items.map((itemLabel, idx) => {
        const matchIdx = existingPool.findIndex(
            (e) => (e.finding_topic || '').trim().toLowerCase() === itemLabel.trim().toLowerCase()
        );
        const matched = matchIdx !== -1 ? existingPool.splice(matchIdx, 1)[0] : null;
        return buildRowFromTopic(itemLabel, idx, false, matched);
    });

    // Append any pre-existing custom findings on this audit not part of preset list
    existingPool.forEach((extra, idx) => {
        rows.push(buildRowFromTopic(extra.finding_topic || 'Temuan Lainnya', rows.length + idx, true, extra));
    });

    return rows;
};

const rows = ref(buildTemplateRows(activeTemplateKey.value));

const selectTemplate = (key) => {
    activeTemplateKey.value = key;
    rows.value = buildTemplateRows(key);
};

const activeTemplate = computed(() =>
    props.findingTemplates.find((t) => t.key === activeTemplateKey.value) || props.findingTemplates[0]
);

const selectStatus = (row, status) => {
    row.included = true;
    row.userSetStatus = true;
    row.status = status;
};

const selectSeverity = (row, severity) => {
    if (row.is_severity_locked) return;
    const wasIncluded = row.included;
    row.included = true;
    row.severity = severity;

    if (!row.userSetStatus && !wasIncluded) {
        row.status = severity === 'KESESUAIAN' ? 'CLOSED' : 'OPEN';
    } else if (!row.userSetStatus && severity === 'KESESUAIAN') {
        row.status = 'CLOSED';
    }
};

const onAmountInput = (row) => {
    if ((Number(row.loss_amount || 0) > 0 || Number(row.surplus_amount || 0) > 0) && !row.included) {
        row.included = true;
    }
};

const checkAllKesesuaian = () => {
    rows.value.forEach((row) => {
        if (row.existing_finding_id || row.is_severity_locked) return;
        if (!row.included) {
            row.included = true;
            row.severity = 'KESESUAIAN';
            row.status = 'CLOSED';
            row.userSetStatus = false;
        }
    });
};

const resetMatrix = () => {
    rows.value = buildTemplateRows(activeTemplateKey.value);
};

const addCustomRow = () => {
    const newRow = buildRowFromTopic('', rows.value.length, true, null);
    newRow.included = true;
    rows.value.push(newRow);
};

const removeCustomRow = (idx) => {
    rows.value.splice(idx, 1);
};

const includedRows = computed(() => rows.value.filter((r) => r.included));

const summary = computed(() => {
    let totalNbh = 0;
    let totalNbl = 0;
    let openCount = 0;
    let closedCount = 0;
    let minorCount = 0;
    let mediumCount = 0;
    let majorCount = 0;
    let continuousCount = 0;
    let kesesuaianCount = 0;

    for (const r of includedRows.value) {
        totalNbh += Number(r.loss_amount || 0) || 0;
        totalNbl += Number(r.surplus_amount || 0) || 0;
        if (r.status === 'CLOSED') closedCount++;
        else openCount++;

        switch (r.severity) {
            case 'MINOR':
                minorCount++;
                break;
            case 'MEDIUM':
                mediumCount++;
                break;
            case 'MAJOR':
                majorCount++;
                break;
            case 'CONTINUOUS':
                continuousCount++;
                break;
            case 'KESESUAIAN':
                kesesuaianCount++;
                break;
        }
    }

    return {
        totalNbh,
        totalNbl,
        openCount,
        closedCount,
        minorCount,
        mediumCount,
        majorCount,
        continuousCount,
        kesesuaianCount,
    };
});

const batchForm = useForm({
    category_id: categoryId.value,
    rows: [],
});

watch(categoryId, (val) => {
    batchForm.category_id = val;
});

const clientError = ref('');

const submitBatch = () => {
    clientError.value = '';
    const selected = includedRows.value.filter((r) => r.finding_topic.trim() !== '');
    if (selected.length === 0) {
        clientError.value = 'Pilih minimal 1 item temuan pada tabel checklist di atas sebelum menyimpan.';
        return;
    }

    batchForm.category_id = categoryId.value;
    batchForm.rows = selected.map((r) => ({
        existing_finding_id: r.existing_finding_id,
        finding_topic: r.finding_topic.trim(),
        status: r.status,
        severity: r.severity,
        loss_amount: r.loss_amount === '' ? 0 : r.loss_amount,
        surplus_amount: r.surplus_amount === '' ? 0 : r.surplus_amount,
        finding: r.finding,
        recommendation: r.recommendation,
        auditor_opinion: r.auditor_opinion,
        sop_id: r.sop_id || null,
    }));

    batchForm.post(route(`${props.currentPrefix}findings.store-batch`, props.audit.id));
};

const severityBadgeClass = (sev) => {
    switch (sev) {
        case 'MINOR':
            return 'bg-emerald-50 text-emerald-800 border-emerald-200';
        case 'MEDIUM':
            return 'bg-amber-50 text-amber-800 border-amber-200';
        case 'MAJOR':
            return 'bg-rose-50 text-rose-700 border-rose-200';
        case 'CONTINUOUS':
            return 'bg-purple-50 text-purple-700 border-purple-200';
        case 'KESESUAIAN':
            return 'bg-sky-50 text-sky-700 border-sky-200';
        default:
            return 'bg-gray-50 text-gray-700 border-gray-200';
    }
};

const severityShortLabel = (sev) => {
    switch (sev) {
        case 'MINOR':
            return 'Minor';
        case 'MEDIUM':
            return 'Medium';
        case 'MAJOR':
            return 'Major';
        case 'CONTINUOUS':
            return 'Continuous';
        case 'KESESUAIAN':
            return 'Kesesuaian';
        default:
            return sev;
    }
};
</script>

<template>
    <div class="space-y-5 text-xs">
        <!-- Template Switcher & Category Controls -->
        <div class="bg-white rounded-lg border border-gray-200 p-4 shadow-2xs space-y-3">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <div>
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 mb-1.5">
                        Pilih Template Checklist Temuan
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            v-for="tpl in findingTemplates"
                            :key="tpl.key"
                            type="button"
                            @click="selectTemplate(tpl.key)"
                            class="px-3 py-1.5 rounded-md border text-xs font-medium transition-all cursor-pointer"
                            :class="
                                activeTemplateKey === tpl.key
                                    ? 'bg-slate-800 text-white border-slate-800 shadow-2xs'
                                    : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'
                            "
                        >
                            {{ tpl.label }}
                            <span class="ml-1 text-[10px] opacity-75">({{ tpl.items.length }})</span>
                        </button>
                    </div>
                    <p v-if="activeTemplate?.subtitle" class="text-[11px] text-gray-500 mt-1.5">
                        {{ activeTemplate.subtitle }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <div class="min-w-[190px]">
                        <select
                            v-model="categoryId"
                            required
                            aria-label="Kategori Audit"
                            class="w-full h-8 py-1 px-2.5 text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 bg-white font-medium"
                        >
                            <option value="" disabled>Pilih Kategori</option>
                            <option v-for="cat in categories" :key="cat.id" :value="cat.id">
                                {{ cat.name }}
                            </option>
                        </select>
                    </div>
                    <button
                        type="button"
                        @click="checkAllKesesuaian"
                        class="h-8 px-3 rounded border border-sky-200 bg-sky-50 text-sky-800 hover:bg-sky-100 font-medium cursor-pointer transition-colors"
                        title="Tandai semua item yang belum dicatat sebagai Closed & Kesesuaian"
                    >
                        Centang Semua Sesuai
                    </button>
                    <button
                        type="button"
                        @click="resetMatrix"
                        class="h-8 px-2.5 rounded border border-gray-300 bg-white text-gray-600 hover:bg-gray-50 font-medium cursor-pointer"
                    >
                        Reset
                    </button>
                </div>
            </div>
        </div>

        <!-- Summary Header Bar (NBH | NBL | Kesesuaian | Breakdown) -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="bg-white rounded-lg border border-gray-200 px-3.5 py-2.5">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-gray-500">NBH (Nilai Barang Hilang)</div>
                <div class="text-sm sm:text-base font-bold tabular-nums mt-0.5" :class="summary.totalNbh > 0 ? 'text-rose-700' : 'text-gray-900'">
                    {{ formatRupiah(summary.totalNbh) }}
                </div>
            </div>
            <div class="bg-white rounded-lg border border-gray-200 px-3.5 py-2.5">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-gray-500">NBL (Nilai Barang Lebih)</div>
                <div class="text-sm sm:text-base font-bold tabular-nums mt-0.5" :class="summary.totalNbl > 0 ? 'text-blue-700' : 'text-gray-900'">
                    {{ formatRupiah(summary.totalNbl) }}
                </div>
            </div>
            <div class="bg-white rounded-lg border border-gray-200 px-3.5 py-2.5">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-gray-500">Kesesuaian (Tidak Ada Temuan)</div>
                <div class="text-sm sm:text-base font-bold text-sky-700 tabular-nums mt-0.5">
                    {{ summary.kesesuaianCount }} Item <span class="text-[11px] font-normal text-gray-500">(Rp 0)</span>
                </div>
            </div>
            <div class="bg-white rounded-lg border border-gray-200 px-3.5 py-2.5">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-gray-500">Rekap Checklist Aktif</div>
                <div class="text-xs font-semibold text-gray-900 mt-1 tabular-nums flex flex-wrap gap-x-2 gap-y-0.5">
                    <span>{{ includedRows.length }}/{{ rows.length }} dipilih</span>
                    <span class="text-rose-700">Open: {{ summary.openCount }}</span>
                    <span class="text-emerald-700">Closed: {{ summary.closedCount }}</span>
                </div>
            </div>
        </div>

        <!-- Validation Error -->
        <div
            v-if="clientError || Object.keys(batchForm.errors).length > 0"
            class="rounded-lg border border-red-200 bg-red-50 px-4 py-2.5 text-xs text-red-700"
        >
            <div v-if="clientError">{{ clientError }}</div>
            <div v-for="(err, key) in batchForm.errors" :key="key">{{ err }}</div>
        </div>

        <!-- Colored Checklist Matrix Table -->
        <div class="bg-white rounded-lg border border-gray-200 shadow-2xs overflow-hidden" style="font-family: Arial, Helvetica, sans-serif;">
            <!-- Mobile Card View (No horizontal table scroll on HP) -->
            <div class="md:hidden divide-y divide-gray-200 text-xs">
                <div
                    v-for="(row, idx) in rows"
                    :key="`m-${row.uid}`"
                    class="p-3.5 space-y-2.5 transition-colors"
                    :class="row.included ? 'bg-white' : 'bg-gray-50/40'"
                >
                    <div class="flex items-start gap-2.5">
                        <input
                            v-model="row.included"
                            type="checkbox"
                            class="mt-0.5 rounded border-gray-300 text-blue-600 focus:ring-blue-500 cursor-pointer shrink-0"
                        />
                        <div class="flex-1 min-w-0">
                            <div v-if="!row.isCustom" class="font-medium text-gray-900 leading-snug">
                                <span class="text-gray-400 tabular-nums mr-1">{{ idx + 1 }}.</span>
                                {{ row.finding_topic }}
                            </div>
                            <div v-else class="flex items-center gap-1.5">
                                <input
                                    v-model="row.finding_topic"
                                    type="text"
                                    placeholder="Nama item temuan..."
                                    class="w-full h-8 px-2 text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                                />
                                <button
                                    v-if="!row.existing_finding_id"
                                    type="button"
                                    @click="removeCustomRow(idx)"
                                    class="text-gray-400 hover:text-red-600 px-1 cursor-pointer"
                                    title="Hapus baris"
                                >
                                    ✕
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-1.5 pl-6">
                        <button
                            type="button"
                            @click="selectStatus(row, 'OPEN')"
                            class="h-8 rounded text-[11px] font-semibold transition-all cursor-pointer border"
                            :class="row.included && row.status === 'OPEN'
                                ? 'bg-red-600 text-white border-red-700'
                                : 'bg-red-50/50 text-red-600 border-red-200'"
                        >
                            Open
                        </button>
                        <button
                            type="button"
                            @click="selectStatus(row, 'CLOSED')"
                            class="h-8 rounded text-[11px] font-semibold transition-all cursor-pointer border"
                            :class="row.included && row.status === 'CLOSED'
                                ? 'bg-emerald-600 text-white border-emerald-700'
                                : 'bg-emerald-50/50 text-emerald-700 border-emerald-200'"
                        >
                            Closed
                        </button>
                    </div>

                    <div class="flex flex-wrap gap-1.5 pl-6">
                        <button
                            v-for="sev in [
                                { key: 'MINOR', label: 'Minor', active: 'bg-emerald-600 text-white border-emerald-600', idle: 'bg-lime-50 text-emerald-800 border-lime-200' },
                                { key: 'MEDIUM', label: 'Medium', active: 'bg-amber-500 text-white border-amber-500', idle: 'bg-amber-50 text-amber-800 border-amber-200' },
                                { key: 'MAJOR', label: 'Major', active: 'bg-rose-600 text-white border-rose-600', idle: 'bg-rose-50 text-rose-800 border-rose-200' },
                                { key: 'CONTINUOUS', label: 'Continuous', active: 'bg-purple-600 text-white border-purple-600', idle: 'bg-purple-50 text-purple-800 border-purple-200' },
                                { key: 'KESESUAIAN', label: 'Kesesuaian', active: 'bg-sky-600 text-white border-sky-600', idle: 'bg-sky-50 text-sky-800 border-sky-200' },
                            ]"
                            :key="sev.key"
                            type="button"
                            :disabled="row.is_severity_locked"
                            @click="selectSeverity(row, sev.key)"
                            class="px-2.5 py-1 rounded text-[11px] font-semibold border transition-all"
                            :class="[
                                row.included && row.severity === sev.key ? sev.active : sev.idle,
                                row.is_severity_locked ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer',
                            ]"
                        >
                            {{ sev.label }}
                        </button>
                    </div>

                    <div class="grid grid-cols-2 gap-2 pl-6">
                        <div>
                            <label class="block text-[10px] text-gray-500 mb-0.5">NBH (Rp)</label>
                            <input
                                v-model="row.loss_amount"
                                @input="onAmountInput(row)"
                                type="number"
                                min="0"
                                step="0.01"
                                placeholder="0"
                                class="w-full h-8 px-2 text-right text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 tabular-nums"
                            />
                        </div>
                        <div>
                            <label class="block text-[10px] text-gray-500 mb-0.5">NBL (Rp)</label>
                            <input
                                v-model="row.surplus_amount"
                                @input="onAmountInput(row)"
                                type="number"
                                min="0"
                                step="0.01"
                                placeholder="0"
                                class="w-full h-8 px-2 text-right text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 tabular-nums"
                            />
                        </div>
                    </div>
                </div>
            </div>

            <!-- Desktop Table View -->
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-gray-200 text-[11px] font-semibold uppercase tracking-wider text-gray-700">
                            <th class="px-2.5 py-2.5 w-9 text-center bg-slate-50">Pilih</th>
                            <th class="px-3 py-2.5 min-w-[190px] bg-slate-50">Item Pemeriksaan / Temuan</th>
                            <th class="px-1.5 py-2.5 w-16 text-center bg-red-600 text-white">Open</th>
                            <th class="px-1.5 py-2.5 w-16 text-center bg-emerald-600 text-white">Closed</th>
                            <th class="px-1.5 py-2.5 w-16 text-center bg-lime-200 text-emerald-950">Minor</th>
                            <th class="px-1.5 py-2.5 w-16 text-center bg-amber-200 text-amber-950">Medium</th>
                            <th class="px-1.5 py-2.5 w-16 text-center bg-rose-200 text-rose-950">Major</th>
                            <th class="px-1.5 py-2.5 w-16 text-center bg-purple-200 text-purple-950" title="Continuous (Dalam Monitoring)">Cont.</th>
                            <th class="px-1.5 py-2.5 w-20 text-center bg-sky-200 text-sky-950" title="Kesesuaian (Tidak Ada Temuan)">Kesesuaian</th>
                            <th class="px-2 py-2.5 w-28 bg-slate-50">NBH (Rp)</th>
                            <th class="px-2 py-2.5 w-28 bg-slate-50">NBL (Rp)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <tr
                            v-for="(row, idx) in rows"
                            :key="row.uid"
                            class="transition-colors"
                            :class="row.included ? 'bg-white' : 'bg-gray-50/40 hover:bg-gray-50/80'"
                        >
                            <!-- Checkbox -->
                            <td class="px-2.5 py-2 text-center">
                                <input
                                    v-model="row.included"
                                    type="checkbox"
                                    class="rounded border-gray-300 text-blue-600 focus:ring-blue-500 cursor-pointer"
                                />
                            </td>

                            <!-- Item Label -->
                            <td class="px-3 py-2">
                                <div v-if="!row.isCustom" class="font-medium text-gray-900 flex items-center gap-1.5">
                                    <span class="text-gray-400 tabular-nums w-4 shrink-0">{{ idx + 1 }}.</span>
                                    <span>{{ row.finding_topic }}</span>
                                    <span
                                        v-if="row.existing_finding_id"
                                        class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 border border-slate-200 text-[10px] font-normal shrink-0"
                                        title="Sudah tersimpan pada audit ini; akan diperbarui saat disimpan"
                                    >
                                        #{{ row.existing_finding_id }}
                                    </span>
                                </div>
                                <div v-else class="flex items-center gap-1.5">
                                    <input
                                        v-model="row.finding_topic"
                                        type="text"
                                        placeholder="Nama item temuan..."
                                        class="w-full h-7 px-2 text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                                    />
                                    <button
                                        v-if="!row.existing_finding_id"
                                        type="button"
                                        @click="removeCustomRow(idx)"
                                        class="text-gray-400 hover:text-red-600 px-1 cursor-pointer"
                                        title="Hapus baris"
                                    >
                                        ✕
                                    </button>
                                </div>
                            </td>

                            <!-- Status: Open (Red Column) -->
                            <td class="p-1 text-center bg-red-50/50 border-l border-red-100">
                                <button
                                    type="button"
                                    @click="selectStatus(row, 'OPEN')"
                                    class="w-full h-7 rounded text-[11px] font-semibold transition-all cursor-pointer flex items-center justify-center"
                                    :class="
                                        row.included && row.status === 'OPEN'
                                            ? 'bg-red-600 text-white shadow-2xs ring-1 ring-red-700'
                                            : 'text-red-400 hover:bg-red-100/70 hover:text-red-700'
                                    "
                                >
                                    {{ row.included && row.status === 'OPEN' ? '✓' : 'Open' }}
                                </button>
                            </td>

                            <!-- Status: Closed (Green Column) -->
                            <td class="p-1 text-center bg-emerald-50/50 border-r border-emerald-100">
                                <button
                                    type="button"
                                    @click="selectStatus(row, 'CLOSED')"
                                    class="w-full h-7 rounded text-[11px] font-semibold transition-all cursor-pointer flex items-center justify-center"
                                    :class="
                                        row.included && row.status === 'CLOSED'
                                            ? 'bg-emerald-600 text-white shadow-2xs ring-1 ring-emerald-700'
                                            : 'text-emerald-500 hover:bg-emerald-100/70 hover:text-emerald-800'
                                    "
                                >
                                    {{ row.included && row.status === 'CLOSED' ? '✓' : 'Closed' }}
                                </button>
                            </td>

                            <!-- Severity: Minor -->
                            <td class="p-1 text-center bg-lime-50/50">
                                <button
                                    type="button"
                                    :disabled="row.is_severity_locked"
                                    @click="selectSeverity(row, 'MINOR')"
                                    class="w-full h-7 rounded text-[11px] font-semibold transition-all flex items-center justify-center"
                                    :class="[
                                        row.included && row.severity === 'MINOR'
                                            ? 'bg-emerald-600 text-white shadow-2xs'
                                            : 'text-emerald-700/60 hover:bg-lime-100 hover:text-emerald-900',
                                        row.is_severity_locked ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer',
                                    ]"
                                >
                                    {{ row.included && row.severity === 'MINOR' ? '✓' : 'Min' }}
                                </button>
                            </td>

                            <!-- Severity: Medium -->
                            <td class="p-1 text-center bg-amber-50/50">
                                <button
                                    type="button"
                                    :disabled="row.is_severity_locked"
                                    @click="selectSeverity(row, 'MEDIUM')"
                                    class="w-full h-7 rounded text-[11px] font-semibold transition-all flex items-center justify-center"
                                    :class="[
                                        row.included && row.severity === 'MEDIUM'
                                            ? 'bg-amber-500 text-white shadow-2xs'
                                            : 'text-amber-700/60 hover:bg-amber-100 hover:text-amber-900',
                                        row.is_severity_locked ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer',
                                    ]"
                                >
                                    {{ row.included && row.severity === 'MEDIUM' ? '✓' : 'Med' }}
                                </button>
                            </td>

                            <!-- Severity: Major -->
                            <td class="p-1 text-center bg-rose-50/50">
                                <button
                                    type="button"
                                    :disabled="row.is_severity_locked"
                                    @click="selectSeverity(row, 'MAJOR')"
                                    class="w-full h-7 rounded text-[11px] font-semibold transition-all flex items-center justify-center"
                                    :class="[
                                        row.included && row.severity === 'MAJOR'
                                            ? 'bg-rose-600 text-white shadow-2xs'
                                            : 'text-rose-700/60 hover:bg-rose-100 hover:text-rose-900',
                                        row.is_severity_locked ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer',
                                    ]"
                                >
                                    {{ row.included && row.severity === 'MAJOR' ? '✓' : 'Maj' }}
                                </button>
                            </td>

                            <!-- Severity: Continuous -->
                            <td class="p-1 text-center bg-purple-50/50">
                                <button
                                    type="button"
                                    :disabled="row.is_severity_locked"
                                    @click="selectSeverity(row, 'CONTINUOUS')"
                                    class="w-full h-7 rounded text-[11px] font-semibold transition-all flex items-center justify-center"
                                    :class="[
                                        row.included && row.severity === 'CONTINUOUS'
                                            ? 'bg-purple-600 text-white shadow-2xs'
                                            : 'text-purple-700/60 hover:bg-purple-100 hover:text-purple-900',
                                        row.is_severity_locked ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer',
                                    ]"
                                >
                                    {{ row.included && row.severity === 'CONTINUOUS' ? '✓' : 'Cont' }}
                                </button>
                            </td>

                            <!-- Severity: Kesesuaian -->
                            <td class="p-1 text-center bg-sky-50/50 border-r border-sky-100">
                                <button
                                    type="button"
                                    :disabled="row.is_severity_locked"
                                    @click="selectSeverity(row, 'KESESUAIAN')"
                                    class="w-full h-7 rounded text-[11px] font-semibold transition-all flex items-center justify-center"
                                    :class="[
                                        row.included && row.severity === 'KESESUAIAN'
                                            ? 'bg-sky-600 text-white shadow-2xs'
                                            : 'text-sky-700/60 hover:bg-sky-100 hover:text-sky-900',
                                        row.is_severity_locked ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer',
                                    ]"
                                >
                                    {{ row.included && row.severity === 'KESESUAIAN' ? '✓' : 'Sesuai' }}
                                </button>
                            </td>

                            <!-- NBH -->
                            <td class="px-1.5 py-1.5">
                                <input
                                    v-model="row.loss_amount"
                                    @input="onAmountInput(row)"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    placeholder="0"
                                    class="w-full h-7 px-2 text-right text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 tabular-nums"
                                />
                            </td>

                            <!-- NBL -->
                            <td class="px-1.5 py-1.5">
                                <input
                                    v-model="row.surplus_amount"
                                    @input="onAmountInput(row)"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    placeholder="0"
                                    class="w-full h-7 px-2 text-right text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 tabular-nums"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="px-3.5 py-2.5 bg-gray-50 border-t border-gray-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <button
                    type="button"
                    @click="addCustomRow"
                    class="inline-flex items-center gap-1 text-xs font-medium text-blue-700 hover:text-blue-900 cursor-pointer"
                >
                    + Tambah Item Temuan Lainnya
                </button>
                <span class="text-[11px] text-gray-500">
                    Tips: Klik kolom Open/Closed atau Severity untuk langsung memilih baris item.
                </span>
            </div>
        </div>

        <!-- Deskripsi (Detail Finding per item terpilih - seperti kolom Deskripsi pada template) -->
        <div class="bg-white rounded-lg border border-gray-200 p-4 sm:p-5 shadow-2xs space-y-4" style="font-family: Arial, Helvetica, sans-serif;">
            <div class="flex items-center justify-between border-b border-gray-100 pb-2.5">
                <div>
                    <h3 class="text-sm font-semibold text-gray-900">Deskripsi (Detail Finding)</h3>
                    <p class="text-[11px] text-gray-500 mt-0.5">
                        Isi detail temuan untuk setiap item yang dicentang di atas. Item <strong>Kesesuaian</strong> boleh dikosongkan dan otomatis tercatat sesuai SOP.
                    </p>
                </div>
                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 border border-slate-200 text-[11px] font-medium tabular-nums">
                    {{ includedRows.length }} Item Aktif
                </span>
            </div>

            <div v-if="includedRows.length === 0" class="py-6 text-center text-gray-400">
                Belum ada item checklist yang dipilih. Centang atau klik Status / Severity pada tabel di atas.
            </div>

            <div v-else class="space-y-3">
                <div
                    v-for="row in includedRows"
                    :key="'desc-' + row.uid"
                    class="rounded-lg border border-gray-200 p-3.5 bg-gray-50/40 space-y-2.5"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center flex-wrap gap-2">
                            <span class="font-semibold text-gray-900 text-xs">
                                {{ row.finding_topic || 'Item Belum Bernama' }}
                            </span>
                            <span
                                class="px-2 py-0.5 rounded text-[10px] font-semibold border"
                                :class="
                                    row.status === 'CLOSED'
                                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                        : 'bg-red-50 text-red-700 border-red-200'
                                "
                            >
                                {{ row.status === 'CLOSED' ? 'Closed' : 'Open' }}
                            </span>
                            <span
                                class="px-2 py-0.5 rounded text-[10px] font-medium border"
                                :class="severityBadgeClass(row.severity)"
                            >
                                {{ severityShortLabel(row.severity) }}
                            </span>
                            <span v-if="Number(row.loss_amount || 0) > 0" class="text-[11px] font-semibold text-rose-700 tabular-nums">
                                NBH {{ formatRupiah(row.loss_amount) }}
                            </span>
                            <span v-if="Number(row.surplus_amount || 0) > 0" class="text-[11px] font-semibold text-blue-700 tabular-nums">
                                NBL {{ formatRupiah(row.surplus_amount) }}
                            </span>
                        </div>

                        <button
                            type="button"
                            @click="row.showExtras = !row.showExtras"
                            class="text-[11px] font-medium text-blue-600 hover:underline cursor-pointer"
                        >
                            {{ row.showExtras ? 'Sembunyikan Rekomendasi & SOP' : '+ Rekomendasi, Opini & SOP' }}
                        </button>
                    </div>

                    <div>
                        <textarea
                            v-model="row.finding"
                            rows="2"
                            :placeholder="
                                row.severity === 'KESESUAIAN'
                                    ? `Sesuai — Tidak ada temuan (${row.finding_topic || 'item'})... (opsional)`
                                    : `Jelaskan detail temuan untuk ${row.finding_topic || 'item ini'}...`
                            "
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 bg-white"
                        ></textarea>
                    </div>

                    <div v-if="row.showExtras || row.severity !== 'KESESUAIAN'" class="grid grid-cols-1 md:grid-cols-3 gap-2.5 pt-1">
                        <div>
                            <label class="block text-[11px] font-medium text-gray-600 mb-1">Rekomendasi Perbaikan</label>
                            <input
                                v-model="row.recommendation"
                                type="text"
                                :placeholder="
                                    row.severity === 'KESESUAIAN'
                                        ? 'Pertahankan pelaksanaan sesuai SOP.'
                                        : 'Langkah perbaikan yang disarankan...'
                                "
                                class="w-full h-8 px-2.5 text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 bg-white"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-gray-600 mb-1">Opini Auditor (Opsional)</label>
                            <input
                                v-model="row.auditor_opinion"
                                type="text"
                                placeholder="Analisis penyebab / opini..."
                                class="w-full h-8 px-2.5 text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 bg-white"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-gray-600 mb-1">SOP / SE Terkait (Opsional)</label>
                            <select
                                v-model="row.sop_id"
                                class="w-full h-8 px-2.5 text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 bg-white"
                            >
                                <option value="">Pilih SOP/SE (Opsional)</option>
                                <option v-for="sop in sops" :key="sop.id" :value="String(sop.id)">
                                    {{ sop.code }} - {{ sop.title }}
                                </option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bottom Submit Bar -->
        <div class="bg-white rounded-lg border border-gray-200 px-5 py-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shadow-2xs">
            <div class="text-xs text-gray-600">
                <strong>{{ includedRows.length }}</strong> item siap direkam ke audit &amp; laporan dashboard/Excel.
            </div>
            <div class="flex items-center justify-end gap-2.5">
                <Link
                    :href="route(`${currentPrefix}audits.show`, audit.id)"
                    class="px-4 py-2 text-xs font-medium rounded border border-gray-300 text-gray-700 bg-white hover:bg-gray-50 transition-colors"
                >
                    Batal
                </Link>
                <button
                    type="button"
                    @click="submitBatch"
                    :disabled="batchForm.processing || includedRows.length === 0"
                    class="px-5 py-2 text-xs font-semibold rounded bg-blue-600 text-white hover:bg-blue-700 transition-colors shadow-xs disabled:opacity-50 cursor-pointer"
                >
                    {{ batchForm.processing ? 'Menyimpan Checklist...' : `Simpan ${includedRows.length} Item Temuan` }}
                </button>
            </div>
        </div>
    </div>
</template>
