<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import BapDocumentSheet from '@/Components/BapDocumentSheet.vue';
import SearchableSelect from '@/Components/SearchableSelect.vue';

const props = defineProps({
    bap: {
        type: Object,
        default: null,
    },
    nextSequence: {
        type: Number,
        default: 1,
    },
    defaultAuditorName: {
        type: String,
        default: '',
    },
    options: {
        type: Object,
        required: true,
    },
});

const isEdit = computed(() => Boolean(props.bap));
const mobileView = ref('form'); // 'form' | 'preview'

const ID_DAYS = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const ID_MONTHS = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];
const ROMAN_MONTHS = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

const todayIso = () => {
    const d = new Date();
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
};

const formatIndoDate = (iso, withDay = false) => {
    if (!iso) return '—';
    const parts = iso.split('-').map(Number);
    if (parts.length !== 3 || parts.some(Number.isNaN)) return iso;
    const d = new Date(parts[0], parts[1] - 1, parts[2]);
    const base = `${parts[2]} ${ID_MONTHS[parts[1] - 1] || ''} ${parts[0]}`;
    return withDay ? `${ID_DAYS[d.getDay()]}, ${base}` : base;
};

const compactKey = (str) => String(str || '').toLowerCase().replace(/\s+/g, '');

const defaultEntityId = computed(() => {
    if (props.bap?.business_entity_id) return String(props.bap.business_entity_id);
    const first = props.options.businessEntities?.[0];
    return first ? String(first.id) : '';
});

const initialDate = props.bap?.bap_date || todayIso();

const form = useForm({
    number: props.bap?.number || '',
    business_entity_id: defaultEntityId.value,
    store_id: props.bap?.store_id ? String(props.bap.store_id) : '',
    audit_id: props.bap?.audit_id ? String(props.bap.audit_id) : '',
    subject: props.bap?.subject || 'HASIL PEMERIKSAAN INVENTORY STOCK',
    location_label: props.bap?.location_label || '',
    bap_date: initialDate,
    city: props.bap?.city || 'Cirebon',
    intro_text: props.bap?.intro_text || `Pada hari ini ${formatIndoDate(initialDate, true)} Internal audit telah melakukan pemeriksaan atas Inventory stock ...`,
    finding_text: props.bap?.finding_text || '',
    total_loss: props.bap?.total_loss ?? 0,
    auditor_name: props.bap?.auditor_name || props.defaultAuditorName || '',
    auditor_position: props.bap?.auditor_position || 'Team Internal Audit',
    auditor_signature: null,
    remove_signature: false,
});

const itemGroups = ref(
    (props.bap?.item_groups || []).map((g) => ({
        label: g.label || 'PKP',
        rows: (g.rows || []).map((r) => ({ ...r })),
    }))
);

const responsibles = ref(
    (props.bap?.responsibles || []).length
        ? props.bap.responsibles.map((r) => ({
            name: r.name || '',
            position: r.position || '',
            percentage: Number(r.percentage || 0),
        }))
        : [{ name: '', position: 'Retail Store Head', percentage: 100 }]
);

const signaturePreviewUrl = ref(props.bap?.auditor_signature_url || null);

const selectedEntity = computed(() =>
    (props.options.businessEntities || []).find((e) => String(e.id) === String(form.business_entity_id)) || null
);

const generateNumber = () => {
    const seq = String(props.nextSequence || 1).padStart(3, '0');
    const code = selectedEntity.value?.letter_code || 'IA';
    const parts = (form.bap_date || todayIso()).split('-').map(Number);
    const roman = ROMAN_MONTHS[(parts[1] || 1) - 1] || 'I';
    const year = parts[0] || new Date().getFullYear();
    form.number = `${seq}/INTERNAL AUDIT/${code}/${roman}/${year}`;
};

if (!isEdit.value && !form.number) {
    generateNumber();
}

const subjectPresets = [
    'HASIL PEMERIKSAAN INVENTORY STOCK',
    'HASIL PEMERIKSAAN CASH OPNAME',
    'HASIL PEMERIKSAAN ASET TOKO',
];

const storeOptions = computed(() =>
    (props.options.stores || []).map((s) => ({
        value: String(s.id),
        label: `${s.name} (${s.code})`,
        hint: [s.business_entity, s.area].filter(Boolean).join(' • '),
    }))
);

const auditOptions = computed(() =>
    (props.options.audits || []).map((a) => ({
        value: String(a.id),
        label: `${a.audit_number} — ${a.store_name}`,
        hint: `${a.audit_date_label}${a.total_loss > 0 ? ` • NBH Rp ${Number(a.total_loss).toLocaleString('id-ID')}` : ''}`,
    }))
);

const matchEntityByStore = (entityString) => {
    if (!entityString) return;
    const parts = entityString.split(',').map((p) => compactKey(p)).filter(Boolean);
    const found = (props.options.businessEntities || []).find((e) =>
        parts.includes(compactKey(e.name)) || parts.includes(compactKey(e.legal_name))
    );
    if (found) {
        form.business_entity_id = String(found.id);
    }
};

const composeIntro = (storeName, regional) => {
    const dateFull = formatIndoDate(form.bap_date, true);
    const unit = storeName || '...';
    const reg = regional ? ` – ${regional}` : '';
    return `Pada hari ini ${dateFull} Internal audit telah melakukan pemeriksaan atas Inventory stock ${unit}${reg}`;
};

const handleStoreSelect = (val) => {
    form.store_id = String(val || '');
    const store = (props.options.stores || []).find((s) => String(s.id) === form.store_id);
    if (!store) return;

    matchEntityByStore(store.business_entity);
    form.location_label = `PADA TOKO ${store.name.toUpperCase()}`;
    if (store.area) form.city = store.area;
    form.intro_text = composeIntro(store.name.toUpperCase(), store.regional);
    if (!isEdit.value) generateNumber();
};

const handleAuditSelect = (val) => {
    form.audit_id = String(val || '');
    const audit = (props.options.audits || []).find((a) => String(a.id) === form.audit_id);
    if (!audit) return;

    if (audit.store_id) form.store_id = String(audit.store_id);
    matchEntityByStore(audit.business_entity);
    if (audit.audit_date) form.bap_date = audit.audit_date;
    form.location_label = `PADA TOKO ${audit.store_name.toUpperCase()}`;
    if (audit.store_area) form.city = audit.store_area;
    if (audit.auditor_name) form.auditor_name = audit.auditor_name;
    if (audit.total_loss > 0) form.total_loss = audit.total_loss;
    form.intro_text = composeIntro(audit.store_name.toUpperCase(), audit.store_regional);
    if (!isEdit.value) generateNumber();
};

watch(
    () => [form.business_entity_id, form.bap_date],
    () => {
        if (!isEdit.value) {
            generateNumber();
        }
    }
);

// Item Groups Management
const addItemGroup = (label = 'PKP') => {
    itemGroups.value.push({
        label,
        rows: [
            {
                item_code: '',
                item_name: '',
                imei: '-',
                created_date: '',
                system_stock: 0,
                real_stock: 0,
                diff: 0,
                price: 0,
                total: 0,
            },
        ],
    });
};

const removeItemGroup = (gIdx) => {
    itemGroups.value.splice(gIdx, 1);
};

const addItemRow = (gIdx) => {
    itemGroups.value[gIdx].rows.push({
        item_code: '',
        item_name: '',
        imei: '-',
        created_date: '',
        system_stock: 0,
        real_stock: 0,
        diff: 0,
        price: 0,
        total: 0,
    });
};

const removeItemRow = (gIdx, rIdx) => {
    itemGroups.value[gIdx].rows.splice(rIdx, 1);
};

const recalcRow = (row) => {
    const sys = Number(row.system_stock || 0);
    const real = Number(row.real_stock || 0);
    const price = Math.max(0, Number(row.price || 0));
    row.diff = real - sys;
    row.total = row.diff * price;
};

const computedItemsLoss = computed(() => {
    let sum = 0;
    for (const g of itemGroups.value) {
        for (const r of g.rows) {
            if (Number(r.total || 0) < 0) {
                sum += Math.abs(Number(r.total));
            }
        }
    }
    return sum;
});

const applyItemsLossToTotal = () => {
    form.total_loss = computedItemsLoss.value;
};

// Responsibles Management
const addResponsible = () => {
    const remaining = Math.max(0, 100 - totalPercentage.value);
    responsibles.value.push({ name: '', position: '', percentage: remaining });
};

const removeResponsible = (idx) => {
    responsibles.value.splice(idx, 1);
};

const totalPercentage = computed(() =>
    responsibles.value.reduce((acc, r) => acc + Number(r.percentage || 0), 0)
);

const computedResponsibles = computed(() =>
    responsibles.value.map((r) => ({
        ...r,
        amount: Math.round((Number(form.total_loss || 0) * Number(r.percentage || 0)) / 100),
    }))
);

// Auditor Digital Signature Upload
const handleSignatureChange = (event) => {
    const file = event.target.files?.[0] || null;
    if (signaturePreviewUrl.value && signaturePreviewUrl.value.startsWith('blob:')) {
        URL.revokeObjectURL(signaturePreviewUrl.value);
    }
    form.auditor_signature = file;
    form.remove_signature = false;
    signaturePreviewUrl.value = file ? URL.createObjectURL(file) : (props.bap?.auditor_signature_url || null);
};

const clearSignature = () => {
    if (signaturePreviewUrl.value && signaturePreviewUrl.value.startsWith('blob:')) {
        URL.revokeObjectURL(signaturePreviewUrl.value);
    }
    form.auditor_signature = null;
    form.remove_signature = true;
    signaturePreviewUrl.value = null;
};

// Live Preview Payload
const livePreviewBap = computed(() => ({
    number: form.number,
    subject: form.subject,
    location_label: form.location_label,
    bap_date: form.bap_date,
    bap_date_label: formatIndoDate(form.bap_date),
    city: form.city,
    intro_text: form.intro_text,
    finding_text: form.finding_text,
    item_groups: itemGroups.value,
    total_loss: Number(form.total_loss || 0),
    responsibles: computedResponsibles.value,
    auditor_name: form.auditor_name,
    auditor_position: form.auditor_position,
    auditor_signature_url: signaturePreviewUrl.value,
    entity: selectedEntity.value,
}));

const submit = () => {
    const payloadTransform = (data) => ({
        ...data,
        ...(isEdit.value ? { _method: 'put' } : {}),
        item_groups: JSON.stringify(itemGroups.value),
        responsibles: JSON.stringify(computedResponsibles.value),
    });

    const targetUrl = isEdit.value ? route('bap.update', props.bap.id) : route('bap.store');

    form.transform(payloadTransform).post(targetUrl, {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => form.transform((d) => d),
    });
};

const formatRp = (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID');
</script>

<template>
    <Head :title="isEdit ? `Edit BAP ${bap.number}` : 'Buat BAP Baru'" />

    <AppLayout :title="isEdit ? 'Edit Berita Acara Pemeriksaan' : 'Buat Berita Acara Pemeriksaan'">
        <form @submit.prevent="submit" class="space-y-5">
            <!-- Top Bar -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="flex items-center gap-3">
                    <Link
                        :href="isEdit ? route('bap.show', bap.id) : route('bap.index')"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50"
                    >
                        ← Kembali
                    </Link>
                    <div>
                        <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">
                            {{ isEdit ? `Edit BAP ${bap.number}` : 'Buat Berita Acara Pemeriksaan Baru' }}
                        </h1>
                        <p class="text-xs text-gray-500 mt-1">
                            Kop surat otomatis mengikuti badan usaha yang dipilih.
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <div class="inline-flex xl:hidden p-0.5 bg-gray-100 rounded-md">
                        <button
                            type="button"
                            @click="mobileView = 'form'"
                            class="px-3 py-1 text-xs font-medium rounded cursor-pointer"
                            :class="mobileView === 'form' ? 'bg-white text-gray-900 shadow-2xs' : 'text-gray-600'"
                        >
                            Form
                        </button>
                        <button
                            type="button"
                            @click="mobileView = 'preview'"
                            class="px-3 py-1 text-xs font-medium rounded cursor-pointer"
                            :class="mobileView === 'preview' ? 'bg-white text-gray-900 shadow-2xs' : 'text-gray-600'"
                        >
                            Pratinjau
                        </button>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-4 py-1.5 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50 cursor-pointer"
                    >
                        {{ form.processing ? 'Menyimpan...' : (isEdit ? 'Simpan Perubahan' : 'Simpan BAP') }}
                    </button>
                </div>
            </div>

            <!-- Main 2-Column Workspace -->
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">
                <!-- LEFT: CLEAN FORM -->
                <div
                    class="xl:col-span-7 space-y-4"
                    :class="mobileView === 'preview' ? 'hidden xl:block' : ''"
                >
                    <!-- 1. Sumber Data & Kop Surat -->
                    <div class="bg-white rounded-lg border border-gray-200 p-4 sm:p-5 space-y-3.5 text-xs">
                        <div class="text-xs font-semibold text-gray-900 border-b border-gray-100 pb-2">
                            1. Sumber Audit &amp; Kop Surat Badan Usaha
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] font-medium text-gray-600 mb-1">
                                    Tarik dari Surat Tugas Audit (Opsional)
                                </label>
                                <SearchableSelect
                                    :model-value="form.audit_id"
                                    :options="auditOptions"
                                    placeholder="Pilih audit untuk isi otomatis..."
                                    search-placeholder="Cari nomor audit atau toko..."
                                    size="sm"
                                    @update:model-value="handleAuditSelect"
                                />
                            </div>

                            <div>
                                <label class="block text-[11px] font-medium text-gray-600 mb-1">
                                    Toko / Unit (Opsional)
                                </label>
                                <SearchableSelect
                                    :model-value="form.store_id"
                                    :options="storeOptions"
                                    placeholder="Pilih toko / gudang..."
                                    search-placeholder="Cari nama atau kode toko..."
                                    size="sm"
                                    @update:model-value="handleStoreSelect"
                                />
                            </div>
                        </div>

                        <div>
                            <label for="bap-entity" class="block text-[11px] font-medium text-gray-600 mb-1">
                                Badan Usaha (Kop Surat) <span class="text-red-500">*</span>
                            </label>
                            <select
                                id="bap-entity"
                                v-model="form.business_entity_id"
                                required
                                class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                            >
                                <option value="">Pilih Badan Usaha...</option>
                                <option v-for="ent in options.businessEntities" :key="ent.id" :value="String(ent.id)">
                                    {{ ent.legal_name }} (Kode: {{ ent.letter_code }})
                                </option>
                            </select>
                            <div v-if="form.errors.business_entity_id" class="text-red-600 text-[11px] mt-1">
                                {{ form.errors.business_entity_id }}
                            </div>
                            <p
                                v-if="selectedEntity && !selectedEntity.has_complete_letterhead"
                                class="text-[11px] text-gray-500 mt-1"
                            >
                                Logo atau alamat kop untuk <strong>{{ selectedEntity.legal_name }}</strong> belum lengkap. Anda bisa melengkapinya di menu <strong>Badan Usaha &amp; Tipe</strong>.
                            </p>
                        </div>
                    </div>

                    <!-- 2. Identitas Surat -->
                    <div class="bg-white rounded-lg border border-gray-200 p-4 sm:p-5 space-y-3.5 text-xs">
                        <div class="text-xs font-semibold text-gray-900 border-b border-gray-100 pb-2">
                            2. Identitas Surat BAP
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                            <div class="sm:col-span-6">
                                <div class="flex items-center justify-between mb-1">
                                    <label for="bap-number" class="text-[11px] font-medium text-gray-600">Nomor BAP</label>
                                    <button
                                        type="button"
                                        @click="generateNumber"
                                        class="text-[11px] text-gray-600 hover:text-gray-900 underline cursor-pointer"
                                    >
                                        Generate Ulang
                                    </button>
                                </div>
                                <input
                                    id="bap-number"
                                    v-model="form.number"
                                    type="text"
                                    placeholder="388/INTERNAL AUDIT/CS/XI/2026"
                                    class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                                />
                                <div v-if="form.errors.number" class="text-red-600 text-[11px] mt-1">{{ form.errors.number }}</div>
                            </div>

                            <div class="sm:col-span-3">
                                <label for="bap-date" class="block text-[11px] font-medium text-gray-600 mb-1">
                                    Tanggal BAP <span class="text-red-500">*</span>
                                </label>
                                <input
                                    id="bap-date"
                                    v-model="form.bap_date"
                                    type="date"
                                    required
                                    class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                                />
                            </div>

                            <div class="sm:col-span-3">
                                <label for="bap-city" class="block text-[11px] font-medium text-gray-600 mb-1">
                                    Kota <span class="text-red-500">*</span>
                                </label>
                                <input
                                    id="bap-city"
                                    v-model="form.city"
                                    type="text"
                                    required
                                    placeholder="Cirebon"
                                    class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                                />
                            </div>
                        </div>

                        <div>
                            <label for="bap-subject" class="block text-[11px] font-medium text-gray-600 mb-1">
                                Perihal / Subjudul BAP <span class="text-red-500">*</span>
                            </label>
                            <input
                                id="bap-subject"
                                v-model="form.subject"
                                type="text"
                                required
                                placeholder="HASIL PEMERIKSAAN INVENTORY STOCK"
                                class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                            />
                            <div class="flex flex-wrap gap-1.5 mt-1.5">
                                <button
                                    v-for="preset in subjectPresets"
                                    :key="preset"
                                    type="button"
                                    @click="form.subject = preset"
                                    class="px-2 py-0.5 text-[10px] rounded border border-gray-200 bg-gray-50 text-gray-600 hover:bg-gray-100 hover:text-gray-900 cursor-pointer"
                                >
                                    {{ preset }}
                                </button>
                            </div>
                        </div>

                        <div>
                            <label for="bap-location" class="block text-[11px] font-medium text-gray-600 mb-1">
                                Lokasi pada Judul <span class="text-red-500">*</span>
                            </label>
                            <input
                                id="bap-location"
                                v-model="form.location_label"
                                type="text"
                                required
                                placeholder="Contoh: PADA TOKO CS PERUMNAS CIREBON"
                                class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                            />
                            <div v-if="form.errors.location_label" class="text-red-600 text-[11px] mt-1">{{ form.errors.location_label }}</div>
                        </div>
                    </div>

                    <!-- 3. Narasi Berita Acara -->
                    <div class="bg-white rounded-lg border border-gray-200 p-4 sm:p-5 space-y-3.5 text-xs">
                        <div class="text-xs font-semibold text-gray-900 border-b border-gray-100 pb-2">
                            3. Narasi Berita Acara
                        </div>

                        <div>
                            <label for="bap-intro" class="block text-[11px] font-medium text-gray-600 mb-1">
                                Paragraf Pembuka <span class="text-red-500">*</span>
                            </label>
                            <textarea
                                id="bap-intro"
                                v-model="form.intro_text"
                                rows="2"
                                required
                                class="w-full rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                            ></textarea>
                        </div>

                        <div>
                            <label for="bap-finding" class="block text-[11px] font-medium text-gray-600 mb-1">
                                Uraian Ketidaksesuaian (Opsional)
                            </label>
                            <textarea
                                id="bap-finding"
                                v-model="form.finding_text"
                                rows="2"
                                placeholder="Contoh: Dari hasil pemeriksaan terhadap stock HP, KP, VF, & Accessories pada gudang ... terdapat ketidaksesuaian antara data pada catatan di system CSA dengan fisik."
                                class="w-full rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                            ></textarea>
                        </div>
                    </div>

                    <!-- 4. Rincian Item Selisih (Opsional) -->
                    <div class="bg-white rounded-lg border border-gray-200 p-4 sm:p-5 space-y-3.5 text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2">
                            <div>
                                <div class="text-xs font-semibold text-gray-900">4. Rincian Item Selisih (Opsional)</div>
                                <p class="text-[11px] text-gray-500">Tambahkan tabel rincian barang (mis. grup PKP / Non-PKP) bila diperlukan.</p>
                            </div>
                            <button
                                type="button"
                                @click="addItemGroup(itemGroups.length === 0 ? 'PKP' : 'NON PKP')"
                                class="px-2.5 py-1 text-[11px] font-medium rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                            >
                                + Tambah Grup Item
                            </button>
                        </div>

                        <div v-if="itemGroups.length === 0" class="text-[11px] text-gray-400 italic">
                            Belum ada rincian tabel item. Klik "+ Tambah Grup Item" jika ingin melampirkan tabel barang hilang.
                        </div>

                        <div
                            v-for="(group, gIdx) in itemGroups"
                            :key="gIdx"
                            class="border border-gray-200 rounded-lg p-3 space-y-2.5 bg-gray-50/40"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <input
                                    v-model="group.label"
                                    type="text"
                                    placeholder="Label Grup (mis. PKP)"
                                    class="w-48 h-8 rounded border-gray-300 bg-white text-xs font-semibold uppercase"
                                />
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        @click="addItemRow(gIdx)"
                                        class="text-[11px] font-medium text-gray-700 hover:text-black underline cursor-pointer"
                                    >
                                        + Baris
                                    </button>
                                    <button
                                        type="button"
                                        @click="removeItemGroup(gIdx)"
                                        class="text-[11px] text-red-600 hover:text-red-800 cursor-pointer"
                                    >
                                        Hapus Grup
                                    </button>
                                </div>
                            </div>

                            <div class="overflow-x-auto">
                                <table class="w-full text-[11px] border-collapse">
                                    <thead>
                                        <tr class="text-gray-500 border-b border-gray-200">
                                            <th class="py-1 pr-1.5 text-left font-medium w-24">Kode</th>
                                            <th class="py-1 pr-1.5 text-left font-medium">Nama Barang</th>
                                            <th class="py-1 pr-1.5 text-left font-medium w-16">IMEI</th>
                                            <th class="py-1 pr-1.5 text-left font-medium w-24">Tgl Create</th>
                                            <th class="py-1 pr-1.5 text-right font-medium w-14">Sistem</th>
                                            <th class="py-1 pr-1.5 text-right font-medium w-14">Real</th>
                                            <th class="py-1 pr-1.5 text-right font-medium w-12">Selisih</th>
                                            <th class="py-1 pr-1.5 text-right font-medium w-24">Harga</th>
                                            <th class="py-1 text-right font-medium w-24">Total</th>
                                            <th class="py-1 w-6"></th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100">
                                        <tr v-for="(row, rIdx) in group.rows" :key="rIdx">
                                            <td class="py-1 pr-1"><input v-model="row.item_code" type="text" class="w-full h-7 px-1.5 text-[11px] rounded border-gray-300 bg-white" /></td>
                                            <td class="py-1 pr-1"><input v-model="row.item_name" type="text" class="w-full h-7 px-1.5 text-[11px] rounded border-gray-300 bg-white" /></td>
                                            <td class="py-1 pr-1"><input v-model="row.imei" type="text" class="w-full h-7 px-1.5 text-[11px] rounded border-gray-300 bg-white" /></td>
                                            <td class="py-1 pr-1"><input v-model="row.created_date" type="text" placeholder="31-May-25" class="w-full h-7 px-1.5 text-[11px] rounded border-gray-300 bg-white" /></td>
                                            <td class="py-1 pr-1"><input v-model.number="row.system_stock" type="number" @input="recalcRow(row)" class="w-full h-7 px-1.5 text-right text-[11px] rounded border-gray-300 bg-white" /></td>
                                            <td class="py-1 pr-1"><input v-model.number="row.real_stock" type="number" @input="recalcRow(row)" class="w-full h-7 px-1.5 text-right text-[11px] rounded border-gray-300 bg-white" /></td>
                                            <td class="py-1 pr-1 text-right font-semibold text-gray-800 tabular-nums">{{ row.diff }}</td>
                                            <td class="py-1 pr-1"><input v-model.number="row.price" type="number" min="0" @input="recalcRow(row)" class="w-full h-7 px-1.5 text-right text-[11px] rounded border-gray-300 bg-white" /></td>
                                            <td class="py-1 text-right font-semibold text-gray-800 tabular-nums whitespace-nowrap">{{ formatRp(row.total) }}</td>
                                            <td class="py-1 pl-1 text-center">
                                                <button type="button" @click="removeItemRow(gIdx, rIdx)" class="text-gray-400 hover:text-red-600 cursor-pointer">✕</button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div v-if="computedItemsLoss > 0" class="flex items-center justify-between pt-1 text-[11px]">
                            <span class="text-gray-600">
                                Total NBH dari tabel rincian: <strong class="text-gray-900">{{ formatRp(computedItemsLoss) }}</strong>
                            </span>
                            <button
                                type="button"
                                @click="applyItemsLossToTotal"
                                class="text-gray-800 font-medium underline hover:text-black cursor-pointer"
                            >
                                Gunakan ke Total NBH ↓
                            </button>
                        </div>
                    </div>

                    <!-- 5. Nilai Barang Hilang & Penanggung Jawab -->
                    <div class="bg-white rounded-lg border border-gray-200 p-4 sm:p-5 space-y-3.5 text-xs">
                        <div class="flex items-center justify-between border-b border-gray-100 pb-2">
                            <span class="text-xs font-semibold text-gray-900">5. Nilai Barang Hilang &amp; Penanggung Jawab</span>
                            <button
                                type="button"
                                @click="addResponsible"
                                class="px-2.5 py-1 text-[11px] font-medium rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                            >
                                + Tambah Penanggung Jawab
                            </button>
                        </div>

                        <div class="max-w-xs">
                            <label for="bap-loss" class="block text-[11px] font-medium text-gray-600 mb-1">
                                Total Nilai Barang Hilang (Rp)
                            </label>
                            <input
                                id="bap-loss"
                                v-model.number="form.total_loss"
                                type="number"
                                min="0"
                                step="1"
                                class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-900 font-medium focus:border-gray-500 focus:ring-gray-500"
                            />
                        </div>

                        <div class="space-y-2">
                            <div
                                v-for="(person, idx) in responsibles"
                                :key="idx"
                                class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center"
                            >
                                <div class="sm:col-span-4">
                                    <input
                                        v-model="person.name"
                                        type="text"
                                        placeholder="Nama penanggung jawab"
                                        class="w-full h-8 rounded border-gray-300 bg-white text-xs"
                                    />
                                </div>
                                <div class="sm:col-span-4">
                                    <input
                                        v-model="person.position"
                                        type="text"
                                        placeholder="Jabatan (mis. Retail Store Head)"
                                        class="w-full h-8 rounded border-gray-300 bg-white text-xs"
                                    />
                                </div>
                                <div class="sm:col-span-2 flex items-center gap-1">
                                    <input
                                        v-model.number="person.percentage"
                                        type="number"
                                        min="0"
                                        max="100"
                                        step="0.01"
                                        class="w-full h-8 rounded border-gray-300 bg-white text-xs text-right"
                                    />
                                    <span class="text-gray-500">%</span>
                                </div>
                                <div class="sm:col-span-2 flex items-center justify-between gap-1 text-[11px]">
                                    <span class="font-medium text-gray-800 tabular-nums truncate">
                                        {{ formatRp(computedResponsibles[idx]?.amount || 0) }}
                                    </span>
                                    <button
                                        v-if="responsibles.length > 1"
                                        type="button"
                                        @click="removeResponsible(idx)"
                                        class="text-gray-400 hover:text-red-600 cursor-pointer"
                                    >
                                        ✕
                                    </button>
                                </div>
                            </div>

                            <div class="flex items-center justify-between pt-1 text-[11px] text-gray-500">
                                <span>Daftar ini otomatis masuk ke kolom tanda tangan <strong>Disetujui Oleh</strong>.</span>
                                <span :class="Math.abs(totalPercentage - 100) < 0.01 ? 'text-gray-800 font-semibold' : 'text-red-600 font-semibold'">
                                    Total: {{ totalPercentage }}%
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- 6. Penandatangan Internal Audit -->
                    <div class="bg-white rounded-lg border border-gray-200 p-4 sm:p-5 space-y-3.5 text-xs">
                        <div class="text-xs font-semibold text-gray-900 border-b border-gray-100 pb-2">
                            6. Mengetahui (Tim Internal Audit)
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="bap-auditor" class="block text-[11px] font-medium text-gray-600 mb-1">
                                    Nama Auditor <span class="text-red-500">*</span>
                                </label>
                                <input
                                    id="bap-auditor"
                                    v-model="form.auditor_name"
                                    type="text"
                                    required
                                    class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                                />
                            </div>
                            <div>
                                <label for="bap-auditor-pos" class="block text-[11px] font-medium text-gray-600 mb-1">
                                    Jabatan
                                </label>
                                <input
                                    id="bap-auditor-pos"
                                    v-model="form.auditor_position"
                                    type="text"
                                    placeholder="Team Internal Audit"
                                    class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                                />
                            </div>
                        </div>

                        <div>
                            <label class="block text-[11px] font-medium text-gray-600 mb-1">
                                Upload TTD Digital Auditor (Opsional — PNG/JPG, kosongkan untuk TTD basah)
                            </label>
                            <div class="flex items-center gap-3">
                                <input
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp"
                                    @change="handleSignatureChange"
                                    class="block w-full text-xs text-gray-600 file:mr-3 file:py-1.5 file:px-3 file:rounded file:border file:border-gray-300 file:text-xs file:font-medium file:bg-gray-50 file:text-gray-700 hover:file:bg-gray-100 cursor-pointer"
                                />
                                <button
                                    v-if="signaturePreviewUrl"
                                    type="button"
                                    @click="clearSignature"
                                    class="px-2.5 py-1.5 rounded border border-gray-300 text-gray-600 hover:text-red-600 shrink-0 cursor-pointer"
                                >
                                    Hapus
                                </button>
                            </div>
                            <div v-if="form.errors.auditor_signature" class="text-red-600 text-[11px] mt-1">
                                {{ form.errors.auditor_signature }}
                            </div>
                        </div>
                    </div>
                </div>

                <!-- RIGHT: STICKY LIVE A4 LETTER PREVIEW -->
                <div
                    class="xl:col-span-5 xl:sticky xl:top-20 space-y-2"
                    :class="mobileView === 'form' ? 'hidden xl:block' : ''"
                >
                    <div class="flex items-center justify-between text-[11px] text-gray-500 px-1">
                        <span class="font-medium uppercase tracking-wider">Pratinjau Surat A4</span>
                        <span>Diperbarui otomatis</span>
                    </div>
                    <BapDocumentSheet :bap="livePreviewBap" compact />
                </div>
            </div>
        </form>
    </AppLayout>
</template>
