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
            <!-- Top Action Bar -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="flex items-start gap-3">
                    <Link
                        :href="route('audit-checklists.index')"
                        class="mt-0.5 inline-flex items-center px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 transition-colors shrink-0"
                    >
                        ← Kembali
                    </Link>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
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
                        <p class="text-xs text-gray-500 mt-1">
                            {{ checklist.template_name }} &bull; {{ checklist.store_name }}
                            <span v-if="checklist.store_code">({{ checklist.store_code }})</span>
                            &bull; {{ checklist.check_date_display }}
                        </p>
                    </div>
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

            <!-- Metadata Card -->
            <div class="bg-white rounded-lg border border-gray-200 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-2.5 text-xs">
                <div>
                    <span class="text-gray-500">Unit / Lokasi:</span>
                    <span class="font-medium text-gray-900 ml-1.5">
                        {{ checklist.store_name }}
                        <span v-if="checklist.store_code" class="text-gray-500 font-normal">({{ checklist.store_code }})</span>
                    </span>
                </div>
                <div>
                    <span class="text-gray-500">Badan Usaha:</span>
                    <span class="font-medium text-gray-900 ml-1.5">{{ checklist.business_entity || '-' }}</span>
                </div>
                <div>
                    <span class="text-gray-500">Tanggal Pemeriksaan:</span>
                    <span class="font-medium text-gray-900 ml-1.5 tabular-nums">{{ checklist.check_date_display }}</span>
                </div>
                <div>
                    <span class="text-gray-500">Auditor:</span>
                    <span class="font-medium text-gray-900 ml-1.5">{{ checklist.auditor_name }}</span>
                </div>
                <div>
                    <span class="text-gray-500">PIC Unit / Auditee:</span>
                    <span class="font-medium text-gray-900 ml-1.5">{{ checklist.auditee_pic || '-' }}</span>
                </div>
                <div>
                    <span class="text-gray-500">Tautan Surat Tugas:</span>
                    <span class="font-medium text-gray-900 ml-1.5">{{ checklist.audit_number || '-' }}</span>
                </div>
            </div>

            <!-- Failed Items Callout (only shown if any Tidak Sesuai items exist) -->
            <div
                v-if="checklist.failed_items && checklist.failed_items.length"
                class="bg-white rounded-lg border border-gray-200 border-l-4 border-l-red-700 overflow-hidden"
            >
                <div class="px-4 py-2.5 bg-gray-50 border-b border-gray-200 flex items-center justify-between">
                    <h2 class="text-xs font-semibold text-gray-900 uppercase tracking-wider">
                        Ringkasan Item Tidak Sesuai ({{ checklist.failed_items.length }})
                    </h2>
                </div>
                <div class="divide-y divide-gray-100 text-xs">
                    <div
                        v-for="fi in checklist.failed_items"
                        :key="fi.no"
                        class="px-4 py-2.5 flex flex-col sm:flex-row sm:items-start sm:justify-between gap-1.5"
                    >
                        <div>
                            <div class="text-gray-900 font-medium">
                                <span class="text-gray-400 tabular-nums mr-1.5">{{ fi.no }}.</span>
                                {{ fi.label }}
                            </div>
                            <div class="text-[11px] text-gray-500 mt-0.5">
                                {{ fi.section_label }}
                            </div>
                        </div>
                        <div v-if="fi.note" class="text-xs text-red-800 sm:text-right sm:max-w-xs shrink-0">
                            Catatan: {{ fi.note }}
                        </div>
                    </div>
                </div>
            </div>

            <!-- Full Checklist Table -->
            <div class="bg-white rounded-lg border border-gray-200 overflow-hidden">
                <div class="overflow-x-auto">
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
                                    </td>
                                    <td class="px-4 py-2.5 text-center whitespace-nowrap align-top">
                                        <span
                                            class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium"
                                            :class="item.answer === 'VERIFIED'
                                                ? 'bg-blue-50 text-blue-700 border border-blue-200'
                                                : item.answer === 'NOT_VERIFIED'
                                                    ? 'bg-red-600 text-white'
                                                    : 'bg-gray-100 text-gray-700 border border-gray-300'"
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
                <div class="text-xs font-semibold text-gray-900 uppercase tracking-wider">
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
