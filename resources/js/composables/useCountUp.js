import { onBeforeUnmount, ref, watch } from 'vue';
import { tweenNumber } from '@/motion';

// Angka yang "naik" ke nilai tujuan (GSAP, ease-out) saat pertama tampil dan saat nilainya berubah.
// Kalau pengguna memilih "kurangi animasi", nilai langsung ditampilkan.
export function useCountUp(source, duration = 1.2) {
    const display = ref(0);
    let stop = () => {};

    watch(
        source,
        (target) => {
            stop();
            stop = tweenNumber(display.value, Number(target) || 0, (v) => (display.value = v), duration);
        },
        { immediate: true }
    );

    onBeforeUnmount(() => stop());

    return display;
}
