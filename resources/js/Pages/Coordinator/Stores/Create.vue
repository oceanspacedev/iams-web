<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import MultiSelectDropdown from '@/Components/MultiSelectDropdown.vue';
import { BUSINESS_ENTITIES, STORE_TYPES } from '@/Utils/businessEntities';

const props = defineProps({
    businessEntities: {
        type: Array,
        default: () => [],
    },
    storeTypes: {
        type: Array,
        default: () => [],
    },
});

const entityOptions = computed(() =>
    props.businessEntities.length > 0 ? props.businessEntities : BUSINESS_ENTITIES
);

const typeOptions = computed(() =>
    props.storeTypes.length > 0 ? props.storeTypes : STORE_TYPES
);

const form = useForm({
    code: '',
    name: '',
    business_entity: [],
    type: typeOptions.value[0]?.value || 'toko',
    area: '',
    regional: '',
    address: '',
    status: 'active',
});

const submit = () => {
    form.post(route('coordinator.stores.store'));
};
</script>

<template>
    <AppLayout title="Tambah Toko / Gudang">
        <Head title="Tambah Toko / Gudang — Koordinator" />

        <div class="mb-6">
            <div class="flex items-center gap-2 text-xs text-gray-500 mb-1">
                <Link :href="route('coordinator.stores.index')" class="hover:text-blue-600">Stores</Link>
                <span>/</span>
                <span class="text-gray-900 font-medium">Tambah Toko / Unit</span>
            </div>
            <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">Tambah Unit Toko / Gudang Baru</h1>
            <p class="text-xs text-gray-500 mt-1">Daftarkan data cabang ritel, gudang logistik, atau badan usaha pemeriksaan finance</p>
        </div>

        <div class="bg-white rounded-lg border border-gray-200 p-6 shadow-xs w-full text-xs">
            <form @submit.prevent="submit" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block font-medium text-gray-700 mb-1">Kode Unit / Toko <span class="text-red-500">*</span></label>
                        <input
                            v-model="form.code"
                            type="text"
                            maxlength="100"
                            required
                            placeholder="Contoh: STR-001 / #HPMMKS, GMMKS, GTMKS"
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 uppercase tabular-nums"
                        />
                        <div v-if="form.errors.code" class="text-red-600 text-[11px] mt-1">{{ form.errors.code }}</div>
                    </div>

                    <div>
                        <label class="block font-medium text-gray-700 mb-1">Nama Toko / Unit <span class="text-red-500">*</span></label>
                        <input
                            v-model="form.name"
                            type="text"
                            required
                            placeholder="Contoh: Toko Fatmawati"
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        />
                        <div v-if="form.errors.name" class="text-red-600 text-[11px] mt-1">{{ form.errors.name }}</div>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block font-medium text-gray-700 mb-1">Badan Usaha (Finance / PT / CV)</label>
                        <MultiSelectDropdown
                            v-model="form.business_entity"
                            :options="entityOptions"
                            placeholder="-- Pilih Badan Usaha --"
                        />
                        <div v-if="form.errors.business_entity" class="text-red-600 text-[11px] mt-1">{{ form.errors.business_entity }}</div>
                    </div>

                    <div>
                        <label class="block font-medium text-gray-700 mb-1">Tipe Unit <span class="text-red-500">*</span></label>
                        <select
                            v-model="form.type"
                            required
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        >
                            <option v-for="t in typeOptions" :key="t.value" :value="t.value">
                                {{ t.label }}
                            </option>
                        </select>
                        <div v-if="form.errors.type" class="text-red-600 text-[11px] mt-1">{{ form.errors.type }}</div>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block font-medium text-gray-700 mb-1">Area</label>
                        <input
                            v-model="form.area"
                            type="text"
                            placeholder="Jakarta Selatan"
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        />
                    </div>

                    <div>
                        <label class="block font-medium text-gray-700 mb-1">Regional</label>
                        <input
                            v-model="form.regional"
                            type="text"
                            placeholder="Jabodetabek"
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        />
                    </div>

                    <div>
                        <label class="block font-medium text-gray-700 mb-1">Status</label>
                        <select
                            v-model="form.status"
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        >
                            <option value="active">Aktif</option>
                            <option value="inactive">Nonaktif</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block font-medium text-gray-700 mb-1">Alamat Lengkap</label>
                    <textarea
                        v-model="form.address"
                        rows="2"
                        placeholder="Alamat fisik unit toko / gudang..."
                        class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                    ></textarea>
                </div>

                <div class="pt-4 border-t border-gray-200 flex items-center justify-end gap-3">
                    <Link
                        :href="route('coordinator.stores.index')"
                        class="px-4 py-2 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 font-medium"
                    >
                        Batal
                    </Link>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-5 py-2 rounded bg-blue-600 text-white hover:bg-blue-700 font-semibold disabled:opacity-50 shadow-xs"
                    >
                        {{ form.processing ? 'Menyimpan...' : 'Simpan Toko / Unit' }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
