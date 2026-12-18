<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    modelValue: {
        type: String,
        default: '',
    },
    options: {
        type: Array,
        default: () => [],
    },
    placeholder: {
        type: String,
        default: 'Semua Status',
    },
    size: {
        type: String,
        default: 'md', // 'sm' (h-8) | 'md' (h-9)
    },
    separator: {
        type: String,
        default: ',',
    },
    headerText: {
        type: String,
        default: 'Pilih 1 atau lebih status',
    },
    searchable: {
        type: Boolean,
        default: false,
    },
    rounded: {
        type: String,
        default: '', // override border radius class e.g. 'rounded-lg'
    },
    id: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['update:modelValue', 'change']);

const isOpen = ref(false);
const searchTerm = ref('');
const rootRef = ref(null);

const selectedValues = computed(() =>
    (props.modelValue || '')
        .split(props.separator)
        .map((s) => s.trim())
        .filter(Boolean)
);

const filteredOptions = computed(() => {
    const q = searchTerm.value.trim().toLowerCase();
    if (!q) return props.options;
    return props.options.filter((o) => String(o.label || '').toLowerCase().includes(q));
});

const displayLabel = computed(() => {
    const vals = selectedValues.value;
    if (vals.length === 0) return props.placeholder;

    const labelMap = new Map(props.options.map((o) => [String(o.value), o.shortLabel || o.label]));
    const labels = vals.map((v) => labelMap.get(v) || v);
    if (labels.length <= 2) return labels.join(', ');
    return `${labels[0]}, ${labels[1]} +${labels.length - 2}`;
});

const isSelected = (val) => selectedValues.value.includes(String(val));

const updateSelection = (nextList) => {
    const joined = nextList.join(props.separator);
    emit('update:modelValue', joined);
    emit('change', joined);
};

const toggleOption = (val) => {
    const strVal = String(val);
    const current = [...selectedValues.value];
    const idx = current.indexOf(strVal);
    if (idx >= 0) {
        current.splice(idx, 1);
    } else {
        current.push(strVal);
    }
    updateSelection(current);
};

const clearAll = () => {
    searchTerm.value = '';
    updateSelection([]);
    isOpen.value = false;
};

const handleOutsideClick = (event) => {
    if (rootRef.value && !rootRef.value.contains(event.target)) {
        isOpen.value = false;
    }
};

const handleKeydown = (event) => {
    if (event.key === 'Escape') {
        isOpen.value = false;
    }
};

onMounted(() => {
    document.addEventListener('mousedown', handleOutsideClick);
    document.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener('mousedown', handleOutsideClick);
    document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div ref="rootRef" class="relative w-full">
        <button
            :id="id || undefined"
            type="button"
            @click="isOpen = !isOpen"
            class="w-full flex items-center justify-between gap-2 bg-white border border-gray-300 text-xs text-left transition-colors focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 cursor-pointer"
            :class="[
                size === 'sm' ? 'h-8 px-2.5' : 'h-9 px-3',
                rounded || (size === 'sm' ? 'rounded' : 'rounded-md'),
                selectedValues.length > 0 ? 'text-gray-900 font-medium' : 'text-gray-700 font-normal',
            ]"
            :aria-expanded="isOpen"
            aria-haspopup="listbox"
        >
            <span class="truncate">{{ displayLabel }}</span>
            <svg
                class="w-3.5 h-3.5 text-gray-500 shrink-0 transition-transform duration-150"
                :class="{ 'rotate-180': isOpen }"
                viewBox="0 0 20 20"
                fill="none"
                stroke="currentColor"
                stroke-width="1.7"
            >
                <path d="m5 8 5 5 5-5" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </button>

        <div
            v-if="isOpen"
            class="absolute left-0 right-0 sm:min-w-[220px] mt-1 z-40 rounded-lg border border-gray-200 bg-white shadow-lg py-1"
            role="listbox"
            aria-multiselectable="true"
        >
            <div class="px-3 py-1.5 border-b border-gray-100 flex items-center justify-between text-[11px]">
                <span class="text-gray-500">{{ headerText }}</span>
                <button
                    v-if="selectedValues.length > 0"
                    type="button"
                    @click="clearAll"
                    class="font-medium text-blue-600 hover:text-blue-800 hover:underline cursor-pointer"
                >
                    Reset
                </button>
            </div>

            <div v-if="searchable" class="px-2.5 py-1.5 border-b border-gray-100">
                <input
                    v-model="searchTerm"
                    type="text"
                    placeholder="Cari..."
                    class="w-full h-7 px-2 text-xs rounded border-gray-300 bg-white focus:border-blue-500 focus:ring-blue-500"
                />
            </div>

            <div class="max-h-60 overflow-y-auto py-1">
                <div v-if="!filteredOptions.length" class="px-3 py-3 text-center text-[11px] text-gray-400">
                    Tidak ditemukan.
                </div>
                <label
                    v-for="opt in filteredOptions"
                    :key="`sms-${opt.value}`"
                    class="flex items-center gap-2.5 px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50 cursor-pointer select-none"
                >
                    <input
                        type="checkbox"
                        :checked="isSelected(opt.value)"
                        @change="toggleOption(opt.value)"
                        class="rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                    />
                    <span class="truncate" :class="{ 'font-medium text-gray-900': isSelected(opt.value) }">
                        {{ opt.label }}
                    </span>
                </label>
            </div>
        </div>
    </div>
</template>
