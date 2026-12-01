// v-stable-table="[totalItems, perPage]" (atau cukup totalItems)
// Dipasang di pembungkus tabel yang ber-pagination supaya ukuran tabel tidak berubah-ubah:
// - lebar kolom diukur dari tampilan pertama lalu dikunci (table-layout: fixed)
// - tinggi pembungkus tidak menyusut saat barisnya lebih sedikit (halaman terakhir, hasil filter/pencarian)
// Ganti filter atau pencarian tidak mengubah ukuran. Ukuran dihitung ulang hanya saat lebar layar berubah
// atau jumlah baris per halaman (perPage) diganti.
//
// Kalau tabel lebih lebar dari kartunya, tabel bisa digeser kiri-kanan dengan klik-tahan lalu tarik,
// dan tepi yang masih punya kolom tersembunyi diberi efek pudar sebagai petunjuk.

import { animateRows } from '@/motion';

const bodyRows = (el) => el.querySelectorAll('tbody tr').length;

const freezeColumns = (el) => {
    const table = el.querySelector('table');
    if (!table || el.offsetWidth === 0) return; // tersembunyi (mis. tampilan HP)

    const headers = [...table.querySelectorAll('thead th')];
    table.style.tableLayout = 'auto';
    headers.forEach((th) => (th.style.width = ''));

    const widths = headers.map((th) => th.getBoundingClientRect().width);
    headers.forEach((th, i) => (th.style.width = `${widths[i]}px`));
    table.style.tableLayout = 'fixed';

    el._stableWidth = el.offsetWidth;
    // Diukur saat tabel kosong/1 baris: lebar belum mewakili data, ukur lagi saat data muncul
    el._measuredWithData = bodyRows(el) > 1;
};

const resetHeight = (el) => {
    el._maxHeight = 0;
    el.style.minHeight = '';
};

const keepHeight = (el) => {
    if (el.offsetWidth === 0) return;
    const height = el.offsetHeight;
    if (height > (el._maxHeight || 0)) {
        el._maxHeight = height;
        el.style.minHeight = `${height}px`;
    }
};

// Tanda geser: kelas untuk kursor "grab" dan pudar di tepi yang masih bisa digeser
const updateEdges = (el) => {
    const max = el.scrollWidth - el.clientWidth;
    const scrollable = max > 1;
    el.classList.toggle('table-drag', scrollable);
    el.classList.toggle('table-more-left', scrollable && el.scrollLeft > 1);
    el.classList.toggle('table-more-right', scrollable && el.scrollLeft < max - 1);
};

const remeasure = (el) => {
    resetHeight(el);
    freezeColumns(el);
    keepHeight(el);
    updateEdges(el);
};

// perPage dari binding [totalItems, perPage]; binding lama (angka saja) dianggap tanpa perPage
const perPageOf = (value) => (Array.isArray(value) ? String(value[1]) : '');

// setTimeout (bukan requestAnimationFrame): tetap jalan walau browser menahan frame animasi
const later = (fn) => setTimeout(fn, 0);

const enableDragScroll = (el) => {
    let startX = 0;
    let startLeft = 0;
    let moved = false;

    const onMove = (e) => {
        const dx = e.clientX - startX;
        if (!moved && Math.abs(dx) < 5) return; // klik biasa, bukan geser
        moved = true;
        el.classList.add('is-dragging');
        el.scrollLeft = startLeft - dx;
        e.preventDefault();
    };

    const onUp = () => {
        window.removeEventListener('mousemove', onMove);
        window.removeEventListener('mouseup', onUp);
        if (!moved) return;
        el.classList.remove('is-dragging');
        // Selesai menggeser: jangan sampai baris/link ikut terbuka
        const block = (ev) => {
            ev.preventDefault();
            ev.stopPropagation();
        };
        el.addEventListener('click', block, { capture: true, once: true });
        setTimeout(() => el.removeEventListener('click', block, { capture: true }), 0);
    };

    el._onMouseDown = (e) => {
        if (e.button !== 0 || el.scrollWidth - el.clientWidth <= 1) return;
        if (e.target.closest('input, select, textarea, button, label, [contenteditable="true"]')) return;
        startX = e.clientX;
        startLeft = el.scrollLeft;
        moved = false;
        window.addEventListener('mousemove', onMove);
        window.addEventListener('mouseup', onUp);
    };

    // Link di dalam tabel jangan ikut "terseret" sebagai link saat menggeser
    el._onDragStart = (e) => {
        if (el.scrollWidth - el.clientWidth > 1) e.preventDefault();
    };
    el._onScroll = () => updateEdges(el);

    el.addEventListener('mousedown', el._onMouseDown);
    el.addEventListener('dragstart', el._onDragStart);
    el.addEventListener('scroll', el._onScroll, { passive: true });
};

export default {
    mounted(el, binding) {
        el._perPage = perPageOf(binding.value);
        el._tbody = el.querySelector('tbody');
        later(() => remeasure(el));
        enableDragScroll(el);

        // Lebar berubah (resize jendela, tampil dari keadaan tersembunyi) -> ukur ulang
        el._onResize = () => {
            if (el.offsetWidth && el.offsetWidth !== el._stableWidth) remeasure(el);
            else updateEdges(el);
        };
        el._observer = new ResizeObserver(el._onResize);
        el._observer.observe(el);
        window.addEventListener('resize', el._onResize);
    },

    updated(el, binding) {
        // <tbody :key="currentPage"> diganti saat pindah halaman tabel -> baris muncul berurutan
        const tbody = el.querySelector('tbody');
        if (tbody && tbody !== el._tbody) {
            el._tbody = tbody;
            animateRows(tbody);
        }
        const perPage = perPageOf(binding.value);
        if (perPage !== el._perPage) {
            // Jumlah baris per halaman diganti: tinggi menyesuaikan jumlah baris yang baru
            el._perPage = perPage;
            later(() => remeasure(el));
            return;
        }
        later(() => {
            // Belum pernah terukur dengan data (tadinya tersembunyi/kosong) -> ukur sekarang.
            // Selain itu (ganti filter, pencarian, halaman) ukuran tetap; tinggi hanya boleh bertambah.
            if (!el._stableWidth || (!el._measuredWithData && bodyRows(el) > 1)) remeasure(el);
            else keepHeight(el);
            updateEdges(el);
        });
    },

    unmounted(el) {
        el._observer?.disconnect();
        window.removeEventListener('resize', el._onResize);
        el.removeEventListener('mousedown', el._onMouseDown);
        el.removeEventListener('dragstart', el._onDragStart);
        el.removeEventListener('scroll', el._onScroll);
    },
};
