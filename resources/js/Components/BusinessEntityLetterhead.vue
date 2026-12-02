<script setup>
import { computed } from 'vue';

const props = defineProps({
    entity: {
        type: Object,
        default: null,
    },
    entityName: {
        type: String,
        default: '',
    },
    entityAddress: {
        type: String,
        default: '',
    },
    entityPhone: {
        type: String,
        default: '',
    },
    logoUrl: {
        type: String,
        default: '',
    },
    compact: {
        type: Boolean,
        default: false,
    },
});

const resolvedName = computed(
    () => props.entityName || props.entity?.legal_name || props.entity?.name || 'INTERNAL AUDIT MANAGEMENT SYSTEM'
);
const resolvedAddress = computed(() => props.entityAddress || props.entity?.address || '');
const resolvedPhone = computed(() => props.entityPhone || props.entity?.phone || '');
const resolvedLogoUrl = computed(() => props.logoUrl || props.entity?.logo_url || '');
</script>

<template>
    <div class="border-b-[2.5px] border-gray-900 pb-0.5">
        <div
            class="border-b border-gray-900 grid items-center gap-3"
            :class="[
                compact ? 'pb-2' : 'pb-3',
                resolvedLogoUrl ? 'grid-cols-[18%_64%_18%] sm:grid-cols-[20%_60%_20%]' : 'grid-cols-1',
            ]"
        >
            <div v-if="resolvedLogoUrl" class="flex items-center justify-start">
                <img
                    :src="resolvedLogoUrl"
                    :alt="resolvedName"
                    class="object-contain"
                    :class="compact ? 'max-h-9 max-w-[90px]' : 'max-h-13 max-w-[135px]'"
                />
            </div>

            <div class="text-center">
                <div
                    class="font-bold uppercase tracking-wide text-gray-900 leading-tight"
                    :class="compact ? 'text-xs' : 'text-sm sm:text-base'"
                >
                    {{ resolvedName }}
                </div>
                <div
                    v-if="resolvedAddress"
                    class="text-gray-700 mt-0.5 leading-snug"
                    :class="compact ? 'text-[9.5px]' : 'text-[11px]'"
                >
                    {{ resolvedAddress }}
                </div>
                <div
                    v-if="resolvedPhone"
                    class="text-gray-700 leading-snug"
                    :class="compact ? 'text-[9.5px]' : 'text-[11px]'"
                >
                    No. Telp. {{ resolvedPhone }}
                </div>
            </div>

            <div v-if="resolvedLogoUrl" aria-hidden="true"></div>
        </div>
    </div>
</template>
