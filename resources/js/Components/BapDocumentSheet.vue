<script setup>
import { computed } from 'vue';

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

const itemGroups = computed(() =>
    (props.bap.item_groups || []).filter((g) => (g.rows || []).length > 0)
);

const responsibles = computed(() =>
    (props.bap.responsibles || []).filter((r) => (r.name || '').trim() !== '')
);

const leftColCount = computed(() => Math.max(1, responsibles.value.length));

const formatRp = (val) => 'Rp. ' + Math.abs(Number(val || 0)).toLocaleString('id-ID') + ',-';

const formatTableRp = (val) => {
    const num = Number(val || 0);
    return `${num < 0 ? '-Rp ' : 'Rp '}${Math.abs(num).toLocaleString('id-ID')}`;
};

const formatPct = (val) => {
    const num = Number(val || 0);
    return Number.isInteger(num) ? String(num) : num.toFixed(2).replace(/\.?0+$/, '');
};

const groupSumDiff = (rows) => (rows || []).reduce((acc, r) => acc + Number(r.diff || 0), 0);
const groupSumTotal = (rows) => (rows || []).reduce((acc, r) => acc + Number(r.total || 0), 0);
</script>

<template>
    <div
        class="bg-white text-black border border-gray-200 rounded-lg"
        style="font-family: Arial, Helvetica, sans-serif;"
        :class="compact ? 'p-5 text-[11px] leading-relaxed space-y-4' : 'p-8 sm:p-12 text-xs leading-relaxed space-y-5'"
    >
        <!-- Kop Surat Badan Usaha (Centered 3-column symmetry + double rule) -->
        <div class="border-b-[2.5px] border-gray-900 pb-0.5">
            <div class="border-b border-gray-900 pb-2.5 grid items-center gap-2" :class="logoUrl ? 'grid-cols-[22%_56%_22%]' : 'grid-cols-1'">
                <div v-if="logoUrl" class="flex items-center justify-start">
                    <img
                        :src="logoUrl"
                        :alt="entityName"
                        class="object-contain"
                        :class="compact ? 'max-h-9 max-w-[90px]' : 'max-h-12 max-w-[130px]'"
                    />
                </div>
                <div class="text-center">
                    <div class="font-bold uppercase tracking-wide text-gray-900 leading-tight" :class="compact ? 'text-xs' : 'text-base'">
                        {{ entityName }}
                    </div>
                    <div v-if="entityAddress" class="text-gray-600 mt-0.5" :class="compact ? 'text-[9.5px]' : 'text-[11px]'">
                        {{ entityAddress }}
                    </div>
                    <div v-if="entityPhone" class="text-gray-600" :class="compact ? 'text-[9.5px]' : 'text-[11px]'">
                        No. Telp. {{ entityPhone }}
                    </div>
                </div>
                <div v-if="logoUrl"></div>
            </div>
        </div>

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
            <div class="font-bold uppercase text-black" :class="compact ? 'text-[10px]' : 'text-[11px]'">
                {{ group.label || 'RINCIAN ITEM' }}
            </div>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-left bg-white text-black border border-black" :class="compact ? 'text-[9px]' : 'text-[10.5px]'">
                    <thead>
                        <tr>
                            <th class="px-1.5 py-1.5 border border-black font-bold bg-white whitespace-nowrap">Kode Item</th>
                            <th class="px-1.5 py-1.5 border border-black font-bold bg-white">Nama Barang</th>
                            <th class="px-1.5 py-1.5 border border-black font-bold bg-white text-center">Imei</th>
                            <th class="px-1.5 py-1.5 border border-black font-bold bg-white whitespace-nowrap">Tgl Create</th>
                            <th class="px-1.5 py-1.5 border border-black font-bold bg-white text-right whitespace-nowrap">Saldo Akhir</th>
                            <th class="px-1.5 py-1.5 border border-black font-bold bg-white text-right whitespace-nowrap">Saldo Real</th>
                            <th class="px-1.5 py-1.5 border border-black font-bold bg-white text-right whitespace-nowrap">Selisih/Koreksi</th>
                            <th class="px-1.5 py-1.5 border border-black font-bold bg-white text-right">Harga</th>
                            <th class="px-1.5 py-1.5 border border-black font-bold bg-white text-right">TOTAL</th>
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
                            <td class="px-1.5 py-1 border border-black text-right font-bold tabular-nums">{{ row.diff ?? 0 }}</td>
                            <td class="px-1.5 py-1 border border-black text-right tabular-nums whitespace-nowrap">{{ Number(row.price || 0).toLocaleString('id-ID') }}</td>
                            <td class="px-1.5 py-1 border border-black text-right font-bold tabular-nums whitespace-nowrap">{{ formatTableRp(row.total) }}</td>
                        </tr>
                        <tr class="font-bold bg-white">
                            <td colspan="6" class="px-1.5 py-1.5 border border-black text-center">TOTAL NBH</td>
                            <td class="px-1.5 py-1.5 border border-black text-right tabular-nums">{{ groupSumDiff(group.rows) }}</td>
                            <td class="px-1.5 py-1.5 border border-black"></td>
                            <td class="px-1.5 py-1.5 border border-black text-right tabular-nums whitespace-nowrap">{{ formatTableRp(groupSumTotal(group.rows)) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Klarifikasi NBH & Penanggung Jawab -->
        <p v-if="Number(bap.total_loss || 0) > 0" class="text-justify">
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
                            class="align-bottom pb-1 text-gray-700"
                            :class="compact ? 'text-[10px]' : 'text-[11px]'"
                        >
                            Disetujui Oleh,
                        </td>
                        <td
                            class="align-bottom pb-1 text-gray-700 leading-snug"
                            :class="compact ? 'text-[10px]' : 'text-[11px]'"
                        >
                            Mengetahui,<br />
                            <strong class="text-gray-900">{{ entityName }}</strong>
                        </td>
                    </tr>
                    <tr>
                        <template v-if="responsibles.length > 0">
                            <td
                                v-for="(person, idx) in responsibles"
                                :key="`sig-${idx}`"
                                class="px-2 align-bottom"
                                :style="{ width: `${100 / (leftColCount + 1)}%` }"
                            >
                                <div :class="compact ? 'h-12' : 'h-16'"></div>
                                <div class="w-4/5 mx-auto border-b border-gray-800 pb-0.5 font-bold text-gray-900">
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
                            <div class="w-4/5 mx-auto border-b border-gray-800 pb-0.5 font-bold text-gray-900">
                                {{ bap.auditor_name || '—' }}
                            </div>
                            <div class="text-gray-600 mt-0.5" :class="compact ? 'text-[10px]' : 'text-[11px]'">
                                {{ bap.auditor_position || 'Team Internal Audit' }}
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
