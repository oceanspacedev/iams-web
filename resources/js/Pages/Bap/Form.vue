<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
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

const hasInitialCustomEntity = Boolean(props.bap && !props.bap.business_entity_id && props.bap.custom_entity_name);
const entityMode = ref(hasInitialCustomEntity ? 'custom' : 'preset');

const initialDate = props.bap?.bap_date || todayIso();

const form = useForm({
    number: props.bap?.number || '',
    business_entity_id: hasInitialCustomEntity ? '' : defaultEntityId.value,
    custom_entity_name: props.bap?.custom_entity_name || '',
    custom_entity_code: props.bap?.custom_entity_code || '',
    custom_entity_address: props.bap?.custom_entity_address || '',
    custom_entity_phone: props.bap?.custom_entity_phone || '',
    store_id: props.bap?.store_id ? String(props.bap.store_id) : '',
    audit_id: props.bap?.audit_id ? String(props.bap.audit_id) : '',
    subject: props.bap?.subject || 'HASIL PEMERIKSAAN INVENTORY STOCK',
    location_label: props.bap?.location_label || '',
    bap_date: initialDate,
    city: props.bap?.city || 'Cirebon',
    intro_text: props.bap?.intro_text || `Pada hari ini ${formatIndoDate(initialDate, true)} Internal audit telah melakukan pemeriksaan atas Inventory stock ...`,
    finding_text: props.bap?.finding_text || '',
    table_template: props.bap?.table_template || 'stock_opname',
    total_loss: props.bap?.total_loss ?? 0,
    loss_narrative: props.bap?.loss_narrative || '',
    auditor_name: props.bap?.auditor_name || props.defaultAuditorName || '',
    auditor_position: props.bap?.auditor_position || 'Team Internal Audit',
    auditor_signature: null,
    remove_signature: false,
});

const itemGroups = ref(
    (props.bap?.item_groups || []).map((g) => ({
        label: g.label || 'PKP',
        rows: (g.rows || []).map((r) => ({ ...r })),
        images: Array.isArray(g.images) ? [...g.images] : [],
        image_urls: Array.isArray(g.image_urls) ? [...g.image_urls] : [],
        new_images: [],
    }))
);

const responsibles = ref(
    (props.bap?.responsibles || []).length
        ? props.bap.responsibles.map((r) => ({
            name: r.name || '',
            position: r.position || '',
            percentage: Number(r.percentage || 0),
            sign: r.sign !== false,
        }))
        : [{ name: '', position: 'Kepala Toko', percentage: 100, sign: true }]
);

const signaturePreviewUrl = ref(props.bap?.auditor_signature_url || null);

const selectedEntitySelect = computed({
    get: () => (entityMode.value === 'custom' ? '__CUSTOM__' : form.business_entity_id),
    set: (val) => {
        if (val === '__CUSTOM__') {
            entityMode.value = 'custom';
            form.business_entity_id = '';
        } else {
            entityMode.value = 'preset';
            form.business_entity_id = String(val || '');
        }
    },
});

const selectedEntity = computed(() => {
    if (entityMode.value === 'custom') {
        return {
            id: null,
            name: form.custom_entity_name || 'BADAN USAHA',
            legal_name: form.custom_entity_name || 'BADAN USAHA',
            letter_code: (form.custom_entity_code || 'IA').toUpperCase(),
            address: form.custom_entity_address || '',
            phone: form.custom_entity_phone || '',
            logo_url: null,
            has_complete_letterhead: true,
            is_custom: true,
        };
    }

    return (props.options.businessEntities || []).find((e) => String(e.id) === String(form.business_entity_id)) || null;
});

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

const GROUP_CATEGORY_PRESETS = ['PKP', 'ONLINE', 'KOREKSI', 'PLUS MINUS', 'WRITE OFF'];

const TABLE_TEMPLATE_OPTIONS = [
    {
        value: 'stock_opname',
        shortLabel: '1. Stock Opname Lengkap',
        columnsSummary: 'Kode Item · Nama Barang · IMEI · Tgl Create · Saldo Akhir · Saldo Real · Selisih · Harga · Total',
    },
    {
        value: 'ringkas_kode',
        shortLabel: '2. Ringkas Kode & Harga Pokok',
        columnsSummary: 'Kode · Kode Item · Nama Barang · Harga Pokok · Selisih/Koreksi · Harga',
    },
];

const selectedTemplateOption = computed(
    () => TABLE_TEMPLATE_OPTIONS.find((t) => t.value === form.table_template) || TABLE_TEMPLATE_OPTIONS[0]
);

const subjectPresets = [
    'HASIL PEMERIKSAAN INVENTORY STOCK',
    'HASIL PEMERIKSAAN STOCK GUDANG & ONLINE',
    'HASIL PEMERIKSAAN KOREKSI & PLUS MINUS',
    'BERITA ACARA WRITE OFF BARANG',
    'HASIL PEMERIKSAAN CASH OPNAME',
];

const subjectInput = ref(null);

const applyManualSubjectPrefix = () => {
    form.subject = 'HASIL PEMERIKSAAN ';
    nextTick(() => {
        const el = subjectInput.value;
        if (el) {
            el.focus();
            const len = el.value.length;
            el.setSelectionRange(len, len);
        }
    });
};

const unitNameForTemplate = () => {
    const store = (props.options.stores || []).find((s) => String(s.id) === form.store_id);
    if (store) return `${store.name.toUpperCase()}${store.regional ? ' – ' + store.regional : ''}`;
    const cleaned = (form.location_label || '').replace(/^PADA\s+(TOKO|GUDANG|UNIT)\s+/i, '').trim();
    return cleaned || 'UNIT TERKAIT';
};

const contentTemplates = computed(() => {
    const dateFull = formatIndoDate(form.bap_date, true);
    const unit = unitNameForTemplate();
    const shortUnit = unit.split(' – ')[0];

    return [
        {
            key: 'inventory_nbh',
            label: 'Inventory Stock (NBH)',
            subject: 'HASIL PEMERIKSAAN INVENTORY STOCK',
            intro: `Pada hari ini ${dateFull} Internal Audit telah melakukan pemeriksaan atas Inventory Stock ${unit}.`,
            finding: `Dari hasil pemeriksaan terhadap stock HP, KP, VF, & Accessories pada ${shortUnit} terdapat ketidaksesuaian antara data pada catatan di sistem CSA dengan fisik.`,
            defaultGroup: 'PKP',
        },
        {
            key: 'pkp_online',
            label: 'PKP & Online',
            subject: 'HASIL PEMERIKSAAN INVENTORY STOCK PKP & ONLINE',
            intro: `Pada hari ini ${dateFull} Internal Audit telah melakukan pemeriksaan atas Stock PKP dan Stock Online pada ${unit}.`,
            finding: `Dari hasil pemeriksaan fisik dan pencocokan mutasi gudang serta stok online pada ${shortUnit} ditemukan selisih antara data sistem dan fisik dengan rincian sebagai berikut:`,
            defaultGroup: 'PKP',
        },
        {
            key: 'koreksi_plus_minus',
            label: 'Koreksi / Plus Minus',
            subject: 'HASIL PEMERIKSAAN KOREKSI & PLUS MINUS STOCK',
            intro: `Pada hari ini ${dateFull} Internal Audit telah melakukan pemeriksaan dan verifikasi selisih lebih/kurang (Plus Minus) atas stok ${unit}.`,
            finding: `Berdasarkan hasil pengecekan fisik ulang dan penelusuran histori transaksi pada ${shortUnit}, perlu dilakukan koreksi stok sistem agar sesuai kondisi fisik aktual:`,
            defaultGroup: 'KOREKSI',
        },
        {
            key: 'write_off',
            label: 'Write Off Barang',
            subject: 'BERITA ACARA WRITE OFF INVENTORY STOCK',
            intro: `Pada hari ini ${dateFull} Internal Audit bersama manajemen unit telah melakukan pemeriksaan terhadap barang rusak/usang/tidak layak jual pada ${unit}.`,
            finding: `Dari hasil pemeriksaan fisik terhadap item tersebut pada ${shortUnit}, item dinyatakan layak untuk diajukan proses Write Off sesuai rincian di bawah ini:`,
            defaultGroup: 'WRITE OFF',
        },
        {
            key: 'cash_opname',
            label: 'Cash Opname (Kas)',
            subject: 'HASIL PEMERIKSAAN CASH OPNAME',
            intro: `Pada hari ini ${dateFull} Internal Audit telah melakukan Cash Opname atas brankas, kas kasir, dan mutasi setoran pada ${unit}.`,
            finding: `Berdasarkan hasil perhitungan fisik uang tunai dan pencocokan laporan penjualan harian pada ${shortUnit}, terdapat selisih kas sebagai berikut:`,
            defaultGroup: null,
        },
    ];
});

const applyContentTemplate = (tpl) => {
    form.subject = tpl.subject;
    form.intro_text = tpl.intro;
    form.finding_text = tpl.finding;
    if (tpl.defaultGroup && itemGroups.value.length === 0) {
        addItemGroup(tpl.defaultGroup);
    }
};

const storeOptions = computed(() => {
    const entities = (props.options.businessEntities || []).map((e) => ({
        value: `entity:${e.id}`,
        label: e.legal_name,
        hint: [
            `Badan Usaha (Kode: ${e.letter_code})`,
            e.name && e.name !== e.legal_name ? e.name : null,
        ].filter(Boolean).join(' • '),
    }));

    const stores = (props.options.stores || []).map((s) => ({
        value: String(s.id),
        label: `${s.name} (${s.code})`,
        hint: [s.business_entity, s.area].filter(Boolean).join(' • '),
    }));

    return [...entities, ...stores];
});

const unitSelection = ref(
    props.bap?.store_id
        ? String(props.bap.store_id)
        : (props.bap?.location_label ? String(props.bap.location_label).replace(/^PADA\s+/i, '').trim() : '')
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
        entityMode.value = 'preset';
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
    const raw = String(val || '').trim();
    unitSelection.value = raw;

    if (!raw) {
        form.store_id = '';
        return;
    }

    if (raw.startsWith('entity:')) {
        const entityId = raw.slice('entity:'.length);
        const ent = (props.options.businessEntities || []).find((e) => String(e.id) === entityId);
        form.store_id = '';
        if (ent) {
            entityMode.value = 'preset';
            form.business_entity_id = String(ent.id);
            const upperName = ent.legal_name.toUpperCase();
            form.location_label = `PADA ${upperName}`;
            form.intro_text = composeIntro(upperName, '');
            if (!isEdit.value) generateNumber();
        }
        return;
    }

    const store = (props.options.stores || []).find((s) => String(s.id) === raw);
    if (store) {
        form.store_id = String(store.id);
        matchEntityByStore(store.business_entity);
        form.location_label = `PADA TOKO ${store.name.toUpperCase()}`;
        if (store.area) form.city = store.area;
        form.intro_text = composeIntro(store.name.toUpperCase(), store.regional);
        if (!isEdit.value) generateNumber();
        return;
    }

    // Custom typed store / unit / business entity name
    form.store_id = '';
    const upperCustom = raw.toUpperCase();
    form.location_label = `PADA ${upperCustom}`;
    form.intro_text = composeIntro(upperCustom, '');
};

const handleAuditSelect = (val) => {
    form.audit_id = String(val || '');
    const audit = (props.options.audits || []).find((a) => String(a.id) === form.audit_id);
    if (!audit) return;

    if (audit.store_id) {
        form.store_id = String(audit.store_id);
        unitSelection.value = String(audit.store_id);
    }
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
    () => [entityMode.value, form.business_entity_id, form.custom_entity_code, form.bap_date],
    () => {
        if (!isEdit.value) {
            generateNumber();
        }
    }
);

// Item Groups Management
const emptyItemRow = () => ({
    unit_code: '',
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

const isCustomGroupLabel = (label) => !GROUP_CATEGORY_PRESETS.includes(String(label || '').toUpperCase());

const setGroupCategory = (group, category) => {
    if (category === 'CUSTOM') {
        if (!isCustomGroupLabel(group.label)) {
            group.label = '';
        }
    } else {
        group.label = category;
    }
};

const addItemGroup = (label = 'PKP') => {
    itemGroups.value.push({
        label,
        rows: [emptyItemRow()],
        images: [],
        image_urls: [],
        new_images: [],
    });
};

const removeItemGroup = (gIdx) => {
    const group = itemGroups.value[gIdx];
    (group?.new_images || []).forEach((img) => {
        if (img?.previewUrl) URL.revokeObjectURL(img.previewUrl);
    });
    itemGroups.value.splice(gIdx, 1);
};

const handleGroupImagesChange = (gIdx, event) => {
    const files = Array.from(event.target.files || []);
    if (!files.length) return;
    const group = itemGroups.value[gIdx];
    if (!group) return;
    if (!Array.isArray(group.new_images)) group.new_images = [];

    for (const file of files) {
        group.new_images.push({
            file,
            previewUrl: URL.createObjectURL(file),
        });
    }
    event.target.value = '';
};

const removeExistingGroupImage = (gIdx, imgIdx) => {
    const group = itemGroups.value[gIdx];
    if (!group) return;
    group.images.splice(imgIdx, 1);
    group.image_urls.splice(imgIdx, 1);
};

const removeNewGroupImage = (gIdx, imgIdx) => {
    const group = itemGroups.value[gIdx];
    if (!group) return;
    const item = group.new_images[imgIdx];
    if (item?.previewUrl) URL.revokeObjectURL(item.previewUrl);
    group.new_images.splice(imgIdx, 1);
};

const groupHasAnyRows = (group) =>
    (group?.rows || []).some((r) =>
        String(r.item_name || '').trim() !== ''
        || String(r.item_code || '').trim() !== ''
        || String(r.unit_code || '').trim() !== ''
        || Number(r.price || 0) !== 0
        || Number(r.diff || 0) !== 0
        || Number(r.system_stock || 0) !== 0
        || Number(r.real_stock || 0) !== 0
    );

const addItemRow = (gIdx) => {
    itemGroups.value[gIdx].rows.push(emptyItemRow());
};

const removeItemRow = (gIdx, rIdx) => {
    itemGroups.value[gIdx].rows.splice(rIdx, 1);
};

const recalcRow = (row) => {
    const sys = Number(row.system_stock || 0);
    const real = Number(row.real_stock || 0);
    const price = Math.max(0, Number(row.price || 0));
    row.diff = real - sys;
    row.total = Math.round(row.diff * price * 100) / 100;
};

const recalcRowFromDiff = (row) => {
    const diff = Number(row.diff || 0);
    const price = Math.max(0, Number(row.price || 0));
    row.system_stock = 0;
    row.real_stock = 0;
    row.total = Math.round(diff * price * 100) / 100;
};

const recalcRowPriceOnly = (row) => {
    const diff = Number(row.diff || 0);
    const price = Math.max(0, Number(row.price || 0));
    row.total = Math.round(diff * price * 100) / 100;
};

const groupSubtotal = (group) =>
    Math.round((group.rows || []).reduce((acc, r) => acc + Number(r.total || 0), 0) * 100) / 100;

const computedItemsNetTotal = computed(() => {
    let sum = 0;
    for (const g of itemGroups.value) {
        for (const r of g.rows) {
            sum += Number(r.total || 0);
        }
    }
    return Math.round(sum * 100) / 100;
});

const computedItemsLoss = computed(() => {
    if (computedItemsNetTotal.value < 0) {
        return Math.abs(computedItemsNetTotal.value);
    }
    let sum = 0;
    for (const g of itemGroups.value) {
        for (const r of g.rows) {
            if (Number(r.total || 0) < 0) {
                sum += Math.abs(Number(r.total));
            }
        }
    }
    return Math.round(sum * 100) / 100;
});

const applyItemsLossToTotal = () => {
    form.total_loss = computedItemsLoss.value;
};

// Responsibles Management
const addResponsible = () => {
    const remaining = Math.max(0, 100 - totalPercentage.value);
    responsibles.value.push({ name: '', position: '', percentage: remaining, sign: true });
};

const keepLeadershipSignersOnly = () => {
    const pattern = /(kepala|gudang|divisi|head|pimpinan|manager|spv|supervisor)/i;
    let anyMatched = false;
    responsibles.value.forEach((r) => {
        const isLeader = pattern.test(r.position || '');
        r.sign = isLeader;
        if (isLeader) anyMatched = true;
    });
    if (!anyMatched && responsibles.value.length > 0) {
        responsibles.value[0].sign = true;
    }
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
        amount: Math.round(((Number(form.total_loss || 0) * Number(r.percentage || 0)) / 100) * 100) / 100,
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
    table_template: form.table_template,
    item_groups: itemGroups.value.map((g) => ({
        label: g.label,
        rows: g.rows,
        images: g.images || [],
        image_urls: [
            ...(g.image_urls || []),
            ...(g.new_images || []).map((img) => img.previewUrl),
        ],
    })),
    total_loss: Number(form.total_loss || 0),
    loss_narrative: form.loss_narrative,
    responsibles: computedResponsibles.value,
    auditor_name: form.auditor_name,
    auditor_position: form.auditor_position,
    auditor_signature_url: signaturePreviewUrl.value,
    entity: selectedEntity.value,
}));

const submit = () => {
    const isCustom = entityMode.value === 'custom';
    const groupImageFiles = {};
    itemGroups.value.forEach((g, idx) => {
        const files = (g.new_images || []).map((img) => img.file).filter(Boolean);
        if (files.length > 0) {
            groupImageFiles[idx] = files;
        }
    });

    const payloadTransform = (data) => ({
        ...data,
        business_entity_id: isCustom ? '' : data.business_entity_id,
        custom_entity_name: isCustom ? data.custom_entity_name : '',
        custom_entity_code: isCustom ? data.custom_entity_code : '',
        custom_entity_address: isCustom ? data.custom_entity_address : '',
        custom_entity_phone: isCustom ? data.custom_entity_phone : '',
        ...(isEdit.value ? { _method: 'put' } : {}),
        item_groups: JSON.stringify(
            itemGroups.value.map((g) => ({
                label: g.label,
                rows: g.rows,
                images: g.images || [],
            }))
        ),
        group_images: groupImageFiles,
        responsibles: JSON.stringify(computedResponsibles.value),
    });

    const targetUrl = isEdit.value ? route('bap.update', props.bap.id) : route('bap.store');

    form.transform(payloadTransform).post(targetUrl, {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => form.transform((d) => d),
    });
};

const formatRp = (val) => {
    const num = Number(val || 0);
    const hasDecimal = Math.abs(num - Math.round(num)) > 0.001;
    const formatted = Math.abs(num).toLocaleString('id-ID', {
        minimumFractionDigits: hasDecimal ? 2 : 0,
        maximumFractionDigits: hasDecimal ? 2 : 0,
    });
    return `${num < 0 ? '-Rp ' : 'Rp '}${formatted}`;
};

const terbilangWords = (n) => {
    const units = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];
    const num = Math.floor(Math.abs(Number(n || 0)));
    if (num < 12) return units[num];
    if (num < 20) return `${terbilangWords(num - 10)} Belas`;
    if (num < 100) return `${terbilangWords(Math.floor(num / 10))} Puluh ${terbilangWords(num % 10)}`.trim();
    if (num < 200) return `Seratus ${terbilangWords(num - 100)}`.trim();
    if (num < 1000) return `${terbilangWords(Math.floor(num / 100))} Ratus ${terbilangWords(num % 100)}`.trim();
    if (num < 2000) return `Seribu ${terbilangWords(num - 1000)}`.trim();
    if (num < 1000000) return `${terbilangWords(Math.floor(num / 1000))} Ribu ${terbilangWords(num % 1000)}`.trim();
    if (num < 1000000000) return `${terbilangWords(Math.floor(num / 1000000))} Juta ${terbilangWords(num % 1000000)}`.trim();
    if (num < 1000000000000) return `${terbilangWords(Math.floor(num / 1000000000))} Miliar ${terbilangWords(num % 1000000000)}`.trim();
    return `${terbilangWords(Math.floor(num / 1000000000000))} Triliun ${terbilangWords(num % 1000000000000)}`.trim();
};

const formatTerbilangRp = (val) => {
    const num = Math.round(Math.abs(Number(val || 0)));
    if (num <= 0) return 'Nol Rupiah';
    return `${terbilangWords(num)} Rupiah`;
};

const formatDocRp = (val) => {
    const num = Number(val || 0);
    const hasDecimal = Math.abs(num - Math.round(num)) > 0.001;
    const formatted = Math.abs(num).toLocaleString('id-ID', {
        minimumFractionDigits: hasDecimal ? 2 : 0,
        maximumFractionDigits: hasDecimal ? 2 : 0,
    });
    return `Rp ${formatted},-`;
};

const applyLossNarrativePreset = (mode) => {
    const amountStr = formatDocRp(form.total_loss || 0);
    const wordsStr = formatTerbilangRp(form.total_loss || 0);
    if (mode === 'refund') {
        form.loss_narrative = `Nilai yang harus dikembalikan ke perusahaan (rincian nilai & denda), total keseluruhan yang harus dikembalikan ke perusahaan sebesar ${amountStr} (${wordsStr})`;
        return;
    }
    form.loss_narrative = `Berdasarkan hasil klarifikasi tersebut internal audit melakukan pengolahan data dan terdapat selisih Nilai Barang Hilang sebesar ${amountStr} (${wordsStr}).`;
};

const parseIndoNumber = (raw) => {
    const cleaned = String(raw || '').trim().replace(/[.,-]+$/, '');
    if (!cleaned) return null;
    if (/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/.test(cleaned)) {
        return Number(cleaned.replace(/\./g, '').replace(',', '.'));
    }
    if (/^\d+,\d{1,2}$/.test(cleaned)) {
        return Number(cleaned.replace(',', '.'));
    }
    const digits = cleaned.replace(/[^\d]/g, '');
    return digits ? Number(digits) : null;
};

const extractAmountFromNarrative = (text) => {
    const str = String(text || '');
    const sebesarMatches = [...str.matchAll(/sebesar\s*rp\.?\s*([\d.,]+)/gi)];
    if (sebesarMatches.length > 0) {
        const val = parseIndoNumber(sebesarMatches[sebesarMatches.length - 1][1]);
        if (val !== null && !Number.isNaN(val)) return val;
    }

    const rpMatches = [...str.matchAll(/rp\.?\s*([\d.,]+)/gi)];
    if (rpMatches.length > 0) {
        const val = parseIndoNumber(rpMatches[rpMatches.length - 1][1]);
        if (val !== null && !Number.isNaN(val)) return val;
    }

    const unitMatch = str.match(/\b(\d+(?:[.,]\d+)?)\s*(juta|jt|ribu|rb)\b/i);
    if (unitMatch) {
        const base = Number(unitMatch[1].replace(',', '.'));
        if (!Number.isNaN(base)) {
            const mult = /juta|jt/i.test(unitMatch[2]) ? 1_000_000 : 1_000;
            return Math.round(base * mult * 100) / 100;
        }
    }

    return null;
};

const syncingLoss = ref(false);

const handleLossNarrativeInput = () => {
    if (syncingLoss.value) return;
    const parsed = extractAmountFromNarrative(form.loss_narrative);
    if (parsed !== null && Number.isFinite(parsed) && parsed !== Number(form.total_loss || 0)) {
        syncingLoss.value = true;
        form.total_loss = parsed;
        nextTick(() => {
            syncingLoss.value = false;
        });
    }
};

const handleTotalLossInput = () => {
    if (syncingLoss.value) return;
    const text = String(form.loss_narrative || '');
    const pattern = /(sebesar\s+)rp\.?\s*[\d.,]+,-?\s*\([^)]*rupiah\)/i;
    if (text && pattern.test(text)) {
        syncingLoss.value = true;
        const amountStr = formatDocRp(form.total_loss || 0);
        const wordsStr = formatTerbilangRp(form.total_loss || 0);
        form.loss_narrative = text.replace(pattern, `$1${amountStr} (${wordsStr})`);
        nextTick(() => {
            syncingLoss.value = false;
        });
    }
};
</script>

<template>
    <Head :title="isEdit ? `Edit BAP ${bap.number}` : 'Buat BAP Baru'" />

    <AppLayout :title="isEdit ? 'Edit Berita Acara Pemeriksaan' : 'Buat Berita Acara Pemeriksaan'">
        <form @submit.prevent="submit" class="space-y-5">
            <!-- Top Bar -->
            <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
                <div>
                    <div class="flex items-center gap-1.5 text-xs text-gray-500 mb-1">
                        <Link :href="route('bap.index')" class="hover:text-blue-600 transition-colors">
                            Daftar BAP
                        </Link>
                        <span>/</span>
                        <span class="text-gray-800 font-medium">
                            {{ isEdit ? `Edit ${bap.number}` : 'Buat Baru' }}
                        </span>
                    </div>
                    <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">
                        {{ isEdit ? `Edit BAP ${bap.number}` : 'Buat Berita Acara Pemeriksaan Baru' }}
                    </h1>
                    <p class="text-xs text-gray-500 mt-0.5">
                        Kop surat otomatis mengikuti badan usaha yang dipilih.
                    </p>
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

                    <Link
                        :href="isEdit ? route('bap.show', bap.id) : route('bap.index')"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 transition-colors"
                    >
                        ← Kembali
                    </Link>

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
                                    Tarik dari Surat Tugas Audit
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
                                    Toko / Unit / Badan Usaha
                                </label>
                                <SearchableSelect
                                    :model-value="unitSelection"
                                    :options="storeOptions"
                                    placeholder="Pilih toko, badan usaha, atau ketik manual..."
                                    search-placeholder="Cari toko/badan usaha atau ketik manual..."
                                    size="sm"
                                    allow-custom
                                    clearable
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
                                v-model="selectedEntitySelect"
                                required
                                class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-gray-500 focus:ring-gray-500"
                            >
                                <option value="">Pilih Badan Usaha...</option>
                                <option v-for="ent in options.businessEntities" :key="ent.id" :value="String(ent.id)">
                                    {{ ent.legal_name }} (Kode: {{ ent.letter_code }})
                                </option>
                                <option value="__CUSTOM__">+ Ketik Badan Usaha Manual...</option>
                            </select>

                            <div
                                v-if="entityMode === 'custom'"
                                class="mt-2.5 p-3 rounded-lg border border-blue-200 bg-blue-50/40 space-y-2.5"
                            >
                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5">
                                    <div class="sm:col-span-8">
                                        <label for="custom-entity-name" class="block text-[11px] font-medium text-gray-700 mb-1">
                                            Nama Badan Usaha (Ketik Manual) <span class="text-red-500">*</span>
                                        </label>
                                        <input
                                            id="custom-entity-name"
                                            v-model="form.custom_entity_name"
                                            type="text"
                                            required
                                            placeholder="Contoh: CV. COMPLETE SELULAR atau PT. ..."
                                            class="w-full h-8 rounded border-gray-300 bg-white text-xs text-gray-800 focus:border-blue-500 focus:ring-blue-500"
                                        />
                                    </div>
                                    <div class="sm:col-span-4">
                                        <label for="custom-entity-code" class="block text-[11px] font-medium text-gray-700 mb-1">
                                            Kode Nomor Surat
                                        </label>
                                        <input
                                            id="custom-entity-code"
                                            v-model="form.custom_entity_code"
                                            type="text"
                                            maxlength="20"
                                            placeholder="Misal: CS / IA"
                                            class="w-full h-8 rounded border-gray-300 bg-white text-xs text-gray-800 uppercase focus:border-blue-500 focus:ring-blue-500"
                                        />
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                    <div>
                                        <label for="custom-entity-address" class="block text-[11px] font-medium text-gray-700 mb-1">
                                            Alamat Kop
                                        </label>
                                        <input
                                            id="custom-entity-address"
                                            v-model="form.custom_entity_address"
                                            type="text"
                                            placeholder="Alamat perusahaan untuk kop surat..."
                                            class="w-full h-8 rounded border-gray-300 bg-white text-xs text-gray-800 focus:border-blue-500 focus:ring-blue-500"
                                        />
                                    </div>
                                    <div>
                                        <label for="custom-entity-phone" class="block text-[11px] font-medium text-gray-700 mb-1">
                                            No. Telp Kop
                                        </label>
                                        <input
                                            id="custom-entity-phone"
                                            v-model="form.custom_entity_phone"
                                            type="text"
                                            placeholder="No. telepon perusahaan..."
                                            class="w-full h-8 rounded border-gray-300 bg-white text-xs text-gray-800 focus:border-blue-500 focus:ring-blue-500"
                                        />
                                    </div>
                                </div>
                            </div>

                            <div v-if="form.errors.business_entity_id || form.errors.custom_entity_name" class="text-red-600 text-[11px] mt-1">
                                {{ form.errors.business_entity_id || form.errors.custom_entity_name }}
                            </div>
                            <p
                                v-if="entityMode === 'preset' && selectedEntity && !selectedEntity.has_complete_letterhead"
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
                                ref="subjectInput"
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
                                <button
                                    type="button"
                                    @click="applyManualSubjectPrefix"
                                    class="px-2 py-0.5 text-[10px] rounded border border-gray-200 bg-gray-50 text-gray-600 hover:bg-gray-100 hover:text-gray-900 cursor-pointer"
                                >
                                    HASIL PEMERIKSAAN ..... (Ketik Manual)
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
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2">
                            <span class="text-xs font-semibold text-gray-900">3. Narasi Berita Acara</span>
                            <span class="text-[11px] text-gray-500">Pilih template isi cepat atau ubah manual</span>
                        </div>

                        <div>
                            <div class="text-[11px] font-medium text-gray-600 mb-1.5">Template Isi BAP:</div>
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="tpl in contentTemplates"
                                    :key="tpl.key"
                                    type="button"
                                    @click="applyContentTemplate(tpl)"
                                    class="px-2.5 py-1 text-[11px] font-medium rounded border border-gray-200 bg-gray-50 text-gray-700 hover:bg-blue-50 hover:border-blue-300 hover:text-blue-700 transition-colors cursor-pointer"
                                >
                                    {{ tpl.label }}
                                </button>
                            </div>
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
                                Uraian Ketidaksesuaian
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
                    <div class="bg-white rounded-lg border border-gray-200 p-4 sm:p-5 space-y-4 text-xs">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 border-b border-gray-100 pb-3">
                            <div>
                                <div class="text-xs font-semibold text-gray-900">4. Rincian Item Pemeriksaan</div>
                                <p class="text-[11px] text-gray-500 mt-0.5">
                                    Kolom: {{ selectedTemplateOption.columnsSummary }}
                                </p>
                            </div>

                            <!-- Compact Segmented Template Toggle -->
                            <div class="inline-flex p-0.5 bg-gray-100 rounded-lg border border-gray-200/80 shrink-0 self-start sm:self-center">
                                <button
                                    v-for="tplOpt in TABLE_TEMPLATE_OPTIONS"
                                    :key="tplOpt.value"
                                    type="button"
                                    @click="form.table_template = tplOpt.value"
                                    class="px-2.5 py-1 text-[11px] font-medium rounded-md transition-all cursor-pointer whitespace-nowrap"
                                    :class="
                                        form.table_template === tplOpt.value
                                            ? 'bg-white text-gray-900 shadow-2xs'
                                            : 'text-gray-500 hover:text-gray-800'
                                    "
                                >
                                    {{ tplOpt.shortLabel }}
                                </button>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="text-[11px] text-gray-500 mr-1">Tambah Grup:</span>
                            <button
                                v-for="cat in GROUP_CATEGORY_PRESETS"
                                :key="cat"
                                type="button"
                                @click="addItemGroup(cat)"
                                class="px-2.5 py-1 text-[11px] font-medium rounded-md border border-gray-200 bg-white text-gray-700 hover:bg-gray-50 hover:border-gray-300 transition-colors cursor-pointer"
                            >
                                + {{ cat }}
                            </button>
                            <button
                                type="button"
                                @click="addItemGroup('LAINNYA')"
                                class="px-2.5 py-1 text-[11px] font-medium rounded-md border border-dashed border-gray-300 bg-gray-50 text-gray-700 hover:bg-gray-100 transition-colors cursor-pointer"
                            >
                                + Lainnya (Manual)
                            </button>
                        </div>

                        <div v-if="itemGroups.length === 0" class="rounded-md border border-dashed border-gray-200 bg-gray-50/50 px-3 py-2.5 text-[11px] text-gray-500">
                            Belum ada grup tabel item. Pilih salah satu kategori di atas jika ingin melampirkan rincian barang.
                        </div>

                        <div
                            v-for="(group, gIdx) in itemGroups"
                            :key="gIdx"
                            class="border border-gray-200 rounded-lg overflow-hidden bg-white"
                        >
                            <!-- Group Header -->
                            <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 bg-gray-50 border-b border-gray-200">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-xs font-semibold text-gray-700">{{ gIdx + 1 }}.</span>
                                    <select
                                        :value="isCustomGroupLabel(group.label) ? 'CUSTOM' : group.label"
                                        @change="setGroupCategory(group, $event.target.value)"
                                        class="h-7 rounded-md border-gray-300 bg-white text-[11px] font-semibold text-gray-800 py-0 pr-7"
                                    >
                                        <option v-for="cat in GROUP_CATEGORY_PRESETS" :key="cat" :value="cat">
                                            {{ cat }}
                                        </option>
                                        <option value="CUSTOM">LAINNYA (Manual)</option>
                                    </select>
                                    <input
                                        v-if="isCustomGroupLabel(group.label)"
                                        v-model="group.label"
                                        type="text"
                                        placeholder="Ketik nama grup..."
                                        class="w-40 h-7 rounded-md border-gray-300 bg-white text-[11px] font-semibold uppercase"
                                    />
                                </div>
                                <div class="flex flex-wrap items-center gap-3">
                                    <button
                                        type="button"
                                        @click="addItemRow(gIdx)"
                                        class="text-[11px] font-medium text-blue-600 hover:text-blue-800 cursor-pointer"
                                    >
                                        + Tambah Baris
                                    </button>
                                    <label class="inline-flex items-center gap-1 text-[11px] font-medium text-emerald-700 hover:text-emerald-900 cursor-pointer">
                                        + Tambah Gambar
                                        <input
                                            type="file"
                                            accept="image/png,image/jpeg,image/webp"
                                            multiple
                                            class="hidden"
                                            @change="handleGroupImagesChange(gIdx, $event)"
                                        />
                                    </label>
                                    <button
                                        type="button"
                                        @click="removeItemGroup(gIdx)"
                                        class="text-[11px] font-medium text-gray-400 hover:text-red-600 cursor-pointer"
                                    >
                                        Hapus Grup
                                    </button>
                                </div>
                            </div>

                            <!-- Template 1 Rows: Clean 2-Row Structured Card Grid (No Horizontal Overflow) -->
                            <div v-if="form.table_template === 'stock_opname'" class="divide-y divide-gray-100">
                                <div v-for="(row, rIdx) in group.rows" :key="rIdx" class="p-3 space-y-2 hover:bg-gray-50/40">
                                    <div class="grid grid-cols-12 gap-2 items-end">
                                        <div class="col-span-4 sm:col-span-3">
                                            <label class="block text-[10px] font-medium text-gray-500 mb-0.5">Kode Item</label>
                                            <input v-model="row.item_code" type="text" placeholder="29020368" class="w-full h-8 px-2 text-[11px] rounded-md border-gray-300 bg-white" />
                                        </div>
                                        <div class="col-span-8 sm:col-span-5">
                                            <label class="block text-[10px] font-medium text-gray-500 mb-0.5">Nama Barang</label>
                                            <input v-model="row.item_name" type="text" placeholder="Nama produk..." class="w-full h-8 px-2 text-[11px] rounded-md border-gray-300 bg-white" />
                                        </div>
                                        <div class="col-span-6 sm:col-span-2">
                                            <label class="block text-[10px] font-medium text-gray-500 mb-0.5">IMEI</label>
                                            <input v-model="row.imei" type="text" placeholder="-" class="w-full h-8 px-2 text-[11px] rounded-md border-gray-300 bg-white" />
                                        </div>
                                        <div class="col-span-6 sm:col-span-2">
                                            <label class="block text-[10px] font-medium text-gray-500 mb-0.5">Tgl Create</label>
                                            <input v-model="row.created_date" type="text" placeholder="31-May-25" class="w-full h-8 px-2 text-[11px] rounded-md border-gray-300 bg-white" />
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-12 gap-2 items-end">
                                        <div class="col-span-4 sm:col-span-2">
                                            <label class="block text-[10px] font-medium text-gray-500 mb-0.5 text-right">Saldo Akhir</label>
                                            <input v-model.number="row.system_stock" type="number" @input="recalcRow(row)" class="w-full h-8 px-2 text-right text-[11px] rounded-md border-gray-300 bg-white tabular-nums" />
                                        </div>
                                        <div class="col-span-4 sm:col-span-2">
                                            <label class="block text-[10px] font-medium text-gray-500 mb-0.5 text-right">Saldo Real</label>
                                            <input v-model.number="row.real_stock" type="number" @input="recalcRow(row)" class="w-full h-8 px-2 text-right text-[11px] rounded-md border-gray-300 bg-white tabular-nums" />
                                        </div>
                                        <div class="col-span-4 sm:col-span-2">
                                            <label class="block text-[10px] font-medium text-gray-500 mb-0.5 text-right">Selisih</label>
                                            <input v-model.number="row.diff" type="number" @input="recalcRowFromDiff(row)" class="w-full h-8 px-2 text-right font-semibold text-[11px] rounded-md border-gray-300 bg-white tabular-nums" />
                                        </div>
                                        <div class="col-span-6 sm:col-span-3">
                                            <label class="block text-[10px] font-medium text-gray-500 mb-0.5 text-right">Harga Satuan (Rp)</label>
                                            <input v-model.number="row.price" type="number" min="0" step="0.01" @input="recalcRowPriceOnly(row)" class="w-full h-8 px-2 text-right text-[11px] rounded-md border-gray-300 bg-white tabular-nums" />
                                        </div>
                                        <div class="col-span-6 sm:col-span-3 flex items-center justify-between gap-2 h-8 pl-1">
                                            <div class="text-right flex-1">
                                                <div class="text-[10px] text-gray-400 leading-none">Total</div>
                                                <div class="text-[11px] font-semibold text-gray-900 tabular-nums whitespace-nowrap mt-0.5">{{ formatRp(row.total) }}</div>
                                            </div>
                                            <button type="button" @click="removeItemRow(gIdx, rIdx)" title="Hapus baris" class="p-1 text-gray-400 hover:text-red-600 cursor-pointer">✕</button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Template 2 Rows: Clean Proportional Grid (Zero Horizontal Overflow) -->
                            <div v-else class="divide-y divide-gray-100">
                                <div class="hidden sm:grid grid-cols-12 gap-2 px-3 py-1.5 bg-gray-50/60 text-[10px] font-medium text-gray-500 border-b border-gray-100">
                                    <div class="col-span-2">Kode</div>
                                    <div class="col-span-2">Kode Item</div>
                                    <div class="col-span-3">Nama Barang</div>
                                    <div class="col-span-2 text-right">Harga Pokok</div>
                                    <div class="col-span-1 text-right">Selisih</div>
                                    <div class="col-span-2 text-right">Harga</div>
                                </div>
                                <div v-for="(row, rIdx) in group.rows" :key="rIdx" class="p-2.5 sm:px-3 sm:py-2 grid grid-cols-1 sm:grid-cols-12 gap-2 items-center hover:bg-gray-50/40">
                                    <div class="sm:col-span-2">
                                        <label class="sm:hidden block text-[10px] text-gray-500 mb-0.5">Kode</label>
                                        <input v-model="row.unit_code" type="text" placeholder="TPRM" class="w-full h-8 px-2 text-[11px] rounded-md border-gray-300 bg-white" />
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="sm:hidden block text-[10px] text-gray-500 mb-0.5">Kode Item</label>
                                        <input v-model="row.item_code" type="text" placeholder="29020368" class="w-full h-8 px-2 text-[11px] rounded-md border-gray-300 bg-white tabular-nums" />
                                    </div>
                                    <div class="sm:col-span-3">
                                        <label class="sm:hidden block text-[10px] text-gray-500 mb-0.5">Nama Barang</label>
                                        <input v-model="row.item_name" type="text" placeholder="Nama barang..." class="w-full h-8 px-2 text-[11px] rounded-md border-gray-300 bg-white" />
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="sm:hidden block text-[10px] text-gray-500 mb-0.5">Harga Pokok</label>
                                        <input v-model.number="row.price" type="number" min="0" step="0.01" @input="recalcRowFromDiff(row)" class="w-full h-8 px-2 text-right text-[11px] rounded-md border-gray-300 bg-white tabular-nums" />
                                    </div>
                                    <div class="sm:col-span-1">
                                        <label class="sm:hidden block text-[10px] text-gray-500 mb-0.5">Selisih/Koreksi</label>
                                        <input v-model.number="row.diff" type="number" @input="recalcRowFromDiff(row)" class="w-full h-8 px-1.5 text-right font-semibold text-[11px] rounded-md border-gray-300 bg-white tabular-nums" />
                                    </div>
                                    <div class="sm:col-span-2 flex items-center justify-end gap-1.5">
                                        <span class="text-[11px] font-semibold text-gray-900 tabular-nums whitespace-nowrap">{{ formatRp(row.total) }}</span>
                                        <button type="button" @click="removeItemRow(gIdx, rIdx)" title="Hapus baris" class="p-1 text-gray-400 hover:text-red-600 cursor-pointer">✕</button>
                                    </div>
                                </div>
                            </div>

                            <!-- Group Attached Images (Screenshot Tabel / Foto Bukti) -->
                            <div
                                v-if="(group.image_urls || []).length > 0 || (group.new_images || []).length > 0"
                                class="px-3 py-2.5 bg-slate-50/70 border-t border-gray-200 space-y-2"
                            >
                                <div class="text-[10px] font-medium text-gray-600">
                                    Gambar Disisipkan ({{ (group.image_urls?.length || 0) + (group.new_images?.length || 0) }})
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                    <div
                                        v-for="(url, imgIdx) in (group.image_urls || [])"
                                        :key="`ex-${imgIdx}`"
                                        class="relative rounded border border-gray-200 bg-white p-1.5"
                                    >
                                        <img :src="url" alt="Lampiran BAP" class="w-full max-h-40 object-contain rounded" />
                                        <button
                                            type="button"
                                            @click="removeExistingGroupImage(gIdx, imgIdx)"
                                            title="Hapus gambar"
                                            class="absolute top-1 right-1 w-5 h-5 rounded-full bg-white/90 border border-gray-300 text-gray-600 hover:text-red-600 flex items-center justify-center text-[10px] shadow-2xs cursor-pointer"
                                        >
                                            ✕
                                        </button>
                                    </div>
                                    <div
                                        v-for="(item, imgIdx) in (group.new_images || [])"
                                        :key="`new-${imgIdx}`"
                                        class="relative rounded border border-emerald-200 bg-white p-1.5"
                                    >
                                        <img :src="item.previewUrl" alt="Lampiran baru BAP" class="w-full max-h-40 object-contain rounded" />
                                        <button
                                            type="button"
                                            @click="removeNewGroupImage(gIdx, imgIdx)"
                                            title="Hapus gambar"
                                            class="absolute top-1 right-1 w-5 h-5 rounded-full bg-white/90 border border-gray-300 text-gray-600 hover:text-red-600 flex items-center justify-center text-[10px] shadow-2xs cursor-pointer"
                                        >
                                            ✕
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- Group Footer -->
                            <div
                                v-if="groupHasAnyRows(group) || ((group.image_urls?.length || 0) + (group.new_images?.length || 0) === 0)"
                                class="flex items-center justify-between px-3 py-2 bg-gray-50/70 border-t border-gray-200 text-[11px] text-gray-700"
                            >
                                <span class="font-medium">{{ groupSubtotal(group) >= 0 ? `Total NBL ${group.label || 'Grup'}` : `Total NBH ${group.label || 'Grup'}` }}</span>
                                <span class="font-semibold text-gray-900 tabular-nums">{{ formatRp(groupSubtotal(group)) }}</span>
                            </div>
                        </div>

                        <div v-if="itemGroups.length > 0" class="flex flex-wrap items-center justify-between gap-2 pt-1 text-[11px]">
                            <span class="text-gray-600">
                                {{ computedItemsNetTotal >= 0 ? 'Total NBL Keseluruhan' : 'Total NBH Keseluruhan' }}:
                                <strong class="text-gray-900 tabular-nums">{{ formatRp(computedItemsNetTotal) }}</strong>
                            </span>
                            <button
                                v-if="computedItemsLoss > 0"
                                type="button"
                                @click="applyItemsLossToTotal"
                                class="text-blue-600 hover:text-blue-800 font-medium underline cursor-pointer"
                            >
                                Gunakan {{ formatRp(computedItemsLoss) }} ke Total NBH ↓
                            </button>
                        </div>
                    </div>

                    <!-- 5. Nilai Barang Hilang & Penanggung Jawab -->
                    <div class="bg-white rounded-lg border border-gray-200 p-4 sm:p-5 space-y-3.5 text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2">
                            <span class="text-xs font-semibold text-gray-900">5. Nilai Barang Hilang &amp; Penanggung Jawab</span>
                            <div class="flex items-center gap-1.5">
                                <button
                                    v-if="responsibles.length > 1"
                                    type="button"
                                    @click="keepLeadershipSignersOnly"
                                    class="px-2.5 py-1 text-[11px] font-medium rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                                    title="Centang TTD hanya untuk Kepala Toko / Kepala Gudang / Kepala Divisi"
                                >
                                    Hanya TTD Pimpinan
                                </button>
                                <button
                                    type="button"
                                    @click="addResponsible"
                                    class="px-2.5 py-1 text-[11px] font-medium rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                                >
                                    + Tambah Penanggung Jawab
                                </button>
                            </div>
                        </div>

                        <datalist id="bap-signer-positions">
                            <option value="Kepala Toko" />
                            <option value="Kepala Gudang" />
                            <option value="Kepala Divisi" />
                            <option value="Retail Store Head" />
                            <option value="Staff" />
                        </datalist>

                        <div class="space-y-3">
                            <div class="max-w-xs">
                                <label for="bap-loss" class="block text-[11px] font-medium text-gray-600 mb-1">
                                    Total Nilai / NBH (Rp)
                                </label>
                                <input
                                    id="bap-loss"
                                    v-model.number="form.total_loss"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    @input="handleTotalLossInput"
                                    class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-900 font-medium focus:border-gray-500 focus:ring-gray-500"
                                />
                            </div>
                            <div>
                                <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                                    <label for="bap-loss-narrative" class="text-[11px] font-medium text-gray-600">
                                        Narasi Nilai / Pengembalian (Ketik Manual — Setelah Tabel/Gambar)
                                    </label>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <button
                                            type="button"
                                            @click="applyLossNarrativePreset('nbh')"
                                            class="px-2.5 py-1 text-[10px] font-medium rounded border border-gray-200 bg-gray-50 text-gray-700 hover:bg-gray-100 cursor-pointer"
                                        >
                                            Isi Klarifikasi NBH
                                        </button>
                                        <button
                                            type="button"
                                            @click="applyLossNarrativePreset('refund')"
                                            class="px-2.5 py-1 text-[10px] font-medium rounded border border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100 cursor-pointer"
                                        >
                                            Isi Pengembalian + Terbilang
                                        </button>
                                    </div>
                                </div>
                                <textarea
                                    id="bap-loss-narrative"
                                    v-model="form.loss_narrative"
                                    rows="3"
                                    @input="handleLossNarrativeInput"
                                    placeholder="Kosongkan untuk kalimat default NBH, atau ketik manual misal: Nilai yang harus dikembalikan ke perusahaan ... sebesar Rp 1.051.676,- (Satu Juta ... Rupiah)"
                                    class="w-full rounded-lg border-gray-300 bg-white text-xs text-gray-800 leading-relaxed focus:border-gray-500 focus:ring-gray-500"
                                ></textarea>
                            </div>
                        </div>

                        <div class="space-y-2">
                            <div
                                v-for="(person, idx) in responsibles"
                                :key="idx"
                                class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center"
                            >
                                <div class="sm:col-span-3">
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
                                        list="bap-signer-positions"
                                        placeholder="Jabatan (mis. Kepala Toko / Kepala Gudang)"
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
                                <div class="sm:col-span-3 flex items-center justify-between gap-2 text-[11px]">
                                    <span class="font-medium text-gray-800 tabular-nums truncate">
                                        {{ formatRp(computedResponsibles[idx]?.amount || 0) }}
                                    </span>
                                    <label class="inline-flex items-center gap-1 text-gray-600 cursor-pointer shrink-0" title="Tampilkan di kolom tanda tangan Disetujui Oleh">
                                        <input
                                            v-model="person.sign"
                                            type="checkbox"
                                            class="rounded border-gray-300 text-blue-600 focus:ring-blue-500 cursor-pointer"
                                        />
                                        <span>TTD</span>
                                    </label>
                                    <button
                                        v-if="responsibles.length > 1"
                                        type="button"
                                        @click="removeResponsible(idx)"
                                        class="text-gray-400 hover:text-red-600 cursor-pointer shrink-0"
                                    >
                                        ✕
                                    </button>
                                </div>
                            </div>

                            <div class="flex items-center justify-between pt-1 text-[11px] text-gray-500">
                                <span>Hanya baris bertanda <strong>TTD</strong> (cukup Kepala Toko / Gudang / Divisi) yang dicetak di kolom tanda tangan.</span>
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
                                Upload TTD Digital Auditor (PNG/JPG, kosongkan untuk TTD basah)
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
