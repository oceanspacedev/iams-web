<script setup>
// Angka statistik yang naik bertahap ke nilainya. Contoh: <CountUp :value="stats.total_audits" />
import { computed } from 'vue';
import { useCountUp } from '@/composables/useCountUp';

const props = defineProps({
    value: { type: [Number, String, null], default: 0 },
});

const display = useCountUp(() => Number(props.value) || 0);
const text = computed(() => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(display.value)));
</script>

<template>
    <span>{{ text }}</span>
</template>
