export const BUSINESS_ENTITIES = [
    'PT COMPLETE SOLUSI NUSANTARA',
    'TOKO MAS / AFILIASI',
    'PT. SATU MEDIA INDONESIA',
    'CV. TOP SELULAR',
    'PT. MEDIA SELULAR INDONESIA',
    'MAJU TECNOLOGI',
    'PT. RETAIL INDONESIA SELALU MAJU',
    'CV. COMPLETE SELULAR',
    'AUTOEV',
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

const normalizeEntity = (raw, available = BUSINESS_ENTITIES) => {
    const trimmed = String(raw).trim();
    if (!trimmed) return '';
    const compact = trimmed.toLowerCase().replace(/\s+/g, '');
    const canonical = available.find(
        (opt) => opt.toLowerCase() === trimmed.toLowerCase() || opt.toLowerCase().replace(/\s+/g, '') === compact
    );
    return canonical || trimmed;
};

export function parseBusinessEntities(value, available = BUSINESS_ENTITIES) {
    const options = Array.isArray(available) && available.length > 0 ? available : BUSINESS_ENTITIES;
    if (Array.isArray(value)) {
        return [...new Set(value.map((v) => normalizeEntity(v, options)).filter(Boolean))];
    }
    if (!value || typeof value !== 'string') {
        return [];
    }
    return [...new Set(value.split(',').map((v) => normalizeEntity(v, options)).filter(Boolean))];
}

export function formatStoreType(type, availableTypes = STORE_TYPES) {
    if (!type) return 'TOKO';
    const normalized = String(type).toLowerCase().trim();
    const list = Array.isArray(availableTypes) && availableTypes.length > 0 ? availableTypes : STORE_TYPES;
    const match = list.find((t) => t.value === normalized) || STORE_TYPES.find((t) => t.value === normalized);
    return match ? match.label : normalized.replace(/_/g, ' ').toUpperCase();
}
