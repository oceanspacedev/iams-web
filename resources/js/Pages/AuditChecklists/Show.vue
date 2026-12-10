<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';

const props = defineProps({
    checklist: {
        type: Object,
        required: true,
    },
});

const confirmDelete = ref(false);
const showHistory = ref((props.checklist.histories?.length || 0) > 1);

const sectionStartNumbers = computed(() => {
    const starts = [];
    let cur = 1;
    for (const sec of props.checklist.responses || []) {
        starts.push(cur);
        cur += (sec.items || []).length;
    }
    return starts;
});

const formatScore = (val) =>
    `${Number(val || 0).toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;

const answerText = (answer) => {
    if (answer === 'VERIFIED') return '✓ Sesuai';
    if (answer === 'NOT_VERIFIED') return '✗ Tidak Sesuai';
    if (answer === 'NA') return 'N/A';
    return 'Belum Diisi';
};

const handleDelete = () => {
    confirmDelete.value = false;
    router.delete(route('audit-checklists.destroy', props.checklist.id));
};
</script>

<template>
    <Head :title="`Detail Ceklis ${checklist.checklist_number}`" />

    <AppLayout :title="`Detail Ceklis ${checklist.checklist_number}`">
        <div class="space-y-4">
            <!-- Top Action Bar (Clean Breadcrumb + Right Actions) -->
            <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2 text-xs text-gray-500 mb-1">
                        <Link :href="route('audit-checklists.index')" class="hover:text-blue-600 transition-colors">
                            Form Ceklis Audit
                        </Link>
                        <span>/</span>
                        <span class="text-gray-900 font-medium tabular-nums">{{ checklist.checklist_number }}</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight tabular-nums">
                            {{ checklist.checklist_number }}
                        </h1>
                        <span
                            class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium"
                            :class="checklist.status === 'COMPLETED'
                                ? 'bg-blue-50 text-blue-700 border border-blue-200'
                                : 'bg-gray-100 text-gray-700 border border-gray-300'"
                        >
                            {{ checklist.status_label }}
                        </span>
                    </div>
                    <p class="text-xs text-gray-500 mt-0.5">
                        {{ checklist.template_name }} &bull; {{ checklist.store_name }}
                        <span v-if="checklist.store_code">({{ checklist.store_code }})</span>
                        &bull; {{ checklist.check_date_display }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <Link
                        :href="route('audit-checklists.edit', checklist.id)"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-800 hover:bg-gray-50 transition-colors"
                    >
                        Edit
                    </Link>

                    <a
                        :href="route('audit-checklists.export-excel', checklist.id)"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-800 hover:bg-gray-50 transition-colors"
                    >
                        Download Excel
                    </a>

                    <a
                        :href="route('audit-checklists.export-pdf', checklist.id)"
                        class="px-3.5 py-1.5 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors"
                    >
                        Download PDF
                    </a>

                    <button
                        type="button"
                        @click="confirmDelete = true"
                        class="px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 bg-white text-red-600 hover:bg-red-50 transition-colors cursor-pointer"
                    >
                        Hapus
                    </button>
                </div>
            </div>

            <!-- Monochrome Compliance Summary Strip -->
            <div class="bg-white rounded-lg border border-gray-200 grid grid-cols-2 sm:grid-cols-5 divide-y sm:divide-y-0 sm:divide-x divide-gray-200">
                <div class="px-4 py-3">
                    <div class="text-[11px] text-gray-500 uppercase tracking-wide">Skor Kepatuhan</div>
                    <div class="text-base font-semibold text-gray-900 tabular-nums mt-0.5">
                        {{ formatScore(checklist.compliance_score) }}
                    </div>
                </div>
                <div class="px-4 py-3">
                    <div class="text-[11px] text-gray-500 uppercase tracking-wide">Item Terisi</div>
                    <div class="text-base font-semibold text-gray-900 tabular-nums mt-0.5">
                        {{ checklist.answered_items }} / {{ checklist.total_items }}
                    </div>
                </div>
                <div class="px-4 py-3">
                    <div class="text-[11px] text-gray-500 uppercase tracking-wide">Sesuai (✓)</div>
                    <div class="text-base font-semibold text-gray-900 tabular-nums mt-0.5">
                        {{ checklist.verified_count }}
                    </div>
                </div>
                <div class="px-4 py-3">
                    <div class="text-[11px] text-gray-500 uppercase tracking-wide">Tidak Sesuai (✗)</div>
                    <div
                        class="text-base font-semibold tabular-nums mt-0.5"
                        :class="checklist.not_verified_count > 0 ? 'text-red-700' : 'text-gray-900'"
                    >
                        {{ checklist.not_verified_count }}
                    </div>
                </div>
                <div class="px-4 py-3">
                    <div class="text-[11px] text-gray-500 uppercase tracking-wide">N/A</div>
                    <div class="text-base font-semibold text-gray-900 tabular-nums mt-0.5">
                        {{ checklist.na_count }}
                    </div>
                </div>
            </div>

            <!-- Metadata Card (Clean 3x2 Label-above-Value Grid) -->
            <div class="bg-white rounded-lg border border-gray-200 p-4 sm:p-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-4">
                <div>
                    <div class="text-[11px] font-medium text-gray-500">
                        {{ checklist.target_type === 'business_entity' ? 'Badan Usaha' : 'Unit / Lokasi' }}
                    </div>
                    <div class="text-xs font-semibold text-gray-900 mt-0.5">
                        {{ checklist.store_name }}
                        <span v-if="checklist.store_code" class="text-gray-500 font-normal">({{ checklist.store_code }})</span>
                    </div>
                </div>
                <div v-if="checklist.target_type !== 'business_entity'">
                    <div class="text-[11px] font-medium text-gray-500">Badan Usaha</div>
                    <div class="text-xs font-semibold text-gray-900 mt-0.5">{{ checklist.business_entity || '-' }}</div>
                </div>
                <div v-else>
                    <div class="text-[11px] font-medium text-gray-500">Tipe Audit</div>
                    <div class="text-xs font-semibold text-gray-900 mt-0.5">{{ checklist.audit_mode || 'Standar' }}</div>
                </div>
                <div>
                    <div class="text-[11px] font-medium text-gray-500">Tanggal Pemeriksaan</div>
                    <div class="text-xs font-semibold text-gray-900 mt-0.5 tabular-nums">
                        {{ checklist.check_date_display }}
                        <span v-if="checklist.audit_mode && checklist.target_type !== 'business_entity'" class="text-gray-500 font-normal">&bull; {{ checklist.audit_mode }}</span>
                    </div>
                </div>
                <div>
                    <div class="text-[11px] font-medium text-gray-500">Auditor</div>
                    <div class="text-xs font-semibold text-gray-900 mt-0.5">{{ checklist.auditor_name }}</div>
                </div>
                <div>
                    <div class="text-[11px] font-medium text-gray-500">PIC Unit / Auditee</div>
                    <div class="text-xs font-semibold text-gray-900 mt-0.5">{{ checklist.auditee_pic || '-' }}</div>
                </div>
                <div>
                    <div class="text-[11px] font-medium text-gray-500">Tautan Surat Tugas</div>
                    <div class="text-xs font-semibold text-gray-900 mt-0.5">{{ checklist.audit_number || '-' }}</div>
                </div>
            </div>

            <!-- Compact Collapsible History Card (Always Visible Right Above Items) -->
            <div class="bg-white rounded-lg border border-gray-200 overflow-hidden">
                <button
                    type="button"
                    @click="showHistory = !showHistory"
                    class="w-full px-4 py-2.5 bg-slate-50 flex flex-wrap items-center justify-between gap-2 text-xs text-left hover:bg-gray-100/70 transition-colors cursor-pointer"
                >
                    <div class="flex flex-wrap items-center gap-2 min-w-0">
                        <span class="font-semibold text-gray-900">
                            Riwayat Perubahan ({{ checklist.histories?.length || 0 }})
                        </span>
                        <span
                            v-if="checklist.histories && checklist.histories.length"
                            class="text-[11px] text-gray-500 truncate"
                        >
                            &bull; Terakhir oleh <strong class="font-medium text-gray-800">{{ checklist.histories[0].user_name }}</strong>
                            ({{ checklist.histories[0].created_at }})
                        </span>
                    </div>
                    <span class="text-[11px] font-medium text-blue-600 shrink-0">
                        {{ showHistory ? 'Sembunyikan' : 'Lihat Rincian' }}
                    </span>
                </button>

                <div v-if="showHistory" class="divide-y divide-gray-100 text-xs border-t border-gray-200">
                    <div
                        v-if="!checklist.histories || !checklist.histories.length"
                        class="px-4 py-3 text-gray-500"
                    >
                        Belum ada catatan perubahan.
                    </div>
                    <div v-else v-for="h in checklist.histories" :key="h.id" class="px-4 py-3 space-y-1.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="font-semibold text-gray-900">{{ h.user_name }}</span>
                                <span class="px-1.5 py-0.5 text-[10px] font-medium rounded bg-gray-100 text-gray-700 border border-gray-200">
                                    {{ h.action === 'CREATED' ? 'Dibuat' : 'Diperbarui' }}
                                </span>
                            </div>
                            <span class="text-[11px] text-gray-400 tabular-nums">{{ h.created_at }}</span>
                        </div>
                        <div class="text-gray-700">{{ h.summary }}</div>
                        <ul v-if="h.changes && h.changes.length" class="pl-3 border-l-2 border-gray-200 space-y-0.5 text-[11px] text-gray-600">
                            <li v-for="(c, cIdx) in h.changes" :key="cIdx">
                                <span class="text-gray-800 font-medium">{{ c.label }}:</span>
                                <span class="text-gray-400">{{ c.from }}</span>
                                <span class="mx-1">&rarr;</span>
                                <span class="text-gray-900 font-medium">{{ c.to }}</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- Failed Items Callout -->
            <div
                v-if="checklist.failed_items && checklist.failed_items.length"
                class="bg-white rounded-lg border border-red-200 overflow-hidden"
            >
                <div class="px-4 py-2.5 bg-red-50/70 border-b border-red-100 flex items-center justify-between">
                    <h2 class="text-xs font-semibold text-red-900">
                        Item Tidak Sesuai ({{ checklist.failed_items.length }})
                    </h2>
                </div>
                <div class="divide-y divide-gray-100 text-xs">
                    <div
                        v-for="fi in checklist.failed_items"
                        :key="fi.no"
                        class="px-4 py-2.5 space-y-1"
                    >
                        <div class="text-gray-900 font-medium">
                            <span class="text-gray-400 tabular-nums mr-1.5">{{ fi.no }}.</span>
                            {{ fi.label }}
                            <span class="text-[11px] font-normal text-gray-500 ml-1.5">({{ fi.section_label }})</span>
                        </div>
                        <div v-if="fi.note" class="text-xs text-red-700 pl-5">
                            Catatan: {{ fi.note }}
                        </div>
                    </div>
                </div>
            </div>

            <!-- Full Checklist Table -->
            <div class="bg-white rounded-lg border border-gray-200 overflow-hidden">
                <!-- Mobile Stacked Card View -->
                <div class="md:hidden divide-y divide-gray-200">
                    <template v-for="(sec, sIdx) in checklist.responses" :key="`m-${sIdx}`">
                        <div class="px-3.5 py-2 bg-gray-100 text-xs font-semibold text-gray-900 border-y border-gray-200 first:border-t-0">
                            {{ String.fromCharCode(65 + (sIdx % 26)) }}. {{ sec.title }}
                        </div>
                        <div
                            v-for="(item, iIdx) in sec.items"
                            :key="`m-${sIdx}-${iIdx}`"
                            class="px-3.5 py-2.5 space-y-1.5 text-xs"
                            :class="item.answer === 'NOT_VERIFIED' ? 'bg-red-50/40' : ''"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="flex items-start gap-2 min-w-0">
                                    <span class="text-gray-400 tabular-nums shrink-0">{{ sectionStartNumbers[sIdx] + iIdx }}.</span>
                                    <span class="text-gray-900 leading-relaxed">
                                        {{ item.label }}
                                        <span
                                            v-if="item.is_manual"
                                            class="ml-1 inline-block px-1.5 py-0.5 text-[10px] font-medium rounded bg-gray-100 text-gray-600 border border-gray-200"
                                        >
                                            Manual
                                        </span>
                                    </span>
                                </div>
                                <span
                                    v-if="item.answer === 'VERIFIED'"
                                    class="text-[11px] font-medium text-gray-700 shrink-0"
                                >
                                    ✓ Sesuai
                                </span>
                                <span
                                    v-else-if="item.answer === 'NOT_VERIFIED'"
                                    class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-red-50 text-red-700 border border-red-200 shrink-0"
                                >
                                    ✗ Tidak Sesuai
                                </span>
                                <span
                                    v-else
                                    class="text-[11px] text-gray-500 shrink-0"
                                >
                                    {{ answerText(item.answer) }}
                                </span>
                            </div>
                            <div v-if="item.note" class="text-[11px] text-gray-600 pl-5">
                                Catatan: {{ item.note }}
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Desktop Table View -->
                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead class="bg-slate-50 text-slate-700 uppercase text-[11px] font-semibold tracking-wider border-b border-gray-200">
                            <tr>
                                <th class="px-4 py-3 text-center w-12">No</th>
                                <th class="px-4 py-3">Aspek / Kriteria Pemeriksaan</th>
                                <th class="px-4 py-3 text-center whitespace-nowrap w-32">Status</th>
                                <th class="px-4 py-3 w-72">Catatan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            <template v-for="(sec, sIdx) in checklist.responses" :key="sIdx">
                                <tr class="bg-gray-100/90 border-y border-gray-200">
                                    <td colspan="4" class="px-4 py-2 text-xs font-semibold text-gray-900">
                                        {{ String.fromCharCode(65 + (sIdx % 26)) }}. {{ sec.title }}
                                    </td>
                                </tr>
                                <tr
                                    v-for="(item, iIdx) in sec.items"
                                    :key="`${sIdx}-${iIdx}`"
                                    :class="item.answer === 'NOT_VERIFIED' ? 'bg-red-50/30' : ''"
                                >
                                    <td class="px-4 py-2.5 text-center text-gray-500 tabular-nums align-top">
                                        {{ sectionStartNumbers[sIdx] + iIdx }}
                                    </td>
                                    <td class="px-4 py-2.5 text-gray-900 leading-relaxed align-top">
                                        {{ item.label }}
                                        <span
                                            v-if="item.is_manual"
                                            class="ml-1.5 inline-block px-1.5 py-0.5 text-[10px] font-medium rounded bg-gray-100 text-gray-600 border border-gray-200"
                                        >
                                            Manual
                                        </span>
                                    </td>
                                    <td class="px-4 py-2.5 text-center whitespace-nowrap align-top">
                                        <span
                                            v-if="item.answer === 'VERIFIED'"
                                            class="text-xs font-medium text-gray-700"
                                        >
                                            ✓ Sesuai
                                        </span>
                                        <span
                                            v-else-if="item.answer === 'NOT_VERIFIED'"
                                            class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-red-50 text-red-700 border border-red-200"
                                        >
                                            ✗ Tidak Sesuai
                                        </span>
                                        <span
                                            v-else
                                            class="text-[11px] text-gray-500"
                                        >
                                            {{ answerText(item.answer) }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-2.5 text-gray-700 align-top">
                                        {{ item.note || '-' }}
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- General Notes -->
            <div
                v-if="checklist.general_notes"
                class="bg-white rounded-lg border border-gray-200 p-4 space-y-1.5"
            >
                <div class="text-xs font-semibold text-gray-900">
                    Catatan Umum / Kesimpulan
                </div>
                <p class="text-xs text-gray-700 whitespace-pre-line leading-relaxed">
                    {{ checklist.general_notes }}
                </p>
            </div>
        </div>

        <ConfirmModal
            :show="confirmDelete"
            title="Hapus Form Ceklis Audit"
            :message="`Hapus arsip ceklis &quot;${checklist.checklist_number}&quot; untuk ${checklist.store_name}?`"
            confirm-text="Ya, Hapus"
            type="danger"
            @confirm="handleDelete"
            @close="confirmDelete = false"
        />
    </AppLayout>
</template>
