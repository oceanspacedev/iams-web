<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';

const props = defineProps({
    templates: {
        type: Array,
        default: () => [],
    },
    storeTypes: {
        type: Array,
        default: () => [],
    },
    initialTemplateId: {
        type: Number,
        default: null,
    },
});

const selectedTemplateId = ref(
    props.initialTemplateId && props.templates.some((t) => t.id === props.initialTemplateId)
        ? props.initialTemplateId
        : (props.templates[0]?.id ?? null)
);

watch(
    () => props.templates,
    (list) => {
        if (!list.length) {
            selectedTemplateId.value = null;
            return;
        }
        if (!list.some((t) => t.id === selectedTemplateId.value)) {
            selectedTemplateId.value = list[0].id;
        }
    }
);

const activeTemplate = computed(
    () => props.templates.find((t) => t.id === selectedTemplateId.value) || null
);

const storeTypeLabel = (code) => {
    if (!code) return null;
    const found = props.storeTypes.find((s) => s.value === code);
    return found ? found.label : code;
};

const sectionStartNumbers = computed(() => {
    const map = {};
    let current = 1;
    for (const sec of activeTemplate.value?.sections || []) {
        map[sec.id] = current;
        current += (sec.items || []).length;
    }
    return map;
});

// --- Template Create/Edit Modal ---
const templateModalOpen = ref(false);
const editingTemplateId = ref(null);

const templateForm = useForm({
    name: '',
    store_type_code: '',
    description: '',
});

const openCreateTemplate = () => {
    editingTemplateId.value = null;
    templateForm.clearErrors();
    templateForm.name = '';
    templateForm.store_type_code = '';
    templateForm.description = '';
    templateModalOpen.value = true;
};

const openEditTemplate = (tpl) => {
    editingTemplateId.value = tpl.id;
    templateForm.clearErrors();
    templateForm.name = tpl.name || '';
    templateForm.store_type_code = tpl.store_type_code || '';
    templateForm.description = tpl.description || '';
    templateModalOpen.value = true;
};

const submitTemplate = () => {
    if (editingTemplateId.value) {
        templateForm.put(route('admin.checklist-masters.templates.update', editingTemplateId.value), {
            preserveScroll: true,
            onSuccess: () => {
                templateModalOpen.value = false;
            },
        });
    } else {
        templateForm.post(route('admin.checklist-masters.templates.store'), {
            preserveScroll: true,
            onSuccess: () => {
                templateModalOpen.value = false;
            },
        });
    }
};

const toggleTemplateActive = (tpl) => {
    router.patch(
        route('admin.checklist-masters.templates.toggle-active', tpl.id),
        {},
        { preserveScroll: true }
    );
};

// --- Add Section ---
const newSectionTitle = ref('');
const addingSection = ref(false);

const addSection = () => {
    const title = newSectionTitle.value.trim();
    if (!title || !activeTemplate.value || addingSection.value) return;

    addingSection.value = true;
    router.post(
        route('admin.checklist-masters.sections.store', activeTemplate.value.id),
        { title },
        {
            preserveScroll: true,
            onSuccess: () => {
                newSectionTitle.value = '';
            },
            onFinish: () => {
                addingSection.value = false;
            },
        }
    );
};

// --- Inline Edit Section ---
const editingSectionId = ref(null);
const editingSectionTitle = ref('');

const startEditSection = (sec) => {
    editingSectionId.value = sec.id;
    editingSectionTitle.value = sec.title;
};

const cancelEditSection = () => {
    editingSectionId.value = null;
    editingSectionTitle.value = '';
};

const saveEditSection = (sec) => {
    const title = editingSectionTitle.value.trim();
    if (!title) return;
    router.put(
        route('admin.checklist-masters.sections.update', sec.id),
        { title },
        {
            preserveScroll: true,
            onSuccess: cancelEditSection,
        }
    );
};

const moveSection = (sec, direction) => {
    router.patch(
        route('admin.checklist-masters.sections.move', sec.id),
        { direction },
        { preserveScroll: true }
    );
};

// --- Add Item per Section ---
const newItemTexts = reactive({});
const addingItemSectionId = ref(null);

const addItem = (sec) => {
    const label = String(newItemTexts[sec.id] || '').trim();
    if (!label || addingItemSectionId.value === sec.id) return;

    addingItemSectionId.value = sec.id;
    router.post(
        route('admin.checklist-masters.items.store', sec.id),
        { label },
        {
            preserveScroll: true,
            onSuccess: () => {
                newItemTexts[sec.id] = '';
            },
            onFinish: () => {
                addingItemSectionId.value = null;
            },
        }
    );
};

// --- Inline Edit Item ---
const editingItemId = ref(null);
const editingItemLabel = ref('');

const startEditItem = (item) => {
    editingItemId.value = item.id;
    editingItemLabel.value = item.label;
};

const cancelEditItem = () => {
    editingItemId.value = null;
    editingItemLabel.value = '';
};

const saveEditItem = (item) => {
    const label = editingItemLabel.value.trim();
    if (!label) return;
    router.put(
        route('admin.checklist-masters.items.update', item.id),
        { label },
        {
            preserveScroll: true,
            onSuccess: cancelEditItem,
        }
    );
};

const moveItem = (item, direction) => {
    router.patch(
        route('admin.checklist-masters.items.move', item.id),
        { direction },
        { preserveScroll: true }
    );
};

// --- Confirm Delete ---
const confirmModal = ref({
    show: false,
    title: '',
    message: '',
    action: null,
});

const askDeleteTemplate = (tpl) => {
    confirmModal.value = {
        show: true,
        title: 'Hapus Template Ceklis',
        message: `Hapus template "${tpl.name}" beserta seluruh bagian dan item di dalamnya? Arsip ceklis yang sudah pernah diisi tetap aman.`,
        action: () =>
            router.delete(route('admin.checklist-masters.templates.destroy', tpl.id), {
                preserveScroll: true,
            }),
    };
};

const askDeleteSection = (sec) => {
    confirmModal.value = {
        show: true,
        title: 'Hapus Bagian Ceklis',
        message: `Hapus bagian "${sec.letter}. ${sec.title}" beserta ${(sec.items || []).length} item di dalamnya?`,
        action: () =>
            router.delete(route('admin.checklist-masters.sections.destroy', sec.id), {
                preserveScroll: true,
            }),
    };
};

const askDeleteItem = (item) => {
    confirmModal.value = {
        show: true,
        title: 'Hapus Item Pemeriksaan',
        message: `Hapus item "${item.label}"?`,
        action: () =>
            router.delete(route('admin.checklist-masters.items.destroy', item.id), {
                preserveScroll: true,
            }),
    };
};

const handleConfirm = () => {
    if (confirmModal.value.action) confirmModal.value.action();
    confirmModal.value.show = false;
};
</script>

<template>
    <Head title="Form Ceklis" />

    <AppLayout title="Form Ceklis">
        <div class="space-y-4">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">
                        Form Ceklis
                    </h1>
                    <p class="text-xs text-gray-500 mt-1">
                        Susun template, bagian, dan butir pertanyaan yang dipakai auditor saat mengisi Form Ceklis Audit.
                    </p>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <Link
                        :href="route('audit-checklists.index')"
                        class="inline-flex items-center justify-center px-3.5 py-2 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-800 hover:bg-gray-50 transition-colors"
                    >
                        Buka Form Ceklis Audit
                    </Link>

                    <button
                        type="button"
                        @click="openCreateTemplate"
                        class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors cursor-pointer"
                    >
                        + Template Baru
                    </button>
                </div>
            </div>

            <!-- Empty State: Simple 3-Step Guide -->
            <div
                v-if="!templates.length"
                class="bg-white rounded-lg border border-gray-200 p-8 sm:p-10 text-center space-y-5"
            >
                <div class="space-y-1.5 max-w-md mx-auto">
                    <h2 class="text-sm font-semibold text-gray-900">Belum Ada Template Form Ceklis</h2>
                    <p class="text-xs text-gray-500">
                        Ikuti 3 langkah sederhana berikut untuk menyiapkan Form Ceklis Audit:
                    </p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 max-w-2xl mx-auto text-left">
                    <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-3.5">
                        <div class="text-[11px] font-semibold text-blue-600">Langkah 1</div>
                        <div class="text-xs font-semibold text-gray-900 mt-0.5">Buat Template</div>
                        <p class="text-[11px] text-gray-500 mt-1">Misal: Toko Retail, Gudang, atau Head Office.</p>
                    </div>
                    <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-3.5">
                        <div class="text-[11px] font-semibold text-blue-600">Langkah 2</div>
                        <div class="text-xs font-semibold text-gray-900 mt-0.5">Tambah Bagian</div>
                        <p class="text-[11px] text-gray-500 mt-1">Kelompokkan per area, misal: Kasir, Stok, Kebersihan.</p>
                    </div>
                    <div class="rounded-lg border border-gray-200 bg-gray-50/70 p-3.5">
                        <div class="text-[11px] font-semibold text-blue-600">Langkah 3</div>
                        <div class="text-xs font-semibold text-gray-900 mt-0.5">Isi Daftar Pertanyaan</div>
                        <p class="text-[11px] text-gray-500 mt-1">Langsung siap dipakai auditor di menu Form Ceklis Audit.</p>
                    </div>
                </div>

                <div>
                    <button
                        type="button"
                        @click="openCreateTemplate"
                        class="inline-flex items-center justify-center gap-1.5 px-4 py-2 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors cursor-pointer"
                    >
                        + Buat Template Pertama
                    </button>
                </div>
            </div>

            <!-- Populated Builder -->
            <template v-else>
                <!-- Template Tabs & Active Info -->
                <div class="bg-white rounded-lg border border-gray-200 overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-200 flex flex-wrap items-center gap-2 bg-gray-50/70">
                        <button
                            v-for="tpl in templates"
                            :key="tpl.id"
                            type="button"
                            @click="selectedTemplateId = tpl.id"
                            class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg text-xs font-medium border transition-colors cursor-pointer"
                            :class="selectedTemplateId === tpl.id
                                ? 'bg-blue-600 text-white border-blue-600'
                                : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-100'"
                        >
                            <span>{{ tpl.name }}</span>
                            <span
                                class="text-[11px] tabular-nums"
                                :class="selectedTemplateId === tpl.id ? 'text-blue-100' : 'text-gray-400'"
                            >
                                ({{ tpl.items_count }})
                            </span>
                            <span
                                v-if="!tpl.is_active"
                                class="text-[10px] px-1.5 py-0.2 rounded border"
                                :class="selectedTemplateId === tpl.id
                                    ? 'border-blue-300 text-blue-100'
                                    : 'border-gray-300 text-gray-500'"
                            >
                                Nonaktif
                            </span>
                        </button>
                    </div>

                    <!-- Active Template Details Bar -->
                    <div
                        v-if="activeTemplate"
                        class="px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs"
                    >
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-semibold text-gray-900">{{ activeTemplate.name }}</span>
                                <span class="text-gray-300">&bull;</span>
                                <span class="text-gray-600 tabular-nums">
                                    {{ activeTemplate.sections_count }} bagian, {{ activeTemplate.items_count }} item
                                </span>
                                <template v-if="storeTypeLabel(activeTemplate.store_type_code)">
                                    <span class="text-gray-300">&bull;</span>
                                    <span class="text-gray-600">
                                        Tipe Unit: <strong class="font-medium text-gray-900">{{ storeTypeLabel(activeTemplate.store_type_code) }}</strong>
                                    </span>
                                </template>
                                <span class="text-gray-300">&bull;</span>
                                <span class="text-gray-500 tabular-nums">
                                    Dipakai di {{ activeTemplate.checklists_count }} ceklis
                                </span>
                            </div>
                            <p v-if="activeTemplate.description" class="text-gray-500">
                                {{ activeTemplate.description }}
                            </p>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <button
                                type="button"
                                @click="openEditTemplate(activeTemplate)"
                                class="px-3 py-1.5 text-xs font-medium rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                            >
                                Edit
                            </button>
                            <button
                                type="button"
                                @click="toggleTemplateActive(activeTemplate)"
                                class="px-3 py-1.5 text-xs font-medium rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                            >
                                {{ activeTemplate.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                            </button>
                            <button
                                type="button"
                                @click="askDeleteTemplate(activeTemplate)"
                                class="px-3 py-1.5 text-xs font-medium rounded border border-gray-300 bg-white text-red-600 hover:bg-red-50 cursor-pointer"
                            >
                                Hapus
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Add New Section Bar -->
                <form
                    v-if="activeTemplate"
                    @submit.prevent="addSection"
                    class="bg-white rounded-lg border border-gray-200 p-3.5 flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5"
                >
                    <input
                        v-model="newSectionTitle"
                        type="text"
                        placeholder="Tambah bagian baru, misal: Area Kasir & Transaksi..."
                        class="flex-1 h-9 text-xs rounded-lg border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                    />
                    <button
                        type="submit"
                        :disabled="!newSectionTitle.trim() || addingSection"
                        class="h-9 px-4 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-40 transition-colors cursor-pointer shrink-0"
                    >
                        + Tambah Bagian
                    </button>
                </form>

                <!-- Empty Sections State -->
                <div
                    v-if="activeTemplate && !activeTemplate.sections.length"
                    class="bg-white rounded-lg border border-gray-200 p-8 text-center space-y-1"
                >
                    <div class="text-sm font-medium text-gray-900">Belum ada bagian di template ini</div>
                    <p class="text-xs text-gray-500">
                        Ketik nama bagian di kolom atas lalu klik <strong>+ Tambah Bagian</strong>.
                    </p>
                </div>

                <!-- Section Cards -->
                <div v-else-if="activeTemplate" class="space-y-3">
                    <div
                        v-for="(sec, sIdx) in activeTemplate.sections"
                        :key="sec.id"
                        class="bg-white rounded-lg border border-gray-200 overflow-hidden"
                    >
                        <!-- Section Header -->
                        <div class="px-4 py-2.5 bg-slate-50 border-b border-gray-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                            <div class="flex items-center gap-2 flex-1 min-w-0">
                                <span class="inline-flex items-center justify-center w-6 h-6 rounded bg-blue-600 text-white text-[11px] font-semibold shrink-0">
                                    {{ sec.letter }}
                                </span>

                                <template v-if="editingSectionId === sec.id">
                                    <input
                                        v-model="editingSectionTitle"
                                        type="text"
                                        class="flex-1 h-8 text-xs rounded border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                                        @keyup.enter="saveEditSection(sec)"
                                        @keyup.escape="cancelEditSection"
                                    />
                                    <button
                                        type="button"
                                        @click="saveEditSection(sec)"
                                        class="px-2.5 py-1 text-xs font-medium rounded bg-blue-600 text-white hover:bg-blue-700 cursor-pointer"
                                    >
                                        Simpan
                                    </button>
                                    <button
                                        type="button"
                                        @click="cancelEditSection"
                                        class="px-2 py-1 text-xs text-gray-600 hover:text-gray-900 cursor-pointer"
                                    >
                                        Batal
                                    </button>
                                </template>

                                <template v-else>
                                    <h2 class="text-xs font-semibold text-gray-900 truncate">
                                        {{ sec.title }}
                                    </h2>
                                    <span class="text-[11px] text-gray-500 tabular-nums shrink-0">
                                        ({{ sec.items.length }} item)
                                    </span>
                                </template>
                            </div>

                            <div v-if="editingSectionId !== sec.id" class="flex items-center gap-1.5 shrink-0 text-xs">
                                <button
                                    type="button"
                                    :disabled="sIdx === 0"
                                    @click="moveSection(sec, 'up')"
                                    title="Pindah ke atas"
                                    class="px-2 py-1 rounded border border-gray-300 bg-white text-gray-600 hover:bg-gray-100 disabled:opacity-30 cursor-pointer"
                                >
                                    ↑
                                </button>
                                <button
                                    type="button"
                                    :disabled="sIdx === activeTemplate.sections.length - 1"
                                    @click="moveSection(sec, 'down')"
                                    title="Pindah ke bawah"
                                    class="px-2 py-1 rounded border border-gray-300 bg-white text-gray-600 hover:bg-gray-100 disabled:opacity-30 cursor-pointer"
                                >
                                    ↓
                                </button>
                                <button
                                    type="button"
                                    @click="startEditSection(sec)"
                                    class="px-2.5 py-1 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-100 cursor-pointer"
                                >
                                    Edit
                                </button>
                                <button
                                    type="button"
                                    @click="askDeleteSection(sec)"
                                    class="px-2.5 py-1 rounded border border-gray-300 bg-white text-red-600 hover:bg-red-50 cursor-pointer"
                                >
                                    Hapus
                                </button>
                            </div>
                        </div>

                        <!-- Section Items List -->
                        <div class="divide-y divide-gray-100">
                            <div
                                v-if="!sec.items.length"
                                class="px-4 py-4 text-xs text-gray-400 italic"
                            >
                                Belum ada item. Ketik pertanyaan di kolom bawah lalu tekan Enter.
                            </div>

                            <div
                                v-for="(item, iIdx) in sec.items"
                                :key="item.id"
                                class="px-4 py-2.5 flex items-center justify-between gap-3 text-xs hover:bg-gray-50/70 transition-colors"
                            >
                                <div class="flex items-start gap-2.5 flex-1 min-w-0">
                                    <span class="w-6 text-right text-gray-400 tabular-nums shrink-0 pt-0.5">
                                        {{ (sectionStartNumbers[sec.id] || 1) + iIdx }}.
                                    </span>

                                    <template v-if="editingItemId === item.id">
                                        <div class="flex items-center gap-2 flex-1">
                                            <input
                                                v-model="editingItemLabel"
                                                type="text"
                                                class="flex-1 h-8 text-xs rounded border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                                                @keyup.enter="saveEditItem(item)"
                                                @keyup.escape="cancelEditItem"
                                            />
                                            <button
                                                type="button"
                                                @click="saveEditItem(item)"
                                                class="px-2.5 py-1 text-xs font-medium rounded bg-blue-600 text-white hover:bg-blue-700 cursor-pointer"
                                            >
                                                Simpan
                                            </button>
                                            <button
                                                type="button"
                                                @click="cancelEditItem"
                                                class="px-2 py-1 text-xs text-gray-600 hover:text-gray-900 cursor-pointer"
                                            >
                                                Batal
                                            </button>
                                        </div>
                                    </template>

                                    <span v-else class="text-gray-800 leading-relaxed pt-0.5">
                                        {{ item.label }}
                                    </span>
                                </div>

                                <div v-if="editingItemId !== item.id" class="flex items-center gap-2 shrink-0 text-[11px]">
                                    <button
                                        type="button"
                                        :disabled="iIdx === 0"
                                        @click="moveItem(item, 'up')"
                                        title="Naikkan"
                                        class="text-gray-400 hover:text-gray-900 disabled:opacity-25 cursor-pointer"
                                    >
                                        ↑
                                    </button>
                                    <button
                                        type="button"
                                        :disabled="iIdx === sec.items.length - 1"
                                        @click="moveItem(item, 'down')"
                                        title="Turunkan"
                                        class="text-gray-400 hover:text-gray-900 disabled:opacity-25 cursor-pointer"
                                    >
                                        ↓
                                    </button>
                                    <button
                                        type="button"
                                        @click="startEditItem(item)"
                                        class="text-gray-600 hover:text-gray-950 underline underline-offset-2 cursor-pointer"
                                    >
                                        Edit
                                    </button>
                                    <span class="text-gray-300">|</span>
                                    <button
                                        type="button"
                                        @click="askDeleteItem(item)"
                                        class="text-red-600 hover:text-red-800 underline underline-offset-2 cursor-pointer"
                                    >
                                        Hapus
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Quick Add Item Footer -->
                        <form
                            @submit.prevent="addItem(sec)"
                            class="px-4 py-2.5 bg-gray-50/60 border-t border-gray-200 flex items-center gap-2"
                        >
                            <input
                                v-model="newItemTexts[sec.id]"
                                type="text"
                                placeholder="Tulis butir pemeriksaan baru lalu tekan Enter..."
                                class="flex-1 h-8 text-xs rounded border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                            />
                            <button
                                type="submit"
                                :disabled="!String(newItemTexts[sec.id] || '').trim() || addingItemSectionId === sec.id"
                                class="h-8 px-3 text-xs font-medium rounded border border-blue-600 bg-white text-blue-600 hover:bg-blue-600 hover:text-white disabled:opacity-40 transition-colors cursor-pointer shrink-0"
                            >
                                + Item
                            </button>
                        </form>
                    </div>
                </div>
            </template>
        </div>

        <!-- Create / Edit Template Modal -->
        <div
            v-if="templateModalOpen"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs"
        >
            <div class="bg-white rounded-lg border border-gray-200 shadow-xl w-full max-w-md overflow-hidden">
                <div class="px-5 py-3.5 border-b border-gray-200 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-gray-900">
                        {{ editingTemplateId ? 'Edit Template Ceklis' : 'Buat Template Ceklis Baru' }}
                    </h2>
                    <button
                        type="button"
                        @click="templateModalOpen = false"
                        class="text-gray-400 hover:text-gray-700 p-1 cursor-pointer"
                    >
                        ✕
                    </button>
                </div>

                <form @submit.prevent="submitTemplate" class="p-5 space-y-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Nama Template <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="templateForm.name"
                            type="text"
                            required
                            placeholder="Contoh: Toko Retail, Gudang & Logistik, Head Office..."
                            class="w-full h-9 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        />
                        <p v-if="templateForm.errors.name" class="text-[11px] text-red-600 mt-1">
                            {{ templateForm.errors.name }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Tipe Unit Terkait <span class="font-normal text-gray-400">(Opsional)</span>
                        </label>
                        <select
                            v-model="templateForm.store_type_code"
                            class="w-full h-9 text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        >
                            <option value="">Umum (semua tipe unit)</option>
                            <option v-for="st in storeTypes" :key="st.value" :value="st.value">
                                {{ st.label }}
                            </option>
                        </select>
                        <p class="text-[11px] text-gray-500 mt-1">
                            Jika dipilih, template otomatis disarankan saat auditor memilih unit bertipe ini.
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">
                            Deskripsi Singkat <span class="font-normal text-gray-400">(Opsional)</span>
                        </label>
                        <textarea
                            v-model="templateForm.description"
                            rows="2"
                            placeholder="Cakupan pemeriksaan pada template ini..."
                            class="w-full text-xs rounded-lg border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        ></textarea>
                    </div>

                    <div class="pt-3 border-t border-gray-200 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="templateModalOpen = false"
                            class="px-3.5 py-2 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="templateForm.processing"
                            class="px-4 py-2 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50 cursor-pointer"
                        >
                            {{ templateForm.processing ? 'Menyimpan...' : 'Simpan Template' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <ConfirmModal
            :show="confirmModal.show"
            :title="confirmModal.title"
            :message="confirmModal.message"
            confirm-text="Ya, Hapus"
            type="danger"
            @confirm="handleConfirm"
            @close="confirmModal.show = false"
        />
    </AppLayout>
</template>
