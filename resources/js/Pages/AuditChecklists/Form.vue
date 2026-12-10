<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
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
    initialStoreId: {
        type: String,
        default: '',
    },
    initialBusinessEntityId: {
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
    businessEntities: {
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
            is_manual: Boolean(item.is_manual),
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

const isEntityTemplate = (tpl) => {
    const name = String(tpl?.name || '').toLowerCase();
    return name.includes('finance') || name.includes('back office');
};

const initTargetType = isEdit.value
    ? (props.checklist.target_type || 'store')
    : (props.initialBusinessEntityId ? 'business_entity' : (props.initialStoreId ? 'store' : (isEntityTemplate(initTpl) ? 'business_entity' : 'store')));

const preselectedStore = !isEdit.value && props.initialStoreId
    ? props.stores.find((s) => String(s.id) === String(props.initialStoreId)) || null
    : null;

const preselectedEntity = !isEdit.value && props.initialBusinessEntityId
    ? props.businessEntities.find((e) => Number(e.id) === Number(props.initialBusinessEntityId)) || null
    : null;

const form = useForm({
    checklist_template_id: isEdit.value
        ? (props.checklist.checklist_template_id ?? null)
        : (initTpl?.id ?? null),
    template_name: isEdit.value
        ? (props.checklist.template_name || '')
        : (initTpl?.name || ''),
    target_type: initTargetType,
    store_id: isEdit.value
        ? (props.checklist.store_id ? String(props.checklist.store_id) : '')
        : (preselectedStore ? String(preselectedStore.id) : ''),
    business_entity: isEdit.value
        ? (props.checklist.business_entity || '')
        : (preselectedEntity ? preselectedEntity.legal_name : (preselectedStore?.business_entity || '')),
    business_entity_id: isEdit.value
        ? (props.checklist.business_entity_id ?? null)
        : (preselectedEntity ? preselectedEntity.id : null),
    audit_id: isEdit.value ? (props.checklist.audit_id ? String(props.checklist.audit_id) : '') : '',
    check_date: isEdit.value ? (props.checklist.check_date || props.today) : props.today,
    audit_mode: isEdit.value ? (props.checklist.audit_mode || '') : '',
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

const templateOptions = computed(() =>
    (props.templates || []).map((t) => ({
        value: String(t.id),
        label: t.name,
        hint: t.description || '',
    }))
);

const storeOptions = computed(() =>
    props.stores.map((s) => ({
        value: String(s.id),
        label: `${s.name} (${s.code})`,
        hint: s.business_entity || s.type || '',
    }))
);

const businessEntityOptions = computed(() =>
    (props.businessEntities || []).map((e) => ({
        value: e.legal_name || e.name,
        label: e.letter_code ? `${e.legal_name || e.name} (${e.letter_code})` : (e.legal_name || e.name),
        hint: e.name !== (e.legal_name || e.name) ? e.name : `Kode: ${e.letter_code || '-'}`,
        id: e.id,
    }))
);

const auditModeOptions = [
    { value: '', label: 'Standar' },
    { value: 'Operational / Visit', label: 'Operational / Visit' },
    { value: 'Virtual', label: 'Virtual' },
];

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

    if (!isEdit.value && !form.store_id && !form.business_entity) {
        form.target_type = isEntityTemplate(tpl) ? 'business_entity' : 'store';
    }
};

const selectTemplate = (tpl) => {
    if (isEdit.value || Number(form.checklist_template_id) === Number(tpl.id)) return;
    if (stats.value.answered > 0) {
        switchConfirm.value = { show: true, targetTemplate: tpl };
        return;
    }
    applyTemplate(tpl);
};

const handleTemplateSelectChange = (val) => {
    const tpl = findTemplate(val);
    if (tpl) selectTemplate(tpl);
};

const confirmTemplateSwitch = () => {
    if (switchConfirm.value.targetTemplate) {
        applyTemplate(switchConfirm.value.targetTemplate);
    }
    switchConfirm.value = { show: false, targetTemplate: null };
};

const handleTargetTypeChange = (type) => {
    if (form.target_type === type) return;
    form.target_type = type;
    if (type === 'business_entity') {
        form.store_id = '';
    }
    autoMatchHint.value = '';
};

const handleBusinessEntityChange = (val) => {
    const str = String(val || '').trim();
    form.business_entity = str;
    const match = (props.businessEntities || []).find(
        (e) =>
            (e.legal_name || e.name).toLowerCase() === str.toLowerCase() ||
            String(e.name).toLowerCase() === str.toLowerCase()
    );
    form.business_entity_id = match ? match.id : null;
};

const autoMatchHint = ref('');
const handleStoreChange = (val) => {
    form.store_id = String(val || '');
    autoMatchHint.value = '';

    const store = props.stores.find((s) => String(s.id) === form.store_id);
    if (store?.business_entity) {
        handleBusinessEntityChange(store.business_entity);
    }

    if (isEdit.value || stats.value.answered > 0 || !form.store_id || !store?.type) return;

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

const addManualItem = (sec, sIdx) => {
    if (!sec.items) sec.items = [];
    sec.items.push({
        id: null,
        label: '',
        answer: null,
        note: '',
        is_manual: true,
    });
    const next = new Set(openSections.value);
    next.add(sIdx);
    openSections.value = next;
};

const removeManualItem = (sec, iIdx) => {
    if (!sec.items || sec.items.length <= 1) return;
    sec.items.splice(iIdx, 1);
};

// Live anti-double detection when creating a new checklist
const duplicateMatch = ref(null);
let dupTimer = null;

const runDuplicateCheck = async () => {
    if (isEdit.value || !form.checklist_template_id || !form.check_date) {
        duplicateMatch.value = null;
        return;
    }
    const targetReady =
        (form.target_type === 'store' && Boolean(form.store_id)) ||
        (form.target_type === 'business_entity' && (Boolean(form.business_entity_id) || Boolean(form.business_entity?.trim())));

    if (!targetReady) {
        duplicateMatch.value = null;
        return;
    }

    try {
        const params = new URLSearchParams({
            template_id: String(form.checklist_template_id),
            target_type: form.target_type,
            check_date: form.check_date,
        });
        if (form.store_id) params.set('store_id', String(form.store_id));
        if (form.business_entity_id) params.set('business_entity_id', String(form.business_entity_id));
        if (form.business_entity) params.set('business_entity', String(form.business_entity));

        const res = await fetch(`${route('audit-checklists.check-duplicate')}?${params.toString()}`, {
            headers: { Accept: 'application/json' },
        });
        if (res.ok) {
            const json = await res.json();
            duplicateMatch.value = json.duplicate || null;
        }
    } catch {
        // Non-blocking fallback: backend store() still guards against duplicates
    }
};

watch(
    () => [form.checklist_template_id, form.target_type, form.store_id, form.business_entity_id, form.business_entity, form.check_date],
    () => {
        if (isEdit.value) return;
        clearTimeout(dupTimer);
        dupTimer = setTimeout(runDuplicateCheck, 220);
    }
);

onMounted(() => {
    if (!isEdit.value) {
        runDuplicateCheck();
    }
});

const errorMessages = computed(() => Object.values(form.errors || {}).filter(Boolean));

const submitWithStatus = (targetStatus) => {
    form.status = targetStatus;
    form.transform((data) => ({
        ...data,
        responses: (data.responses || [])
            .map((sec) => ({
                ...sec,
                items: (sec.items || []).filter((it) => !it.is_manual || String(it.label || '').trim() !== ''),
            }))
            .filter((sec) => sec.items.length > 0),
    }));

    const options = {
        preserveScroll: true,
        onError: () => {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },
    };
    if (isEdit.value) {
        form.put(route('audit-checklists.update', props.checklist.id), options);
    } else {
        form.post(route('audit-checklists.store'), options);
    }
};

const formatPct = (val) =>
    `${Number(val || 0).toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;
</script>

<template>
    <Head :title="isEdit ? `Edit Ceklis ${checklist.checklist_number}` : 'Isi Form Ceklis Audit'" />

    <AppLayout :title="isEdit ? `Edit Ceklis ${checklist.checklist_number}` : 'Isi Form Ceklis Audit'">
        <form @submit.prevent="submitWithStatus('COMPLETED')" class="space-y-4">
            <!-- Top Bar with Clean Breadcrumb (IAMS Standard) -->
            <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2 text-xs text-gray-500 mb-1">
                        <Link :href="route('audit-checklists.index')" class="hover:text-blue-600 transition-colors">
                            Form Ceklis Audit
                        </Link>
                        <span>/</span>
                        <span v-if="isEdit">
                            <Link :href="route('audit-checklists.show', checklist.id)" class="hover:text-blue-600 transition-colors">
                                {{ checklist.checklist_number }}
                            </Link>
                            <span class="mx-1.5">/</span>
                            <span class="text-gray-900 font-medium">Edit</span>
                        </span>
                        <span v-else class="text-gray-900 font-medium">Isi Ceklis Baru</span>
                    </div>
                    <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">
                        {{ isEdit ? `Edit Form Ceklis (${checklist.checklist_number})` : 'Isi Form Ceklis Audit' }}
                    </h1>
                    <p class="text-xs text-gray-500 mt-0.5">
                        Lengkapi informasi pemeriksaan lalu tandai hasil setiap item di bawah.
                    </p>
                </div>
            </div>

            <!-- Global Validation Alert -->
            <div
                v-if="errorMessages.length"
                class="bg-red-50 border border-red-200 text-red-800 rounded-lg px-4 py-3 text-xs space-y-1"
            >
                <div class="font-semibold">Form ceklis belum dapat disimpan. Periksa kembali kolom berikut:</div>
                <ul class="list-disc list-inside space-y-0.5">
                    <li v-for="(msg, idx) in errorMessages" :key="idx">{{ msg }}</li>
                </ul>
            </div>

            <!-- STEP 1: Informasi Pemeriksaan -->
            <div class="bg-white rounded-lg border border-gray-200 shadow-2xs p-4 sm:p-5 space-y-4">
                <div class="flex items-center justify-between border-b border-gray-100 pb-3">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900">1. Informasi Pemeriksaan</h2>
                    </div>
                    <button
                        type="button"
                        @click="showAuditLink = !showAuditLink"
                        class="text-xs text-blue-600 hover:text-blue-800 font-medium cursor-pointer"
                    >
                        {{ showAuditLink ? 'Sembunyikan tautan audit' : '+ Tautkan Surat Tugas' }}
                    </button>
                </div>

                <!-- Row 1: Template, Target Type, Primary Target (4 + 3 + 5 = 12 cols) -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-4 items-start">
                    <div class="lg:col-span-4">
                        <label class="block text-[11px] font-medium text-gray-600 mb-1">
                            Template Ceklis <span class="text-red-500">*</span>
                        </label>
                        <SearchableSelect
                            v-if="!isEdit"
                            :model-value="form.checklist_template_id ? String(form.checklist_template_id) : ''"
                            :options="templateOptions"
                            placeholder="Pilih template ceklis..."
                            search-placeholder="Cari template (Finance, Retail, Distribusi...)"
                            size="form"
                            @update:model-value="handleTemplateSelectChange"
                        />
                        <div v-else class="h-9 flex items-center px-3 rounded-lg border border-gray-200 bg-gray-50 text-xs font-medium text-gray-900">
                            {{ form.template_name }}
                        </div>
                        <p v-if="autoMatchHint" class="text-[11px] text-blue-600 mt-1">
                            {{ autoMatchHint }}
                        </p>
                    </div>

                    <div class="lg:col-span-3">
                        <label class="block text-[11px] font-medium text-gray-600 mb-1">
                            Target Audit <span class="text-red-500">*</span>
                        </label>
                        <div class="grid grid-cols-2 h-9 rounded-lg border border-gray-300 bg-gray-50 p-0.5">
                            <button
                                type="button"
                                @click="handleTargetTypeChange('store')"
                                class="rounded-md text-xs font-medium transition-colors cursor-pointer truncate px-2"
                                :class="form.target_type === 'store'
                                    ? 'bg-white text-gray-900 shadow-2xs'
                                    : 'text-gray-600 hover:text-gray-900'"
                            >
                                Toko / Gudang
                            </button>
                            <button
                                type="button"
                                @click="handleTargetTypeChange('business_entity')"
                                class="rounded-md text-xs font-medium transition-colors cursor-pointer truncate px-2"
                                :class="form.target_type === 'business_entity'
                                    ? 'bg-white text-gray-900 shadow-2xs'
                                    : 'text-gray-600 hover:text-gray-900'"
                            >
                                Badan Usaha
                            </button>
                        </div>
                    </div>

                    <div v-if="form.target_type === 'store'" class="lg:col-span-5">
                        <label class="block text-[11px] font-medium text-gray-600 mb-1">
                            Unit / Toko / Gudang / Cabang <span class="text-red-500">*</span>
                        </label>
                        <SearchableSelect
                            :model-value="form.store_id"
                            :options="storeOptions"
                            :invalid="Boolean(form.errors.store_id)"
                            placeholder="Cari nama atau kode unit..."
                            search-placeholder="Ketik nama atau kode..."
                            size="form"
                            @update:model-value="handleStoreChange"
                        />
                        <p v-if="form.errors.store_id" class="text-[11px] text-red-600 mt-1">
                            {{ form.errors.store_id }}
                        </p>
                    </div>

                    <div v-else class="lg:col-span-5">
                        <label class="block text-[11px] font-medium text-gray-600 mb-1">
                            Badan Usaha yang Diaudit <span class="text-red-500">*</span>
                        </label>
                        <SearchableSelect
                            :model-value="form.business_entity"
                            :options="businessEntityOptions"
                            :invalid="Boolean(form.errors.business_entity)"
                            allow-custom
                            placeholder="Pilih PT / CV atau ketik manual..."
                            search-placeholder="Cari nama / kode badan usaha..."
                            size="form"
                            @update:model-value="handleBusinessEntityChange"
                        />
                        <p v-if="form.errors.business_entity" class="text-[11px] text-red-600 mt-1">
                            {{ form.errors.business_entity }}
                        </p>
                    </div>
                </div>

                <!-- Row 2: Balanced Metadata Inputs (12/12 full width) -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-4">
                    <div v-if="form.target_type === 'store'" class="lg:col-span-3">
                        <label class="block text-[11px] font-medium text-gray-600 mb-1">
                            Badan Usaha
                        </label>
                        <SearchableSelect
                            :model-value="form.business_entity"
                            :options="businessEntityOptions"
                            allow-custom
                            clearable
                            placeholder="Pilih / ketik badan usaha..."
                            search-placeholder="Cari PT / CV atau ketik..."
                            size="form"
                            @update:model-value="handleBusinessEntityChange"
                        />
                        <p v-if="form.errors.business_entity" class="text-[11px] text-red-600 mt-1">
                            {{ form.errors.business_entity }}
                        </p>
                    </div>

                    <div class="lg:col-span-2">
                        <label class="block text-[11px] font-medium text-gray-600 mb-1">
                            Tanggal <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="form.check_date"
                            type="date"
                            required
                            class="w-full h-9 text-xs text-gray-900 rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                        />
                        <p v-if="form.errors.check_date" class="text-[11px] text-red-600 mt-1">
                            {{ form.errors.check_date }}
                        </p>
                    </div>

                    <div :class="form.target_type === 'store' ? 'lg:col-span-3' : 'lg:col-span-4'">
                        <label class="block text-[11px] font-medium text-gray-600 mb-1">
                            Auditor <span class="text-red-500">*</span>
                        </label>
                        <SearchableSelect
                            v-model="form.auditor_name"
                            :options="auditorOptions"
                            :invalid="Boolean(form.errors.auditor_name)"
                            size="form"
                            allow-custom
                            placeholder="Pilih atau ketik nama auditor..."
                            search-placeholder="Cari atau ketik nama auditor..."
                        />
                        <p v-if="form.errors.auditor_name" class="text-[11px] text-red-600 mt-1">
                            {{ form.errors.auditor_name }}
                        </p>
                    </div>

                    <div :class="form.target_type === 'store' ? 'lg:col-span-2' : 'lg:col-span-3'">
                        <label class="block text-[11px] font-medium text-gray-600 mb-1">
                            PIC Unit / Divisi
                        </label>
                        <input
                            v-model="form.auditee_pic"
                            type="text"
                            placeholder="Kepala Toko / PIC"
                            class="w-full h-9 text-xs text-gray-900 rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                        />
                    </div>

                    <div :class="form.target_type === 'store' ? 'lg:col-span-2' : 'lg:col-span-3'">
                        <label class="block text-[11px] font-medium text-gray-600 mb-1">
                            Tipe Audit
                        </label>
                        <select
                            v-model="form.audit_mode"
                            class="w-full h-9 text-xs text-gray-900 rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                        >
                            <option v-for="m in auditModeOptions" :key="m.value" :value="m.value">
                                {{ m.label }}
                            </option>
                        </select>
                    </div>
                </div>

                <!-- Optional Audit Link (only shown when toggled) -->
                <div v-if="showAuditLink" class="pt-1 max-w-md">
                    <label class="block text-[11px] font-medium text-gray-600 mb-1">
                        Tautkan Surat Tugas Audit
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

                <!-- Anti-Double Alert when Unit + Period Already Checked -->
                <div
                    v-if="!isEdit && duplicateMatch"
                    class="rounded-lg border border-amber-300 bg-amber-50/80 px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs"
                >
                    <div class="space-y-0.5 text-amber-950">
                        <div class="font-semibold">
                            Ceklis periode ini sudah dibuat ({{ duplicateMatch.checklist_number }})
                        </div>
                        <div class="text-[11px] text-amber-800">
                            Diisi oleh {{ duplicateMatch.auditor_name }} &bull; {{ duplicateMatch.check_date_display }} &bull; Status: {{ duplicateMatch.status_label }}. Gunakan tombol Edit agar tidak double.
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <Link
                            :href="route('audit-checklists.show', duplicateMatch.id)"
                            class="px-3 py-1.5 rounded-lg border border-amber-300 bg-white text-amber-900 font-medium hover:bg-amber-100/60"
                        >
                            Lihat Detail
                        </Link>
                        <Link
                            :href="route('audit-checklists.edit', duplicateMatch.id)"
                            class="px-3 py-1.5 rounded-lg bg-blue-600 text-white font-medium hover:bg-blue-700"
                        >
                            Lanjutkan / Edit {{ duplicateMatch.checklist_number }}
                        </Link>
                    </div>
                </div>
            </div>

            <!-- STEP 2: Sticky Progress & Action Bar -->
            <div class="sticky top-14 sm:top-16 z-10 bg-white rounded-lg border border-gray-200 shadow-2xs px-4 sm:px-5 py-3 flex flex-col md:flex-row md:items-center md:justify-between gap-2.5">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs">
                    <div class="flex items-center gap-2.5">
                        <h2 class="text-sm font-semibold text-gray-900">2. Daftar Ceklis</h2>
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

                    <div class="flex items-center gap-2.5 text-xs text-gray-600 tabular-nums">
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
                        :disabled="form.processing || !form.responses.length || Boolean(duplicateMatch)"
                        @click="submitWithStatus('DRAFT')"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-800 hover:bg-gray-50 disabled:opacity-50 cursor-pointer"
                    >
                        Simpan Draft
                    </button>

                    <button
                        type="submit"
                        :disabled="form.processing || !form.responses.length || Boolean(duplicateMatch)"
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
                        class="px-3.5 sm:px-4 py-3 bg-slate-50 flex flex-wrap items-center justify-between gap-2 cursor-pointer select-none hover:bg-gray-100/80 transition-colors"
                        :class="openSections.has(sIdx) ? 'border-b border-gray-200' : ''"
                    >
                        <div class="flex items-center gap-2.5 min-w-0">
                            <span class="inline-flex items-center justify-center w-6 h-6 rounded bg-blue-600 text-white text-[11px] font-semibold shrink-0">
                                {{ String.fromCharCode(65 + (sIdx % 26)) }}
                            </span>
                            <div class="text-[13px] font-semibold text-gray-900 truncate">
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
                                type="button"
                                @click.stop="addManualItem(sec, sIdx)"
                                class="px-2 py-0.5 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-100 transition-colors cursor-pointer"
                            >
                                + Item Manual
                            </button>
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
                                    <div v-if="item.is_manual" class="flex-1 flex items-center gap-2">
                                        <input
                                            v-model="item.label"
                                            type="text"
                                            placeholder="Tulis item pemeriksaan tambahan (manual)..."
                                            class="flex-1 h-8 text-xs text-gray-900 rounded border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                                        />
                                        <button
                                            v-if="sec.items.length > 1"
                                            type="button"
                                            @click="removeManualItem(sec, iIdx)"
                                            class="text-[11px] text-red-600 hover:text-red-800 cursor-pointer shrink-0"
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                    <span v-else class="text-xs text-gray-900 leading-relaxed pt-0.5">
                                        {{ item.label }}
                                    </span>
                                </div>

                                <div class="flex flex-wrap items-center gap-1.5 pl-8 lg:pl-0 shrink-0">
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

                        <!-- Inline Add Manual Item Row -->
                        <div class="px-4 py-2 bg-gray-50/70">
                            <button
                                type="button"
                                @click="addManualItem(sec, sIdx)"
                                class="text-xs font-medium text-blue-600 hover:text-blue-800 cursor-pointer"
                            >
                                + Tambah Item Manual
                            </button>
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
                            :disabled="form.processing || !form.responses.length || Boolean(duplicateMatch)"
                            @click="submitWithStatus('DRAFT')"
                            class="px-3.5 py-2 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-800 hover:bg-gray-50 disabled:opacity-50 cursor-pointer"
                        >
                            Simpan Draft
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing || !form.responses.length || Boolean(duplicateMatch)"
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
