// Animasi aplikasi (GSAP). Semua fungsi aman dipanggil berkali-kali dan tidak meninggalkan
// style inline setelah selesai (clearProps). Dilewati kalau pengguna memilih "kurangi animasi".
import { gsap } from 'gsap';

const reduceMotion =
    typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

export const motionEnabled = () => !reduceMotion;

// Animasi selalu selesai tepat waktu walau frame tersendat (laptop lambat, tab sibuk):
// tanpa ini GSAP "memperlambat waktu" saat frame telat, dan konten bisa lama transparan.
gsap.ticker.lagSmoothing(0);

// Kalau browser menahan requestAnimationFrame (mis. tab/panel tertentu), GSAP pindah ke setTimeout
// supaya animasi tetap selesai dan konten tidak tertahan transparan.
if (typeof window !== 'undefined') {
    const start = performance.now();
    let frames = 0;
    const count = () => frames++;
    gsap.ticker.add(count);
    setTimeout(() => {
        gsap.ticker.remove(count);
        if (frames < 3 && performance.now() - start >= 250) gsap.ticker.useRAF(false);
    }, 300);
}

const EASE = 'power3.out';
const visible = (els) => [...els].filter((el) => el && el.offsetParent !== null);

/**
 * Isi halaman masuk berurutan: bagian-bagian halaman, lalu kartu di dalam grid, lalu baris tabel.
 */
export function animatePageEnter(main) {
    if (!main || reduceMotion) return;

    // Overlay fixed dan pesan flash (punya animasinya sendiri) tidak ikut
    const sections = visible(main.children).filter((el) => !el.classList.contains('fixed') && !el.hasAttribute('data-flash'));
    const gridItems = visible(main.querySelectorAll(':scope > .grid > *, :scope > div > .grid > *'));
    const rows = visible(main.querySelectorAll('tbody > tr')).slice(0, 20);

    const tl = gsap.timeline({ defaults: { ease: EASE } });
    tl.from(sections, { y: 24, autoAlpha: 0, duration: 0.7, stagger: 0.08, clearProps: 'transform,opacity,visibility' });
    if (gridItems.length) {
        tl.from(gridItems, { y: 14, autoAlpha: 0, scale: 0.98, duration: 0.55, stagger: 0.05, clearProps: 'transform,opacity,visibility' }, 0.12);
    }
    if (rows.length) {
        tl.from(rows, { y: 10, autoAlpha: 0, duration: 0.45, stagger: 0.03, clearProps: 'transform,opacity,visibility' }, 0.25);
    }
}

/**
 * Baris tabel muncul berurutan (dipakai saat ganti halaman tabel).
 */
export function animateRows(tbody) {
    if (!tbody || reduceMotion) return;
    const rows = visible(tbody.querySelectorAll(':scope > tr'));
    if (!rows.length) return;
    gsap.from(rows, { y: 8, autoAlpha: 0, duration: 0.4, ease: EASE, stagger: 0.025, clearProps: 'transform,opacity,visibility' });
}

/**
 * Menu samping masuk berurutan, sekali per sesi.
 */
let navAnimated = false;
export function animateNavOnce(nav) {
    if (!nav || navAnimated || reduceMotion) return;
    navAnimated = true;
    const items = visible(nav.querySelectorAll('a, p, h3'));
    gsap.from(items, { x: -12, autoAlpha: 0, duration: 0.5, ease: EASE, stagger: 0.025, clearProps: 'transform,opacity,visibility' });
}

/**
 * Grafik: segmen donut tergambar bergantian, bar tumbuh dari kiri.
 */
export function animateCharts(root) {
    if (!root || reduceMotion) return;
    const segments = [...root.querySelectorAll('circle[stroke-dasharray]')];
    segments.forEach((seg, i) => {
        const target = seg.getAttribute('stroke-dasharray');
        if (!target) return;
        // Matikan transisi CSS selama animasi supaya tidak saling tarik dengan GSAP
        const transition = seg.style.transition;
        seg.style.transition = 'none';
        gsap.fromTo(
            seg,
            { attr: { 'stroke-dasharray': '0 1000' } },
            { attr: { 'stroke-dasharray': target }, duration: 0.9, delay: 0.25 + i * 0.12, ease: 'power2.inOut', onComplete: () => (seg.style.transition = transition) }
        );
    });
    const bars = visible(root.querySelectorAll('[data-bar]'));
    if (bars.length) {
        gsap.from(bars, { scaleX: 0, transformOrigin: 'left center', duration: 0.9, ease: EASE, stagger: 0.07, delay: 0.3, clearProps: 'transform,transformOrigin' });
    }
}

/**
 * Modal: latar memudar, kartu muncul dengan sedikit pantulan.
 */
export function animateModalIn(backdrop, card) {
    if (reduceMotion) return;
    if (backdrop) gsap.from(backdrop, { autoAlpha: 0, duration: 0.25, ease: 'power1.out', clearProps: 'opacity,visibility' });
    if (card) gsap.from(card, { y: 24, scale: 0.92, autoAlpha: 0, duration: 0.45, ease: 'back.out(1.7)', clearProps: 'transform,opacity,visibility' });
}

/**
 * Panel dropdown turun, pilihan di dalamnya menyusul.
 */
export function animateDropdown(panel) {
    if (!panel || reduceMotion) return;
    const fromTop = !panel.style.bottom;
    // opacity (bukan autoAlpha): panel tidak boleh visibility:hidden, supaya kotak Cari langsung bisa difokus
    gsap.from(panel, { y: fromTop ? -8 : 8, scale: 0.97, opacity: 0, duration: 0.25, ease: EASE, transformOrigin: fromTop ? 'top center' : 'bottom center', clearProps: 'transform,transformOrigin,opacity' });
    const items = [...panel.querySelectorAll('li')].slice(0, 10);
    if (items.length) gsap.from(items, { x: -6, opacity: 0, duration: 0.25, ease: EASE, stagger: 0.015, delay: 0.05, clearProps: 'transform,opacity' });
}

/**
 * Pesan sukses/gagal turun dengan pantulan.
 */
export function animateFlash(el) {
    if (!el || reduceMotion) return;
    gsap.from(el, { y: -16, autoAlpha: 0, duration: 0.55, ease: 'back.out(2)', clearProps: 'transform,opacity,visibility' });
}

/**
 * Angka yang naik ke nilai tujuan. onUpdate menerima nilai saat ini.
 * Mengembalikan fungsi untuk menghentikan tween.
 */
export function tweenNumber(from, to, onUpdate, duration = 1.2) {
    if (reduceMotion) {
        onUpdate(to);
        return () => {};
    }
    const state = { value: from };
    const tween = gsap.to(state, { value: to, duration, ease: 'power3.out', onUpdate: () => onUpdate(state.value), onComplete: () => onUpdate(to) });
    return () => tween.kill();
}

export { gsap };
