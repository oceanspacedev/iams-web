<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';

const props = defineProps({
    categories: {
        type: Array,
        default: () => [],
    },
    auditTypes: {
        type: Array,
        default: () => [],
    },
    findingTopics: {
        type: Array,
        default: () => [],
    },
    initialTab: {
        type: String,
        default: 'types',
    },
    initialCategoryId: {
        type: [String, Number],
        default: 'all',
    },
});

const activeTab = ref(props.initialTab === 'topics' ? 'topics' : 'types');
const hasInitialCategory = props.initialCategoryId !== 'all' &&
    props.categories.some((c) => Number(c.id) === Number(props.initialCategoryId));
const selectedCategoryFilter = ref(hasInitialCategory ? Number(props.initialCategoryId) : 'all');
const searchQuery = ref('');

const isTopicsTab = computed(() => activeTab.value === 'topics');
const resourceName = computed(() => (isTopicsTab.value ? 'finding-topics' : 'audit-types'));
const itemLabel = computed(() => (isTopicsTab.value ? 'Kelompok / Item Temuan' : 'Jenis Audit'));
const usageSuffix = computed(() => (isTopicsTab.value ? 'temuan' : 'audit'));

const filteredItems = computed(() => {
    const source = isTopicsTab.value ? props.findingTopics : props.auditTypes;
    const catFilter = selectedCategoryFilter.value;
    const q = searchQuery.value.toLowerCase().trim();

    return source.filter((item) => {
        if (catFilter !== 'all' && Number(item.audit_category_id) !== Number(catFilter)) {
            return false;
        }
        if (q) {
            return (
                item.name.toLowerCase().includes(q) ||
                item.category_name.toLowerCase().includes(q)
            );
        }
        return true;
    });
});

// Track sibling bounds per category for ↑ / ↓ buttons on topics tab
const topicBoundsByCategory = computed(() => {
    const map = {};
    for (const topic of props.findingTopics) {
        const cid = topic.audit_category_id;
        if (!map[cid]) {
            map[cid] = { firstId: topic.id, lastId: topic.id };
        } else {
            map[cid].lastId = topic.id;
        }
    }
    return map;
});

const isFirstInCategory = (item) => topicBoundsByCategory.value[item.audit_category_id]?.firstId === item.id;
const isLastInCategory = (item) => topicBoundsByCategory.value[item.audit_category_id]?.lastId === item.id;

// Create / Edit Modal state
const modalOpen = ref(false);
const editingItem = ref(null);
const keepOpenAfterSave = ref(false);

const form = useForm({
    audit_category_id: '',
    name: '',
    is_active: true,
});

const defaultCategoryId = () => {
    if (selectedCategoryFilter.value !== 'all') {
        return Number(selectedCategoryFilter.value);
    }
    return props.categories.length > 0 ? props.categories[0].id : '';
};

const openCreateModal = () => {
    editingItem.value = null;
    form.reset();
    form.clearErrors();
    form.audit_category_id = defaultCategoryId();
    form.is_active = true;
    keepOpenAfterSave.value = false;
    modalOpen.value = true;
};

const openEditModal = (item) => {
    editingItem.value = item;
    form.clearErrors();
    form.audit_category_id = item.audit_category_id;
    form.name = item.name;
    form.is_active = Boolean(item.is_active);
    keepOpenAfterSave.value = false;
    modalOpen.value = true;
};

const closeModal = () => {
    modalOpen.value = false;
    editingItem.value = null;
    keepOpenAfterSave.value = false;
    form.reset();
    form.clearErrors();
};

const submitForm = () => {
    if (editingItem.value) {
        form.put(route(`admin.audit-masters.${resourceName.value}.update`, editingItem.value.id), {
            preserveScroll: true,
            onSuccess: () => closeModal(),
        });
    } else {
        const currentCategory = form.audit_category_id;
        const shouldKeepOpen = keepOpenAfterSave.value;

        form.post(route(`admin.audit-masters.${resourceName.value}.store`), {
            preserveScroll: true,
            onSuccess: () => {
                if (shouldKeepOpen) {
                    form.clearErrors();
                    form.name = '';
                    form.audit_category_id = currentCategory;
                    form.is_active = true;
                } else {
                    closeModal();
                }
            },
        });
    }
};

const toggleActive = (item) => {
    router.patch(
        route(`admin.audit-masters.${resourceName.value}.toggle-active`, item.id),
        {},
        { preserveScroll: true }
    );
};

const moveTopic = (item, direction) => {
    router.patch(
        route('admin.audit-masters.finding-topics.move', item.id),
        { direction },
        { preserveScroll: true }
    );
};

const confirmModal = ref({
    show: false,
    title: '',
    message: '',
    confirmText: '',
    type: 'danger',
    action: null,
});

const askDelete = (item) => {
    confirmModal.value = {
        show: true,
        title: `Hapus ${itemLabel.value}`,
        message: `Apakah Anda yakin ingin menghapus "${item.name}" dari divisi "${item.category_name}"?`,
        confirmText: `Ya, Hapus`,
        type: 'danger',
        action: () =>
            router.delete(route(`admin.audit-masters.${resourceName.value}.destroy`, item.id), {
                preserveScroll: true,
            }),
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
    <AppLayout title="Master Jenis Audit & Item Temuan">
        <Head title="Master Jenis Audit & Item Temuan — Admin" />

        <!-- Header -->
        <div class="mb-4 sm:mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">
                    Master Jenis Audit &amp; Kelompok Temuan
                </h1>
                <p class="text-xs text-gray-500 mt-1">
                    Kelola pilihan Jenis Audit dan Daftar Kelompok Temuan per Divisi yang tampil di dropdown form Audit &amp; Finding serta rekap Excel
                </p>
            </div>

            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 shrink-0">
                <Link
                    :href="route('admin.audit-categories.index')"
                    class="inline-flex items-center justify-center px-3 py-2 text-xs font-medium rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 transition-colors shadow-2xs"
                >
                    Kelola Divisi / Kategori
                </Link>
                <button
                    type="button"
                    @click="openCreateModal"
                    class="inline-flex items-center justify-center px-3.5 py-2 text-xs font-medium rounded bg-blue-600 text-white hover:bg-blue-700 transition-colors shadow-xs cursor-pointer"
                >
                    {{ isTopicsTab ? '+ Tambah Item Temuan' : '+ Tambah Jenis Audit' }}
                </button>
            </div>
        </div>

        <!-- Tabs & Filters -->
        <div class="bg-white rounded-lg border border-gray-200 shadow-2xs p-3 sm:p-3.5 mb-4 sm:mb-5 text-xs">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div class="flex sm:inline-flex w-full sm:w-auto rounded-md border border-gray-200 bg-gray-50 p-0.5">
                    <button
                        type="button"
                        @click="activeTab = 'types'; searchQuery = ''"
                        class="flex-1 sm:flex-initial px-3.5 py-1.5 rounded text-xs font-medium transition-colors cursor-pointer text-center"
                        :class="activeTab === 'types' ? 'bg-white text-gray-900 shadow-2xs border border-gray-200' : 'text-gray-600 hover:text-gray-900'"
                    >
                        Jenis Audit ({{ auditTypes.length }})
                    </button>
                    <button
                        type="button"
                        @click="activeTab = 'topics'; searchQuery = ''"
                        class="flex-1 sm:flex-initial px-3.5 py-1.5 rounded text-xs font-medium transition-colors cursor-pointer text-center"
                        :class="activeTab === 'topics' ? 'bg-white text-gray-900 shadow-2xs border border-gray-200' : 'text-gray-600 hover:text-gray-900'"
                    >
                        Kelompok / Item Temuan ({{ findingTopics.length }})
                    </button>
                </div>

                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
                    <select
                        v-model="selectedCategoryFilter"
                        class="py-1.5 px-3 text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 bg-white sm:min-w-[210px]"
                    >
                        <option value="all">Semua Divisi / Kategori</option>
                        <option v-for="cat in categories" :key="cat.id" :value="cat.id">
                            {{ cat.name }}
                        </option>
                    </select>

                    <input
                        v-model="searchQuery"
                        type="text"
                        :placeholder="isTopicsTab ? 'Cari item temuan atau divisi...' : 'Cari jenis audit atau divisi...'"
                        class="w-full sm:w-64 py-1.5 px-3 text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 bg-white"
                    />
                </div>
            </div>
        </div>

        <!-- Data Container -->
        <div class="bg-white rounded-lg border border-gray-200 shadow-2xs overflow-hidden">
            <!-- Mobile Card View -->
            <div class="block md:hidden divide-y divide-gray-200">
                <div v-if="filteredItems.length === 0" class="p-8 text-center text-gray-500 text-xs">
                    Belum ada data {{ itemLabel.toLowerCase() }} untuk filter ini.
                </div>
                <div
                    v-for="item in filteredItems"
                    :key="'m-' + activeTab + '-' + item.id"
                    class="p-4 space-y-2.5 text-xs"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-medium text-gray-900 break-words">{{ item.name }}</div>
                            <div class="text-[11px] text-gray-500 mt-0.5">{{ item.category_name }}</div>
                        </div>
                        <span
                            class="inline-block px-2 py-0.5 rounded text-xs font-medium border shrink-0"
                            :class="item.is_active ? 'text-emerald-700 bg-emerald-50 border-emerald-200' : 'text-gray-500 bg-gray-50 border-gray-200'"
                        >
                            {{ item.is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-gray-100">
                        <span class="text-gray-600 tabular-nums">{{ item.usage_count }} {{ usageSuffix }}</span>

                        <div class="flex flex-wrap items-center gap-1.5">
                            <template v-if="isTopicsTab">
                                <button
                                    type="button"
                                    @click="moveTopic(item, 'up')"
                                    :disabled="isFirstInCategory(item)"
                                    class="px-2 py-1 rounded border border-gray-200 text-gray-600 hover:bg-gray-100 disabled:opacity-30 cursor-pointer"
                                    title="Geser naik"
                                >
                                    ↑
                                </button>
                                <button
                                    type="button"
                                    @click="moveTopic(item, 'down')"
                                    :disabled="isLastInCategory(item)"
                                    class="px-2 py-1 rounded border border-gray-200 text-gray-600 hover:bg-gray-100 disabled:opacity-30 cursor-pointer"
                                    title="Geser turun"
                                >
                                    ↓
                                </button>
                            </template>
                            <button
                                type="button"
                                @click="openEditModal(item)"
                                class="px-2.5 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium text-xs cursor-pointer"
                            >
                                Edit
                            </button>
                            <button
                                type="button"
                                @click="toggleActive(item)"
                                class="px-2.5 py-1 rounded bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 font-medium text-xs cursor-pointer"
                            >
                                {{ item.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                            </button>
                            <button
                                type="button"
                                @click="askDelete(item)"
                                class="px-2.5 py-1 rounded bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 font-medium text-xs cursor-pointer"
                            >
                                Hapus
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Desktop Table View -->
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-700 uppercase text-[11px] font-semibold tracking-wider border-b border-gray-200">
                        <tr>
                            <th class="px-4 py-3 whitespace-nowrap" :class="isTopicsTab ? 'w-24 text-center' : 'w-12 text-center'">
                                {{ isTopicsTab ? 'Urutan' : 'No' }}
                            </th>
                            <th class="px-4 py-3 whitespace-nowrap w-56">Divisi / Kategori Audit</th>
                            <th class="px-4 py-3">{{ isTopicsTab ? 'Nama Kelompok / Item Temuan' : 'Nama Jenis Audit' }}</th>
                            <th class="px-4 py-3 whitespace-nowrap text-center w-36">
                                {{ isTopicsTab ? 'Dipakai Temuan' : 'Dipakai Audit' }}
                            </th>
                            <th class="px-4 py-3 whitespace-nowrap text-center w-28">Status</th>
                            <th class="px-4 py-3 whitespace-nowrap text-right w-48">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        <tr v-if="filteredItems.length === 0">
                            <td colspan="6" class="px-4 py-10 text-center text-gray-500">
                                Belum ada data {{ itemLabel.toLowerCase() }} untuk filter ini.
                                <button
                                    type="button"
                                    @click="openCreateModal"
                                    class="ml-1 text-blue-600 hover:underline font-medium cursor-pointer"
                                >
                                    Tambah sekarang
                                </button>
                            </td>
                        </tr>
                        <tr
                            v-for="(item, idx) in filteredItems"
                            :key="'d-' + activeTab + '-' + item.id"
                            class="hover:bg-slate-50/70 transition-colors"
                        >
                            <td class="px-4 py-3 text-center text-gray-500 tabular-nums">
                                <div v-if="isTopicsTab" class="inline-flex items-center gap-1">
                                    <span class="w-5 text-right mr-1">{{ item.sort_order }}</span>
                                    <button
                                        type="button"
                                        @click="moveTopic(item, 'up')"
                                        :disabled="isFirstInCategory(item)"
                                        class="px-1.5 py-0.5 rounded border border-gray-200 text-gray-600 hover:bg-gray-100 disabled:opacity-30 cursor-pointer"
                                        title="Geser naik"
                                    >
                                        ↑
                                    </button>
                                    <button
                                        type="button"
                                        @click="moveTopic(item, 'down')"
                                        :disabled="isLastInCategory(item)"
                                        class="px-1.5 py-0.5 rounded border border-gray-200 text-gray-600 hover:bg-gray-100 disabled:opacity-30 cursor-pointer"
                                        title="Geser turun"
                                    >
                                        ↓
                                    </button>
                                </div>
                                <span v-else>{{ idx + 1 }}</span>
                            </td>
                            <td class="px-4 py-3 text-gray-700 font-medium">{{ item.category_name }}</td>
                            <td class="px-4 py-3 font-medium text-gray-900">{{ item.name }}</td>
                            <td class="px-4 py-3 text-center">
                                <span class="inline-block px-2 py-0.5 rounded text-xs font-medium bg-slate-100 text-slate-700 border border-slate-200 tabular-nums">
                                    {{ item.usage_count }} {{ usageSuffix }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span
                                    class="inline-block px-2 py-0.5 rounded text-xs font-medium border"
                                    :class="item.is_active ? 'text-emerald-700 bg-emerald-50 border-emerald-200' : 'text-gray-500 bg-gray-50 border-gray-200'"
                                >
                                    {{ item.is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-2">
                                    <button
                                        type="button"
                                        @click="openEditModal(item)"
                                        class="text-slate-600 hover:text-slate-900 font-medium hover:underline cursor-pointer"
                                    >
                                        Edit
                                    </button>
                                    <span class="text-slate-300">|</span>
                                    <button
                                        type="button"
                                        @click="toggleActive(item)"
                                        class="text-blue-600 hover:text-blue-800 font-medium hover:underline cursor-pointer"
                                    >
                                        {{ item.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                    <span class="text-slate-300">|</span>
                                    <button
                                        type="button"
                                        @click="askDelete(item)"
                                        class="text-red-600 hover:text-red-800 font-medium hover:underline cursor-pointer"
                                    >
                                        Hapus
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- CREATE / EDIT MODAL -->
        <div
            v-if="modalOpen"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs"
        >
            <div class="bg-white rounded-lg max-w-md w-full p-6 shadow-xl border border-gray-200 text-xs">
                <div class="flex items-center justify-between pb-3 mb-4 border-b border-gray-200">
                    <h3 class="text-sm font-semibold text-gray-900">
                        {{ editingItem ? 'Edit' : 'Tambah' }} {{ itemLabel }}
                    </h3>
                    <button
                        type="button"
                        @click="closeModal"
                        class="text-gray-400 hover:text-gray-600 text-base font-bold cursor-pointer"
                    >
                        ✕
                    </button>
                </div>

                <form @submit.prevent="submitForm" class="space-y-4">
                    <div>
                        <label class="block font-medium text-gray-700 mb-1">
                            Divisi / Kategori Audit <span class="text-red-500">*</span>
                        </label>
                        <select
                            v-model="form.audit_category_id"
                            required
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        >
                            <option value="" disabled>-- Pilih Kategori Audit --</option>
                            <option v-for="cat in categories" :key="cat.id" :value="cat.id">
                                {{ cat.name }}{{ !cat.is_active ? ' (Nonaktif)' : '' }}
                            </option>
                        </select>
                        <div v-if="form.errors.audit_category_id" class="text-red-600 text-xs mt-1">{{ form.errors.audit_category_id }}</div>
                    </div>

                    <div>
                        <label class="block font-medium text-gray-700 mb-1">
                            Nama {{ itemLabel }} <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="form.name"
                            type="text"
                            required
                            autofocus
                            :placeholder="isTopicsTab ? 'Contoh: Stock Opname, Transfer Order, KLERIKAL' : 'Contoh: Operational, Virtual : Full, Virtual : Qty'"
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        />
                        <div v-if="form.errors.name" class="text-red-600 text-xs mt-1">{{ form.errors.name }}</div>
                    </div>

                    <div class="space-y-2">
                        <div class="flex items-center gap-2">
                            <input
                                id="audit-master-is-active"
                                v-model="form.is_active"
                                type="checkbox"
                                class="rounded border-gray-300 text-blue-600 focus:ring-blue-500 cursor-pointer"
                            />
                            <label for="audit-master-is-active" class="text-gray-700 cursor-pointer">
                                Aktif (tampil di pilihan form {{ isTopicsTab ? 'Finding' : 'Audit' }})
                            </label>
                        </div>

                        <div v-if="!editingItem" class="flex items-center gap-2">
                            <input
                                id="audit-master-keep-open"
                                v-model="keepOpenAfterSave"
                                type="checkbox"
                                class="rounded border-gray-300 text-blue-600 focus:ring-blue-500 cursor-pointer"
                            />
                            <label for="audit-master-keep-open" class="text-gray-600 cursor-pointer">
                                Simpan &amp; lanjut tambah item lain
                            </label>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-gray-100">
                        <button
                            type="button"
                            @click="closeModal"
                            class="px-3.5 py-1.5 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 font-medium cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-4 py-1.5 rounded bg-blue-600 text-white hover:bg-blue-700 font-semibold disabled:opacity-50 cursor-pointer"
                        >
                            {{ form.processing ? 'Menyimpan...' : 'Simpan' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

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
