export const BUSINESS_ENTITIES = [
    'PT COMPLETE SOLUSI NUSANTARA',
    'TOKO MAS / AFILIASI',
    'PT. SATU MEDIA INDONESIA',
    'CV. TOP SELULAR',
    'PT. MEDIA SELULAR INDONESIA',
    'MAJU TECNOLOGI',
    'PT. RETAIL INDONESIA SELALU MAJU',
    'CV. COMPLETE SELULAR',
    'ONLINE',
    'LAINNYA',
];

export const STORE_TYPES = [
    { value: 'toko', label: 'TOKO' },
    { value: 'gudang', label: 'GUDANG' },
    { value: 'head_office', label: 'HEAD OFFICE' },
    { value: 'gudang_salles', label: 'GUDANG SALLES' },
    { value: 'instansi', label: 'INSTANSI' },
    { value: 'afiliasi', label: 'AFILIASI' },
    { value: 'lainnya', label: 'LAINNYA' },
];

export function parseBusinessEntities(value) {
    if (Array.isArray(value)) {
        return [...new Set(value.map((v) => String(v).trim()).filter(Boolean))];
    }
    if (!value || typeof value !== 'string') {
        return [];
    }
    return [...new Set(value.split(',').map((v) => v.trim()).filter(Boolean))];
}

export function formatStoreType(type) {
    if (!type) return 'TOKO';
    const normalized = String(type).toLowerCase().trim();
    const match = STORE_TYPES.find((t) => t.value === normalized);
    return match ? match.label : normalized.replace(/_/g, ' ').toUpperCase();
}
