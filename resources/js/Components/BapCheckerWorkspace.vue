<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import MultiSelectDropdown from '@/Components/MultiSelectDropdown.vue';
import SearchableSelect from '@/Components/SearchableSelect.vue';
import StatusMultiSelect from '@/Components/StatusMultiSelect.vue';

const BapPdfAnnotatorModal = defineAsyncComponent(() => import('@/Components/BapPdfAnnotatorModal.vue'));

const props = defineProps({
    title: { type: String, default: 'Berita Acara Pemeriksaan (BAP)' },
    subtitle: {
        type: String,
        default: 'Seluruh surat BAP & dokumen BAP audit otomatis masuk ke daftar; Checker menentukan Badan Usaha, Beban Gaji, dan pembagian tim NBH.',
    },
    indexRouteName: { type: String, default: 'bap.index' },
    items: { type: Array, default: () => [] },
    salaryRecap: { type: Array, default: () => [] },
    summary: {
        type: Object,
        default: () => ({
            total: 0,
            pending: 0,
            selesai: 0,
            coordinator_unapproved: 0,
            coordinator_pending: 0,
            coordinator_approved: 0,
            checked_count: 0,
            synced_count: 0,
            total_nominal: 0,
            total_nbh: 0,
            total_nbl: 0,
            total_write_off_amount: 0,
            total_write_off_count: 0,
            total_nbh_allocation: 0,
            entity_breakdown: [],
        }),
    },
    filters: {
        type: Object,
        default: () => ({
            search: '',
            bap_number: '',
            audit_category_id: '',
            business_entity: '',
            salary_entity: '',
            period_label: '',
            date_range: '',
            date_from: '',
            date_to: '',
            status: '',
            coordinator_status: '',
            so_result_type: '',
            sort_by: 'bap_date',
            sort_dir: 'desc',
        }),
    },
    unsyncedBapCount: { type: Number, default: 0 },
    options: {
        type: Object,
        default: () => ({
            auditCategories: [],
            coordinators: [],
            bapNumberOptions: [],
            businessEntities: [],
            burdenEntities: [],
            entityCodes: {},
            maxNumbers: {},
            soResultTypes: [],
            stores: [],
            picSuggestions: [],
            hrdPicSuggestions: [],
            periodOptions: [],
        }),
    },
    defaultPic: { type: String, default: '' },
    today: { type: String, default: '' },
    canManageChecker: { type: Boolean, default: false },
    showCreateBapButton: { type: Boolean, default: false },
    showLettersTab: { type: Boolean, default: false },
    letters: { type: Array, default: () => [] },
});

const page = usePage();
const userRoles = computed(() => page.props.auth?.user?.roles || []);
const currentUserName = computed(() => page.props.auth?.user?.name || '');
const canEdit = computed(() =>
    Boolean(props.canManageChecker || userRoles.value.includes('admin'))
);
const canEditBapNumber = computed(() =>
    Boolean(canEdit.value || userRoles.value.includes('coordinator'))
);
const pdfAnnotatorOpen = ref(false);
const previewCacheKey = ref(0);

const ROMAN_MONTHS = ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
const activeTab = ref('register'); // 'register' | 'nbh_recap' | 'letters'
const syncingBaps = ref(false);

const picOptions = computed(() =>
    (props.options.picSuggestions || []).map((name) => ({ value: name, label: name }))
);

const storeCodeOptions = computed(() =>
    (props.options.stores || []).map((st) => ({
        value: st.code,
        label: st.code,
        hint: st.name,
    }))
);

const burdenEntityOptions = computed(() =>
    (props.options.burdenEntities || props.options.businessEntities || []).map((name) => ({
        value: name,
        label: name,
    }))
);

const hrdPicOptions = computed(() =>
    (props.options.hrdPicSuggestions || []).map((name) => ({ value: name, label: name }))
);

const periodSelectOptions = computed(() =>
    (props.options.periodOptions || []).map((p) => ({ value: p, label: p }))
);

const bapNumberSelectOptions = computed(() =>
    (props.options.bapNumberOptions || []).map((num) => ({ value: String(num), label: `No. ${num}` }))
);

const businessEntityFilterOptions = computed(() =>
    (props.options.burdenEntities || []).map((ent) => ({ value: ent, label: ent, shortLabel: ent }))
);

// --- Filters & Sorting ---
const search = ref(props.filters.search || '');
const bapNumberFilter = ref(props.filters.bap_number || '');
const auditCategoryId = ref(props.filters.audit_category_id || '');
const businessEntity = ref(props.filters.business_entity || '');
const computePresetDates = (rangeKey) => {
    const presetDays = { '7d': 7, '30d': 30, '45d': 45, '90d': 90 };
    if (!presetDays[rangeKey]) return { from: '', to: '' };
    const base = props.today && /^\d{4}-\d{2}-\d{2}$/.test(props.today)
        ? new Date(`${props.today}T00:00:00`)
        : new Date();
    const start = new Date(base);
    start.setDate(start.getDate() - presetDays[rangeKey]);
    const toIso = (dt) => `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}-${String(dt.getDate()).padStart(2, '0')}`;
    return { from: toIso(start), to: toIso(base) };
};

const initialDateBounds = props.filters.date_range && props.filters.date_range !== 'custom'
    ? computePresetDates(props.filters.date_range)
    : { from: props.filters.date_from || '', to: props.filters.date_to || '' };

const salaryEntity = ref(props.filters.salary_entity || '');
const periodLabel = ref(props.filters.period_label || '');
const dateRange = ref(props.filters.date_range || '');
const dateFrom = ref(initialDateBounds.from);
const dateTo = ref(initialDateBounds.to);
const statusFilter = ref(props.filters.status || '');
const coordinatorStatusFilter = ref(props.filters.coordinator_status || '');
const soResultFilter = ref(props.filters.so_result_type || '');
const sortValue = ref(`${props.filters.sort_by || 'bap_date'}|${props.filters.sort_dir || 'desc'}`);

const hasActiveFilter = computed(() =>
    Boolean(
        search.value
        || bapNumberFilter.value
        || auditCategoryId.value
        || businessEntity.value
        || salaryEntity.value
        || periodLabel.value
        || dateRange.value
        || dateFrom.value
        || dateTo.value
        || statusFilter.value
        || coordinatorStatusFilter.value
        || soResultFilter.value
    )
);

const SHORT_MONTHS_ID = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const formatShortDateId = (isoStr) => {
    if (!isoStr || !/^\d{4}-\d{2}-\d{2}$/.test(isoStr)) return isoStr || '';
    const [y, m, d] = isoStr.split('-');
    return `${parseInt(d, 10)} ${SHORT_MONTHS_ID[parseInt(m, 10) - 1] || m} ${y}`;
};

const showEntityBreakdown = ref(true);

const hasDateOrPeriodFilter = computed(() =>
    Boolean(dateRange.value || dateFrom.value || dateTo.value || periodLabel.value)
);

const activePeriodLabel = computed(() => {
    if (dateFrom.value && dateTo.value) {
        return `${formatShortDateId(dateFrom.value)} – ${formatShortDateId(dateTo.value)}`;
    }
    if (dateFrom.value) {
        return `Mulai ${formatShortDateId(dateFrom.value)}`;
    }
    if (dateTo.value) {
        return `Sampai ${formatShortDateId(dateTo.value)}`;
    }
    if (periodLabel.value) {
        return `Periode ${periodLabel.value}`;
    }
    return '';
});

const entityBreakdownRows = computed(() =>
    Array.isArray(props.summary?.entity_breakdown) ? props.summary.entity_breakdown : []
);

const selectedBusinessEntities = computed(() =>
    String(businessEntity.value || '')
        .split('||')
        .map((v) => v.trim())
        .filter(Boolean)
);

const isEntityBreakdownSelected = (entityName) =>
    selectedBusinessEntities.value.includes(entityName);

const toggleEntityBreakdownFilter = (entityName) => {
    if (selectedBusinessEntities.value.length === 1 && selectedBusinessEntities.value[0] === entityName) {
        businessEntity.value = '';
    } else {
        businessEntity.value = entityName;
    }
    applyFilter();
};

const handlePeriodChange = () => {
    if (periodLabel.value) {
        dateRange.value = '';
        dateFrom.value = '';
        dateTo.value = '';
    }
    applyFilter();
};

const handleDatePresetSelect = (event) => {
    const val = event?.target?.value || '';
    if (!val) {
        dateRange.value = '';
        dateFrom.value = '';
        dateTo.value = '';
        applyFilter();
        return;
    }
    periodLabel.value = '';
    dateRange.value = val;
    const bounds = computePresetDates(val);
    dateFrom.value = bounds.from;
    dateTo.value = bounds.to;
    applyFilter();
};

const handleCustomDateChange = () => {
    if (dateFrom.value || dateTo.value) {
        periodLabel.value = '';
        dateRange.value = 'custom';
    } else {
        dateRange.value = '';
    }
    applyFilter();
};

const buildFilterParams = () => {
    const [sort_by, sort_dir] = (sortValue.value || 'bap_date|desc').split('|');
    const params = {
        sort_by: sort_by || 'bap_date',
        sort_dir: sort_dir || 'desc',
    };
    if (search.value.trim()) params.search = search.value.trim();
    if (bapNumberFilter.value.trim()) params.bap_number = bapNumberFilter.value.trim();
    if (auditCategoryId.value) params.audit_category_id = auditCategoryId.value;
    if (businessEntity.value) params.business_entity = businessEntity.value;
    if (salaryEntity.value) params.salary_entity = salaryEntity.value;
    if (periodLabel.value) params.period_label = periodLabel.value;
    if (dateRange.value) params.date_range = dateRange.value;
    if (dateRange.value === 'custom' && dateFrom.value) params.date_from = dateFrom.value;
    if (dateRange.value === 'custom' && dateTo.value) params.date_to = dateTo.value;
    if (statusFilter.value) params.status = statusFilter.value;
    if (coordinatorStatusFilter.value) params.coordinator_status = coordinatorStatusFilter.value;
    if (soResultFilter.value) params.so_result_type = soResultFilter.value;
    return params;
};

const toggleSummaryCoordinatorFilter = () => {
    coordinatorStatusFilter.value = coordinatorStatusFilter.value === 'UNAPPROVED' ? '' : 'UNAPPROVED';
    applyFilter();
};

const toggleSummaryCheckerFilter = (targetStatus) => {
    statusFilter.value = statusFilter.value === targetStatus ? '' : targetStatus;
    applyFilter();
};

const coordinatorBadgeClass = (coordStatus) => {
    if (coordStatus === 'APPROVED') return 'bg-emerald-50 text-emerald-700 border border-emerald-200';
    if (coordStatus === 'PENDING') return 'bg-amber-50 text-amber-700 border border-amber-200';
    if (coordStatus === 'REJECTED') return 'bg-red-50 text-red-700 border border-red-200';
    if (coordStatus === 'NOT_REQUESTED') return 'bg-gray-100 text-gray-600 border border-gray-300';
    return 'text-gray-400';
};

const coordinatorShortLabel = (item) => {
    if (item.coordinator_status === 'APPROVED') return 'Approved';
    if (item.coordinator_status === 'PENDING') return 'Menunggu';
    if (item.coordinator_status === 'REJECTED') return 'Ditolak';
    if (item.coordinator_status === 'NOT_REQUESTED') return 'Belum';
    return '-';
};

const applyFilter = () => {
    currentPage.value = 1;
    nbhCurrentPage.value = 1;
    router.get(route(props.indexRouteName), buildFilterParams(), {
        preserveState: true,
        replace: true,
    });
};

const toggleNumberSort = () => {
    sortValue.value = sortValue.value === 'bap_number|asc' ? 'bap_number|desc' : 'bap_number|asc';
    applyFilter();
};

const toggleEntitySort = () => {
    sortValue.value = sortValue.value === 'business_entity|asc' ? 'business_entity|desc' : 'business_entity|asc';
    applyFilter();
};

const resetFilter = () => {
    search.value = '';
    bapNumberFilter.value = '';
    auditCategoryId.value = '';
    businessEntity.value = '';
    salaryEntity.value = '';
    periodLabel.value = '';
    dateRange.value = '';
    dateFrom.value = '';
    dateTo.value = '';
    statusFilter.value = '';
    coordinatorStatusFilter.value = '';
    soResultFilter.value = '';
    sortValue.value = 'bap_date|desc';
    currentPage.value = 1;
    nbhCurrentPage.value = 1;
    router.get(route(props.indexRouteName), {}, { preserveState: false });
};

const exportExcelUrl = computed(() => route('bap-numbers.export-excel', buildFilterParams()));
const exportSequenceUrl = computed(() =>
    route('bap-numbers.export-excel', { ...buildFilterParams(), type: 'sequence' })
);

const syncExistingBaps = () => {
    syncingBaps.value = true;
    router.post(route('bap-numbers.sync-baps'), {}, {
        preserveScroll: true,
        onFinish: () => {
            syncingBaps.value = false;
        },
    });
};

// --- Flattened Rekap NBH Rows ---
const nbhSheetRows = computed(() => {
    const out = [];
    let no = 1;

    for (const record of props.items) {
        const rows = Array.isArray(record.nbh_items) && record.nbh_items.length > 0
            ? record.nbh_items
            : [null];

        rows.forEach((emp, idx) => {
            out.push({
                key: `${record.id}-${emp?.id ?? 'empty'}-${idx}`,
                no: no++,
                is_first: idx === 0,
                record,
                emp,
                salary_entity: emp?.salary_burden_entity || record.salary_burden_entity,
                hrd_pic: emp?.hrd_pic || record.hrd_pic || '',
            });
        });
    }

    return out;
});

const salaryRecapGrandTotal = computed(() =>
    props.salaryRecap.reduce((sum, g) => sum + Number(g.total_amount || 0), 0)
);

const showSalaryRecap = ref(true);
const nbhCurrentPage = ref(1);
const nbhTotalPages = computed(() => Math.max(1, Math.ceil(nbhSheetRows.value.length / perPage)));
const paginatedNbhRows = computed(() => {
    const start = (nbhCurrentPage.value - 1) * perPage;
    return nbhSheetRows.value.slice(start, start + perPage);
});
const nbhPageRangeText = computed(() => {
    if (!nbhSheetRows.value.length) return '0 baris';
    const start = (nbhCurrentPage.value - 1) * perPage + 1;
    const end = Math.min(nbhCurrentPage.value * perPage, nbhSheetRows.value.length);
    return `Menampilkan ${start}-${end} dari ${nbhSheetRows.value.length} baris`;
});

const filterBySalaryEntity = (entityName) => {
    salaryEntity.value = salaryEntity.value === entityName ? '' : entityName;
    nbhCurrentPage.value = 1;
    applyFilter();
};

watch(
    () => nbhSheetRows.value.length,
    () => {
        if (nbhCurrentPage.value > nbhTotalPages.value) {
            nbhCurrentPage.value = nbhTotalPages.value;
        }
    }
);

// --- Pagination ---
const perPage = 25;
const currentPage = ref(1);
const totalPages = computed(() => Math.max(1, Math.ceil(props.items.length / perPage)));
const paginatedItems = computed(() => {
    const start = (currentPage.value - 1) * perPage;
    return props.items.slice(start, start + perPage);
});
const pageRangeText = computed(() => {
    if (!props.items.length) return '0 data';
    const start = (currentPage.value - 1) * perPage + 1;
    const end = Math.min(currentPage.value * perPage, props.items.length);
    return `Menampilkan ${start}–${end} dari ${props.items.length} data`;
});

watch(
    () => props.items.length,
    () => {
        if (currentPage.value > totalPages.value) {
            currentPage.value = totalPages.value;
        }
    }
);

const formatRp = (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID', {
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
});

const formatBapSegments = (value) => {
    const text = String(value || '').trim();
    if (!text) return [];
    const parts = text.split('/');
    return parts.map((part, idx) => (idx < parts.length - 1 ? `${part}/` : part));
};

const extractReceiptFkt = (value) => {
    const text = String(value || '');
    const match = text.match(/FKT\s*:\s*[A-Z0-9\-\/]+/i);
    return match ? match[0].replace(/\s+/g, '') : '';
};

const receiptSummary = (value) => {
    const text = String(value || '').trim();
    if (!text) return '-';
    const fkt = extractReceiptFkt(text);
    if (fkt) return fkt;
    const firstLine = text.split(/\r?\n/).map((line) => line.trim()).find(Boolean) || '';
    return firstLine || '-';
};

const itemKeteranganList = (item) => {
    const notes = [];
    if (Array.isArray(item.nbh_items)) {
        for (const emp of item.nbh_items) {
            const note = String(emp?.notes || '').trim();
            if (note && !notes.includes(note)) {
                notes.push(note);
            }
        }
    }
    if (!notes.length) {
        const fallback = String(item.instruction || item.write_off_note || '').trim();
        if (fallback) notes.push(fallback);
    }
    return notes;
};

const buildFormattedNumber = (num, entityName, dateStr) => {
    const seq = Number(num) || 1;
    const seqStr = String(seq).padStart(3, '0');
    const code = (props.options.entityCodes?.[entityName] || 'IA').toUpperCase();
    const parts = (dateStr || props.today || '').split('-');
    const year = parts[0] || String(new Date().getFullYear());
    const monthIdx = parseInt(parts[1] || String(new Date().getMonth() + 1), 10);
    const roman = ROMAN_MONTHS[monthIdx] || 'I';
    return `${seqStr}/INTERNAL AUDIT/${code}/${roman}/${year}`;
};

const suggestNextNumber = (entityName, dateStr) => {
    if (!entityName) return 1;
    const year = (dateStr || props.today || '').split('-')[0] || String(new Date().getFullYear());
    const key = `${entityName}|${year}`;
    return (Number(props.options.maxNumbers?.[key]) || 0) + 1;
};

// --- Modal Checker NBH ---
const checkerModalOpen = ref(false);
const checkerRecord = ref(null);
const showPreviewPane = ref(true);
const activePreviewDoc = ref('bap');

const hasAnyPreview = computed(() =>
    Boolean(checkerRecord.value?.preview_url || checkerRecord.value?.lhp_preview_url)
);

const activePreviewMeta = computed(() => {
    const rec = checkerRecord.value;
    if (!rec) return null;

    if (activePreviewDoc.value === 'lhp' && rec.lhp_preview_url) {
        return {
            doc: 'lhp',
            label: 'Preview LHP',
            name: rec.lhp_name || 'Dokumen LHP',
            url: rec.lhp_preview_url,
            openUrl: rec.lhp_url || rec.lhp_preview_url,
            type: rec.lhp_preview_type || 'other',
            available: Boolean(rec.lhp_preview_available),
        };
    }

    if (rec.preview_url) {
        return {
            doc: 'bap',
            label: 'Preview BAP',
            name: rec.attachment_name || 'Dokumen BAP',
            url: rec.preview_url,
            openUrl: rec.attachment_url || rec.preview_url,
            type: rec.preview_type || 'other',
            available: Boolean(rec.preview_available),
        };
    }

    if (rec.lhp_preview_url) {
        return {
            doc: 'lhp',
            label: 'Preview LHP',
            name: rec.lhp_name || 'Dokumen LHP',
            url: rec.lhp_preview_url,
            openUrl: rec.lhp_url || rec.lhp_preview_url,
            type: rec.lhp_preview_type || 'other',
            available: Boolean(rec.lhp_preview_available),
        };
    }

    return null;
});
const checkerForm = useForm({
    bank_burden_entity: '',
    salary_burden_entity: '',
    so_result_types: [],
    store_code: '',
    location_name: '',
    refnote: '',
    receipt_proof: '',
    write_off_note: '',
    nominal: 0,
    nbl_amount: 0,
    nbh_additional_amount: 0,
    instruction: '',
    hrd_pic: '',
    period_label: '',
    is_checked: true,
    nbh_items: [],
});

const emptyNbhRow = (defaultSalaryEntity = '') => ({
    nik: '',
    employee_name: '',
    position: '',
    percentage: '',
    amount: 0,
    salary_burden_entity: defaultSalaryEntity,
    hrd_pic: '',
    notes: '',
});

const openCheckerModal = (item, preferredDoc = 'bap', initialPanel = 'checker') => {
    checkerRecord.value = item;
    checkerPaneTab.value = initialPanel === 'notes' ? 'notes' : 'checker';
    editingInlineNumber.value = false;
    inlineNumberForm.clearErrors();
    inlineNumberForm.bap_number = item.bap_number || '';
    inlineNumberForm.formatted_bap_number = item.formatted_bap_number || '';
    inlineNumberForm.business_entity = item.bank_burden_entity || item.primary_business_entity || '';
    prepareRevisionNoteForm(item);
    checkerForm.clearErrors();
    checkerForm.bank_burden_entity = item.bank_burden_entity || item.primary_business_entity || '';
    checkerForm.salary_burden_entity = item.salary_burden_entity || checkerForm.bank_burden_entity || '';
    checkerForm.so_result_types = Array.isArray(item.so_result_types) ? [...item.so_result_types] : [];
    checkerForm.store_code = item.store_code || '';
    checkerForm.location_name = item.location_name || item.location_display || '';
    checkerForm.refnote = item.refnote || '';
    checkerForm.receipt_proof = item.receipt_proof || '';
    checkerForm.write_off_note = item.write_off_note || '';
    checkerForm.nominal = Number(item.nominal || 0);
    checkerForm.nbl_amount = Number(item.nbl_amount || 0);
    checkerForm.nbh_additional_amount = Number(item.nbh_additional_amount || 0);
    checkerForm.instruction = item.instruction || '';
    checkerForm.hrd_pic = item.hrd_pic || '';
    checkerForm.period_label = item.period_label || '';
    checkerForm.is_checked = item.status === 'SELESAI' || Boolean(item.is_checked);
    checkerForm.nbh_items = Array.isArray(item.nbh_items) && item.nbh_items.length > 0
        ? item.nbh_items.map((r) => ({
            nik: r.nik || '',
            employee_name: r.employee_name || '',
            position: r.position || '',
            percentage: r.percentage ?? '',
            amount: Number(r.amount || 0),
            salary_burden_entity: r.salary_burden_entity || '',
            hrd_pic: r.hrd_pic || '',
            notes: r.notes || '',
        }))
        : (Number(item.nominal || 0) > 0 ? [emptyNbhRow('')] : []);

    activePreviewDoc.value = preferredDoc === 'lhp' && item.lhp_preview_url
        ? 'lhp'
        : (item.preview_url ? 'bap' : (item.lhp_preview_url ? 'lhp' : 'bap'));
    showPreviewPane.value = Boolean(item.preview_url || item.lhp_preview_url);
    checkerModalOpen.value = true;
};

const closeCheckerModal = () => {
    checkerModalOpen.value = false;
    checkerRecord.value = null;
};

const addCheckerEmployeeRow = () => {
    checkerForm.nbh_items.push(emptyNbhRow(''));
};

const removeCheckerEmployeeRow = (idx) => {
    checkerForm.nbh_items.splice(idx, 1);
};

const splitCheckerEqually = () => {
    const validRows = checkerForm.nbh_items.filter((r) => String(r.employee_name || '').trim() !== '');
    const count = validRows.length || checkerForm.nbh_items.length;
    if (count === 0) return;

    const total = Number(checkerForm.nominal || 0) + Number(checkerForm.nbh_additional_amount || 0);
    const base = Math.floor((total / count) * 100) / 100;
    const targetList = validRows.length ? validRows : checkerForm.nbh_items;

    let running = 0;
    targetList.forEach((row, idx) => {
        if (idx === targetList.length - 1) {
            row.amount = Math.round((total - running) * 100) / 100;
        } else {
            row.amount = base;
            running += base;
        }
    });
};

const matchSalaryToBankEntity = () => {
    checkerForm.salary_burden_entity = checkerForm.bank_burden_entity;
};

const checkerItemsTotal = computed(() =>
    checkerForm.nbh_items.reduce((sum, r) => sum + Number(r.amount || 0), 0)
);

const checkerTargetNbh = computed(() =>
    Number(checkerForm.nominal || 0) + Number(checkerForm.nbh_additional_amount || 0)
);

const checkerSplitDiff = computed(() =>
    Math.round((checkerTargetNbh.value - checkerItemsTotal.value) * 100) / 100
);

const submitChecker = () => {
    if (!checkerRecord.value) return;

    checkerForm
        .transform((d) => ({
            ...d,
            nbh_items: (d.nbh_items || []).filter((r) => String(r.employee_name || '').trim() !== ''),
        }))
        .put(route('bap-numbers.checker', checkerRecord.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                closeCheckerModal();
            },
        });
};

// --- Checker Right-Pane Tab, Inline Edit Nomor BAP & Badan Usaha, & Catatan Revisi + Gambar ---
const checkerPaneTab = ref('checker'); // 'checker' | 'notes'
const editingInlineNumber = ref(false);
const inlineNumberForm = useForm({
    bap_number: '',
    formatted_bap_number: '',
    business_entity: '',
});

const inlineEntityOptions = computed(() => {
    const base = [...(props.options?.burdenEntities || props.options?.businessEntities || [])];
    const current = String(inlineNumberForm.business_entity || checkerRecord.value?.bank_burden_entity || '').trim();
    if (current && !base.includes(current)) {
        base.unshift(current);
    }
    return base;
});

const revisionFileInputRef = ref(null);
const revisionPreviewUrl = ref(null);
const revisionActionBusyId = ref(null);
const lightboxImage = ref(null); // { url, name }
const revisionForm = useForm({
    coordinator_id: '',
    note: '',
    send_whatsapp: true,
    attachment: null,
});

const coordinatorSelectList = computed(() => props.options?.coordinators || []);
const selectedRevisionCoordinator = computed(() =>
    coordinatorSelectList.value.find((c) => String(c.id) === String(revisionForm.coordinator_id)) || null
);

// Keep checkerRecord synced with fresh props.items after inline number edit or revision note submit
watch(
    () => props.items,
    (nextItems) => {
        if (!checkerRecord.value) return;
        const fresh = (nextItems || []).find((it) => it.id === checkerRecord.value.id);
        if (fresh) {
            checkerRecord.value = fresh;
        }
    },
    { deep: true }
);

const clearRevisionAttachment = () => {
    if (revisionPreviewUrl.value) {
        URL.revokeObjectURL(revisionPreviewUrl.value);
        revisionPreviewUrl.value = null;
    }
    revisionForm.attachment = null;
    if (revisionFileInputRef.value) {
        revisionFileInputRef.value.value = '';
    }
};

const prepareRevisionNoteForm = (item) => {
    clearRevisionAttachment();
    revisionForm.reset();
    revisionForm.clearErrors();
    const names = (item?.coordinator_names || []).map((n) => String(n).trim().toLowerCase());
    const matched = coordinatorSelectList.value.find((c) => names.includes(String(c.name).trim().toLowerCase()));
    revisionForm.coordinator_id = matched ? String(matched.id) : '';
    revisionForm.send_whatsapp = Boolean(matched?.has_phone);
};

const onRevisionCoordinatorChange = () => {
    revisionForm.send_whatsapp = Boolean(selectedRevisionCoordinator.value?.has_phone);
};

const setRevisionAttachmentFile = (file) => {
    clearRevisionAttachment();
    if (!file) return;
    revisionForm.attachment = file;
    if (String(file.type || '').startsWith('image/')) {
        revisionPreviewUrl.value = URL.createObjectURL(file);
    }
};

const handleRevisionFileChange = (event) => {
    const file = event.target?.files?.[0] || null;
    setRevisionAttachmentFile(file);
};

const handleRevisionPaste = (event) => {
    const clipItems = event.clipboardData?.items || [];
    for (const ci of clipItems) {
        if (ci.kind === 'file' && String(ci.type || '').startsWith('image/')) {
            const rawFile = ci.getAsFile();
            if (rawFile) {
                const ext = rawFile.type.split('/')[1] || 'png';
                const namedFile = new File([rawFile], `screenshot-bap-${Date.now()}.${ext}`, { type: rawFile.type });
                setRevisionAttachmentFile(namedFile);
                event.preventDefault();
                return;
            }
        }
    }
};

const openInlineNumberEdit = () => {
    if (!checkerRecord.value || !canEditBapNumber.value) return;
    inlineNumberForm.clearErrors();
    inlineNumberForm.bap_number = checkerRecord.value.bap_number || '';
    inlineNumberForm.formatted_bap_number = checkerRecord.value.formatted_bap_number || '';
    inlineNumberForm.business_entity = checkerRecord.value.bank_burden_entity || checkerRecord.value.primary_business_entity || '';
    editingInlineNumber.value = true;
};

const submitInlineNumberEdit = () => {
    if (!checkerRecord.value || !canEditBapNumber.value) return;
    inlineNumberForm.patch(route('bap-numbers.update-number', checkerRecord.value.id), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            if (inlineNumberForm.business_entity) {
                checkerForm.bank_burden_entity = inlineNumberForm.business_entity;
                if (!checkerForm.salary_burden_entity || checkerForm.salary_burden_entity === checkerRecord.value?.bank_burden_entity) {
                    checkerForm.salary_burden_entity = inlineNumberForm.business_entity;
                }
            }
            editingInlineNumber.value = false;
        },
    });
};

const submitRevisionNote = () => {
    if (!checkerRecord.value || !canEdit.value) return;
    revisionForm.post(route('bap-numbers.revision-notes.store', checkerRecord.value.id), {
        preserveScroll: true,
        preserveState: true,
        forceFormData: true,
        onSuccess: () => {
            revisionForm.note = '';
            clearRevisionAttachment();
            revisionForm.clearErrors();
        },
    });
};

const toggleRevisionNoteResolved = (noteRow) => {
    if (!canEdit.value || revisionActionBusyId.value) return;
    revisionActionBusyId.value = noteRow.id;
    router.patch(route('bap-numbers.revision-notes.resolve', noteRow.id), {}, {
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            revisionActionBusyId.value = null;
        },
    });
};

const deleteRevisionNote = (noteRow) => {
    if (!canEdit.value || revisionActionBusyId.value) return;
    revisionActionBusyId.value = noteRow.id;
    router.delete(route('bap-numbers.revision-notes.destroy', noteRow.id), {
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            revisionActionBusyId.value = null;
        },
    });
};

// --- Quick Upload File BAP (Admin Only) ---
const quickBapUploadInputRef = ref(null);
const quickUploadTargetId = ref(null);
const quickUploadBusyId = ref(null);

const triggerQuickBapUpload = (item) => {
    if (!canEdit.value || !item || quickUploadBusyId.value) return;
    quickUploadTargetId.value = item.id;
    if (quickBapUploadInputRef.value) {
        quickBapUploadInputRef.value.value = '';
        quickBapUploadInputRef.value.click();
    }
};

const handleQuickBapUploadChange = (event) => {
    const file = event.target?.files?.[0];
    const targetId = quickUploadTargetId.value;
    if (quickBapUploadInputRef.value) {
        quickBapUploadInputRef.value.value = '';
    }
    if (!file || !targetId || !canEdit.value) {
        quickUploadTargetId.value = null;
        return;
    }

    quickUploadBusyId.value = targetId;
    const payload = new FormData();
    payload.append('bap_file', file);

    router.post(route('bap-numbers.upload-bap', targetId), payload, {
        forceFormData: true,
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            previewCacheKey.value++;
            if (checkerModalOpen.value && checkerRecord.value?.id === targetId) {
                activePreviewDoc.value = 'bap';
                showPreviewPane.value = true;
            }
        },
        onFinish: () => {
            quickUploadBusyId.value = null;
            quickUploadTargetId.value = null;
        },
    });
};

// --- Modal Form (Manual Register Create / Edit) ---
const modalOpen = ref(false);
const editingId = ref(null);
const existingAttachment = ref({ name: null, url: null });
const fileInputRef = ref(null);
const manualNumberEdited = ref(false);
const manualFormatEdited = ref(false);

const form = useForm({
    bap_date: props.today || new Date().toISOString().slice(0, 10),
    business_entities: [],
    bap_number: 1,
    formatted_bap_number: '',
    pic: props.defaultPic || '',
    store_code: '',
    purpose: '',
    so_result_types: [],
    nominal: 0,
    status: 'PENDING',
    attachment: null,
    remove_attachment: false,
});

const openCreateModal = () => {
    editingId.value = null;
    existingAttachment.value = { name: null, url: null };
    manualNumberEdited.value = false;
    manualFormatEdited.value = false;
    form.clearErrors();
    form.bap_date = props.today || new Date().toISOString().slice(0, 10);
    form.business_entities = [];
    form.bap_number = 1;
    form.formatted_bap_number = '';
    form.pic = props.defaultPic || '';
    form.store_code = '';
    form.purpose = '';
    form.so_result_types = [];
    form.nominal = 0;
    form.status = 'PENDING';
    form.attachment = null;
    form.remove_attachment = false;
    if (fileInputRef.value) fileInputRef.value.value = '';
    modalOpen.value = true;
};

const openEditModal = (item) => {
    editingId.value = item.id;
    existingAttachment.value = {
        name: item.has_manual_attachment ? item.attachment_name : null,
        url: item.has_manual_attachment ? item.attachment_url : null,
    };
    manualNumberEdited.value = true;
    manualFormatEdited.value = true;
    form.clearErrors();
    form.bap_date = item.bap_date || props.today;
    form.business_entities = Array.isArray(item.business_entities) ? [...item.business_entities] : [];
    form.bap_number = item.bap_number || 1;
    form.formatted_bap_number = item.formatted_bap_number || '';
    form.pic = item.pic || '';
    form.store_code = item.store_code || '';
    form.purpose = item.purpose || '';
    form.so_result_types = Array.isArray(item.so_result_types) ? [...item.so_result_types] : [];
    form.nominal = item.nominal ?? 0;
    form.status = item.status || 'PENDING';
    form.attachment = null;
    form.remove_attachment = false;
    if (fileInputRef.value) fileInputRef.value.value = '';
    modalOpen.value = true;
};

const closeModal = () => {
    modalOpen.value = false;
};

watch(
    () => [form.business_entities[0], form.bap_date],
    ([primaryEntity, bapDate]) => {
        if (!modalOpen.value || !primaryEntity) return;
        if (!editingId.value && !manualNumberEdited.value) {
            form.bap_number = suggestNextNumber(primaryEntity, bapDate);
        }
        if (!manualFormatEdited.value) {
            form.formatted_bap_number = buildFormattedNumber(form.bap_number, primaryEntity, bapDate);
        }
    }
);

watch(
    () => form.bap_number,
    (newNum) => {
        if (!modalOpen.value || !form.business_entities.length) return;
        if (!manualFormatEdited.value) {
            form.formatted_bap_number = buildFormattedNumber(newNum, form.business_entities[0], form.bap_date);
        }
    }
);

const regenerateFormat = () => {
    const primary = form.business_entities[0];
    if (!primary) return;
    if (!editingId.value && !form.bap_number) {
        form.bap_number = suggestNextNumber(primary, form.bap_date);
    }
    form.formatted_bap_number = buildFormattedNumber(form.bap_number, primary, form.bap_date);
    manualFormatEdited.value = false;
};

const handleFileChange = (event) => {
    const file = event.target?.files?.[0] || null;
    form.attachment = file;
    if (file) {
        form.remove_attachment = false;
    }
};

const clearSelectedFile = () => {
    form.attachment = null;
    if (fileInputRef.value) fileInputRef.value.value = '';
};

const submitForm = () => {
    const isEditing = Boolean(editingId.value);
    const url = isEditing
        ? route('bap-numbers.update', editingId.value)
        : route('bap-numbers.store');

    form.transform((d) => {
        const payload = {
            bap_date: d.bap_date,
            business_entities: JSON.stringify(d.business_entities || []),
            bap_number: d.bap_number,
            formatted_bap_number: d.formatted_bap_number,
            pic: d.pic,
            store_code: d.store_code || '',
            purpose: d.purpose,
            so_result_types: JSON.stringify(d.so_result_types || []),
            nominal: d.nominal === '' || d.nominal === null ? 0 : d.nominal,
            status: d.status,
            remove_attachment: d.remove_attachment ? 1 : 0,
        };
        if (d.attachment instanceof File) {
            payload.attachment = d.attachment;
        }
        if (isEditing) {
            payload._method = 'put';
        }
        return payload;
    }).post(url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            closeModal();
        },
    });
};

// --- Delete Confirmation ---
const confirmModal = ref({
    show: false,
    title: '',
    message: '',
    action: null,
});

const askDelete = (item) => {
    confirmModal.value = {
        show: true,
        title: 'Hapus Nomor BAP Audit',
        message: `Hapus data "${item.formatted_bap_number}" (${item.bank_burden_entity || item.primary_business_entity})?`,
        action: () =>
            router.delete(route('bap-numbers.destroy', item.id), {
                preserveScroll: true,
            }),
    };
};

const askDeleteLetter = (bap) => {
    confirmModal.value = {
        show: true,
        title: 'Hapus Berita Acara Pemeriksaan',
        message: `Apakah Anda yakin ingin menghapus BAP "${bap.number}"?`,
        action: () => router.delete(route('bap.destroy', bap.id), { preserveScroll: true }),
    };
};

const handleConfirm = () => {
    if (confirmModal.value.action) {
        confirmModal.value.action();
    }
    confirmModal.value.show = false;
};
</script>

<template>
    <div class="space-y-4">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">
                    {{ title }}
                </h1>
                <p class="text-xs text-gray-500 mt-1">
                    {{ subtitle }}
                </p>
            </div>

            <div v-if="canEdit" class="flex flex-wrap items-center gap-2 shrink-0">
                <a
                    :href="exportSequenceUrl"
                    class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-800 hover:bg-gray-50 transition-colors"
                >
                    <svg class="w-4 h-4 text-gray-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                    </svg>
                    Download No. Urut BAP
                </a>

                <a
                    :href="exportExcelUrl"
                    class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-800 hover:bg-gray-50 transition-colors"
                >
                    <svg class="w-4 h-4 text-gray-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                    </svg>
                    Download Rekap NBH
                </a>

                <button
                    type="button"
                    @click="openCreateModal"
                    class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-800 hover:bg-gray-50 transition-colors cursor-pointer"
                >
                    + Input Manual
                </button>

                <Link
                    v-if="showCreateBapButton"
                    :href="route('bap.create')"
                    class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors"
                >
                    + Buat BAP Baru
                </Link>
            </div>
        </div>

        <!-- Compact Summary Strip -->
        <div class="bg-white rounded-lg border border-gray-200 grid grid-cols-2 lg:grid-cols-5 divide-y lg:divide-y-0 sm:divide-x divide-gray-200 overflow-hidden">
            <div class="px-4 py-3">
                <div class="text-[11px] text-gray-500 uppercase tracking-wide">Total BAP</div>
                <div class="text-base font-semibold text-gray-900 tabular-nums mt-0.5">{{ summary.total }}</div>
            </div>
            <button
                type="button"
                @click="toggleSummaryCoordinatorFilter"
                class="px-4 py-3 text-left transition-colors cursor-pointer"
                :class="coordinatorStatusFilter === 'UNAPPROVED' ? 'bg-amber-50/70' : 'hover:bg-gray-50/70'"
                title="Klik untuk filter BAP yang belum di-approve Koordinator"
            >
                <div class="text-[11px] text-gray-500 uppercase tracking-wide">Belum Approve Koord.</div>
                <div class="flex items-baseline gap-2 mt-0.5">
                    <span
                        class="text-base font-semibold tabular-nums"
                        :class="(summary.coordinator_unapproved || 0) > 0 ? 'text-amber-700' : 'text-gray-900'"
                    >
                        {{ summary.coordinator_unapproved ?? 0 }}
                    </span>
                    <span v-if="(summary.coordinator_pending || 0) > 0" class="text-[11px] text-amber-600 tabular-nums">
                        ({{ summary.coordinator_pending }} menunggu)
                    </span>
                </div>
            </button>
            <button
                type="button"
                @click="toggleSummaryCheckerFilter('PENDING')"
                class="px-4 py-3 text-left transition-colors cursor-pointer"
                :class="statusFilter === 'PENDING' ? 'bg-blue-50/60' : 'hover:bg-gray-50/70'"
                title="Klik untuk filter Checker Pending"
            >
                <div class="text-[11px] text-gray-500 uppercase tracking-wide">Checker Pending</div>
                <div class="text-base font-semibold text-gray-900 tabular-nums mt-0.5">{{ summary.pending }}</div>
            </button>
            <button
                type="button"
                @click="toggleSummaryCheckerFilter('SELESAI')"
                class="px-4 py-3 text-left transition-colors cursor-pointer"
                :class="statusFilter === 'SELESAI' ? 'bg-blue-50/60' : 'hover:bg-gray-50/70'"
                title="Klik untuk filter Checker Selesai"
            >
                <div class="text-[11px] text-gray-500 uppercase tracking-wide">Checker Selesai</div>
                <div class="text-base font-semibold text-gray-900 tabular-nums mt-0.5">{{ summary.selesai }}</div>
            </button>
            <div class="px-4 py-3 col-span-2 lg:col-span-1">
                <div class="text-[11px] text-gray-500 uppercase tracking-wide">Total Pembagian Tim</div>
                <div class="text-base font-semibold text-gray-900 tabular-nums mt-0.5">{{ formatRp(summary.total_nbh_allocation) }}</div>
            </div>
        </div>

        <!-- Ringkasan NBH / NBL / Write Off per Badan Usaha (muncul otomatis saat tanggal atau periode dipilih) -->
        <div
            v-if="hasDateOrPeriodFilter"
            class="bg-white rounded-lg border border-gray-200 overflow-hidden"
        >
            <div class="px-4 py-2.5 bg-gray-50/60 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2 text-xs">
                    <span class="font-semibold text-gray-900">Ringkasan per Badan Usaha</span>
                    <span class="text-gray-300">·</span>
                    <span class="text-gray-500 tabular-nums">{{ activePeriodLabel }}</span>
                </div>
                <button
                    type="button"
                    @click="showEntityBreakdown = !showEntityBreakdown"
                    class="text-xs font-medium text-gray-500 hover:text-gray-900 transition-colors cursor-pointer"
                >
                    {{ showEntityBreakdown ? 'Sembunyikan' : `Tampilkan (${entityBreakdownRows.length})` }}
                </button>
            </div>

            <div v-if="showEntityBreakdown">
                <div v-if="!entityBreakdownRows.length" class="px-4 py-5 text-center text-xs text-gray-500">
                    Tidak ada data BAP pada rentang tanggal / periode yang dipilih.
                </div>
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-xs border-collapse">
                        <thead>
                            <tr class="border-b border-gray-200 bg-white text-[11px] font-medium uppercase tracking-wide text-gray-500">
                                <th class="px-4 py-2 text-left">Badan Usaha</th>
                                <th class="px-3 py-2 text-right w-20">BAP</th>
                                <th class="px-3 py-2 text-right">NBH</th>
                                <th class="px-3 py-2 text-right">Pembagian Tim</th>
                                <th class="px-3 py-2 text-right">NBL</th>
                                <th class="px-4 py-2 text-right">Write Off / Koreksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr
                                v-for="row in entityBreakdownRows"
                                :key="'ent-sum-' + row.entity"
                                @click="toggleEntityBreakdownFilter(row.entity)"
                                class="transition-colors cursor-pointer"
                                :class="isEntityBreakdownSelected(row.entity)
                                    ? 'bg-blue-50/50'
                                    : 'hover:bg-gray-50/80'"
                                title="Klik untuk filter daftar BAP berdasarkan badan usaha ini"
                            >
                                <td
                                    class="px-4 py-2 font-medium"
                                    :class="isEntityBreakdownSelected(row.entity) ? 'text-blue-700' : 'text-gray-900'"
                                >
                                    {{ row.entity }}
                                </td>
                                <td class="px-3 py-2 text-right tabular-nums text-gray-600">
                                    {{ row.bap_count }}
                                </td>
                                <td
                                    class="px-3 py-2 text-right tabular-nums"
                                    :class="row.nbh_total > 0 ? 'font-medium text-gray-900' : 'text-gray-300'"
                                    :title="row.nbh_additional > 0 ? `Pemeriksaan: ${formatRp(row.nbh_exam)} + Tambahan: ${formatRp(row.nbh_additional)}` : ''"
                                >
                                    {{ row.nbh_total > 0 ? formatRp(row.nbh_total) : '–' }}
                                </td>
                                <td
                                    class="px-3 py-2 text-right tabular-nums"
                                    :class="row.allocation_total > 0 ? 'font-medium text-gray-900' : 'text-gray-300'"
                                >
                                    {{ row.allocation_total > 0 ? formatRp(row.allocation_total) : '–' }}
                                </td>
                                <td
                                    class="px-3 py-2 text-right tabular-nums"
                                    :class="row.nbl_total > 0 ? 'font-medium text-gray-900' : 'text-gray-300'"
                                >
                                    {{ row.nbl_total > 0 ? formatRp(row.nbl_total) : '–' }}
                                </td>
                                <td
                                    class="px-4 py-2 text-right tabular-nums"
                                    :class="(row.write_off_amount > 0 || row.write_off_count > 0) ? 'font-medium text-gray-900' : 'text-gray-300'"
                                    :title="(row.write_off_notes || []).join(' | ')"
                                >
                                    <template v-if="row.write_off_amount > 0">
                                        {{ formatRp(row.write_off_amount) }}
                                        <span class="text-[11px] font-normal text-gray-400 ml-1">({{ row.write_off_count }})</span>
                                    </template>
                                    <template v-else-if="row.write_off_count > 0">
                                        {{ row.write_off_count }} BAP
                                    </template>
                                    <template v-else>
                                        –
                                    </template>
                                </td>
                            </tr>
                        </tbody>
                        <tfoot v-if="entityBreakdownRows.length > 1">
                            <tr class="border-t border-gray-200 bg-gray-50/70 font-semibold text-gray-900 tabular-nums">
                                <td class="px-4 py-2 text-left">Total</td>
                                <td class="px-3 py-2 text-right">{{ summary.total }}</td>
                                <td class="px-3 py-2 text-right">{{ (summary.total_nbh || 0) > 0 ? formatRp(summary.total_nbh) : '–' }}</td>
                                <td class="px-3 py-2 text-right">{{ (summary.total_nbh_allocation || 0) > 0 ? formatRp(summary.total_nbh_allocation) : '–' }}</td>
                                <td class="px-3 py-2 text-right">{{ (summary.total_nbl || 0) > 0 ? formatRp(summary.total_nbl) : '–' }}</td>
                                <td class="px-4 py-2 text-right">
                                    <template v-if="(summary.total_write_off_amount || 0) > 0">
                                        {{ formatRp(summary.total_write_off_amount) }}
                                        <span class="text-[11px] font-normal text-gray-500 ml-1">({{ summary.total_write_off_count }})</span>
                                    </template>
                                    <template v-else-if="(summary.total_write_off_count || 0) > 0">
                                        {{ summary.total_write_off_count }} BAP
                                    </template>
                                    <template v-else>
                                        –
                                    </template>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        <!-- View Tabs -->
        <div class="border-b border-gray-200 flex items-center justify-between gap-4 text-xs">
            <div class="flex items-center gap-6">
                <button
                    type="button"
                    @click="activeTab = 'register'"
                    class="py-2.5 border-b-2 -mb-px transition-colors cursor-pointer"
                    :class="activeTab === 'register'
                        ? 'border-blue-600 font-semibold text-gray-900'
                        : 'border-transparent font-medium text-gray-500 hover:text-gray-900'"
                >
                    Daftar BAP ({{ items.length }})
                </button>
                <button
                    type="button"
                    @click="activeTab = 'nbh_recap'"
                    class="py-2.5 border-b-2 -mb-px transition-colors cursor-pointer"
                    :class="activeTab === 'nbh_recap'
                        ? 'border-blue-600 font-semibold text-gray-900'
                        : 'border-transparent font-medium text-gray-500 hover:text-gray-900'"
                >
                    Rekap NBH ({{ nbhSheetRows.length }})
                </button>
                <button
                    v-if="showLettersTab"
                    type="button"
                    @click="activeTab = 'letters'"
                    class="py-2.5 border-b-2 -mb-px transition-colors cursor-pointer"
                    :class="activeTab === 'letters'
                        ? 'border-blue-600 font-semibold text-gray-900'
                        : 'border-transparent font-medium text-gray-500 hover:text-gray-900'"
                >
                    Surat Buat BAP ({{ letters.length }})
                </button>
            </div>

            <button
                v-if="hasActiveFilter"
                type="button"
                @click="resetFilter"
                class="text-xs font-medium text-blue-600 hover:text-blue-800 hover:underline cursor-pointer shrink-0"
            >
                Reset filter
            </button>
        </div>

        <!-- Filter Bar (Clean 2-Row Aligned Grid) -->
        <div class="bg-white rounded-lg border border-gray-200 p-3 space-y-2">
            <!-- Row 1: Search + Unified Date Range + Division + Sort -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2">
                <div class="lg:col-span-4">
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Cari BAP, unit, PIC, tim..."
                        class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                        @keyup.enter="applyFilter"
                    />
                </div>

                <!-- Unified Date Range + Quick Preset Box -->
                <div class="sm:col-span-2 lg:col-span-4">
                    <div class="flex items-center h-9 rounded-lg border border-gray-300 bg-white overflow-hidden focus-within:border-blue-500 focus-within:ring-1 focus-within:ring-blue-500">
                        <input
                            v-model="dateFrom"
                            type="date"
                            aria-label="Dari Tanggal"
                            title="Dari Tanggal BAP"
                            class="w-full min-w-0 h-full px-2 text-xs border-0 bg-transparent focus:ring-0 tabular-nums text-gray-700"
                            @change="handleCustomDateChange"
                        />
                        <span class="text-[11px] text-gray-400 shrink-0 px-0.5">–</span>
                        <input
                            v-model="dateTo"
                            type="date"
                            aria-label="Sampai Tanggal"
                            title="Sampai Tanggal BAP"
                            class="w-full min-w-0 h-full px-2 text-xs border-0 bg-transparent focus:ring-0 tabular-nums text-gray-700"
                            @change="handleCustomDateChange"
                        />
                        <select
                            :value="dateRange === 'custom' ? '' : dateRange"
                            aria-label="Preset Rentang Hari"
                            title="Pilih cepat rentang hari"
                            class="h-full pl-2 pr-6 text-xs border-0 border-l border-gray-200 bg-gray-50/80 text-gray-700 font-medium focus:ring-0 shrink-0 cursor-pointer"
                            @change="handleDatePresetSelect"
                        >
                            <option value="">Semua</option>
                            <option value="7d">7 Hari</option>
                            <option value="30d">30 Hari</option>
                            <option value="45d">45 Hari</option>
                            <option value="90d">90 Hari</option>
                        </select>
                    </div>
                </div>

                <div class="lg:col-span-2">
                    <select
                        v-model="auditCategoryId"
                        class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                        @change="applyFilter"
                    >
                        <option value="">Semua Divisi</option>
                        <option v-for="cat in options.auditCategories" :key="'cat-' + cat.id" :value="cat.id">
                            {{ cat.name }}
                        </option>
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <select
                        v-model="sortValue"
                        class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                        @change="applyFilter"
                    >
                        <option value="bap_date|desc">Urut: Terbaru</option>
                        <option value="bap_date|asc">Urut: Terlama</option>
                        <option value="bap_number|asc">No. Urut (1-9)</option>
                        <option value="bap_number|desc">No. Urut (9-1)</option>
                        <option value="business_entity|asc">Badan Usaha (A-Z)</option>
                        <option value="business_entity|desc">Badan Usaha (Z-A)</option>
                        <option value="nominal|desc">Nominal Tertinggi</option>
                    </select>
                </div>
            </div>

            <!-- Row 2: 6 Equal-Width Attribute Filters (100% Aligned) -->
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2">
                <div>
                    <SearchableSelect
                        v-model="bapNumberFilter"
                        :options="bapNumberSelectOptions"
                        size="form"
                        clearable
                        placeholder="No. Urut"
                        search-placeholder="Cari no. urut..."
                        @change="applyFilter"
                    />
                </div>

                <div>
                    <StatusMultiSelect
                        v-model="businessEntity"
                        :options="businessEntityFilterOptions"
                        separator="||"
                        placeholder="Badan Usaha"
                        header-text="Pilih 1 atau lebih Badan Usaha"
                        size="md"
                        rounded="rounded-lg"
                        searchable
                        @change="applyFilter"
                    />
                </div>

                <div>
                    <select
                        v-model="salaryEntity"
                        class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                        @change="applyFilter"
                    >
                        <option value="">Beban Gaji</option>
                        <option v-for="ent in options.burdenEntities" :key="'sal-' + ent" :value="ent">
                            {{ ent }}
                        </option>
                    </select>
                </div>

                <div>
                    <select
                        v-model="periodLabel"
                        class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                        @change="handlePeriodChange"
                    >
                        <option value="">Periode</option>
                        <option v-for="p in options.periodOptions" :key="'per-' + p" :value="p">
                            {{ p }}
                        </option>
                    </select>
                </div>

                <div>
                    <select
                        v-model="coordinatorStatusFilter"
                        class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                        @change="applyFilter"
                    >
                        <option value="">St. Koordinator</option>
                        <option value="UNAPPROVED">Koord: Belum Approved</option>
                        <option value="PENDING">Koord: Menunggu</option>
                        <option value="NOT_REQUESTED">Koord: Belum Diajukan</option>
                        <option value="REJECTED">Koord: Dikembalikan</option>
                        <option value="APPROVED">Koord: Approved</option>
                    </select>
                </div>

                <div>
                    <select
                        v-model="statusFilter"
                        class="w-full h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                        @change="applyFilter"
                    >
                        <option value="">St. Checker</option>
                        <option value="PENDING">Checker: Pending</option>
                        <option value="SELESAI">Checker: Selesai</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- TAB 1: REGISTER BAP & CHECKER -->
        <div v-if="activeTab === 'register'" class="bg-white rounded-lg border border-gray-200 overflow-hidden">
            <div v-if="!items.length" class="p-10 text-center space-y-2">
                <div class="text-sm font-medium text-gray-900">Belum ada data BAP</div>
                <p class="text-xs text-gray-500">
                    BAP yang diunggah dari audit atau dibuat lewat <strong>+ Buat BAP Baru</strong> akan muncul otomatis di sini.
                </p>
            </div>

            <template v-else>
                <!-- Mobile & Tablet Card View -->
                <div class="lg:hidden divide-y divide-gray-200">
                    <div v-for="item in paginatedItems" :key="`m-${item.id}`" class="p-3.5 space-y-2 text-xs bg-white">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="font-semibold text-gray-900 tabular-nums">{{ item.formatted_bap_number }}</div>
                                <div class="text-[11px] text-gray-500 tabular-nums mt-0.5">
                                    {{ item.bap_date_display }} | No. {{ item.bap_number }}
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center justify-end gap-1 shrink-0">
                                <span
                                    v-if="item.coordinator_status && item.coordinator_status !== 'MANUAL'"
                                    class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-medium"
                                    :class="coordinatorBadgeClass(item.coordinator_status)"
                                >
                                    Koord: {{ coordinatorShortLabel(item) }}
                                </span>
                                <span
                                    class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-medium"
                                    :class="item.status === 'SELESAI'
                                        ? 'bg-blue-50 text-blue-700 border border-blue-200'
                                        : 'bg-gray-100 text-gray-700 border border-gray-300'"
                                >
                                    Checker: {{ item.status === 'SELESAI' ? 'Selesai' : 'Pending' }}
                                </span>
                            </div>
                        </div>

                        <div
                            v-if="item.coordinator_status && item.coordinator_status !== 'MANUAL' && item.coordinator_status !== 'APPROVED' && item.coordinator_names?.length"
                            class="text-[11px] text-amber-700"
                        >
                            Koordinator: <span class="font-medium">{{ item.coordinator_names.join(', ') }}</span>
                        </div>

                        <div class="grid grid-cols-2 gap-2 bg-gray-50 rounded p-2 text-[11px]">
                            <div>
                                <span class="text-gray-500 block">Beban Bank NBH</span>
                                <span class="font-medium text-gray-900">{{ item.bank_burden_entity }}</span>
                            </div>
                            <div>
                                <span class="text-gray-500 block">Beban Gaji</span>
                                <span class="font-medium text-gray-900">{{ item.salary_burden_entity }}</span>
                            </div>
                        </div>

                        <div class="text-[11px] text-gray-600">
                            Toko: <span class="font-medium text-gray-800">{{ item.location_display }}</span>
                            | PIC: <span class="text-gray-800">{{ item.pic }}</span>
                            <span v-if="item.hrd_pic"> | HRD: <span class="font-medium text-gray-800">{{ item.hrd_pic }}</span></span>
                        </div>

                        <div class="text-xs text-gray-800 leading-snug">
                            {{ item.refnote || item.purpose }}
                        </div>

                        <div v-if="item.nbh_items.length" class="text-[11px] text-gray-600">
                            Pembagian Tim: <span class="font-medium text-gray-900">{{ item.nbh_items.map((r) => r.employee_name).join(', ') }}</span>
                        </div>
                        <div v-if="itemKeteranganList(item).length" class="text-[11px] text-gray-600">
                            Keterangan: <span class="text-gray-800">{{ itemKeteranganList(item).join('; ') }}</span>
                        </div>
                        <div v-if="item.receipt_proof" class="text-[11px] text-gray-600">
                            Bukti Penyetrukan:
                            <button
                                type="button"
                                @click="openCheckerModal(item)"
                                class="font-medium text-blue-600 hover:underline ml-1 cursor-pointer"
                            >
                                {{ receiptSummary(item.receipt_proof) }}
                            </button>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 pt-1.5 border-t border-gray-100">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="font-semibold text-gray-900 tabular-nums">{{ formatRp(item.nominal) }}</span>
                                <span
                                    v-for="(jenis, jIdx) in (item.so_result_types || [])"
                                    :key="`m-jenis-${item.id}-${jIdx}`"
                                    class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium border"
                                    :class="jenis === 'KESESUAIAN'
                                        ? 'bg-blue-50 text-blue-700 border-blue-200'
                                        : 'bg-gray-100 text-gray-700 border-gray-300'"
                                >
                                    {{ jenis }}
                                </span>
                                <span v-if="item.nbh_items.length" class="text-[11px] text-gray-500 tabular-nums">
                                    ({{ item.nbh_items.length }} orang)
                                </span>
                            </div>
                            <div class="flex items-center gap-2">
                                <a
                                    v-if="item.attachment_url && item.attachment_name"
                                    :href="item.attachment_url"
                                    target="_blank"
                                    rel="noopener"
                                    class="text-xs font-medium text-blue-600 hover:underline"
                                >
                                    BAP
                                </a>
                                <span v-if="item.attachment_url && item.attachment_name && item.lhp_url" class="text-gray-300">|</span>
                                <a
                                    v-if="item.lhp_url"
                                    :href="item.lhp_url"
                                    target="_blank"
                                    rel="noopener"
                                    :title="item.lhp_name || 'Lampiran LHP'"
                                    class="text-xs font-medium text-blue-600 hover:underline"
                                >
                                    LHP
                                </a>
                                <a
                                    v-if="item.bap_id && item.bap_pdf_url"
                                    :href="item.bap_pdf_url"
                                    class="text-xs font-medium text-gray-700 hover:underline"
                                >
                                    PDF
                                </a>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 pt-1 text-xs">
                            <button
                                type="button"
                                @click="openCheckerModal(item)"
                                class="font-medium text-blue-600 hover:text-blue-800 underline underline-offset-2 cursor-pointer"
                            >
                                {{ canEdit ? 'Isi NBH' : 'Detail' }}
                            </button>
                            <button
                                v-if="canEdit || (item.revision_notes && item.revision_notes.length)"
                                type="button"
                                @click="openCheckerModal(item, 'bap', 'notes')"
                                class="font-medium text-gray-700 hover:text-blue-600 underline underline-offset-2 cursor-pointer"
                            >
                                {{ item.open_revision_count > 0 ? `Catatan (${item.open_revision_count})` : 'Catatan' }}
                            </button>
                            <template v-if="canEdit">
                                <button
                                    type="button"
                                    :disabled="quickUploadBusyId === item.id"
                                    @click="triggerQuickBapUpload(item)"
                                    class="font-medium text-blue-600 hover:text-blue-800 underline underline-offset-2 disabled:opacity-50 cursor-pointer"
                                >
                                    {{ quickUploadBusyId === item.id ? 'Mengunggah...' : ((item.bap_id || item.attachment_url) ? 'Ganti BAP' : 'Upload BAP') }}
                                </button>
                                <button
                                    type="button"
                                    @click="openEditModal(item)"
                                    class="font-medium text-gray-700 hover:text-gray-950 underline underline-offset-2 cursor-pointer"
                                >
                                    Edit
                                </button>
                                <button
                                    type="button"
                                    @click="askDelete(item)"
                                    class="font-medium text-red-600 hover:text-red-800 underline underline-offset-2 cursor-pointer"
                                >
                                    Hapus
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- Desktop Table View -->
                <div class="hidden lg:block overflow-x-auto">
                    <table class="w-full min-w-[1140px] table-fixed text-left text-xs border-collapse">
                        <thead class="bg-slate-50 text-slate-700 uppercase text-[10.5px] font-semibold tracking-[0.02em] leading-tight border-b border-gray-200">
                            <tr>
                                <th class="w-[3.5%] px-1 py-2.5 text-center align-middle whitespace-nowrap">
                                    <button
                                        type="button"
                                        @click="toggleNumberSort"
                                        class="inline-flex items-center justify-center gap-0.5 uppercase hover:text-blue-600 cursor-pointer"
                                        :class="sortValue.startsWith('bap_number|') ? 'text-blue-600' : ''"
                                        title="Urutkan No. Urut BAP"
                                    >
                                        <span>No</span>
                                        <svg class="w-3 h-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path
                                                v-if="sortValue === 'bap_number|asc'"
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                stroke-width="2"
                                                d="M5 15l7-7 7 7"
                                            />
                                            <path
                                                v-else-if="sortValue === 'bap_number|desc'"
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                stroke-width="2"
                                                d="M19 9l-7 7-7-7"
                                            />
                                            <path
                                                v-else
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                stroke-width="2"
                                                d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4"
                                            />
                                        </svg>
                                    </button>
                                </th>
                                <th class="w-[11%] px-1.5 py-2.5 align-middle">Format BAP</th>
                                <th class="w-[7.5%] px-1.5 py-2.5 align-middle">Unit</th>
                                <th class="w-[7.5%] px-1.5 py-2.5 align-middle">
                                    <button
                                        type="button"
                                        @click="toggleEntitySort"
                                        class="inline-flex items-center gap-0.5 uppercase hover:text-blue-600 cursor-pointer text-left leading-tight"
                                        :class="sortValue.startsWith('business_entity|') ? 'text-blue-600' : ''"
                                        title="Urutkan Badan Usaha"
                                    >
                                        <span>Badan Usaha</span>
                                        <svg class="w-3 h-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path
                                                v-if="sortValue === 'business_entity|asc'"
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                stroke-width="2"
                                                d="M5 15l7-7 7 7"
                                            />
                                            <path
                                                v-else-if="sortValue === 'business_entity|desc'"
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                stroke-width="2"
                                                d="M19 9l-7 7-7-7"
                                            />
                                            <path
                                                v-else
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                stroke-width="2"
                                                d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4"
                                            />
                                        </svg>
                                    </button>
                                </th>
                                <th class="w-[7%] px-1.5 py-2.5 align-middle">PIC Audit</th>
                                <th class="w-[7.5%] px-1.5 py-2.5 align-middle">Pembagian Tim</th>
                                <th class="w-[7.5%] px-1.5 py-2.5 align-middle">Keterangan</th>
                                <th class="w-[9.5%] px-1.5 py-2.5 align-middle">Penyetrukan</th>
                                <th class="w-[6%] px-1 py-2.5 text-center align-middle">Jenis</th>
                                <th class="w-[6.5%] px-1.5 py-2.5 text-right align-middle">NBH</th>
                                <th class="w-[8%] px-1 py-2.5 text-center align-middle">Koord.</th>
                                <th class="w-[6.5%] px-1 py-2.5 text-center align-middle">Checker</th>
                                <th class="w-[5%] px-1 py-2.5 text-center align-middle">File</th>
                                <th class="w-[7%] px-1.5 py-2.5 text-center align-middle">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            <tr
                                v-for="item in paginatedItems"
                                :key="item.id"
                                class="hover:bg-gray-50/80 transition-colors"
                            >
                                <td class="px-1.5 py-3 text-center align-top tabular-nums font-semibold text-gray-800">
                                    {{ item.bap_number }}
                                </td>
                                <td class="px-2 py-3 align-top">
                                    <button
                                        type="button"
                                        @click="openCheckerModal(item)"
                                        class="block w-full font-semibold text-blue-600 hover:underline tabular-nums text-left leading-snug break-words cursor-pointer"
                                    >
                                        <template v-for="(seg, sIdx) in formatBapSegments(item.formatted_bap_number)" :key="sIdx">{{ seg }}<wbr v-if="sIdx < formatBapSegments(item.formatted_bap_number).length - 1" /></template>
                                    </button>
                                    <div class="text-[11px] text-gray-500 mt-0.5 tabular-nums">
                                        {{ item.bap_date_display }}
                                    </div>
                                </td>
                                <td class="px-2 py-3 align-top">
                                    <div class="font-medium text-gray-900 leading-snug break-words">
                                        {{ item.location_display }}
                                    </div>
                                </td>
                                <td class="px-2 py-3 align-top">
                                    <div class="text-gray-800 leading-snug break-words">
                                        {{ item.bank_burden_entity }}
                                    </div>
                                    <div
                                        v-if="item.salary_burden_entity && item.salary_burden_entity !== item.bank_burden_entity"
                                        class="text-[11px] text-blue-700 font-medium mt-0.5 leading-snug break-words"
                                    >
                                        Gaji: {{ item.salary_burden_entity }}
                                    </div>
                                </td>
                                <td class="px-2 py-3 align-top">
                                    <div class="text-gray-800 leading-snug break-words">
                                        {{ item.pic }}
                                    </div>
                                </td>
                                <td class="px-2 py-3 align-top">
                                    <template v-if="item.nbh_items.length">
                                        <div class="space-y-0.5">
                                            <div
                                                v-for="(emp, idx) in item.nbh_items"
                                                :key="`team-${item.id}-${idx}`"
                                                class="font-medium text-gray-900 leading-snug break-words"
                                            >
                                                {{ emp.employee_name }}
                                            </div>
                                        </div>
                                    </template>
                                    <span v-else class="text-gray-400">-</span>
                                </td>
                                <td class="px-2 py-3 align-top">
                                    <template v-if="itemKeteranganList(item).length">
                                        <div class="space-y-0.5">
                                            <div
                                                v-for="(note, nIdx) in itemKeteranganList(item)"
                                                :key="`note-${item.id}-${nIdx}`"
                                                class="text-gray-700 leading-snug break-words"
                                            >
                                                {{ note }}
                                            </div>
                                        </div>
                                    </template>
                                    <span v-else class="text-gray-400">-</span>
                                </td>
                                <td class="px-1.5 py-3 align-top">
                                    <button
                                        v-if="item.receipt_proof"
                                        type="button"
                                        @click="openCheckerModal(item)"
                                        :title="item.receipt_proof"
                                        class="block w-full text-left text-[11px] font-medium text-blue-600 hover:underline leading-snug break-words tabular-nums cursor-pointer"
                                    >
                                        {{ receiptSummary(item.receipt_proof) }}
                                    </button>
                                    <span v-else class="text-gray-400">-</span>
                                </td>
                                <td class="px-1.5 py-3 text-center align-top">
                                    <template v-if="item.so_result_types && item.so_result_types.length">
                                        <div class="flex flex-col items-center gap-0.5 leading-snug">
                                            <span
                                                v-for="(jenis, jIdx) in item.so_result_types"
                                                :key="`jenis-${item.id}-${jIdx}`"
                                                class="text-[11px] whitespace-nowrap"
                                                :class="jenis === 'KESESUAIAN'
                                                    ? 'font-semibold text-blue-700'
                                                    : 'font-medium text-gray-700'"
                                            >
                                                {{ jenis }}
                                            </span>
                                        </div>
                                    </template>
                                    <span v-else class="text-gray-400">-</span>
                                </td>
                                <td class="px-1.5 py-3 text-right align-top tabular-nums whitespace-nowrap">
                                    <div class="font-semibold text-gray-900">
                                        {{ formatRp(item.nominal) }}
                                    </div>
                                </td>
                                <td class="px-1 py-3 text-center align-top">
                                    <template v-if="item.coordinator_status && item.coordinator_status !== 'MANUAL'">
                                        <span
                                            class="inline-flex items-center px-1.5 py-0.5 rounded text-[11px] font-medium whitespace-nowrap"
                                            :class="coordinatorBadgeClass(item.coordinator_status)"
                                            :title="item.coordinator_names?.length ? `Koordinator: ${item.coordinator_names.join(', ')}` : item.coordinator_status_label"
                                        >
                                            {{ coordinatorShortLabel(item) }}
                                        </span>
                                        <div
                                            v-if="item.coordinator_names?.length"
                                            class="text-[10px] mt-1 leading-tight break-words"
                                            :class="item.coordinator_status === 'APPROVED' ? 'text-gray-400' : 'text-gray-600 font-medium'"
                                        >
                                            {{ item.coordinator_names.join(', ') }}
                                        </div>
                                    </template>
                                    <span v-else class="text-gray-400">-</span>
                                </td>
                                <td class="px-1 py-3 text-center align-top">
                                    <span
                                        class="inline-flex items-center px-1.5 py-0.5 rounded text-[11px] font-medium whitespace-nowrap"
                                        :class="item.status === 'SELESAI'
                                            ? 'bg-blue-50 text-blue-700 border border-blue-200'
                                            : 'bg-gray-100 text-gray-700 border border-gray-300'"
                                    >
                                        {{ item.status === 'SELESAI' ? 'Selesai' : 'Pending' }}
                                    </span>
                                </td>
                                <td class="px-1 py-3 text-center align-top whitespace-nowrap">
                                    <div class="flex flex-col items-center justify-center gap-0.5">
                                        <div v-if="item.bap_id || item.attachment_url || item.lhp_url" class="inline-flex items-center justify-center gap-1">
                                            <Link
                                                v-if="item.bap_id"
                                                :href="item.bap_show_url"
                                                class="text-xs font-medium text-blue-600 hover:text-blue-800 underline underline-offset-2"
                                            >
                                                BAP
                                            </Link>
                                            <a
                                                v-else-if="item.attachment_url"
                                                :href="item.attachment_url"
                                                target="_blank"
                                                rel="noopener"
                                                :title="item.attachment_name || 'Lampiran BAP'"
                                                class="text-xs font-medium text-blue-600 hover:text-blue-800 underline underline-offset-2"
                                            >
                                                BAP
                                            </a>
                                            <span v-if="(item.bap_id || item.attachment_url) && item.lhp_url" class="text-gray-300">|</span>
                                            <a
                                                v-if="item.lhp_url"
                                                :href="item.lhp_url"
                                                target="_blank"
                                                rel="noopener"
                                                :title="item.lhp_name || 'Lampiran LHP'"
                                                class="text-xs font-medium text-blue-600 hover:text-blue-800 underline underline-offset-2"
                                            >
                                                LHP
                                            </a>
                                        </div>
                                        <button
                                            v-if="canEdit && !item.bap_id && !item.attachment_url"
                                            type="button"
                                            :disabled="quickUploadBusyId === item.id"
                                            @click="triggerQuickBapUpload(item)"
                                            title="Upload file BAP manual untuk baris ini"
                                            class="text-[11px] font-medium text-blue-600 hover:text-blue-800 underline underline-offset-2 disabled:opacity-50 cursor-pointer"
                                        >
                                            {{ quickUploadBusyId === item.id ? 'Unggah...' : '+ Upload' }}
                                        </button>
                                        <span
                                            v-else-if="!item.bap_id && !item.attachment_url && !item.lhp_url"
                                            class="text-gray-400"
                                        >-</span>
                                    </div>
                                </td>
                                <td class="px-1.5 py-3 text-center align-top">
                                    <div v-if="canEdit" class="flex flex-col items-center gap-1 leading-tight">
                                        <button
                                            type="button"
                                            @click="openCheckerModal(item)"
                                            class="text-xs font-medium text-blue-600 hover:text-blue-800 underline underline-offset-2 whitespace-nowrap cursor-pointer"
                                        >
                                            Isi NBH
                                        </button>
                                        <button
                                            type="button"
                                            @click="openCheckerModal(item, 'bap', 'notes')"
                                            class="text-[11px] font-medium underline underline-offset-2 whitespace-nowrap cursor-pointer"
                                            :class="item.open_revision_count > 0 ? 'text-gray-900 hover:text-blue-600' : 'text-gray-600 hover:text-blue-600'"
                                            :title="item.revision_notes?.length ? `Catatan terakhir: ${item.revision_notes[0].note}` : 'Beri catatan perbaikan & upload gambar'"
                                        >
                                            {{ item.open_revision_count > 0 ? `Catatan (${item.open_revision_count})` : 'Catatan' }}
                                        </button>
                                        <div class="inline-flex items-center justify-center gap-1 text-[11px] whitespace-nowrap">
                                            <button
                                                type="button"
                                                @click="openEditModal(item)"
                                                class="font-medium text-gray-500 hover:text-gray-900 underline underline-offset-2 cursor-pointer"
                                            >
                                                Edit
                                            </button>
                                            <span class="text-gray-300">|</span>
                                            <button
                                                type="button"
                                                @click="askDelete(item)"
                                                class="font-medium text-red-600 hover:text-red-800 underline underline-offset-2 cursor-pointer"
                                            >
                                                Hapus
                                            </button>
                                        </div>
                                    </div>
                                    <div v-else class="flex flex-col items-center gap-1 leading-tight">
                                        <button
                                            type="button"
                                            @click="openCheckerModal(item)"
                                            class="text-xs font-medium text-blue-600 hover:text-blue-800 underline underline-offset-2 whitespace-nowrap cursor-pointer"
                                        >
                                            Detail
                                        </button>
                                        <button
                                            v-if="item.revision_notes && item.revision_notes.length"
                                            type="button"
                                            @click="openCheckerModal(item, 'bap', 'notes')"
                                            class="text-[11px] font-medium text-gray-700 hover:text-blue-600 underline underline-offset-2 whitespace-nowrap cursor-pointer"
                                        >
                                            Catatan ({{ item.revision_notes.length }})
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>

            <!-- Pagination Footer -->
            <div
                v-if="totalPages > 1"
                class="px-4 py-3 border-t border-gray-200 bg-gray-50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs text-gray-600"
            >
                <span>Halaman {{ currentPage }} dari {{ totalPages }}</span>
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        :disabled="currentPage <= 1"
                        @click="currentPage--"
                        class="px-2.5 py-1 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 disabled:opacity-40 cursor-pointer"
                    >
                        Sebelumnya
                    </button>
                    <button
                        type="button"
                        :disabled="currentPage >= totalPages"
                        @click="currentPage++"
                        class="px-2.5 py-1 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 disabled:opacity-40 cursor-pointer"
                    >
                        Berikutnya
                    </button>
                </div>
            </div>
        </div>

        <!-- TAB 2: REKAP NBH & BEBAN GAJI -->
        <div v-else-if="activeTab === 'nbh_recap'" class="space-y-4">
            <div class="bg-white rounded-lg border border-gray-200 overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-3">
                        <h2 class="text-sm font-semibold text-gray-900">
                            Rekap Beban Gaji per Badan Usaha
                        </h2>
                        <span class="text-xs font-medium text-gray-500 tabular-nums">
                            Total: <strong class="text-gray-900">{{ formatRp(salaryRecapGrandTotal) }}</strong>
                        </span>
                    </div>
                    <button
                        type="button"
                        @click="showSalaryRecap = !showSalaryRecap"
                        class="text-xs font-medium text-blue-600 hover:text-blue-800 cursor-pointer"
                    >
                        {{ showSalaryRecap ? 'Sembunyikan' : 'Tampilkan' }}
                    </button>
                </div>

                <template v-if="showSalaryRecap">
                    <div v-if="!salaryRecap.length" class="p-6 text-center text-xs text-gray-500">
                        Belum ada data pengajuan beban gaji.
                    </div>

                    <div v-else>
                        <table class="w-full table-fixed text-left text-xs border-collapse">
                            <thead class="bg-slate-50 text-slate-700 uppercase text-[11px] font-semibold tracking-wider border-b border-gray-200">
                                <tr>
                                    <th class="w-[38%] px-4 py-2.5">Badan Usaha (Beban Gaji)</th>
                                    <th class="w-[14%] px-3 py-2.5 text-center">Jumlah BAP</th>
                                    <th class="w-[14%] px-3 py-2.5 text-center">Karyawan</th>
                                    <th class="w-[16%] px-3 py-2.5">PIC HRD</th>
                                    <th class="w-[18%] px-4 py-2.5 text-right">Total Beban Gaji</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white">
                                <tr
                                    v-for="row in salaryRecap"
                                    :key="row.salary_entity"
                                    class="hover:bg-gray-50/80 transition-colors"
                                >
                                    <td class="px-4 py-2.5">
                                        <button
                                            type="button"
                                            @click="filterBySalaryEntity(row.salary_entity)"
                                            class="font-medium text-left truncate max-w-full cursor-pointer"
                                            :class="salaryEntity === row.salary_entity ? 'text-blue-600 underline' : 'text-gray-900 hover:text-blue-600'"
                                            :title="`Filter berdasarkan ${row.salary_entity}`"
                                        >
                                            {{ row.salary_entity }}
                                        </button>
                                    </td>
                                    <td class="px-3 py-2.5 text-center tabular-nums text-gray-700">{{ row.bap_count }}</td>
                                    <td class="px-3 py-2.5 text-center tabular-nums text-gray-700">{{ row.employee_rows }}</td>
                                    <td class="px-3 py-2.5 text-gray-700 truncate">{{ row.hrd_pics.length ? row.hrd_pics.join(', ') : '-' }}</td>
                                    <td class="px-4 py-2.5 text-right font-semibold text-gray-900 tabular-nums">{{ formatRp(row.total_amount) }}</td>
                                </tr>
                            </tbody>
                            <tfoot class="bg-slate-50 border-t border-gray-200 font-semibold text-gray-900">
                                <tr>
                                    <td class="px-4 py-2.5" colspan="4">Total Pengajuan Beban Gaji</td>
                                    <td class="px-4 py-2.5 text-right tabular-nums">{{ formatRp(salaryRecapGrandTotal) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </template>
            </div>

            <div class="bg-white rounded-lg border border-gray-200 overflow-hidden">
                <div class="px-4 py-3 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold text-gray-900">
                        Rincian Rekap NBH
                    </h2>
                    <span class="text-xs text-gray-500 tabular-nums">{{ nbhPageRangeText }}</span>
                </div>

                <div v-if="!nbhSheetRows.length" class="p-8 text-center text-xs text-gray-500">
                    Belum ada baris rincian Rekap NBH.
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead class="bg-slate-50 text-slate-700 uppercase text-[11px] font-semibold tracking-wider border-b border-gray-200">
                            <tr>
                                <th class="px-3 py-3 text-center">No</th>
                                <th class="px-3 py-3 whitespace-nowrap">Tanggal</th>
                                <th class="px-3 py-3 whitespace-nowrap">Beban Bank NBH</th>
                                <th class="px-3 py-3 whitespace-nowrap">Beban Gaji</th>
                                <th class="px-3 py-3 whitespace-nowrap">Jenis</th>
                                <th class="px-3 py-3 whitespace-nowrap">Toko / Gudang</th>
                                <th class="px-3 py-3 whitespace-nowrap">PIC Audit</th>
                                <th class="px-3 py-3 whitespace-nowrap">Refnote</th>
                                <th class="px-3 py-3 whitespace-nowrap">Nomer BAP</th>
                                <th class="px-3 py-3 whitespace-nowrap">Bukti Penyetrukan</th>
                                <th class="px-3 py-3 text-right whitespace-nowrap">NBL</th>
                                <th class="px-3 py-3 text-right whitespace-nowrap">NBH</th>
                                <th class="px-3 py-3 whitespace-nowrap">NIK</th>
                                <th class="px-3 py-3 whitespace-nowrap">Pembagian Tim</th>
                                <th class="px-3 py-3 text-right whitespace-nowrap">Nominal</th>
                                <th class="px-3 py-3 whitespace-nowrap">Keterangan</th>
                                <th class="px-3 py-3 text-center">Cek</th>
                                <th class="px-3 py-3 whitespace-nowrap">Lampiran</th>
                                <th class="px-3 py-3 whitespace-nowrap">Instruksi</th>
                                <th class="px-3 py-3 whitespace-nowrap">PIC HRD</th>
                                <th class="px-3 py-3 whitespace-nowrap">Periode</th>
                                <th class="sticky right-0 z-10 bg-slate-50 border-l border-gray-200 px-3 py-3 text-center whitespace-nowrap">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            <tr v-for="r in paginatedNbhRows" :key="r.key" class="group hover:bg-gray-50 transition-colors">
                                <td class="px-3 py-2.5 text-center tabular-nums text-gray-500">{{ r.no }}</td>
                                <td class="px-3 py-2.5 whitespace-nowrap tabular-nums text-gray-700">
                                    {{ r.is_first ? r.record.bap_date_display : '' }}
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap max-w-[180px] truncate text-gray-900" :title="r.record.bank_burden_entity">
                                    {{ r.record.bank_burden_entity }}
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap max-w-[180px] truncate font-medium text-gray-900" :title="r.salary_entity">
                                    {{ r.salary_entity }}
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap text-gray-700">
                                    {{ r.record.so_result_types.join(', ') || '-' }}
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap max-w-[165px] truncate text-gray-800" :title="r.record.location_display">
                                    {{ r.record.location_display }}
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap max-w-[140px] truncate text-gray-700" :title="r.record.pic">
                                    {{ r.record.pic }}
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap max-w-[165px] truncate text-gray-700" :title="r.record.refnote || ''">
                                    {{ r.record.refnote || '-' }}
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap tabular-nums">
                                    <button
                                        type="button"
                                        @click="openCheckerModal(r.record)"
                                        class="text-blue-600 hover:underline font-medium cursor-pointer"
                                    >
                                        {{ r.record.formatted_bap_number }}
                                    </button>
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap max-w-[170px] truncate tabular-nums text-gray-600" :title="r.is_first ? (r.record.receipt_proof || '') : ''">
                                    <button
                                        v-if="r.is_first && r.record.receipt_proof"
                                        type="button"
                                        @click="openCheckerModal(r.record)"
                                        class="text-left text-blue-600 hover:underline truncate max-w-full cursor-pointer"
                                    >
                                        {{ receiptSummary(r.record.receipt_proof) }}
                                    </button>
                                    <span v-else>{{ r.is_first ? '-' : '' }}</span>
                                </td>
                                <td class="px-3 py-2.5 text-right whitespace-nowrap tabular-nums text-gray-700">
                                    {{ r.is_first && r.record.nbl_amount > 0 ? formatRp(r.record.nbl_amount) : '-' }}
                                </td>
                                <td class="px-3 py-2.5 text-right whitespace-nowrap tabular-nums font-medium text-gray-900">
                                    {{ r.is_first ? formatRp(r.record.nominal) : '' }}
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap tabular-nums text-gray-600">{{ r.emp?.nik || '-' }}</td>
                                <td class="px-3 py-2.5 whitespace-nowrap" :class="r.emp?.employee_name ? 'font-medium text-gray-900' : 'text-gray-400'">
                                    {{ r.emp?.employee_name || '-' }}
                                </td>
                                <td class="px-3 py-2.5 text-right whitespace-nowrap tabular-nums font-medium text-gray-900">
                                    {{ r.emp ? formatRp(r.emp.amount) : '-' }}
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap text-gray-600">{{ r.emp?.notes || '-' }}</td>
                                <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                    <span
                                        class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium"
                                        :class="r.record.status === 'SELESAI'
                                            ? 'bg-blue-50 text-blue-700 border border-blue-200'
                                            : 'bg-gray-100 text-gray-700 border border-gray-300'"
                                    >
                                        {{ r.record.status === 'SELESAI' ? 'Selesai' : 'Pending' }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap">
                                    <div v-if="r.record.attachment_url || r.record.lhp_url" class="inline-flex items-center gap-1.5">
                                        <a
                                            v-if="r.record.attachment_url"
                                            :href="r.record.attachment_url"
                                            target="_blank"
                                            rel="noopener"
                                            :title="r.record.attachment_name || 'Lampiran BAP'"
                                            class="text-blue-600 hover:text-blue-800 font-medium underline underline-offset-2"
                                        >
                                            BAP
                                        </a>
                                        <span v-if="r.record.attachment_url && r.record.lhp_url" class="text-gray-300">|</span>
                                        <a
                                            v-if="r.record.lhp_url"
                                            :href="r.record.lhp_url"
                                            target="_blank"
                                            rel="noopener"
                                            :title="r.record.lhp_name || 'Lampiran LHP'"
                                            class="text-blue-600 hover:text-blue-800 font-medium underline underline-offset-2"
                                        >
                                            LHP
                                        </a>
                                    </div>
                                    <span v-else class="text-gray-400">-</span>
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap max-w-[165px] truncate text-gray-600" :title="r.record.instruction">
                                    {{ r.record.instruction || '-' }}
                                </td>
                                <td class="px-3 py-2.5 whitespace-nowrap text-gray-600">{{ r.hrd_pic || '-' }}</td>
                                <td class="px-3 py-2.5 whitespace-nowrap text-gray-600">{{ r.record.period_label || '-' }}</td>
                                <td class="sticky right-0 z-10 bg-white group-hover:bg-gray-50 border-l border-gray-200 px-3 py-2.5 text-center whitespace-nowrap">
                                    <button
                                        type="button"
                                        @click="openCheckerModal(r.record)"
                                        class="text-blue-600 hover:text-blue-800 underline underline-offset-2 font-medium cursor-pointer"
                                    >
                                        {{ canEdit ? 'Isi NBH' : 'Detail' }}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    v-if="nbhTotalPages > 1"
                    class="px-4 py-3 border-t border-gray-200 bg-gray-50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs text-gray-600"
                >
                    <span>Halaman {{ nbhCurrentPage }} dari {{ nbhTotalPages }}</span>
                    <div class="flex items-center gap-1.5">
                        <button
                            type="button"
                            :disabled="nbhCurrentPage <= 1"
                            @click="nbhCurrentPage--"
                            class="px-2.5 py-1 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 disabled:opacity-40 cursor-pointer"
                        >
                            Sebelumnya
                        </button>
                        <button
                            type="button"
                            :disabled="nbhCurrentPage >= nbhTotalPages"
                            @click="nbhCurrentPage++"
                            class="px-2.5 py-1 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 disabled:opacity-40 cursor-pointer"
                        >
                            Berikutnya
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 3: ARSIP SURAT BUAT BAP (when shown inside /bap) -->
        <div v-else-if="showLettersTab && activeTab === 'letters'" class="bg-white rounded-lg border border-gray-200 overflow-hidden">
            <div v-if="!letters.length" class="p-10 text-center space-y-2">
                <div class="text-sm font-medium text-gray-900">Belum ada surat BAP yang dibuat dari menu + Buat BAP Baru</div>
                <p class="text-xs text-gray-500">
                    Klik tombol <strong>+ Buat BAP Baru</strong> untuk menyusun surat BAP dengan kop badan usaha.
                </p>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-700 uppercase text-[11px] font-semibold tracking-wider border-b border-gray-200">
                        <tr>
                            <th class="px-4 py-3">No. BAP &amp; Tanggal</th>
                            <th class="px-4 py-3">Badan Usaha</th>
                            <th class="px-4 py-3">Toko &amp; Perihal</th>
                            <th class="px-4 py-3 text-right whitespace-nowrap">Nilai Barang Hilang</th>
                            <th class="px-4 py-3 text-center whitespace-nowrap">Penanggung Jawab</th>
                            <th class="px-4 py-3 text-center whitespace-nowrap w-48">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 bg-white">
                        <tr v-for="item in letters" :key="item.id" class="hover:bg-gray-50/70 transition-colors">
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="font-semibold text-gray-900">{{ item.number }}</div>
                                <div class="text-[11px] text-gray-500 mt-0.5">{{ item.bap_date_label }}</div>
                            </td>
                            <td class="px-4 py-3 text-gray-800">{{ item.business_entity_name }}</td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-gray-900">{{ item.location_label }}</div>
                                <div class="text-[11px] text-gray-500 mt-0.5">
                                    {{ item.subject }}
                                    <span v-if="item.audit_number" class="text-gray-400"> | {{ item.audit_number }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right font-medium text-gray-900 tabular-nums whitespace-nowrap">
                                {{ item.total_loss > 0 ? formatRp(item.total_loss) : '-' }}
                            </td>
                            <td class="px-4 py-3 text-center text-gray-600 tabular-nums">
                                {{ item.responsibles_count }} orang
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                <div class="inline-flex items-center justify-center gap-2">
                                    <Link :href="route('bap.show', item.id)" class="text-blue-600 hover:text-blue-800 font-medium underline underline-offset-2">Detail</Link>
                                    <span class="text-gray-300">|</span>
                                    <a :href="route('bap.export-pdf', item.id)" class="text-gray-700 hover:text-gray-950 font-medium underline underline-offset-2">PDF</a>
                                    <template v-if="canEdit">
                                        <span class="text-gray-300">|</span>
                                        <Link :href="route('bap.edit', item.id)" class="text-gray-700 hover:text-gray-950 font-medium underline underline-offset-2">Edit</Link>
                                        <span class="text-gray-300">|</span>
                                        <button type="button" @click="askDeleteLetter(item)" class="text-red-600 hover:text-red-800 font-medium underline underline-offset-2 cursor-pointer">Hapus</button>
                                    </template>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Checker Modal (NBH) -->
        <div
            v-if="checkerModalOpen && checkerRecord"
            class="fixed inset-0 z-50 flex items-center justify-center p-2 sm:p-4 bg-black/50 backdrop-blur-xs"
        >
            <div
                class="bg-white rounded-lg border border-gray-200 shadow-xl w-full flex flex-col overflow-hidden transition-all"
                :class="showPreviewPane && hasAnyPreview ? 'max-w-7xl h-[92vh]' : 'max-w-4xl max-h-[92vh]'"
            >
                <div class="px-5 py-3 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2 shrink-0 bg-gray-50/70">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 min-w-0">
                            <h2 class="text-sm font-semibold text-gray-900 truncate">
                                {{ canEdit ? 'Checker NBH' : 'Detail NBH' }} - {{ checkerRecord.formatted_bap_number }}
                            </h2>
                            <button
                                v-if="canEditBapNumber && !editingInlineNumber"
                                type="button"
                                @click="openInlineNumberEdit"
                                class="px-2 py-0.5 text-[11px] font-medium rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 shrink-0 cursor-pointer"
                                title="Perbaiki nomor urut, format nomor BAP, dan badan usaha"
                            >
                                Edit No. &amp; Badan Usaha
                            </button>
                            <button
                                v-if="canEdit"
                                type="button"
                                :disabled="quickUploadBusyId === checkerRecord.id"
                                @click="triggerQuickBapUpload(checkerRecord)"
                                class="px-2 py-0.5 text-[11px] font-medium rounded border border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100 disabled:opacity-50 shrink-0 cursor-pointer"
                                title="Upload atau ganti file BAP langsung (khusus Admin)"
                            >
                                {{ quickUploadBusyId === checkerRecord.id
                                    ? 'Mengunggah...'
                                    : ((checkerRecord.bap_id || checkerRecord.attachment_url) ? 'Ganti BAP' : 'Upload BAP') }}
                            </button>
                        </div>
                        <p class="text-xs text-gray-500 mt-0.5 truncate">
                            {{ checkerRecord.bap_date_display }} | PIC: {{ checkerRecord.pic }} | {{ checkerRecord.location_display }}
                        </p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <button
                            v-if="hasAnyPreview"
                            type="button"
                            @click="showPreviewPane = !showPreviewPane"
                            class="px-2.5 py-1.5 text-xs font-medium rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                        >
                            {{ showPreviewPane ? 'Sembunyikan Preview' : 'Tampilkan Preview' }}
                        </button>
                        <a
                            v-if="checkerRecord.bap_show_url"
                            :href="checkerRecord.bap_show_url"
                            target="_blank"
                            class="px-2.5 py-1.5 text-xs font-medium rounded border border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100"
                        >
                            Lihat BAP
                        </a>
                        <a
                            v-if="!showPreviewPane && (checkerRecord.bap_pdf_url || checkerRecord.attachment_url)"
                            :href="checkerRecord.bap_pdf_url || checkerRecord.attachment_url"
                            target="_blank"
                            rel="noopener"
                            class="px-2.5 py-1.5 text-xs font-medium rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50"
                        >
                            {{ checkerRecord.bap_id ? 'Download PDF' : 'Buka BAP' }}
                        </a>
                        <a
                            v-if="!showPreviewPane && checkerRecord.lhp_url"
                            :href="checkerRecord.lhp_url"
                            target="_blank"
                            rel="noopener"
                            class="px-2.5 py-1.5 text-xs font-medium rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50"
                        >
                            Buka LHP
                        </a>
                        <button
                            type="button"
                            @click="closeCheckerModal"
                            class="p-1 text-gray-400 hover:text-gray-700 rounded cursor-pointer"
                        >
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Inline Quick Edit Nomor BAP & Badan Usaha (Admin & Koordinator) -->
                <form
                    v-if="editingInlineNumber && canEditBapNumber"
                    @submit.prevent="submitInlineNumberEdit"
                    class="px-5 py-2.5 border-b border-gray-200 bg-white flex flex-wrap items-center gap-2 text-xs shrink-0"
                >
                    <span class="text-[11px] font-medium text-gray-600 shrink-0">Perbaiki BAP:</span>
                    <input
                        v-model="inlineNumberForm.bap_number"
                        type="number"
                        min="1"
                        placeholder="No."
                        title="No. Urut"
                        class="w-20 h-8 px-2 text-xs tabular-nums rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                    />
                    <input
                        v-model="inlineNumberForm.formatted_bap_number"
                        type="text"
                        required
                        placeholder="Contoh: 066/INTERNAL AUDIT/MT/XII/2026"
                        class="flex-1 min-w-[200px] h-8 px-2.5 text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                    />
                    <select
                        v-model="inlineNumberForm.business_entity"
                        aria-label="Badan Usaha"
                        title="Ubah Badan Usaha BAP"
                        class="h-8 min-w-[190px] max-w-[260px] pl-2.5 pr-7 text-xs rounded border-gray-300 bg-white text-gray-800 focus:border-blue-500 focus:ring-blue-500"
                    >
                        <option value="" disabled>Pilih Badan Usaha...</option>
                        <option
                            v-for="ent in inlineEntityOptions"
                            :key="'inline-ent-' + ent"
                            :value="ent"
                        >
                            {{ ent }}
                        </option>
                    </select>
                    <button
                        type="submit"
                        :disabled="inlineNumberForm.processing"
                        class="h-8 px-3 rounded bg-blue-600 text-white text-xs font-medium hover:bg-blue-700 disabled:opacity-50 cursor-pointer shrink-0"
                    >
                        {{ inlineNumberForm.processing ? 'Menyimpan...' : 'Simpan' }}
                    </button>
                    <button
                        type="button"
                        @click="editingInlineNumber = false"
                        class="h-8 px-2.5 rounded border border-gray-300 bg-white text-gray-700 text-xs font-medium hover:bg-gray-50 cursor-pointer shrink-0"
                    >
                        Batal
                    </button>
                    <p
                        v-if="inlineNumberForm.errors.formatted_bap_number || inlineNumberForm.errors.business_entity"
                        class="w-full text-[11px] text-red-600"
                    >
                        {{ inlineNumberForm.errors.formatted_bap_number || inlineNumberForm.errors.business_entity }}
                    </p>
                </form>

                <!-- Split-Pane Content -->
                <div class="flex-1 min-h-0 flex flex-col lg:flex-row overflow-hidden">
                    <!-- Left Pane: Live BAP / LHP Document Preview -->
                    <div
                        v-if="showPreviewPane && activePreviewMeta"
                        class="lg:w-[46%] xl:w-[48%] shrink-0 border-b lg:border-b-0 lg:border-r border-gray-200 bg-slate-50 flex flex-col h-[38vh] lg:h-auto min-h-0"
                    >
                        <div class="px-4 py-2 border-b border-gray-200 bg-white flex items-center justify-between gap-2 shrink-0">
                            <div class="min-w-0 flex items-center gap-2">
                                <div v-if="checkerRecord.preview_url && checkerRecord.lhp_preview_url" class="inline-flex items-center rounded border border-gray-200 bg-gray-50 p-0.5 shrink-0">
                                    <button
                                        type="button"
                                        @click="activePreviewDoc = 'bap'"
                                        class="px-2 py-0.5 text-[11px] font-semibold rounded transition-colors cursor-pointer"
                                        :class="activePreviewMeta.doc === 'bap'
                                            ? 'bg-white text-blue-600 shadow-2xs'
                                            : 'text-gray-600 hover:text-gray-900'"
                                    >
                                        BAP
                                    </button>
                                    <button
                                        type="button"
                                        @click="activePreviewDoc = 'lhp'"
                                        class="px-2 py-0.5 text-[11px] font-semibold rounded transition-colors cursor-pointer"
                                        :class="activePreviewMeta.doc === 'lhp'
                                            ? 'bg-white text-blue-600 shadow-2xs'
                                            : 'text-gray-600 hover:text-gray-900'"
                                    >
                                        LHP
                                    </button>
                                </div>
                                <span v-else class="text-[11px] font-semibold uppercase tracking-wider text-slate-600 shrink-0">
                                    {{ activePreviewMeta.label }}
                                </span>
                                <span
                                    v-if="activePreviewMeta.name"
                                    class="text-xs text-gray-500 truncate"
                                    :title="activePreviewMeta.name"
                                >
                                    {{ activePreviewMeta.name }}
                                </span>
                            </div>
                            <div class="flex items-center gap-2.5 shrink-0">
                                <button
                                    v-if="canEditBapNumber && activePreviewMeta.doc === 'bap' && activePreviewMeta.type === 'pdf' && activePreviewMeta.available"
                                    type="button"
                                    @click="pdfAnnotatorOpen = true"
                                    class="px-2.5 py-1 text-[11px] font-medium rounded-md border border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100 transition-colors cursor-pointer"
                                    title="Hapus/blur atau coret nomor BAP, ganti teks manual, dan sisipkan TTD pengoreksi pada PDF"
                                >
                                    Koreksi &amp; TTD PDF
                                </button>
                                <a
                                    :href="activePreviewMeta.openUrl"
                                    target="_blank"
                                    rel="noopener"
                                    class="text-xs font-medium text-blue-600 hover:underline shrink-0"
                                >
                                    Buka Tab Baru
                                </a>
                            </div>
                        </div>

                        <div class="flex-1 min-h-0 relative overflow-auto">
                            <template v-if="activePreviewMeta.available">
                                <iframe
                                    v-if="activePreviewMeta.type === 'pdf'"
                                    :key="`${activePreviewMeta.url}-${previewCacheKey}`"
                                    :src="activePreviewMeta.url"
                                    :title="activePreviewMeta.label"
                                    class="w-full h-full border-0 bg-white"
                                />
                                <div
                                    v-else-if="activePreviewMeta.type === 'image'"
                                    class="p-4 flex items-center justify-center min-h-full"
                                >
                                    <img
                                        :src="activePreviewMeta.url"
                                        :alt="activePreviewMeta.name"
                                        class="max-w-full h-auto rounded border border-gray-200 bg-white shadow-2xs"
                                    />
                                </div>
                                <div v-else class="h-full flex flex-col items-center justify-center p-6 text-center space-y-2.5">
                                    <div class="text-xs font-medium text-gray-800">
                                        {{ activePreviewMeta.name }}
                                    </div>
                                    <p class="text-xs text-gray-500 max-w-xs">
                                        Format file ini tidak dapat dipratinjau langsung di browser.
                                    </p>
                                    <a
                                        :href="activePreviewMeta.url"
                                        target="_blank"
                                        rel="noopener"
                                        class="px-3.5 py-1.5 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700"
                                    >
                                        Buka / Unduh File
                                    </a>
                                </div>
                            </template>
                            <div v-else class="h-full flex flex-col items-center justify-center p-6 text-center space-y-2">
                                <div class="text-xs font-semibold text-gray-800">
                                    {{ activePreviewMeta.name }}
                                </div>
                                <p class="text-xs text-gray-500 max-w-xs leading-relaxed">
                                    File fisik tidak ditemukan di storage lokal (data berasal dari storage server produksi / S3).
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Right Pane: Checker Form / Read-Only Detail / Catatan & Bukti -->
                    <div class="flex-1 min-w-0 min-h-0 flex flex-col overflow-hidden bg-white">
                        <!-- Right-Pane Sub-Tabs -->
                        <div class="px-5 border-b border-gray-200 flex items-center gap-5 text-xs shrink-0 bg-white">
                            <button
                                type="button"
                                @click="checkerPaneTab = 'checker'"
                                class="py-2.5 border-b-2 -mb-px transition-colors cursor-pointer"
                                :class="checkerPaneTab === 'checker'
                                    ? 'border-blue-600 font-semibold text-gray-900'
                                    : 'border-transparent font-medium text-gray-500 hover:text-gray-900'"
                            >
                                {{ canEdit ? 'Checker NBH' : 'Detail NBH' }}
                            </button>
                            <button
                                type="button"
                                @click="checkerPaneTab = 'notes'"
                                class="py-2.5 border-b-2 -mb-px transition-colors cursor-pointer"
                                :class="checkerPaneTab === 'notes'
                                    ? 'border-blue-600 font-semibold text-gray-900'
                                    : 'border-transparent font-medium text-gray-500 hover:text-gray-900'"
                            >
                                Catatan &amp; Bukti<template v-if="(checkerRecord.revision_notes || []).length"> ({{ checkerRecord.revision_notes.length }})</template>
                            </button>
                        </div>

                        <!-- TAB B: Catatan Revisi & Upload Gambar/Screenshot -->
                        <div v-if="checkerPaneTab === 'notes'" class="flex-1 min-h-0 flex flex-col overflow-hidden text-xs">
                            <div class="flex-1 overflow-y-auto p-5 space-y-4">
                                <form v-if="canEdit" @submit.prevent="submitRevisionNote" class="space-y-3 rounded-lg border border-gray-200 bg-gray-50/50 p-4">
                                    <div>
                                        <label class="block text-xs font-medium text-gray-700 mb-1">
                                            Tag Koordinator <span class="font-normal text-gray-400">(opsional)</span>
                                        </label>
                                        <select
                                            v-model="revisionForm.coordinator_id"
                                            @change="onRevisionCoordinatorChange"
                                            class="w-full h-9 py-0 pl-3 pr-8 text-xs rounded-lg border-gray-300 bg-white text-gray-800 focus:border-blue-500 focus:ring-blue-500"
                                        >
                                            <option value="">Tanpa tag khusus (simpan catatan saja)</option>
                                            <option
                                                v-for="coord in coordinatorSelectList"
                                                :key="`rev-coord-${coord.id}`"
                                                :value="String(coord.id)"
                                            >
                                                {{ coord.name }}{{ !coord.has_phone ? ' (No. WA belum diisi)' : '' }}
                                            </option>
                                        </select>
                                    </div>

                                    <div>
                                        <label class="block text-xs font-medium text-gray-700 mb-1">
                                            Catatan Perbaikan
                                        </label>
                                        <textarea
                                            v-model="revisionForm.note"
                                            rows="3"
                                            required
                                            @paste="handleRevisionPaste"
                                            placeholder="Contoh: Nomor BAP di PDF 340 harusnya 390. Bisa langsung Ctrl+V untuk tempel screenshot."
                                            class="w-full text-xs rounded-lg border-gray-300 bg-white text-gray-800 focus:border-blue-500 focus:ring-blue-500"
                                        ></textarea>
                                        <p v-if="revisionForm.errors.note" class="text-[11px] text-red-600 mt-1">
                                            {{ revisionForm.errors.note }}
                                        </p>
                                    </div>

                                    <div>
                                        <div class="flex items-center justify-between mb-1">
                                            <label class="block text-xs font-medium text-gray-700">
                                                Upload Gambar / Screenshot <span class="font-normal text-gray-400">(opsional · bisa Ctrl+V)</span>
                                            </label>
                                            <button
                                                v-if="revisionForm.attachment"
                                                type="button"
                                                @click="clearRevisionAttachment"
                                                class="text-[11px] text-red-600 hover:underline cursor-pointer"
                                            >
                                                Hapus lampiran
                                            </button>
                                        </div>

                                        <input
                                            ref="revisionFileInputRef"
                                            type="file"
                                            accept=".jpg,.jpeg,.png,.webp,.gif,.pdf"
                                            @change="handleRevisionFileChange"
                                            class="block w-full text-xs text-gray-600 file:mr-3 file:py-1.5 file:px-3 file:rounded file:border file:border-gray-300 file:text-xs file:font-medium file:bg-white file:text-gray-700 hover:file:bg-gray-50"
                                        />

                                        <div v-if="revisionPreviewUrl" class="mt-2">
                                            <img
                                                :src="revisionPreviewUrl"
                                                alt="Pratinjau gambar catatan"
                                                class="max-h-40 rounded border border-gray-200 bg-white"
                                            />
                                        </div>
                                        <div v-else-if="revisionForm.attachment" class="mt-1.5 text-[11px] text-gray-600">
                                            File dipilih: <span class="font-medium text-gray-800">{{ revisionForm.attachment.name }}</span>
                                        </div>
                                        <p v-if="revisionForm.errors.attachment" class="text-[11px] text-red-600 mt-1">
                                            {{ revisionForm.errors.attachment }}
                                        </p>
                                    </div>

                                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                                        <label
                                            v-if="revisionForm.coordinator_id"
                                            class="inline-flex items-center gap-2 text-xs text-gray-600 cursor-pointer select-none"
                                        >
                                            <input
                                                v-model="revisionForm.send_whatsapp"
                                                type="checkbox"
                                                :disabled="!selectedRevisionCoordinator?.has_phone"
                                                class="rounded border-gray-300 text-blue-600 focus:ring-blue-500 disabled:opacity-40"
                                            />
                                            <span>Kirim notifikasi WhatsApp</span>
                                        </label>
                                        <span v-else class="text-[11px] text-gray-400">
                                            Notifikasi juga tampil di akun PIC Audit.
                                        </span>

                                        <button
                                            type="submit"
                                            :disabled="revisionForm.processing || !revisionForm.note.trim()"
                                            class="px-4 py-1.5 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50 cursor-pointer"
                                        >
                                            {{ revisionForm.processing ? 'Menyimpan...' : 'Simpan Catatan' }}
                                        </button>
                                    </div>
                                </form>

                                <!-- Riwayat Catatan -->
                                <div class="space-y-2.5">
                                    <div class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide">
                                        Riwayat Catatan ({{ (checkerRecord.revision_notes || []).length }})
                                    </div>

                                    <div v-if="!(checkerRecord.revision_notes || []).length" class="py-8 text-center text-gray-400">
                                        Belum ada catatan perbaikan untuk BAP ini.
                                    </div>

                                    <div
                                        v-for="rn in (checkerRecord.revision_notes || [])"
                                        :key="`pane-rev-${rn.id}`"
                                        class="rounded-lg border border-gray-200 p-3.5 space-y-2"
                                        :class="rn.is_resolved ? 'bg-gray-50/70' : 'bg-white'"
                                    >
                                        <div class="flex items-start justify-between gap-2">
                                            <div class="min-w-0">
                                                <span class="font-semibold text-gray-900">{{ rn.coordinator_name || 'Catatan Umum' }}</span>
                                                <span class="text-[11px] text-gray-400 ml-2 tabular-nums">{{ rn.created_at_label }}</span>
                                            </div>
                                            <span
                                                class="text-[10px] font-medium px-2 py-0.5 rounded shrink-0"
                                                :class="rn.is_resolved ? 'bg-gray-100 text-gray-500' : 'bg-blue-50 text-blue-700'"
                                            >
                                                {{ rn.is_resolved ? 'Selesai' : 'Perlu Perbaikan' }}
                                            </span>
                                        </div>

                                        <p class="text-gray-700 whitespace-pre-line leading-relaxed">{{ rn.note }}</p>

                                        <div v-if="rn.attachment_url" class="pt-1">
                                            <button
                                                v-if="rn.is_image"
                                                type="button"
                                                @click="lightboxImage = { url: rn.attachment_url, name: rn.attachment_name }"
                                                class="block group cursor-pointer text-left"
                                                title="Klik untuk perbesar gambar"
                                            >
                                                <img
                                                    :src="rn.attachment_url"
                                                    :alt="rn.attachment_name || 'Lampiran catatan'"
                                                    class="max-h-44 rounded border border-gray-200 group-hover:border-blue-400 transition-colors"
                                                />
                                                <span class="text-[11px] text-blue-600 group-hover:underline mt-1 inline-block">
                                                    Perbesar gambar
                                                </span>
                                            </button>
                                            <a
                                                v-else
                                                :href="rn.attachment_url"
                                                target="_blank"
                                                rel="noopener"
                                                class="inline-flex items-center gap-1.5 text-xs font-medium text-blue-600 hover:underline"
                                            >
                                                Buka lampiran: {{ rn.attachment_name || 'Dokumen' }}
                                            </a>
                                        </div>

                                        <div class="flex items-center justify-between gap-2 pt-1 text-[11px] text-gray-400">
                                            <span>
                                                Oleh {{ rn.created_by_name }}<template v-if="rn.wa_sent"> · WA terkirim</template>
                                            </span>
                                            <div v-if="canEdit" class="flex items-center gap-2">
                                                <button
                                                    type="button"
                                                    :disabled="revisionActionBusyId === rn.id"
                                                    @click="toggleRevisionNoteResolved(rn)"
                                                    class="text-gray-600 hover:text-blue-600 underline underline-offset-2 cursor-pointer"
                                                >
                                                    {{ rn.is_resolved ? 'Buka lagi' : 'Tandai selesai' }}
                                                </button>
                                                <span class="text-gray-300">|</span>
                                                <button
                                                    type="button"
                                                    :disabled="revisionActionBusyId === rn.id"
                                                    @click="deleteRevisionNote(rn)"
                                                    class="text-red-600 hover:text-red-800 underline underline-offset-2 cursor-pointer"
                                                >
                                                    Hapus
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="px-5 py-3 border-t border-gray-200 bg-gray-50/70 shrink-0 flex items-center justify-end">
                                <button
                                    type="button"
                                    @click="closeCheckerModal"
                                    class="px-4 py-2 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                                >
                                    Tutup
                                </button>
                            </div>
                        </div>

                        <!-- TAB A: Read-Only View for Non-Admin -->
                        <div v-else-if="!canEdit" class="flex-1 min-h-0 flex flex-col overflow-hidden">
                            <div class="flex-1 overflow-y-auto p-5 space-y-5 text-xs">
                                <div
                                    v-if="!showPreviewPane || !checkerRecord.preview_url"
                                    class="rounded-lg border border-gray-200 bg-gray-50 px-3.5 py-2 flex items-center justify-between gap-3"
                                >
                                    <span class="text-xs font-medium text-gray-600 shrink-0">Lampiran BAP</span>
                                    <a
                                        v-if="checkerRecord.attachment_url"
                                        :href="checkerRecord.attachment_url"
                                        target="_blank"
                                        rel="noopener"
                                        :title="checkerRecord.attachment_name || 'Lampiran BAP'"
                                        class="text-xs font-medium text-blue-600 hover:underline truncate"
                                    >
                                        {{ checkerRecord.attachment_name || 'Buka Lampiran BAP' }}
                                    </a>
                                    <span v-else class="text-xs text-gray-400">Belum ada lampiran</span>
                                </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3.5">
                        <div>
                            <div class="flex items-center gap-1.5 text-[11px] text-gray-500">
                                <span>Inputan Beban Bank NBH</span>
                                <button
                                    v-if="canEditBapNumber"
                                    type="button"
                                    @click="openInlineNumberEdit"
                                    class="text-blue-600 hover:underline font-medium cursor-pointer"
                                >
                                    Edit
                                </button>
                            </div>
                            <div class="font-medium text-gray-900 mt-0.5">{{ checkerRecord.bank_burden_entity || '-' }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] text-gray-500">Beban Gaji</div>
                            <div class="font-medium text-gray-900 mt-0.5">{{ checkerRecord.salary_burden_entity || '-' }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] text-gray-500">Jenis NBH / NBL</div>
                            <div class="font-medium text-gray-900 mt-0.5">{{ checkerRecord.so_result_types?.length ? checkerRecord.so_result_types.join(', ') : '-' }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] text-gray-500">Nama Toko / Gudang</div>
                            <div class="font-medium text-gray-900 mt-0.5">{{ checkerRecord.location_display || '-' }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] text-gray-500">Refnote</div>
                            <div class="font-medium text-gray-900 mt-0.5">{{ checkerRecord.refnote || '-' }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] text-gray-500">NBH Pemeriksaan</div>
                            <div class="font-semibold text-gray-900 mt-0.5 tabular-nums">{{ formatRp(checkerRecord.nominal) }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] text-gray-500">NBH Tambahan</div>
                            <div class="font-medium text-gray-900 mt-0.5 tabular-nums">{{ formatRp(checkerRecord.nbh_additional_amount) }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] text-gray-500">NBL</div>
                            <div class="font-medium text-gray-900 mt-0.5 tabular-nums">{{ formatRp(checkerRecord.nbl_amount) }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] text-gray-500">PIC HRD</div>
                            <div class="font-medium text-gray-900 mt-0.5">{{ checkerRecord.hrd_pic || '-' }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] text-gray-500">Periode</div>
                            <div class="font-medium text-gray-900 mt-0.5">{{ checkerRecord.period_label || '-' }}</div>
                        </div>
                        <div>
                            <div class="text-[11px] text-gray-500">Status Cek</div>
                            <div class="mt-0.5">
                                <span
                                    class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium"
                                    :class="checkerRecord.status === 'SELESAI'
                                        ? 'bg-blue-50 text-blue-700 border border-blue-200'
                                        : 'bg-gray-100 text-gray-700 border border-gray-300'"
                                >
                                    {{ checkerRecord.status === 'SELESAI' ? 'Selesai' : 'Pending' }}
                                </span>
                            </div>
                        </div>
                        <div class="sm:col-span-2 lg:col-span-3">
                            <div class="text-[11px] text-gray-500">Bukti Penyetrukan</div>
                            <pre
                                v-if="checkerRecord.receipt_proof"
                                class="mt-1 whitespace-pre-wrap break-words font-mono text-[11px] leading-relaxed text-gray-800 bg-gray-50 border border-gray-200 rounded-lg p-3 max-h-56 overflow-y-auto"
                            >{{ checkerRecord.receipt_proof }}</pre>
                            <div v-else class="font-medium text-gray-900 mt-0.5">-</div>
                        </div>
                        <div class="sm:col-span-2 lg:col-span-3">
                            <div class="text-[11px] text-gray-500">Instruksi</div>
                            <div class="font-medium text-gray-900 mt-0.5">{{ checkerRecord.instruction || '-' }}</div>
                        </div>
                    </div>

                    <div class="border-t border-gray-200 pt-4 space-y-2.5">
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-800">
                            Pembagian Tim ({{ checkerRecord.nbh_items?.length || 0 }} orang)
                        </h3>
                        <div v-if="!checkerRecord.nbh_items?.length" class="p-4 rounded-lg border border-gray-200 bg-gray-50 text-center text-gray-500">
                            Belum ada data pembagian tim.
                        </div>
                        <div v-else class="border border-gray-200 rounded-lg overflow-hidden">
                            <table class="w-full text-left text-xs border-collapse">
                                <thead class="bg-slate-50 text-slate-700 uppercase text-[11px] font-semibold tracking-wider border-b border-gray-200">
                                    <tr>
                                        <th class="px-3 py-2">NIK</th>
                                        <th class="px-3 py-2">Nama Karyawan</th>
                                        <th class="px-3 py-2">Beban Gaji</th>
                                        <th class="px-3 py-2 text-right">Nominal</th>
                                        <th class="px-3 py-2">Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200 bg-white">
                                    <tr v-for="(emp, idx) in checkerRecord.nbh_items" :key="'ro-' + idx">
                                        <td class="px-3 py-2 tabular-nums text-gray-600">{{ emp.nik || '-' }}</td>
                                        <td class="px-3 py-2 font-medium text-gray-900">{{ emp.employee_name }}</td>
                                        <td class="px-3 py-2 text-gray-700">{{ emp.salary_burden_entity || checkerRecord.salary_burden_entity || '-' }}</td>
                                        <td class="px-3 py-2 text-right font-semibold text-gray-900 tabular-nums">{{ formatRp(emp.amount) }}</td>
                                        <td class="px-3 py-2 text-gray-600">{{ emp.notes || '-' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                            </div>
                            <div class="px-5 py-3 border-t border-gray-200 bg-gray-50/70 shrink-0 flex items-center justify-end">
                                <button
                                    type="button"
                                    @click="closeCheckerModal"
                                    class="px-4 py-2 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                                >
                                    Tutup
                                </button>
                            </div>
                        </div>

                        <form v-else @submit.prevent="submitChecker" class="flex-1 min-h-0 flex flex-col overflow-hidden text-xs">
                            <div class="flex-1 overflow-y-auto p-5 space-y-5">
                                <!-- Lampiran BAP Bawaan (hanya tampil jika panel preview disembunyikan / belum ada file) -->
                                <div
                                    v-if="!showPreviewPane || !checkerRecord.preview_url"
                                    class="rounded-lg border border-gray-200 bg-gray-50 px-3.5 py-2 flex items-center justify-between gap-3"
                                >
                                    <span class="text-xs font-medium text-gray-600 shrink-0">Lampiran BAP</span>
                                    <a
                                        v-if="checkerRecord.attachment_url"
                                        :href="checkerRecord.attachment_url"
                                        target="_blank"
                                        rel="noopener"
                                        :title="checkerRecord.attachment_name || 'Lampiran BAP'"
                                        class="text-xs font-medium text-blue-600 hover:underline truncate"
                                    >
                                        {{ checkerRecord.attachment_name || 'Buka Lampiran BAP' }}
                                    </a>
                                    <span v-else class="text-xs text-gray-400">Belum ada lampiran</span>
                                </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">
                                Beban Bank NBH
                            </label>
                            <SearchableSelect
                                v-model="checkerForm.bank_burden_entity"
                                :options="burdenEntityOptions"
                                size="form"
                                allow-custom
                                clearable
                                placeholder="Pilih Badan Usaha"
                                search-placeholder="Cari Badan Usaha..."
                            />
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-xs font-medium text-gray-700">Beban Gaji</label>
                                <button
                                    type="button"
                                    @click="matchSalaryToBankEntity"
                                    class="text-[11px] font-medium text-blue-600 hover:underline cursor-pointer"
                                >
                                    Samakan
                                </button>
                            </div>
                            <SearchableSelect
                                v-model="checkerForm.salary_burden_entity"
                                :options="burdenEntityOptions"
                                size="form"
                                allow-custom
                                clearable
                                placeholder="Pilih Beban Gaji"
                                search-placeholder="Cari Badan Usaha..."
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Jenis NBH / NBL</label>
                            <MultiSelectDropdown
                                v-model="checkerForm.so_result_types"
                                :options="options.soResultTypes"
                                placeholder="Pilih jenis"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Periode</label>
                            <SearchableSelect
                                v-model="checkerForm.period_label"
                                :options="periodSelectOptions"
                                size="form"
                                allow-custom
                                clearable
                                placeholder="Pilih bulan"
                                search-placeholder="Cari bulan..."
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Nama Toko / Gudang</label>
                            <input
                                v-model="checkerForm.location_name"
                                type="text"
                                class="w-full h-9 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">PIC HRD</label>
                            <SearchableSelect
                                v-model="checkerForm.hrd_pic"
                                :options="hrdPicOptions"
                                size="form"
                                allow-custom
                                clearable
                                placeholder="Pilih PIC HRD"
                                search-placeholder="Cari atau ketik PIC HRD..."
                            />
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-gray-700 mb-1">Refnote</label>
                            <input
                                v-model="checkerForm.refnote"
                                type="text"
                                placeholder="Isi manual refnote..."
                                class="w-full h-9 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                            />
                        </div>

                        <div class="sm:col-span-2">
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
                                <label class="block text-xs font-medium text-gray-700">Bukti Penyetrukan</label>
                                <div class="flex items-center gap-2">
                                    <span
                                        v-if="extractReceiptFkt(checkerForm.receipt_proof)"
                                        class="inline-flex items-center px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 text-[11px] font-medium tabular-nums"
                                    >
                                        {{ extractReceiptFkt(checkerForm.receipt_proof) }}
                                    </span>
                                    <button
                                        v-if="checkerForm.receipt_proof"
                                        type="button"
                                        @click="checkerForm.receipt_proof = ''"
                                        class="text-[11px] font-medium text-gray-500 hover:text-red-600 cursor-pointer"
                                    >
                                        Hapus isi
                                    </button>
                                </div>
                            </div>
                            <textarea
                                v-model="checkerForm.receipt_proof"
                                rows="7"
                                class="w-full text-xs font-mono leading-relaxed rounded-lg border-gray-300 bg-gray-50/40 focus:bg-white focus:border-blue-500 focus:ring-blue-500 p-2.5 resize-y"
                            ></textarea>
                            <p v-if="checkerForm.errors.receipt_proof" class="mt-1 text-[11px] text-red-600">
                                {{ checkerForm.errors.receipt_proof }}
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5 border-t border-gray-200 pt-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">NBH Pemeriksaan (Rp)</label>
                            <input
                                v-model.number="checkerForm.nominal"
                                type="number"
                                min="0"
                                step="0.01"
                                class="w-full h-9 text-xs tabular-nums rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">NBH Tambahan (Rp)</label>
                            <input
                                v-model.number="checkerForm.nbh_additional_amount"
                                type="number"
                                min="0"
                                step="0.01"
                                class="w-full h-9 text-xs tabular-nums rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">NBL (Rp)</label>
                            <input
                                v-model.number="checkerForm.nbl_amount"
                                type="number"
                                min="0"
                                step="0.01"
                                class="w-full h-9 text-xs tabular-nums rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Write Off &amp; Koreksi</label>
                            <input
                                v-model="checkerForm.write_off_note"
                                type="text"
                                placeholder="-"
                                class="w-full h-9 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Instruksi</label>
                            <input
                                v-model="checkerForm.instruction"
                                type="text"
                                placeholder="Catatan tindak lanjut"
                                class="w-full h-9 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                            />
                        </div>
                    </div>

                    <div class="border-t border-gray-200 pt-4 space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-sm font-semibold text-gray-900">
                                Pembagian Tim ({{ checkerForm.nbh_items.length }})
                            </h3>
                            <div class="flex items-center gap-2 shrink-0">
                                <button
                                    type="button"
                                    @click="splitCheckerEqually"
                                    :disabled="checkerForm.nbh_items.length === 0"
                                    class="px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 disabled:opacity-40 cursor-pointer"
                                >
                                    Bagi Rata
                                </button>
                                <button
                                    type="button"
                                    @click="addCheckerEmployeeRow"
                                    class="px-3 py-1.5 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 cursor-pointer"
                                >
                                    + Tambah
                                </button>
                            </div>
                        </div>

                        <div v-if="!checkerForm.nbh_items.length" class="p-4 rounded-lg border border-dashed border-gray-300 text-center text-xs text-gray-500">
                            Belum ada pembagian tim.
                        </div>

                        <div v-else class="border border-gray-200 rounded-lg overflow-hidden bg-white">
                            <div class="divide-y divide-gray-200">
                                <div
                                    v-for="(emp, idx) in checkerForm.nbh_items"
                                    :key="'chk-row-' + idx"
                                    class="p-3 space-y-2.5"
                                >
                                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5">
                                        <div class="sm:col-span-3">
                                            <label class="block text-[11px] font-medium text-gray-600 mb-1">NIK</label>
                                            <input
                                                v-model="emp.nik"
                                                type="text"
                                                placeholder="2024.01.01.01"
                                                class="w-full h-8 px-2.5 text-xs rounded-md border-gray-300 bg-white tabular-nums focus:border-blue-500 focus:ring-blue-500"
                                            />
                                        </div>
                                        <div class="sm:col-span-6">
                                            <label class="block text-[11px] font-medium text-gray-600 mb-1">Nama Karyawan</label>
                                            <input
                                                v-model="emp.employee_name"
                                                type="text"
                                                required
                                                placeholder="Nama lengkap"
                                                class="w-full h-8 px-2.5 text-xs rounded-md border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                                            />
                                        </div>
                                        <div class="sm:col-span-3">
                                            <label class="block text-[11px] font-medium text-gray-600 mb-1">Nominal (Rp)</label>
                                            <input
                                                v-model.number="emp.amount"
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                class="w-full h-8 px-2.5 text-xs text-right rounded-md border-gray-300 bg-white tabular-nums focus:border-blue-500 focus:ring-blue-500"
                                            />
                                        </div>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end">
                                        <div class="sm:col-span-5">
                                            <label class="block text-[11px] font-medium text-gray-600 mb-1">Beban Gaji</label>
                                            <select
                                                v-model="emp.salary_burden_entity"
                                                class="w-full h-8 px-2.5 text-xs rounded-md border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                                            >
                                                <option value="">Sesuai Default</option>
                                                <option v-for="ent in options.burdenEntities" :key="'row-ent-' + ent" :value="ent">
                                                    {{ ent }}
                                                </option>
                                            </select>
                                        </div>
                                        <div class="sm:col-span-5">
                                            <label class="block text-[11px] font-medium text-gray-600 mb-1">Keterangan</label>
                                            <input
                                                v-model="emp.notes"
                                                type="text"
                                                placeholder="Cicil / Resign"
                                                class="w-full h-8 px-2.5 text-xs rounded-md border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                                            />
                                        </div>
                                        <div class="sm:col-span-2 flex justify-end pb-1">
                                            <button
                                                type="button"
                                                @click="removeCheckerEmployeeRow(idx)"
                                                class="text-xs font-medium text-red-600 hover:text-red-800 underline underline-offset-2 cursor-pointer"
                                            >
                                                Hapus
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 bg-slate-50 border-t border-gray-200 text-xs tabular-nums">
                                <span class="text-gray-600">
                                    Total NBH: <strong class="text-gray-900">{{ formatRp(checkerTargetNbh) }}</strong>
                                </span>
                                <span class="text-gray-600">
                                    Pembagian Tim: <strong class="text-gray-900">{{ formatRp(checkerItemsTotal) }}</strong>
                                </span>
                                <span
                                    class="font-semibold"
                                    :class="Math.abs(checkerSplitDiff) < 0.01 ? 'text-blue-700' : 'text-amber-700'"
                                >
                                    {{ Math.abs(checkerSplitDiff) < 0.01 ? 'Sesuai' : `Selisih: ${formatRp(checkerSplitDiff)}` }}
                                </span>
                            </div>
                        </div>
                    </div>

                            </div>

                            <div class="px-5 py-3 border-t border-gray-200 bg-gray-50/70 shrink-0 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                                    <input
                                        v-model="checkerForm.is_checked"
                                        type="checkbox"
                                        class="rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                                    />
                                    <span class="font-medium text-gray-800">Tandai Sudah Dicek (Selesai)</span>
                                </label>

                                <div class="flex items-center justify-end gap-2">
                                    <button
                                        type="button"
                                        @click="closeCheckerModal"
                                        class="px-3.5 py-2 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                                    >
                                        Batal
                                    </button>
                                    <button
                                        type="submit"
                                        :disabled="checkerForm.processing"
                                        class="px-4 py-2 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50 cursor-pointer"
                                    >
                                        {{ checkerForm.processing ? 'Menyimpan...' : 'Simpan Checker NBH' }}
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Create / Edit Manual Register Modal -->
        <div
            v-if="modalOpen"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs"
        >
            <div class="bg-white rounded-lg border border-gray-200 shadow-xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
                <div class="px-5 py-3.5 border-b border-gray-200 flex items-center justify-between shrink-0">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900">
                            {{ editingId ? 'Edit Nomor BAP Audit' : 'Tambah Nomor BAP Audit' }}
                        </h2>
                        <p class="text-[11px] text-gray-500 mt-0.5">
                            Input manual nomor BAP (atau gunakan modal Isi NBH untuk melengkapi detail NBH).
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeModal"
                        class="p-1 text-gray-400 hover:text-gray-700 rounded cursor-pointer"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form @submit.prevent="submitForm" class="flex-1 overflow-y-auto p-5 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">
                                Tanggal <span class="text-red-500">*</span>
                            </label>
                            <input
                                v-model="form.bap_date"
                                type="date"
                                required
                                class="w-full h-9 text-xs rounded-lg border-gray-300 focus:border-gray-500 focus:ring-gray-500"
                            />
                            <p v-if="form.errors.bap_date" class="text-[11px] text-red-600 mt-1">{{ form.errors.bap_date }}</p>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">
                                Status <span class="text-red-500">*</span>
                            </label>
                            <select
                                v-model="form.status"
                                required
                                class="w-full h-9 text-xs rounded-lg border-gray-300 focus:border-gray-500 focus:ring-gray-500"
                            >
                                <option value="PENDING">Pending</option>
                                <option value="SELESAI">Selesai</option>
                            </select>
                            <p v-if="form.errors.status" class="text-[11px] text-red-600 mt-1">{{ form.errors.status }}</p>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Badan Usaha <span class="text-red-500">*</span>
                            <span class="font-normal text-gray-500">(bisa pilih 1 sampai 4)</span>
                        </label>
                        <MultiSelectDropdown
                            v-model="form.business_entities"
                            :options="options.businessEntities"
                            :max="4"
                            placeholder="Pilih 1 hingga 4 Badan Usaha..."
                        />
                        <p v-if="form.errors.business_entities" class="text-[11px] text-red-600 mt-1">
                            {{ form.errors.business_entities }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-4">
                        <div class="sm:col-span-4">
                            <label class="block text-xs font-medium text-gray-700 mb-1">
                                Nomer BAP <span class="text-red-500">*</span>
                            </label>
                            <input
                                v-model.number="form.bap_number"
                                type="number"
                                min="1"
                                required
                                @input="manualNumberEdited = true"
                                class="w-full h-9 text-xs rounded-lg border-gray-300 tabular-nums focus:border-gray-500 focus:ring-gray-500"
                            />
                            <p v-if="form.errors.bap_number" class="text-[11px] text-red-600 mt-1">{{ form.errors.bap_number }}</p>
                        </div>

                        <div class="sm:col-span-8">
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-xs font-medium text-gray-700">
                                    Format Penulisan BAP <span class="text-red-500">*</span>
                                </label>
                                <button
                                    type="button"
                                    @click="regenerateFormat"
                                    :disabled="!form.business_entities.length"
                                    class="text-[11px] text-gray-600 hover:text-gray-900 underline disabled:opacity-40 cursor-pointer"
                                >
                                    Generate Otomatis
                                </button>
                            </div>
                            <input
                                v-model="form.formatted_bap_number"
                                type="text"
                                required
                                placeholder="001/INTERNAL AUDIT/CS/XII/2026"
                                @input="manualFormatEdited = true"
                                class="w-full h-9 text-xs rounded-lg border-gray-300 focus:border-gray-500 focus:ring-gray-500"
                            />
                            <p v-if="form.errors.formatted_bap_number" class="text-[11px] text-red-600 mt-1">
                                {{ form.errors.formatted_bap_number }}
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">
                                PIC <span class="text-red-500">*</span>
                            </label>
                            <SearchableSelect
                                v-model="form.pic"
                                :options="picOptions"
                                size="form"
                                allow-custom
                                placeholder="Pilih atau ketik nama PIC..."
                                search-placeholder="Cari atau ketik nama PIC..."
                            />
                            <p v-if="form.errors.pic" class="text-[11px] text-red-600 mt-1">{{ form.errors.pic }}</p>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">
                                Kode Gudang <span class="font-normal text-gray-400">(Opsional)</span>
                            </label>
                            <SearchableSelect
                                v-model="form.store_code"
                                :options="storeCodeOptions"
                                size="form"
                                allow-custom
                                clearable
                                placeholder="Pilih atau ketik kode gudang..."
                                search-placeholder="Cari kode atau nama unit..."
                            />
                            <p v-if="form.errors.store_code" class="text-[11px] text-red-600 mt-1">{{ form.errors.store_code }}</p>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Keperluan <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="form.purpose"
                            type="text"
                            required
                            placeholder="Contoh: SO PEKANBARU / NBH GUDANG SALES / WRITE OFF"
                            class="w-full h-9 text-xs rounded-lg border-gray-300 focus:border-gray-500 focus:ring-gray-500"
                        />
                        <p v-if="form.errors.purpose" class="text-[11px] text-red-600 mt-1">{{ form.errors.purpose }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Jenis Hasil SO
                            <span class="font-normal text-gray-500">(bisa pilih lebih dari 1)</span>
                        </label>
                        <MultiSelectDropdown
                            v-model="form.so_result_types"
                            :options="options.soResultTypes"
                            placeholder="Pilih Jenis Hasil SO (NBH, NBL, KOREKSI, ...)"
                        />
                        <p v-if="form.errors.so_result_types" class="text-[11px] text-red-600 mt-1">
                            {{ form.errors.so_result_types }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Nominal (Rp)
                        </label>
                        <input
                            v-model="form.nominal"
                            type="number"
                            min="0"
                            step="1"
                            placeholder="0"
                            class="w-full h-9 text-xs tabular-nums rounded-lg border-gray-300 focus:border-gray-500 focus:ring-gray-500"
                        />
                        <p class="text-[11px] text-gray-500 mt-1 tabular-nums">
                            Pratinjau: <span class="font-medium text-gray-800">{{ formatRp(form.nominal) }}</span>
                        </p>
                        <p v-if="form.errors.nominal" class="text-[11px] text-red-600 mt-1">{{ form.errors.nominal }}</p>
                    </div>

                    <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-3.5 space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="block text-xs font-medium text-gray-700">
                                Lampiran Dokumen <span class="font-normal text-gray-500">(Opsional — otomatis terhubung jika dari BAP)</span>
                            </label>
                            <span class="text-[10px] text-gray-500">Excel, Word, PDF, Gambar</span>
                        </div>

                        <div
                            v-if="existingAttachment.name && !form.remove_attachment && !form.attachment"
                            class="flex items-center justify-between gap-2 bg-white border border-gray-200 rounded px-3 py-2 text-xs"
                        >
                            <a
                                :href="existingAttachment.url"
                                target="_blank"
                                rel="noopener"
                                class="text-gray-800 underline truncate"
                            >
                                {{ existingAttachment.name }}
                            </a>
                            <button
                                type="button"
                                @click="form.remove_attachment = true"
                                class="text-[11px] text-red-600 hover:text-red-800 shrink-0 cursor-pointer"
                            >
                                Hapus
                            </button>
                        </div>

                        <div class="flex items-center gap-2">
                            <input
                                ref="fileInputRef"
                                type="file"
                                accept=".xlsx,.xls,.doc,.docx,.pdf,.jpg,.jpeg,.png,.webp"
                                @change="handleFileChange"
                                class="block w-full text-xs text-gray-600 file:mr-3 file:py-1.5 file:px-3 file:rounded file:border file:border-gray-300 file:text-xs file:font-medium file:bg-white file:text-gray-700 hover:file:bg-gray-50"
                            />
                            <button
                                v-if="form.attachment"
                                type="button"
                                @click="clearSelectedFile"
                                class="text-[11px] text-gray-500 hover:text-gray-900 underline shrink-0 cursor-pointer"
                            >
                                Batal
                            </button>
                        </div>

                        <p v-if="form.errors.attachment" class="text-[11px] text-red-600">{{ form.errors.attachment }}</p>
                    </div>

                    <div class="pt-3 border-t border-gray-200 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="closeModal"
                            class="px-3.5 py-2 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-4 py-2 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50 cursor-pointer"
                        >
                            {{ form.processing ? 'Menyimpan...' : (editingId ? 'Simpan Perubahan' : 'Simpan Nomor BAP') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Lightbox Preview Gambar Catatan -->
        <div
            v-if="lightboxImage"
            class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-black/75"
            @click.self="lightboxImage = null"
        >
            <div class="relative max-w-5xl max-h-[92vh] flex flex-col items-end gap-2">
                <div class="flex items-center gap-3 text-xs">
                    <a
                        :href="lightboxImage.url"
                        target="_blank"
                        rel="noopener"
                        class="px-3 py-1 rounded bg-white/95 text-gray-800 hover:bg-white font-medium"
                    >
                        Buka Tab Baru
                    </a>
                    <button
                        type="button"
                        @click="lightboxImage = null"
                        class="px-3 py-1 rounded bg-white/95 text-gray-800 hover:bg-white font-medium cursor-pointer"
                    >
                        Tutup
                    </button>
                </div>
                <img
                    :src="lightboxImage.url"
                    :alt="lightboxImage.name || 'Lampiran'"
                    class="max-w-full max-h-[85vh] rounded-lg border border-white/20 bg-white shadow-2xl object-contain"
                />
            </div>
        </div>

        <!-- Hidden file input for Admin quick BAP upload -->
        <input
            v-if="canEdit"
            ref="quickBapUploadInputRef"
            type="file"
            accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xlsx,.xls"
            class="hidden"
            @change="handleQuickBapUploadChange"
        />

        <BapPdfAnnotatorModal
            :show="pdfAnnotatorOpen"
            :record="checkerRecord"
            :signer-name="currentUserName"
            @close="pdfAnnotatorOpen = false"
            @saved="previewCacheKey++"
        />

        <ConfirmModal
            :show="confirmModal.show"
            :title="confirmModal.title"
            :message="confirmModal.message"
            confirm-text="Ya, Hapus"
            type="danger"
            @confirm="handleConfirm"
            @close="confirmModal.show = false"
        />
    </div>
</template>
