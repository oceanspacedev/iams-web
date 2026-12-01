<script setup>
// Angka rupiah di panel statistik: ukuran sama dengan angka statistik lain (text-4xl),
// diringkas (jt / M / T) supaya tidak terpotong. Nilai lengkap muncul sebagai tooltip.
import { computed } from 'vue';
import { useCountUp } from '@/composables/useCountUp';

const props = defineProps({
    value: { type: [Number, String, null], default: 0 },
});

const amount = computed(() => Number(props.value) || 0);
// Angka yang tampil naik bertahap; satuan (jt/M/T) mengikuti nilai akhir supaya tidak berganti-ganti
const animated = useCountUp(amount);

const full = computed(() =>
    new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(amount.value)
);

const scale = computed(() => {
    const n = Math.abs(amount.value);
    for (const [size, unit] of [[1e12, 'T'], [1e9, 'M'], [1e6, 'jt']]) {
        if (n >= size) return { size, unit, digits: n / size >= 100 ? 0 : n / size >= 10 ? 1 : 2 };
    }
    return { size: 1, unit: '', digits: 0 };
});

const short = computed(() => ({
    text: new Intl.NumberFormat('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: scale.value.digits,
    }).format(animated.value / scale.value.size),
    unit: scale.value.unit,
}));
</script>

<template>
    <div class="flex items-baseline gap-1 whitespace-nowrap text-4xl font-medium leading-10 tabular-nums" :title="full">
        <span class="text-lg font-normal text-gray-500">Rp</span>
        <span>{{ short.text }}</span>
        <span v-if="short.unit" class="text-lg font-normal text-gray-500">{{ short.unit }}</span>
    </div>
</template>
