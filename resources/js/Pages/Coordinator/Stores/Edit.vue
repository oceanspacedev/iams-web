<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import MultiSelectDropdown from '@/Components/MultiSelectDropdown.vue';
import { BUSINESS_ENTITIES, STORE_TYPES, parseBusinessEntities, formatStoreType } from '@/Utils/businessEntities';

const props = defineProps({
    store: {
        type: Object,
        required: true,
    },
    businessEntities: {
        type: Array,
        default: () => [],
    },
    storeTypes: {
        type: Array,
        default: () => [],
    },
    allStoreTypes: {
        type: Array,
        default: () => [],
    },
});

const entityOptions = computed(() =>
    props.businessEntities.length > 0 ? props.businessEntities : BUSINESS_ENTITIES
);

const activeTypeOptions = computed(() =>
    props.storeTypes.length > 0 ? props.storeTypes : STORE_TYPES
);

const initialEntities = parseBusinessEntities(props.store.business_entity, entityOptions.value);

const currentType = (props.store.type || 'toko').toLowerCase();

const storeTypeOptions = computed(() => {
    const base = activeTypeOptions.value;
    if (currentType && !base.some((t) => t.value === currentType)) {
        return [{ value: currentType, label: formatStoreType(currentType, props.allStoreTypes) }, ...base];
    }
    return base;
});

const form = useForm({
    code: props.store.code,
    name: props.store.name,
    business_entity: initialEntities,
    type: currentType,
    area: props.store.area || '',
    regional: props.store.regional || '',
    address: props.store.address || '',
    status: props.store.status || 'active',
});

const submit = () => {
    form.put(route('coordinator.stores.update', props.store.id));
};
</script>

<template>
    <AppLayout :title="`Edit Toko - ${store.name}`">
        <Head :title="`Edit Toko - ${store.name} — Koordinator`" />

        <div class="mb-6">
            <div class="flex items-center gap-2 text-xs text-gray-500 mb-1">
                <Link :href="route('coordinator.stores.index')" class="hover:text-blue-600">Stores</Link>
                <span>/</span>
                <span class="text-gray-900 font-medium">{{ store.code }}</span>
            </div>
            <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">Edit Toko / Unit</h1>
            <p class="text-xs text-gray-500 mt-1">Perbarui data unit cabang retail, gudang, atau badan usaha finance</p>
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
                            <option v-for="t in storeTypeOptions" :key="t.value" :value="t.value">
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
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        />
                    </div>

                    <div>
                        <label class="block font-medium text-gray-700 mb-1">Regional</label>
                        <input
                            v-model="form.regional"
                            type="text"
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
                        {{ form.processing ? 'Menyimpan...' : 'Perbarui Toko / Unit' }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
