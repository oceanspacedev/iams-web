<script setup>
import { computed } from 'vue';
import BusinessEntityLetterhead from '@/Components/BusinessEntityLetterhead.vue';

const props = defineProps({
    bap: {
        type: Object,
        required: true,
    },
    compact: {
        type: Boolean,
        default: false,
    },
});

const entityName = computed(() => props.bap.entity?.legal_name || props.bap.entity?.name || 'INTERNAL AUDIT');
const entityAddress = computed(() => props.bap.entity?.address || '');
const entityPhone = computed(() => props.bap.entity?.phone || '');
const logoUrl = computed(() => props.bap.entity?.logo_url || null);

const groupHasMeaningfulRows = (group) =>
    (group?.rows || []).some((r) =>
        String(r.item_name || '').trim() !== ''
        || String(r.item_code || '').trim() !== ''
        || String(r.unit_code || '').trim() !== ''
        || Number(r.price || 0) !== 0
        || Number(r.diff || 0) !== 0
        || Number(r.system_stock || 0) !== 0
        || Number(r.real_stock || 0) !== 0
    );

const groupShowsTable = (group) => {
    const hasImages = (group?.image_urls || []).length > 0;
    if (hasImages) {
        return groupHasMeaningfulRows(group);
    }
    return (group?.rows || []).length > 0;
};

const itemGroups = computed(() =>
    (props.bap.item_groups || []).filter((g) => groupShowsTable(g) || (g.image_urls || []).length > 0)
);

const hasAnyTableRows = computed(() => itemGroups.value.some((g) => groupShowsTable(g)));

const responsibles = computed(() =>
    (props.bap.responsibles || []).filter((r) => (r.name || '').trim() !== '')
);

const signers = computed(() => {
    const picked = responsibles.value.filter((r) => r.sign !== false);
    return picked.length ? picked : responsibles.value.slice(0, 1);
});

const extraSignerRows = computed(() => {
    const rest = signers.value.slice(3);
    const rows = [];
    for (let i = 0; i < rest.length; i += 3) {
        rows.push(rest.slice(i, i + 3));
    }
    return rows;
});

const leftColCount = computed(() => Math.min(3, Math.max(1, signers.value.length)));

const formatNumberId = (val) => {
    const num = Number(val || 0);
    const hasDecimal = Math.abs(num - Math.round(num)) > 0.001;
    return Math.abs(num).toLocaleString('id-ID', {
        minimumFractionDigits: hasDecimal ? 2 : 0,
        maximumFractionDigits: hasDecimal ? 2 : 0,
    });
};

const formatRp = (val) => `Rp. ${formatNumberId(val)},-`;

const formatTableRp = (val) => {
    const num = Number(val || 0);
    return `${num < 0 ? '-Rp ' : 'Rp '}${formatNumberId(num)}`;
};

const formatPct = (val) => {
    const num = Number(val || 0);
    return Number.isInteger(num) ? String(num) : num.toFixed(2).replace(/\.?0+$/, '');
};

const isRingkasTemplate = computed(() => props.bap.table_template === 'ringkas_kode');
const diffCellClass = (val) => {
    const n = Number(val || 0);
    if (n > 0) return 'bg-green-100 text-green-900';
    if (n < 0) return 'bg-red-100 text-red-900';
    return '';
};
const groupSumDiff = (rows) => (rows || []).reduce((acc, r) => acc + Number(r.diff || 0), 0);
const groupSumTotal = (rows) => Math.round((rows || []).reduce((acc, r) => acc + Number(r.total || 0), 0) * 100) / 100;
const grandItemsTotal = computed(() =>
    Math.round(itemGroups.value.reduce((acc, g) => acc + groupSumTotal(g.rows), 0) * 100) / 100
);
</script>

<template>
    <div
        class="bg-white text-black border border-gray-200 rounded-lg"
        style="font-family: Arial, Helvetica, sans-serif;"
        :class="compact ? 'p-5 text-[11px] leading-relaxed space-y-4' : 'p-8 sm:p-12 text-xs leading-relaxed space-y-5'"
    >
        <!-- Kop Surat Badan Usaha -->
        <BusinessEntityLetterhead
            :entity="bap.entity"
            :entity-name="entityName"
            :entity-address="entityAddress"
            :entity-phone="entityPhone"
            :logo-url="logoUrl || ''"
            :compact="compact"
        />

        <!-- Judul & Nomor Surat -->
        <div class="text-center space-y-0.5 pt-1">
            <div class="font-bold uppercase underline tracking-wide text-gray-900" :class="compact ? 'text-xs' : 'text-sm'">
                BERITA ACARA PEMERIKSAAN
            </div>
            <div class="font-bold uppercase text-gray-900" :class="compact ? 'text-[11px]' : 'text-[13px]'">
                {{ bap.subject || 'HASIL PEMERIKSAAN' }}
            </div>
            <div class="font-bold uppercase text-gray-900" :class="compact ? 'text-[11px]' : 'text-[13px]'">
                {{ bap.location_label || 'PADA UNIT TERKAIT' }}
            </div>
            <div class="text-gray-700 pt-0.5" :class="compact ? 'text-[10px]' : 'text-xs'">
                Nomor : {{ bap.number || '—' }}
            </div>
        </div>

        <!-- Narasi Pembuka & Ketidaksesuaian -->
        <div class="space-y-2.5 text-justify">
            <p class="whitespace-pre-line text-gray-900">{{ bap.intro_text }}</p>
            <p v-if="bap.finding_text" class="whitespace-pre-line text-gray-900">{{ bap.finding_text }}</p>
        </div>

        <!-- Rincian Tabel Item Selisih per Grup (Hitam Putih Clean seperti Word) -->
        <div v-for="(group, gIdx) in itemGroups" :key="gIdx" class="space-y-1.5">
            <div v-if="groupShowsTable(group) || (group.label && !['RINCIAN ITEM', 'GAMBAR'].includes(String(group.label).toUpperCase()))" class="font-bold uppercase text-black" :class="compact ? 'text-[10px]' : 'text-[11px]'">
                {{ gIdx + 1 }}. {{ group.label || 'RINCIAN ITEM' }}
            </div>
            <div v-if="groupShowsTable(group)" class="overflow-x-auto">
                <!-- Template 2: Ringkas Kode & Harga Pokok -->
                <table v-if="isRingkasTemplate" class="w-full table-fixed border-collapse text-left bg-white text-black border border-black" :class="compact ? 'text-[8.5px]' : 'text-[10.5px]'">
                    <colgroup>
                        <col style="width: 11%;" />
                        <col style="width: 13%;" />
                        <col style="width: 32%;" />
                        <col style="width: 15%;" />
                        <col style="width: 14%;" />
                        <col style="width: 15%;" />
                    </colgroup>
                    <thead>
                        <tr>
                            <th class="border border-black font-bold bg-gray-50 leading-tight" :class="compact ? 'px-1 py-1' : 'px-1.5 py-1.5'">Kode</th>
                            <th class="border border-black font-bold bg-gray-50 leading-tight" :class="compact ? 'px-1 py-1' : 'px-1.5 py-1.5'">Kode Item</th>
                            <th class="border border-black font-bold bg-gray-50 leading-tight" :class="compact ? 'px-1 py-1' : 'px-1.5 py-1.5'">Nama Barang</th>
                            <th class="border border-black font-bold bg-gray-50 text-right leading-tight" :class="compact ? 'px-1 py-1' : 'px-1.5 py-1.5'">Harga Pokok</th>
                            <th class="border border-black font-bold bg-gray-50 text-center leading-tight" :class="compact ? 'px-1 py-1' : 'px-1.5 py-1.5'">Selisih/<br>Koreksi</th>
                            <th class="border border-black font-bold bg-gray-50 text-right leading-tight" :class="compact ? 'px-1 py-1' : 'px-1.5 py-1.5'">Harga</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, rIdx) in group.rows" :key="rIdx">
                            <td class="px-1.5 py-1 border border-black whitespace-nowrap">{{ row.unit_code || '-' }}</td>
                            <td class="px-1.5 py-1 border border-black tabular-nums whitespace-nowrap">{{ row.item_code || '-' }}</td>
                            <td class="px-1.5 py-1 border border-black">{{ row.item_name || '-' }}</td>
                            <td class="px-1.5 py-1 border border-black text-right tabular-nums whitespace-nowrap">{{ formatTableRp(row.price || 0) }}</td>
                            <td class="px-1.5 py-1 border border-black text-center font-bold tabular-nums" :class="diffCellClass(row.diff)">{{ row.diff ?? 0 }}</td>
                            <td class="px-1.5 py-1 border border-black text-right font-bold tabular-nums whitespace-nowrap">{{ formatTableRp(row.total) }}</td>
                        </tr>
                        <tr class="font-bold bg-white">
                            <td colspan="5" class="px-1.5 py-1.5 border border-black text-center">
                                {{ groupSumTotal(group.rows) >= 0 ? `Total NBL ${group.label || ''}` : `Total NBH ${group.label || ''}` }}
                            </td>
                            <td class="px-1.5 py-1.5 border border-black text-right tabular-nums whitespace-nowrap">{{ formatTableRp(groupSumTotal(group.rows)) }}</td>
                        </tr>
                    </tbody>
                </table>

                <!-- Template 1: Stock Opname Lengkap -->
                <table v-else class="w-full table-fixed border-collapse text-left bg-white text-black border border-black" :class="compact ? 'text-[8px]' : 'text-[10.5px]'">
                    <colgroup>
                        <col style="width: 11%;" />
                        <col style="width: 21%;" />
                        <col style="width: 7%;" />
                        <col style="width: 10%;" />
                        <col style="width: 8%;" />
                        <col style="width: 8%;" />
                        <col style="width: 12%;" />
                        <col style="width: 11%;" />
                        <col style="width: 12%;" />
                    </colgroup>
                    <thead>
                        <tr>
                            <th class="border border-black font-bold bg-gray-50 leading-tight" :class="compact ? 'px-1 py-1' : 'px-1.5 py-1.5'">Kode Item</th>
                            <th class="border border-black font-bold bg-gray-50 leading-tight" :class="compact ? 'px-1 py-1' : 'px-1.5 py-1.5'">Nama Barang</th>
                            <th class="border border-black font-bold bg-gray-50 text-center leading-tight" :class="compact ? 'px-1 py-1' : 'px-1.5 py-1.5'">Imei</th>
                            <th class="border border-black font-bold bg-gray-50 leading-tight" :class="compact ? 'px-1 py-1' : 'px-1.5 py-1.5'">Tgl<br v-if="compact" /> Create</th>
                            <th class="border border-black font-bold bg-gray-50 text-right leading-tight" :class="compact ? 'px-1 py-1' : 'px-1.5 py-1.5'">Saldo<br />Akhir</th>
                            <th class="border border-black font-bold bg-gray-50 text-right leading-tight" :class="compact ? 'px-1 py-1' : 'px-1.5 py-1.5'">Saldo<br />Real</th>
                            <th class="border border-black font-bold bg-gray-50 text-center leading-tight" :class="compact ? 'px-1 py-1' : 'px-1.5 py-1.5'">Selisih/<br />Koreksi</th>
                            <th class="border border-black font-bold bg-gray-50 text-right leading-tight" :class="compact ? 'px-1 py-1' : 'px-1.5 py-1.5'">Harga</th>
                            <th class="border border-black font-bold bg-gray-50 text-right leading-tight" :class="compact ? 'px-1 py-1' : 'px-1.5 py-1.5'">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, rIdx) in group.rows" :key="rIdx">
                            <td class="px-1.5 py-1 border border-black tabular-nums whitespace-nowrap">{{ row.item_code || '-' }}</td>
                            <td class="px-1.5 py-1 border border-black">{{ row.item_name || '-' }}</td>
                            <td class="px-1.5 py-1 border border-black text-center">{{ row.imei || '-' }}</td>
                            <td class="px-1.5 py-1 border border-black text-right whitespace-nowrap">{{ row.created_date || '-' }}</td>
                            <td class="px-1.5 py-1 border border-black text-right tabular-nums">{{ row.system_stock ?? 0 }}</td>
                            <td class="px-1.5 py-1 border border-black text-right tabular-nums">{{ row.real_stock ?? 0 }}</td>
                            <td class="px-1.5 py-1 border border-black text-center font-bold tabular-nums" :class="diffCellClass(row.diff)">{{ row.diff ?? 0 }}</td>
                            <td class="px-1.5 py-1 border border-black text-right tabular-nums whitespace-nowrap">{{ formatTableRp(row.price || 0) }}</td>
                            <td class="px-1.5 py-1 border border-black text-right font-bold tabular-nums whitespace-nowrap">{{ formatTableRp(row.total) }}</td>
                        </tr>
                        <tr class="font-bold bg-white">
                            <td colspan="6" class="px-1.5 py-1.5 border border-black text-center uppercase">
                                {{ groupSumTotal(group.rows) >= 0 ? `Total NBL ${group.label || ''}` : `Total NBH ${group.label || ''}` }}
                            </td>
                            <td class="px-1.5 py-1.5 border border-black text-center tabular-nums" :class="diffCellClass(groupSumDiff(group.rows))">{{ groupSumDiff(group.rows) }}</td>
                            <td class="px-1.5 py-1.5 border border-black"></td>
                            <td class="px-1.5 py-1.5 border border-black text-right tabular-nums whitespace-nowrap">{{ formatTableRp(groupSumTotal(group.rows)) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="(group.image_urls || []).length > 0" class="space-y-2 pt-1">
                <img
                    v-for="(imgUrl, imgIdx) in group.image_urls"
                    :key="imgIdx"
                    :src="imgUrl"
                    alt="Lampiran BAP"
                    class="mx-auto block max-w-full object-contain"
                    :class="compact ? 'max-h-72' : 'max-h-[460px]'"
                />
            </div>
        </div>

        <div v-if="hasAnyTableRows" class="overflow-x-auto">
            <table class="w-full border-collapse table-fixed bg-white text-black border border-black" :class="compact ? 'text-[9px]' : 'text-[10.5px]'">
                <tbody>
                    <tr class="font-bold">
                        <td class="px-1.5 py-1.5 border border-black text-center uppercase">
                            {{ grandItemsTotal >= 0 ? 'Total NBL' : 'Total NBH' }}
                        </td>
                        <td
                            class="px-1.5 py-1.5 border border-black text-right tabular-nums whitespace-nowrap"
                            :style="{ width: isRingkasTemplate ? '15%' : '12%' }"
                        >
                            {{ formatTableRp(grandItemsTotal) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Klarifikasi NBH / Narasi Pengembalian & Penanggung Jawab -->
        <p v-if="(bap.loss_narrative || '').trim() !== ''" class="text-justify whitespace-pre-line text-gray-900">
            {{ bap.loss_narrative }}
        </p>
        <p v-else-if="Number(bap.total_loss || 0) > 0" class="text-justify">
            Berdasarkan hasil klarifikasi tersebut internal audit melakukan pengolahan data dan terdapat selisih Nilai Barang Hilang sebesar&nbsp;<strong class="text-gray-900">{{ formatRp(bap.total_loss) }}</strong>.
        </p>

        <div v-if="responsibles.length > 0" class="space-y-1">
            <div>Yang akan bertanggung jawab :</div>
            <table class="ml-3 text-left">
                <tbody>
                    <tr v-for="(person, idx) in responsibles" :key="idx">
                        <td class="pr-2 py-0.5 text-gray-700">{{ idx + 1 }}.</td>
                        <td class="pr-3 py-0.5 font-semibold text-gray-900">{{ person.name }}</td>
                        <td class="pr-3 py-0.5 text-gray-700">({{ formatPct(person.percentage) }}%)</td>
                        <td class="py-0.5 font-semibold text-gray-900">{{ formatRp(person.amount) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p class="pt-1">Demikian berita acara ini dibuat dengan yang sebenarnya.</p>

        <!-- Blok Tanda Tangan (Aligned Multi-Column Header) -->
        <div class="pt-3 space-y-3">
            <div>{{ bap.city || '—' }}, {{ bap.bap_date_label || '—' }}</div>

            <table class="w-full text-center border-collapse">
                <tbody>
                    <tr>
                        <td
                            :colspan="leftColCount"
                            class="align-top pb-1 text-gray-700"
                            :class="compact ? 'text-[10px]' : 'text-[11px]'"
                        >
                            Disetujui Oleh,
                        </td>
                        <td
                            class="align-top pb-1 text-gray-700 leading-snug"
                            :class="compact ? 'text-[10px]' : 'text-[11px]'"
                        >
                            Mengetahui,<br />
                            <strong class="text-gray-900">{{ entityName }}</strong>
                        </td>
                    </tr>
                    <tr>
                        <template v-if="signers.length > 0">
                            <td
                                v-for="(person, idx) in signers.slice(0, 3)"
                                :key="`sig-${idx}`"
                                class="px-2 align-bottom"
                                :style="{ width: `${100 / (leftColCount + 1)}%` }"
                            >
                                <div :class="compact ? 'h-12' : 'h-16'"></div>
                                <div class="w-full max-w-[130px] mx-auto border-b border-gray-800 pb-0.5 font-bold text-gray-900 leading-snug">
                                    {{ person.name }}
                                </div>
                                <div class="text-gray-600 mt-0.5" :class="compact ? 'text-[10px]' : 'text-[11px]'">
                                    {{ person.position }}
                                </div>
                            </td>
                        </template>
                        <td v-else class="px-2 align-bottom" style="width: 50%;">
                            <div :class="compact ? 'h-12' : 'h-16'"></div>
                            <div class="w-4/5 mx-auto border-b border-gray-800 pb-0.5">&nbsp;</div>
                            <div class="text-gray-600 mt-0.5" :class="compact ? 'text-[10px]' : 'text-[11px]'">
                                Pimpinan Unit
                            </div>
                        </td>

                        <td
                            class="px-2 align-bottom"
                            :style="{ width: `${100 / (leftColCount + 1)}%` }"
                        >
                            <div class="flex items-end justify-center pb-1" :class="compact ? 'h-12' : 'h-16'">
                                <img
                                    v-if="bap.auditor_signature_url"
                                    :src="bap.auditor_signature_url"
                                    alt="TTD Auditor"
                                    class="object-contain"
                                    :class="compact ? 'max-h-11 max-w-[100px]' : 'max-h-14 max-w-[130px]'"
                                />
                            </div>
                            <div class="w-full max-w-[130px] mx-auto border-b border-gray-800 pb-0.5 font-bold text-gray-900 leading-snug">
                                {{ bap.auditor_name || '—' }}
                            </div>
                            <div class="text-gray-600 mt-0.5" :class="compact ? 'text-[10px]' : 'text-[11px]'">
                                {{ bap.auditor_position || 'Team Internal Audit' }}
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>

            <div
                v-for="(extraRow, rIdx) in extraSignerRows"
                :key="`extra-sig-row-${rIdx}`"
                class="flex flex-wrap justify-center gap-x-6 gap-y-3 pt-2"
            >
                <div
                    v-for="(person, idx) in extraRow"
                    :key="`extra-sig-${rIdx}-${idx}`"
                    class="text-center px-2"
                    :class="compact ? 'w-28' : 'w-36'"
                >
                    <div :class="compact ? 'h-12' : 'h-16'"></div>
                    <div class="w-full max-w-[130px] mx-auto border-b border-gray-800 pb-0.5 font-bold text-gray-900 leading-snug">
                        {{ person.name }}
                    </div>
                    <div class="text-gray-600 mt-0.5" :class="compact ? 'text-[10px]' : 'text-[11px]'">
                        {{ person.position }}
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
