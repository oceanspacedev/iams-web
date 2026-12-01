<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';

const props = defineProps({
    businessEntities: {
        type: Array,
        default: () => [],
    },
    storeTypes: {
        type: Array,
        default: () => [],
    },
    routePrefix: {
        type: String,
        default: 'admin.',
    },
});

const activeTab = ref('entities'); // 'entities' | 'types'
const searchQuery = ref('');

const filteredEntities = computed(() => {
    const q = searchQuery.value.toLowerCase().trim();
    if (!q) return props.businessEntities;
    return props.businessEntities.filter((e) => e.name.toLowerCase().includes(q));
});

const filteredTypes = computed(() => {
    const q = searchQuery.value.toLowerCase().trim();
    if (!q) return props.storeTypes;
    return props.storeTypes.filter(
        (t) => t.name.toLowerCase().includes(q) || t.code.toLowerCase().includes(q)
    );
});

// Create / Edit Modal state
const modalOpen = ref(false);
const modalKind = ref('entity'); // 'entity' | 'type'
const editingItem = ref(null);

const form = useForm({
    name: '',
    is_active: true,
});

const openCreateModal = (kind) => {
    modalKind.value = kind;
    editingItem.value = null;
    form.reset();
    form.clearErrors();
    form.is_active = true;
    modalOpen.value = true;
};

const openEditModal = (kind, item) => {
    modalKind.value = kind;
    editingItem.value = item;
    form.clearErrors();
    form.name = item.name;
    form.is_active = Boolean(item.is_active);
    modalOpen.value = true;
};

const closeModal = () => {
    modalOpen.value = false;
    editingItem.value = null;
    form.reset();
    form.clearErrors();
};

const submitForm = () => {
    const isEntity = modalKind.value === 'entity';
    const resource = isEntity ? 'business-entities' : 'store-types';

    if (editingItem.value) {
        form.put(route(`${props.routePrefix}store-masters.${resource}.update`, editingItem.value.id), {
            preserveScroll: true,
            onSuccess: () => closeModal(),
        });
    } else {
        form.post(route(`${props.routePrefix}store-masters.${resource}.store`), {
            preserveScroll: true,
            onSuccess: () => closeModal(),
        });
    }
};

const toggleActive = (kind, item) => {
    const resource = kind === 'entity' ? 'business-entities' : 'store-types';
    router.patch(
        route(`${props.routePrefix}store-masters.${resource}.toggle-active`, item.id),
        {},
        { preserveScroll: true }
    );
};

// Confirm Delete Modal
const confirmModal = ref({
    show: false,
    title: '',
    message: '',
    confirmText: '',
    type: 'danger',
    action: null,
});

const askDelete = (kind, item) => {
    const isEntity = kind === 'entity';
    const resource = isEntity ? 'business-entities' : 'store-types';
    const label = isEntity ? 'Badan Usaha' : 'Tipe Unit';

    confirmModal.value = {
        show: true,
        title: `Hapus ${label}`,
        message: `Apakah Anda yakin ingin menghapus ${label.toLowerCase()} "${item.name}"?`,
        confirmText: `Ya, Hapus ${label}`,
        type: 'danger',
        action: () =>
            router.delete(route(`${props.routePrefix}store-masters.${resource}.destroy`, item.id), {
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
    <AppLayout title="Master Badan Usaha & Tipe Unit">
        <Head title="Master Badan Usaha & Tipe Unit" />

        <!-- Header -->
        <div class="mb-4 sm:mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">
                    Master Badan Usaha & Tipe Unit
                </h1>
                <p class="text-xs text-gray-500 mt-1">
                    Kelola daftar pilihan Badan Usaha dan Tipe Unit yang digunakan pada data Toko & Gudang
                </p>
            </div>

            <button
                type="button"
                @click="openCreateModal(activeTab === 'entities' ? 'entity' : 'type')"
                class="inline-flex items-center justify-center w-full sm:w-auto px-3.5 py-2 text-xs font-medium rounded bg-blue-600 text-white hover:bg-blue-700 transition-colors shadow-xs cursor-pointer shrink-0"
            >
                {{ activeTab === 'entities' ? '+ Tambah Badan Usaha' : '+ Tambah Tipe Unit' }}
            </button>
        </div>

        <!-- Tabs & Search Bar -->
        <div class="bg-white rounded-lg border border-gray-200 shadow-2xs p-3 sm:p-3.5 mb-4 sm:mb-5 text-xs">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex sm:inline-flex w-full sm:w-auto rounded-md border border-gray-200 bg-gray-50 p-0.5">
                    <button
                        type="button"
                        @click="activeTab = 'entities'; searchQuery = ''"
                        class="flex-1 sm:flex-initial px-3.5 py-1.5 rounded text-xs font-medium transition-colors cursor-pointer text-center"
                        :class="activeTab === 'entities' ? 'bg-white text-gray-900 shadow-2xs border border-gray-200' : 'text-gray-600 hover:text-gray-900'"
                    >
                        Badan Usaha ({{ businessEntities.length }})
                    </button>
                    <button
                        type="button"
                        @click="activeTab = 'types'; searchQuery = ''"
                        class="flex-1 sm:flex-initial px-3.5 py-1.5 rounded text-xs font-medium transition-colors cursor-pointer text-center"
                        :class="activeTab === 'types' ? 'bg-white text-gray-900 shadow-2xs border border-gray-200' : 'text-gray-600 hover:text-gray-900'"
                    >
                        Tipe Unit ({{ storeTypes.length }})
                    </button>
                </div>

                <div class="w-full sm:w-72">
                    <input
                        v-model="searchQuery"
                        type="text"
                        :placeholder="activeTab === 'entities' ? 'Cari badan usaha...' : 'Cari tipe unit...'"
                        class="w-full py-1.5 px-3 text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 bg-white"
                    />
                </div>
            </div>
        </div>

        <!-- TAB 1: BADAN USAHA -->
        <div v-if="activeTab === 'entities'" class="bg-white rounded-lg border border-gray-200 shadow-2xs overflow-hidden">
            <!-- Mobile Card View -->
            <div class="block md:hidden divide-y divide-gray-200">
                <div v-if="filteredEntities.length === 0" class="p-8 text-center text-gray-500 text-xs">
                    Belum ada data badan usaha ditemukan.
                </div>
                <div
                    v-for="item in filteredEntities"
                    :key="'m-ent-' + item.id"
                    class="p-4 space-y-2.5 text-xs"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="font-medium text-gray-900 break-words">{{ item.name }}</div>
                        <span
                            class="inline-block px-2 py-0.5 rounded text-xs font-medium border shrink-0"
                            :class="item.is_active ? 'text-emerald-700 bg-emerald-50 border-emerald-200' : 'text-gray-500 bg-gray-50 border-gray-200'"
                        >
                            {{ item.is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between pt-2 border-t border-gray-100">
                        <span class="text-gray-600 tabular-nums">{{ item.stores_count }} unit</span>
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="openEditModal('entity', item)"
                                class="px-2.5 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium text-xs cursor-pointer"
                            >
                                Edit
                            </button>
                            <button
                                type="button"
                                @click="toggleActive('entity', item)"
                                class="px-2.5 py-1 rounded bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 font-medium text-xs cursor-pointer"
                            >
                                {{ item.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                            </button>
                            <button
                                type="button"
                                @click="askDelete('entity', item)"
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
                    <thead class="bg-slate-50 text-slate-700 uppercase text-xs font-semibold tracking-wider border-b border-gray-200">
                        <tr>
                            <th class="px-4 py-3 w-12 text-center">No</th>
                            <th class="px-4 py-3">Nama Badan Usaha</th>
                            <th class="px-4 py-3 whitespace-nowrap text-center w-36">Digunakan Unit</th>
                            <th class="px-4 py-3 whitespace-nowrap text-center w-28">Status</th>
                            <th class="px-4 py-3 whitespace-nowrap text-right w-44">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        <tr v-if="filteredEntities.length === 0">
                            <td colspan="5" class="px-4 py-10 text-center text-gray-500">
                                Belum ada data badan usaha ditemukan.
                            </td>
                        </tr>
                        <tr
                            v-for="(item, idx) in filteredEntities"
                            :key="item.id"
                            class="hover:bg-slate-50/70 transition-colors"
                        >
                            <td class="px-4 py-3 text-center text-gray-500 tabular-nums">{{ idx + 1 }}</td>
                            <td class="px-4 py-3 font-medium text-gray-900">{{ item.name }}</td>
                            <td class="px-4 py-3 text-center">
                                <span class="inline-block px-2 py-0.5 rounded text-xs font-medium bg-slate-100 text-slate-700 border border-slate-200 tabular-nums">
                                    {{ item.stores_count }} unit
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
                                        @click="openEditModal('entity', item)"
                                        class="text-slate-600 hover:text-slate-900 font-medium hover:underline cursor-pointer"
                                    >
                                        Edit
                                    </button>
                                    <span class="text-slate-300">|</span>
                                    <button
                                        type="button"
                                        @click="toggleActive('entity', item)"
                                        class="text-blue-600 hover:text-blue-800 font-medium hover:underline cursor-pointer"
                                    >
                                        {{ item.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                    <span class="text-slate-300">|</span>
                                    <button
                                        type="button"
                                        @click="askDelete('entity', item)"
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

        <!-- TAB 2: TIPE UNIT -->
        <div v-else class="bg-white rounded-lg border border-gray-200 shadow-2xs overflow-hidden">
            <!-- Mobile Card View -->
            <div class="block md:hidden divide-y divide-gray-200">
                <div v-if="filteredTypes.length === 0" class="p-8 text-center text-gray-500 text-xs">
                    Belum ada data tipe unit ditemukan.
                </div>
                <div
                    v-for="item in filteredTypes"
                    :key="'m-type-' + item.id"
                    class="p-4 space-y-2.5 text-xs"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-medium text-gray-900">{{ item.name }}</div>
                            <div class="text-gray-500 mt-0.5">{{ item.code }}</div>
                        </div>
                        <span
                            class="inline-block px-2 py-0.5 rounded text-xs font-medium border shrink-0"
                            :class="item.is_active ? 'text-emerald-700 bg-emerald-50 border-emerald-200' : 'text-gray-500 bg-gray-50 border-gray-200'"
                        >
                            {{ item.is_active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between pt-2 border-t border-gray-100">
                        <span class="text-gray-600 tabular-nums">{{ item.stores_count }} unit</span>
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="openEditModal('type', item)"
                                class="px-2.5 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium text-xs cursor-pointer"
                            >
                                Edit
                            </button>
                            <button
                                type="button"
                                @click="toggleActive('type', item)"
                                class="px-2.5 py-1 rounded bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 font-medium text-xs cursor-pointer"
                            >
                                {{ item.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                            </button>
                            <button
                                type="button"
                                @click="askDelete('type', item)"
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
                    <thead class="bg-slate-50 text-slate-700 uppercase text-xs font-semibold tracking-wider border-b border-gray-200">
                        <tr>
                            <th class="px-4 py-3 w-12 text-center">No</th>
                            <th class="px-4 py-3">Nama Tipe Unit</th>
                            <th class="px-4 py-3 whitespace-nowrap w-40">Kode Sistem</th>
                            <th class="px-4 py-3 whitespace-nowrap text-center w-36">Digunakan Unit</th>
                            <th class="px-4 py-3 whitespace-nowrap text-center w-28">Status</th>
                            <th class="px-4 py-3 whitespace-nowrap text-right w-44">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        <tr v-if="filteredTypes.length === 0">
                            <td colspan="6" class="px-4 py-10 text-center text-gray-500">
                                Belum ada data tipe unit ditemukan.
                            </td>
                        </tr>
                        <tr
                            v-for="(item, idx) in filteredTypes"
                            :key="item.id"
                            class="hover:bg-slate-50/70 transition-colors"
                        >
                            <td class="px-4 py-3 text-center text-gray-500 tabular-nums">{{ idx + 1 }}</td>
                            <td class="px-4 py-3 font-medium text-gray-900">{{ item.name }}</td>
                            <td class="px-4 py-3 text-xs text-gray-600">{{ item.code }}</td>
                            <td class="px-4 py-3 text-center">
                                <span class="inline-block px-2 py-0.5 rounded text-xs font-medium bg-slate-100 text-slate-700 border border-slate-200 tabular-nums">
                                    {{ item.stores_count }} unit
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
                                        @click="openEditModal('type', item)"
                                        class="text-slate-600 hover:text-slate-900 font-medium hover:underline cursor-pointer"
                                    >
                                        Edit
                                    </button>
                                    <span class="text-slate-300">|</span>
                                    <button
                                        type="button"
                                        @click="toggleActive('type', item)"
                                        class="text-blue-600 hover:text-blue-800 font-medium hover:underline cursor-pointer"
                                    >
                                        {{ item.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                    <span class="text-slate-300">|</span>
                                    <button
                                        type="button"
                                        @click="askDelete('type', item)"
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
                        {{ editingItem ? 'Edit' : 'Tambah' }}
                        {{ modalKind === 'entity' ? 'Badan Usaha' : 'Tipe Unit' }}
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
                            {{ modalKind === 'entity' ? 'Nama Badan Usaha' : 'Nama Tipe Unit' }}
                            <span class="text-red-500">*</span>
                        </label>
                        <input
                            v-model="form.name"
                            type="text"
                            required
                            autofocus
                            :placeholder="modalKind === 'entity' ? 'Contoh: PT. SUMBER RITEL UTAMA' : 'Contoh: GUDANG SALLES'"
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        />
                        <div v-if="form.errors.name" class="text-red-600 text-xs mt-1">{{ form.errors.name }}</div>
                    </div>

                    <div class="flex items-center gap-2">
                        <input
                            id="master-is-active"
                            v-model="form.is_active"
                            type="checkbox"
                            class="rounded border-gray-300 text-blue-600 focus:ring-blue-500 cursor-pointer"
                        />
                        <label for="master-is-active" class="text-gray-700 cursor-pointer">
                            Aktif (tampil di pilihan form Toko & Gudang)
                        </label>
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
