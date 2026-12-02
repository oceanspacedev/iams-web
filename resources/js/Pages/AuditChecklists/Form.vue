<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import SearchableSelect from '@/Components/SearchableSelect.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';

const props = defineProps({
    checklist: {
        type: Object,
        default: null,
    },
    initialTemplateId: {
        type: Number,
        default: null,
    },
    templates: {
        type: Array,
        default: () => [],
    },
    stores: {
        type: Array,
        default: () => [],
    },
    audits: {
        type: Array,
        default: () => [],
    },
    auditorSuggestions: {
        type: Array,
        default: () => [],
    },
    defaultAuditor: {
        type: String,
        default: '',
    },
    today: {
        type: String,
        default: '',
    },
});

const isEdit = computed(() => Boolean(props.checklist?.id));

const cloneSections = (sections) =>
    (sections || []).map((sec) => ({
        id: sec.id ?? null,
        title: sec.title || '',
        items: (sec.items || []).map((item) => ({
            id: item.id ?? null,
            label: item.label || '',
            answer: item.answer ?? null,
            note: item.note ?? '',
        })),
    }));

const findTemplate = (id) => props.templates.find((t) => Number(t.id) === Number(id)) || null;

const resolvedInitialTemplate = () => {
    if (props.initialTemplateId) {
        const match = findTemplate(props.initialTemplateId);
        if (match) return match;
    }
    return props.templates[0] || null;
};

const initTpl = isEdit.value ? null : resolvedInitialTemplate();

const form = useForm({
    checklist_template_id: isEdit.value
        ? (props.checklist.checklist_template_id ?? null)
        : (initTpl?.id ?? null),
    template_name: isEdit.value
        ? (props.checklist.template_name || '')
        : (initTpl?.name || ''),
    store_id: isEdit.value ? (props.checklist.store_id ? String(props.checklist.store_id) : '') : '',
    audit_id: isEdit.value ? (props.checklist.audit_id ? String(props.checklist.audit_id) : '') : '',
    check_date: isEdit.value ? (props.checklist.check_date || props.today) : props.today,
    auditor_name: isEdit.value ? (props.checklist.auditor_name || props.defaultAuditor) : props.defaultAuditor,
    auditee_pic: isEdit.value ? (props.checklist.auditee_pic || '') : '',
    general_notes: isEdit.value ? (props.checklist.general_notes || '') : '',
    status: isEdit.value ? (props.checklist.status || 'COMPLETED') : 'COMPLETED',
    responses: isEdit.value
        ? cloneSections(props.checklist.responses)
        : cloneSections(initTpl?.sections || []),
});

const showAuditLink = ref(Boolean(form.audit_id));
const openSections = ref(new Set(form.responses.length ? [0] : []));
const expandedNotes = ref(new Set());

const toggleSection = (idx) => {
    const next = new Set(openSections.value);
    if (next.has(idx)) next.delete(idx);
    else next.add(idx);
    openSections.value = next;
};

const allExpanded = computed(
    () => form.responses.length > 0 && openSections.value.size >= form.responses.length
);

const toggleAllSections = () => {
    openSections.value = allExpanded.value
        ? new Set()
        : new Set(form.responses.map((_, i) => i));
};

const noteKey = (sIdx, iIdx) => `${sIdx}-${iIdx}`;
const isNoteVisible = (sIdx, iIdx, item) =>
    item.answer === 'NOT_VERIFIED' || Boolean(item.note) || expandedNotes.value.has(noteKey(sIdx, iIdx));

const openNote = (sIdx, iIdx) => {
    const next = new Set(expandedNotes.value);
    next.add(noteKey(sIdx, iIdx));
    expandedNotes.value = next;
};

// Dropdown options
const storeOptions = computed(() =>
    props.stores.map((s) => ({
        value: String(s.id),
        label: `${s.name} (${s.code})`,
        hint: s.business_entity || s.type || '',
    }))
);

const auditorOptions = computed(() =>
    (props.auditorSuggestions || []).map((name) => ({
        value: name,
        label: name,
    }))
);

const auditOptions = computed(() => {
    const list = form.store_id
        ? props.audits.filter((a) => String(a.store_id) === String(form.store_id))
        : props.audits;
    const source = list.length ? list : props.audits.slice(0, 40);
    return source.map((a) => ({
        value: String(a.id),
        label: a.label,
    }));
});

// Live statistics
const stats = computed(() => {
    let total = 0;
    let answered = 0;
    let verified = 0;
    let notVerified = 0;
    let na = 0;

    for (const sec of form.responses) {
        for (const item of sec.items || []) {
            total++;
            if (item.answer === 'VERIFIED') {
                answered++;
                verified++;
            } else if (item.answer === 'NOT_VERIFIED') {
                answered++;
                notVerified++;
            } else if (item.answer === 'NA') {
                answered++;
                na++;
            }
        }
    }

    const applicable = verified + notVerified;
    const compliance = applicable > 0 ? Math.round((verified / applicable) * 1000) / 10 : 0;
    const progressPct = total > 0 ? Math.round((answered / total) * 100) : 0;

    return { total, answered, verified, notVerified, na, compliance, progressPct };
});

const sectionStats = (sec) => {
    const items = sec.items || [];
    let answered = 0;
    let notVerified = 0;
    for (const it of items) {
        if (it.answer) answered++;
        if (it.answer === 'NOT_VERIFIED') notVerified++;
    }
    return { total: items.length, answered, notVerified };
};

const sectionStartNumbers = computed(() => {
    const starts = [];
    let cur = 1;
    for (const sec of form.responses) {
        starts.push(cur);
        cur += (sec.items || []).length;
    }
    return starts;
});

// Template switching
const switchConfirm = ref({ show: false, targetTemplate: null });

const applyTemplate = (tpl) => {
    form.checklist_template_id = tpl.id;
    form.template_name = tpl.name;
    form.responses = cloneSections(tpl.sections);
    openSections.value = new Set(form.responses.length ? [0] : []);
    expandedNotes.value = new Set();
};

const selectTemplate = (tpl) => {
    if (isEdit.value || Number(form.checklist_template_id) === Number(tpl.id)) return;
    if (stats.value.answered > 0) {
        switchConfirm.value = { show: true, targetTemplate: tpl };
        return;
    }
    applyTemplate(tpl);
};

const confirmTemplateSwitch = () => {
    if (switchConfirm.value.targetTemplate) {
        applyTemplate(switchConfirm.value.targetTemplate);
    }
    switchConfirm.value = { show: false, targetTemplate: null };
};

const autoMatchHint = ref('');
const handleStoreChange = (val) => {
    form.store_id = String(val || '');
    autoMatchHint.value = '';
    if (isEdit.value || stats.value.answered > 0 || !form.store_id) return;

    const store = props.stores.find((s) => String(s.id) === form.store_id);
    if (!store?.type) return;

    const match = props.templates.find(
        (t) => t.store_type_code && String(t.store_type_code).toLowerCase() === String(store.type).toLowerCase()
    );
    if (match && Number(match.id) !== Number(form.checklist_template_id)) {
        applyTemplate(match);
        autoMatchHint.value = `Template otomatis dipilih: "${match.name}".`;
    }
};

const setAnswer = (item, value) => {
    item.answer = item.answer === value ? null : value;
};

const markSectionAllVerified = (sec) => {
    for (const item of sec.items || []) {
        item.answer = 'VERIFIED';
    }
};

const submitWithStatus = (targetStatus) => {
    form.status = targetStatus;
    if (isEdit.value) {
        form.put(route('audit-checklists.update', props.checklist.id), { preserveScroll: true });
    } else {
        form.post(route('audit-checklists.store'), { preserveScroll: true });
    }
};

const formatPct = (val) =>
    `${Number(val || 0).toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;
</script>

<template>
    <Head :title="isEdit ? `Edit Ceklis ${checklist.checklist_number}` : 'Isi Form Ceklis Audit'" />

    <AppLayout :title="isEdit ? `Edit Ceklis ${checklist.checklist_number}` : 'Isi Form Ceklis Audit'">
        <form @submit.prevent="submitWithStatus('COMPLETED')" class="space-y-4">
            <!-- Top Bar -->
            <div class="flex items-start gap-3">
                <Link
                    :href="isEdit ? route('audit-checklists.show', checklist.id) : route('audit-checklists.index')"
                    class="mt-0.5 inline-flex items-center px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 transition-colors shrink-0"
                >
                    ← Kembali
                </Link>
                <div>
                    <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">
                        {{ isEdit ? `Edit Form Ceklis (${checklist.checklist_number})` : 'Isi Form Ceklis Audit' }}
                    </h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Langkah 1: Lengkapi informasi unit &bull; Langkah 2: Tandai hasil pemeriksaan lalu simpan.
                    </p>
                </div>
            </div>

            <!-- STEP 1: Informasi Pemeriksaan -->
            <div class="bg-white rounded-lg border border-gray-200 p-4 sm:p-5 space-y-4">
                <div class="flex items-center justify-between border-b border-gray-100 pb-2.5">
                    <div class="text-xs font-semibold text-gray-900">1. Informasi Pemeriksaan</div>
                    <button
                        type="button"
                        @click="showAuditLink = !showAuditLink"
                        class="text-[11px] text-blue-600 hover:text-blue-800 font-medium cursor-pointer"
                    >
                        {{ showAuditLink ? 'Sembunyikan tautan audit' : '+ Tautkan Surat Tugas Audit (opsional)' }}
                    </button>
                </div>

                <!-- Template Picker -->
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-gray-700">
                        Template Ceklis <span class="text-red-500">*</span>
                    </label>

                    <div v-if="!isEdit">
                        <div v-if="templates.length" class="flex flex-wrap items-center gap-2">
                            <button
                                v-for="tpl in templates"
                                :key="tpl.id"
                                type="button"
                                @click="selectTemplate(tpl)"
                                class="px-3 py-1.5 rounded-lg text-xs font-medium border transition-colors cursor-pointer"
                                :class="Number(form.checklist_template_id) === Number(tpl.id)
                                    ? 'bg-blue-600 text-white border-blue-600'
                                    : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"
                            >
                                {{ tpl.name }}
                            </button>
                        </div>
                        <div v-else class="text-xs text-gray-500 py-1">
                            Belum ada template ceklis. Tambahkan template terlebih dahulu di menu <strong>Form Ceklis</strong> (Master Data).
                        </div>
                    </div>
                    <div v-else class="text-xs font-semibold text-gray-900 py-0.5">
                        {{ form.template_name }}
                    </div>

                    <p v-if="autoMatchHint" class="text-[11px] text-blue-600">
                        {{ autoMatchHint }}
                    </p>
                </div>

                <!-- Metadata Inputs Grid (Uniform h-9 rounded-lg) -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3.5">
                    <div class="lg:col-span-5">
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Unit / Toko / Gudang / HO <span class="text-red-500">*</span>
                        </label>
                        <SearchableSelect
                            :model-value="form.store_id"
                            :options="storeOptions"
                            placeholder="Cari nama atau kode unit..."
                            search-placeholder="Ketik nama atau kode..."
                            size="form"
                            @update:model-value="handleStoreChange"
                        />
                        <p v-if="form.errors.store_id" class="text-[11px] text-red-600 mt-1">
                            {{ form.errors.store_id }}
                        </p>
                    </div>

                    <div class="lg:col-span-2">
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Tanggal <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="form.check_date"
                            type="date"
                            required
                            class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                        />
                        <p v-if="form.errors.check_date" class="text-[11px] text-red-600 mt-1">
                            {{ form.errors.check_date }}
                        </p>
                    </div>

                    <div class="lg:col-span-3">
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Auditor <span class="text-red-500">*</span>
                        </label>
                        <SearchableSelect
                            v-model="form.auditor_name"
                            :options="auditorOptions"
                            size="form"
                            allow-custom
                            placeholder="Pilih atau ketik nama auditor..."
                            search-placeholder="Cari atau ketik nama auditor..."
                        />
                        <p v-if="form.errors.auditor_name" class="text-[11px] text-red-600 mt-1">
                            {{ form.errors.auditor_name }}
                        </p>
                    </div>

                    <div class="lg:col-span-2">
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            PIC Unit <span class="font-normal text-gray-400">(Opsional)</span>
                        </label>
                        <input
                            v-model="form.auditee_pic"
                            type="text"
                            placeholder="Kepala Toko / PIC"
                            class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                        />
                    </div>
                </div>

                <!-- Optional Audit Link (only shown when toggled) -->
                <div v-if="showAuditLink" class="pt-1 max-w-md">
                    <label class="block text-xs font-medium text-gray-700 mb-1">
                        Tautkan Surat Tugas Audit <span class="font-normal text-gray-400">(Opsional)</span>
                    </label>
                    <SearchableSelect
                        v-model="form.audit_id"
                        :options="auditOptions"
                        size="form"
                        clearable
                        placeholder="Pilih surat tugas audit..."
                        search-placeholder="Cari nomor audit atau toko..."
                    />
                </div>
            </div>

            <!-- STEP 2: Sticky Progress & Action Bar -->
            <div class="sticky top-14 sm:top-16 z-10 bg-white rounded-lg border border-gray-200 shadow-2xs px-4 py-2.5 flex flex-col md:flex-row md:items-center md:justify-between gap-2.5">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs">
                    <div class="flex items-center gap-2">
                        <span class="font-semibold text-gray-900">2. Daftar Ceklis</span>
                        <span class="text-gray-300">|</span>
                        <span class="text-gray-700 tabular-nums">
                            <strong class="text-gray-900">{{ stats.answered }}/{{ stats.total }}</strong> terisi
                        </span>
                        <div class="w-20 h-1.5 bg-gray-200 rounded-full overflow-hidden">
                            <div
                                class="h-full bg-blue-600 transition-all duration-200"
                                :style="{ width: `${stats.progressPct}%` }"
                            ></div>
                        </div>
                    </div>

                    <div class="flex items-center gap-2.5 text-[11px] text-gray-600 tabular-nums">
                        <span>Sesuai: <strong class="text-gray-900">{{ stats.verified }}</strong></span>
                        <span class="text-gray-300">|</span>
                        <span>
                            Tidak:
                            <strong :class="stats.notVerified > 0 ? 'text-red-600' : 'text-gray-900'">{{ stats.notVerified }}</strong>
                        </span>
                        <span class="text-gray-300">|</span>
                        <span>N/A: <strong class="text-gray-900">{{ stats.na }}</strong></span>
                        <span class="text-gray-300">|</span>
                        <span>Kepatuhan: <strong class="text-blue-700">{{ formatPct(stats.compliance) }}</strong></span>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <button
                        v-if="form.responses.length"
                        type="button"
                        @click="toggleAllSections"
                        class="px-2.5 py-1.5 text-xs font-medium rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                    >
                        {{ allExpanded ? 'Tutup Semua' : 'Buka Semua' }}
                    </button>

                    <button
                        type="button"
                        :disabled="form.processing || !form.responses.length"
                        @click="submitWithStatus('DRAFT')"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-800 hover:bg-gray-50 disabled:opacity-50 cursor-pointer"
                    >
                        Simpan Draft
                    </button>

                    <button
                        type="submit"
                        :disabled="form.processing || !form.responses.length"
                        class="px-3.5 py-1.5 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50 cursor-pointer"
                    >
                        {{ form.processing ? 'Menyimpan...' : 'Simpan Selesai' }}
                    </button>
                </div>
            </div>

            <!-- Empty Template Notice -->
            <div
                v-if="!form.responses.length"
                class="bg-white rounded-lg border border-gray-200 p-8 text-center text-xs text-gray-500"
            >
                Belum ada daftar item pemeriksaan. Silakan tambahkan template dan item di menu <strong>Form Ceklis</strong> (Master Data).
            </div>

            <!-- Checklist Sections Accordion -->
            <div v-else class="space-y-3">
                <div
                    v-for="(sec, sIdx) in form.responses"
                    :key="sIdx"
                    class="bg-white rounded-lg border border-gray-200 overflow-hidden"
                >
                    <!-- Accordion Header -->
                    <div
                        role="button"
                        tabindex="0"
                        @click="toggleSection(sIdx)"
                        @keydown.enter.prevent="toggleSection(sIdx)"
                        class="px-4 py-3 bg-slate-50 flex items-center justify-between gap-3 cursor-pointer select-none hover:bg-gray-100/80 transition-colors"
                        :class="openSections.has(sIdx) ? 'border-b border-gray-200' : ''"
                    >
                        <div class="flex items-center gap-2.5 min-w-0">
                            <span class="inline-flex items-center justify-center w-6 h-6 rounded bg-blue-600 text-white text-[11px] font-semibold shrink-0">
                                {{ String.fromCharCode(65 + (sIdx % 26)) }}
                            </span>
                            <div class="text-xs font-semibold text-gray-900 truncate">
                                {{ sec.title }}
                            </div>
                        </div>

                        <div class="flex items-center gap-3 shrink-0 text-[11px]">
                            <span class="text-gray-500 tabular-nums">
                                {{ sectionStats(sec).answered }}/{{ sectionStats(sec).total }} terisi
                            </span>
                            <span
                                v-if="sectionStats(sec).notVerified > 0"
                                class="text-red-600 font-semibold tabular-nums"
                            >
                                {{ sectionStats(sec).notVerified }} tidak sesuai
                            </span>
                            <button
                                v-if="openSections.has(sIdx)"
                                type="button"
                                @click.stop="markSectionAllVerified(sec)"
                                class="hidden sm:inline-block px-2 py-0.5 rounded border border-blue-600 bg-white text-blue-600 hover:bg-blue-600 hover:text-white transition-colors cursor-pointer"
                            >
                                Semua Sesuai
                            </button>
                            <svg
                                class="w-4 h-4 text-gray-500 transition-transform duration-150"
                                :class="openSections.has(sIdx) ? 'rotate-180' : ''"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </div>
                    </div>

                    <!-- Accordion Body (Ultra-clean 1-line rows, note expands on demand or on Tidak) -->
                    <div v-if="openSections.has(sIdx)" class="divide-y divide-gray-100">
                        <div
                            v-for="(item, iIdx) in sec.items"
                            :key="iIdx"
                            class="px-4 py-2.5 space-y-2 transition-colors"
                            :class="item.answer === 'NOT_VERIFIED' ? 'bg-red-50/40' : ''"
                        >
                            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-2">
                                <div class="flex items-start gap-2.5 flex-1 min-w-0">
                                    <span class="w-6 text-right text-xs text-gray-400 tabular-nums shrink-0 pt-0.5">
                                        {{ sectionStartNumbers[sIdx] + iIdx }}.
                                    </span>
                                    <span class="text-xs text-gray-900 leading-relaxed pt-0.5">
                                        {{ item.label }}
                                    </span>
                                </div>

                                <div class="flex items-center gap-1.5 pl-8 lg:pl-0 shrink-0">
                                    <button
                                        type="button"
                                        @click="setAnswer(item, 'VERIFIED')"
                                        class="px-2.5 py-1 rounded text-xs font-medium border transition-colors cursor-pointer"
                                        :class="item.answer === 'VERIFIED'
                                            ? 'bg-blue-600 text-white border-blue-600'
                                            : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"
                                    >
                                        ✓ Sesuai
                                    </button>
                                    <button
                                        type="button"
                                        @click="setAnswer(item, 'NOT_VERIFIED')"
                                        class="px-2.5 py-1 rounded text-xs font-medium border transition-colors cursor-pointer"
                                        :class="item.answer === 'NOT_VERIFIED'
                                            ? 'bg-red-600 text-white border-red-600'
                                            : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"
                                    >
                                        ✗ Tidak
                                    </button>
                                    <button
                                        type="button"
                                        @click="setAnswer(item, 'NA')"
                                        class="px-2.5 py-1 rounded text-xs font-medium border transition-colors cursor-pointer"
                                        :class="item.answer === 'NA'
                                            ? 'bg-gray-200 text-gray-900 border-gray-400'
                                            : 'bg-white text-gray-600 border-gray-300 hover:bg-gray-50'"
                                    >
                                        N/A
                                    </button>
                                    <button
                                        v-if="!isNoteVisible(sIdx, iIdx, item)"
                                        type="button"
                                        @click="openNote(sIdx, iIdx)"
                                        class="px-2 py-1 text-[11px] text-gray-500 hover:text-blue-600 cursor-pointer"
                                        title="Tambah catatan"
                                    >
                                        + Catatan
                                    </button>
                                </div>
                            </div>

                            <!-- Note Input (auto-opens for Tidak Sesuai or on click + Catatan) -->
                            <div v-if="isNoteVisible(sIdx, iIdx, item)" class="pl-8">
                                <input
                                    v-model="item.note"
                                    type="text"
                                    :placeholder="item.answer === 'NOT_VERIFIED' ? 'Jelaskan ketidaksesuaian yang ditemukan...' : 'Tulis catatan (opsional)...'"
                                    class="w-full h-8 text-xs rounded border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                                />
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- General Notes & Bottom Submit Bar -->
            <div class="bg-white rounded-lg border border-gray-200 p-4 sm:p-5 space-y-4">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">
                        Catatan Umum / Kesimpulan <span class="font-normal text-gray-400">(Opsional)</span>
                    </label>
                    <textarea
                        v-model="form.general_notes"
                        rows="2"
                        placeholder="Ringkasan hasil pemeriksaan atau tindak lanjut singkat..."
                        class="w-full text-xs rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                    ></textarea>
                </div>

                <div class="pt-3 border-t border-gray-200 flex flex-wrap items-center justify-between gap-3">
                    <Link
                        :href="isEdit ? route('audit-checklists.show', checklist.id) : route('audit-checklists.index')"
                        class="px-3.5 py-2 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50"
                    >
                        Batal
                    </Link>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            :disabled="form.processing || !form.responses.length"
                            @click="submitWithStatus('DRAFT')"
                            class="px-3.5 py-2 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-800 hover:bg-gray-50 disabled:opacity-50 cursor-pointer"
                        >
                            Simpan Draft
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing || !form.responses.length"
                            class="px-4 py-2 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50 cursor-pointer"
                        >
                            {{ form.processing ? 'Menyimpan...' : 'Simpan Selesai' }}
                        </button>
                    </div>
                </div>
            </div>
        </form>

        <ConfirmModal
            :show="switchConfirm.show"
            title="Ganti Template Ceklis?"
            :message="`Anda sudah mengisi ${stats.answered} item. Mengganti template ke &quot;${switchConfirm.targetTemplate?.name || ''}&quot; akan mereset jawaban saat ini.`"
            confirm-text="Ya, Ganti Template"
            type="danger"
            @confirm="confirmTemplateSwitch"
            @close="switchConfirm.show = false"
        />
    </AppLayout>
</template>
