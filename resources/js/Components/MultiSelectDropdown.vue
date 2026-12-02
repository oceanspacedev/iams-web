<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue';

const props = defineProps({
    modelValue: {
        type: Array,
        default: () => [],
    },
    options: {
        type: Array,
        default: () => [],
    },
    placeholder: {
        type: String,
        default: '-- Pilih opsi --',
    },
    max: {
        type: Number,
        default: null,
    },
});

const emit = defineEmits(['update:modelValue']);

const isOpen = ref(false);
const containerRef = ref(null);

const isSelected = (option) => props.modelValue.includes(option);

const isDisabledOption = (option) =>
    props.max !== null && !isSelected(option) && props.modelValue.length >= props.max;

const toggleOption = (option) => {
    if (isDisabledOption(option)) return;
    const next = isSelected(option)
        ? props.modelValue.filter((item) => item !== option)
        : [...props.modelValue, option];
    emit('update:modelValue', next);
};

const removeOption = (option) => {
    emit(
        'update:modelValue',
        props.modelValue.filter((item) => item !== option)
    );
};

const clearAll = () => {
    emit('update:modelValue', []);
};

const handleClickOutside = (event) => {
    if (containerRef.value && !containerRef.value.contains(event.target)) {
        isOpen.value = false;
    }
};

const handleKeydown = (event) => {
    if (event.key === 'Escape') {
        isOpen.value = false;
    }
};

onMounted(() => {
    document.addEventListener('mousedown', handleClickOutside);
    document.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener('mousedown', handleClickOutside);
    document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div ref="containerRef" class="relative w-full">
        <div
            role="button"
            tabindex="0"
            @click="isOpen = !isOpen"
            @keydown.enter.prevent="isOpen = !isOpen"
            @keydown.space.prevent="isOpen = !isOpen"
            class="min-h-[34px] w-full rounded border bg-white px-2.5 py-1.5 text-xs flex items-center justify-between gap-2 cursor-pointer transition-colors"
            :class="isOpen ? 'border-blue-500 ring-1 ring-blue-500' : 'border-gray-300 hover:border-gray-400'"
        >
            <div class="flex flex-wrap items-center gap-1 flex-1 min-w-0">
                <span v-if="modelValue.length === 0" class="text-gray-500 truncate">
                    {{ placeholder }}
                </span>
                <span
                    v-for="item in modelValue"
                    :key="item"
                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 text-xs font-medium max-w-full"
                >
                    <span class="truncate">{{ item }}</span>
                    <button
                        type="button"
                        @click.stop="removeOption(item)"
                        class="text-blue-500 hover:text-blue-800 leading-none font-bold cursor-pointer"
                        :aria-label="`Hapus ${item}`"
                    >
                        ×
                    </button>
                </span>
            </div>

            <svg
                class="w-4 h-4 text-gray-500 shrink-0 transition-transform duration-150"
                :class="isOpen ? 'rotate-180' : ''"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
            >
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
            </svg>
        </div>

        <div
            v-if="isOpen"
            class="absolute left-0 right-0 z-30 mt-1 bg-white border border-gray-200 rounded-md shadow-lg overflow-hidden"
        >
            <div class="max-h-80 overflow-y-auto divide-y divide-gray-100">
                <label
                    v-for="option in options"
                    :key="option"
                    class="flex items-center gap-2.5 px-3 py-1.5 text-xs select-none transition-colors"
                    :class="[
                        isSelected(option)
                            ? 'bg-blue-50/70 text-blue-900 font-medium cursor-pointer'
                            : isDisabledOption(option)
                                ? 'text-gray-400 bg-gray-50/60 cursor-not-allowed'
                                : 'text-gray-700 hover:bg-gray-50 cursor-pointer'
                    ]"
                >
                    <input
                        type="checkbox"
                        :checked="isSelected(option)"
                        :disabled="isDisabledOption(option)"
                        @change="toggleOption(option)"
                        class="rounded border-gray-300 text-blue-600 focus:ring-blue-500 h-3.5 w-3.5 disabled:opacity-40"
                        :class="isDisabledOption(option) ? 'cursor-not-allowed' : 'cursor-pointer'"
                    />
                    <span class="truncate">{{ option }}</span>
                </label>
            </div>

            <div class="flex items-center justify-between px-3 py-1.5 bg-gray-50 border-t border-gray-200 text-xs">
                <span class="text-gray-500">
                    {{ modelValue.length }}<template v-if="max"> / {{ max }}</template> dipilih
                </span>
                <div class="flex items-center gap-3">
                    <button
                        v-if="modelValue.length > 0"
                        type="button"
                        @click="clearAll"
                        class="text-red-600 hover:text-red-800 font-medium cursor-pointer"
                    >
                        Reset
                    </button>
                    <button
                        type="button"
                        @click="isOpen = false"
                        class="text-blue-600 hover:text-blue-800 font-semibold cursor-pointer"
                    >
                        Selesai
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
