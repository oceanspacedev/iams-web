/**
 * Format angka Rupiah dengan dukungan 2 digit desimal (tanpa pembulatan saat ada nilai sen).
 */
export const formatRupiah = (value) => {
    const num = Number(value ?? 0);
    if (!Number.isFinite(num) || num === 0) return 'Rp 0';

    const hasDecimal = Math.round(Math.abs(num) * 100) % 100 !== 0;

    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: hasDecimal ? 2 : 0,
        maximumFractionDigits: hasDecimal ? 2 : 0,
    }).format(num);
};
