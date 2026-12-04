<script setup>
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import SeverityBadge from '@/Components/SeverityBadge.vue';
import WorkflowTracker from '@/Components/WorkflowTracker.vue';
import { formatRupiah } from '@/Utils/currency';

const props = defineProps({
    finding: {
        type: Object,
        required: true,
    },
});

const formatDate = (dateString, fallback = '—') => {
    if (!dateString) return fallback;
    if (typeof dateString === 'string') {
        const match = dateString.trim().match(/^(\d{4})-(\d{2})-(\d{2})/);
        if (match) {
            const [, year, month, day] = match;
            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
            const mIdx = parseInt(month, 10) - 1;
            return `${parseInt(day, 10)} ${months[mIdx] || month} ${year}`;
        }
    }
    const date = new Date(dateString);
    if (isNaN(date.getTime())) return dateString;
    return new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(date);
};

import { ref } from 'vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';

const confirmModal = ref({
    show: false,
    title: '',
    message: '',
    confirmText: '',
    type: 'primary',
    action: null,
});

const openConfirm = (config) => {
    confirmModal.value = {
        show: true,
        title: config.title || 'Konfirmasi Tindakan',
        message: config.message || 'Apakah Anda yakin ingin melanjutkan?',
        confirmText: config.confirmText || 'Ya, Lanjutkan',
        type: config.type || 'primary',
        action: config.action,
    };
};

const handleConfirm = () => {
    if (confirmModal.value.action) {
        confirmModal.value.action();
    }
    confirmModal.value.show = false;
};

const isEditingRecommendation = ref(false);
const recommendationForm = useForm({
    recommendation: props.finding.recommendation || '',
});

const promptEditRecommendation = () => {
    openConfirm({
        title: 'Konfirmasi Edit Rekomendasi',
        message: 'Apakah Anda yakin ingin mengedit rekomendasi perbaikan untuk temuan audit ini?',
        confirmText: 'Ya, Edit Rekomendasi',
        type: 'primary',
        action: () => {
            isEditingRecommendation.value = true;
            recommendationForm.recommendation = props.finding.recommendation;
        },
    });
};

const promptSaveRecommendation = () => {
    openConfirm({
        title: 'Konfirmasi Simpan Rekomendasi',
        message: 'Apakah Anda yakin ingin menyimpan perubahan pada rekomendasi perbaikan ini?',
        confirmText: 'Ya, Simpan Perubahan',
        type: 'primary',
        action: () => {
            recommendationForm.patch(route('coordinator.findings.recommendation.update', props.finding.id), {
                preserveScroll: true,
                onSuccess: () => {
                    isEditingRecommendation.value = false;
                },
            });
        },
    });
};

// Form Review Severity (Koordinator)
const severityForm = useForm({
    severity: props.finding.severity || 'MINOR',
    severity_notes: props.finding.severity_notes || '',
    recommendation: props.finding.recommendation || '',
});

const submitSeverityReview = () => {
    severityForm.patch(route('coordinator.findings.review-severity', props.finding.id), {
        preserveScroll: true,
    });
};

const editingActionPlan = ref(!props.finding.action_plan?.action_plan);
const actionPlanForm = useForm({
    action_plan: props.finding.action_plan?.action_plan || '',
    pic: props.finding.action_plan?.pic || '',
    deadline: props.finding.action_plan?.deadline ? String(props.finding.action_plan.deadline).substring(0, 10) : '',
    notes: props.finding.action_plan?.response || '',
});

const submitActionPlan = () => {
    actionPlanForm.patch(route('coordinator.findings.action-plan.update', props.finding.id), {
        preserveScroll: true,
        onSuccess: () => {
            editingActionPlan.value = false;
        },
    });
};

const deleteFinding = () => {
    openConfirm({
        title: 'Hapus Temuan Audit (Finding)',
        message: 'Apakah Anda yakin ingin menghapus temuan audit ini beserta data terkait?',
        confirmText: 'Ya, Hapus Finding',
        type: 'danger',
        action: () => router.delete(route('coordinator.findings.destroy', props.finding.id)),
    });
};

const closeFinding = () => {
    openConfirm({
        title: 'Tutup Temuan Audit (Close Finding)',
        message: 'Temuan ini akan dinyatakan tuntas dan ditutup secara resmi (CLOSED). Tindakan ini juga akan menandai Action Plan terkait sebagai COMPLETED. Lanjutkan penutupan?',
        confirmText: 'Ya, Tutup Temuan (CLOSED)',
        type: 'success',
        action: () => router.patch(route('coordinator.findings.close', props.finding.id)),
    });
};
</script>

<template>
    <AppLayout :title="`Review Finding #${finding.id}`">
        <Head :title="`Review Finding #${finding.id} — Koordinator`" />

        <!-- Breadcrumbs & Actions -->
        <div class="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 text-xs text-gray-500 mb-1">
                    <Link :href="route('coordinator.findings.index')" class="hover:text-blue-600">Review Severity</Link>
                    <span>/</span>
                    <Link :href="route('coordinator.audits.show', finding.audit.id)" class="hover:text-blue-600 tabular-nums">{{ finding.audit.audit_number }}</Link>
                    <span>/</span>
                    <span class="text-gray-900 font-medium tabular-nums">Finding #{{ String(finding.id).padStart(4, '0') }}</span>
                </div>
                <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight flex items-center gap-3">
                    Finding #{{ String(finding.id).padStart(4, '0') }}
                    <SeverityBadge :severity="finding.severity" :show-timeline="true" />
                    <StatusBadge :status="finding.status" />
                </h1>
            </div>

            <div class="flex items-center gap-2">
                <Link
                    :href="route('coordinator.finding-qualities.create', { finding_id: finding.id, audit_id: finding.audit.id })"
                    class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-medium rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 transition-colors shadow-2xs"
                >
                    <svg class="w-3.5 h-3.5 text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    <span>Lapor Finding Quality</span>
                </Link>

                <button
                    v-if="finding.can_close"
                    @click="closeFinding"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-medium rounded bg-blue-600 text-white hover:bg-blue-700 transition-colors shadow-xs cursor-pointer"
                >
                    <span>Tutup Temuan (Close Finding)</span>
                </button>

                <button
                    @click="deleteFinding"
                    type="button"
                    class="inline-flex items-center px-3.5 py-2 text-xs font-medium rounded border border-red-200 text-red-600 hover:bg-red-50 transition-colors shadow-xs cursor-pointer"
                >
                    Hapus Finding
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 text-xs">
            <div class="lg:col-span-2 space-y-6">
                <!-- 1. Detail Finding -->
                <div class="bg-white rounded-lg border border-gray-200 p-5 shadow-xs space-y-4">
                    <h2 class="text-xs font-semibold uppercase tracking-wider text-gray-500 pb-2 border-b border-gray-100">
                        1. Temuan Audit (Finding)
                    </h2>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 bg-gray-50/70 p-3 rounded border border-gray-200/60">
                        <div>
                            <span class="text-gray-500 font-medium">Kategori &amp; Jenis Audit:</span>
                            <div class="font-semibold text-gray-900 mt-0.5">{{ finding.category }}</div>
                            <div v-if="finding.audit?.audit_type" class="text-[11px] text-blue-700 font-medium mt-0.5">{{ finding.audit.audit_type }}</div>
                        </div>
                        <div>
                            <span class="text-gray-500 font-medium">Kelompok Temuan:</span>
                            <div class="font-semibold text-gray-900 mt-0.5">{{ finding.finding_topic || '—' }}</div>
                        </div>
                        <div>
                            <span class="text-gray-500 font-medium">SOP / SE Acuan:</span>
                            <div class="font-semibold text-gray-900 mt-0.5">
                                {{ finding.sop ? `${finding.sop.code} - ${finding.sop.title}` : '—' }}
                            </div>
                        </div>
                    </div>

                    <div>
                        <div class="text-gray-500 font-medium mb-1">Uraian Temuan:</div>
                        <p class="text-gray-900 leading-relaxed bg-gray-50 p-3 rounded border border-gray-200 whitespace-pre-line">{{ finding.finding }}</p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div v-if="finding.auditor_opinion">
                            <div class="text-gray-500 font-medium mb-1">Opini Auditor:</div>
                            <p class="text-gray-800 leading-relaxed bg-gray-50 p-2.5 rounded border border-gray-200">{{ finding.auditor_opinion }}</p>
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <div class="text-gray-500 font-medium">Rekomendasi Perbaikan:</div>
                                <button
                                    v-if="!isEditingRecommendation"
                                    type="button"
                                    @click="promptEditRecommendation"
                                    class="text-[11px] text-blue-600 hover:text-blue-800 font-medium flex items-center gap-1 cursor-pointer"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                    </svg>
                                    Edit Rekomendasi
                                </button>
                            </div>

                            <form v-if="isEditingRecommendation" @submit.prevent="promptSaveRecommendation" class="space-y-2">
                                <textarea
                                    v-model="recommendationForm.recommendation"
                                    rows="3"
                                    required
                                    placeholder="Tuliskan rekomendasi perbaikan..."
                                    class="w-full text-xs rounded border-blue-400 focus:border-blue-600 focus:ring-1 focus:ring-blue-600 bg-white"
                                ></textarea>
                                <div class="flex items-center justify-end gap-2">
                                    <button
                                        type="button"
                                        @click="isEditingRecommendation = false"
                                        class="px-2.5 py-1 text-xs rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                                    >
                                        Batal
                                    </button>
                                    <button
                                        type="submit"
                                        :disabled="recommendationForm.processing"
                                        class="px-3 py-1 text-xs rounded bg-blue-600 text-white hover:bg-blue-700 font-medium disabled:opacity-50 cursor-pointer"
                                    >
                                        {{ recommendationForm.processing ? 'Menyimpan...' : 'Simpan Rekomendasi' }}
                                    </button>
                                </div>
                            </form>
                            <p v-else class="text-gray-800 leading-relaxed bg-gray-50 p-2.5 rounded border border-gray-200">
                                {{ finding.recommendation || '—' }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- 2. Komitmen Tindak Lanjut Toko -->
                <div class="bg-white rounded-lg border border-gray-200 p-5 shadow-xs space-y-4">
                    <div class="flex items-center justify-between pb-2 border-b border-gray-100">
                        <h2 class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                            2. Komitmen Tindak Lanjut Toko (Hasil Klarifikasi Lapangan)
                        </h2>
                        <div class="flex items-center gap-2">
                            <StatusBadge v-if="finding.action_plan" :status="finding.action_plan.status" />
                            <button
                                v-if="!editingActionPlan && finding.action_plan?.action_plan"
                                type="button"
                                @click="editingActionPlan = true"
                                class="text-xs text-blue-600 hover:text-blue-800 font-medium cursor-pointer"
                            >
                                Edit Tindak Lanjut
                            </button>
                        </div>
                    </div>

                    <form v-if="editingActionPlan" @submit.prevent="submitActionPlan" class="space-y-4">
                        <div>
                            <label class="block font-medium text-gray-700 mb-1">
                                Rencana Tindakan / Komitmen Perbaikan Toko <span class="text-red-500">*</span>
                            </label>
                            <textarea
                                v-model="actionPlanForm.action_plan"
                                rows="3"
                                required
                                placeholder="Tuliskan komitmen tindakan perbaikan yang disepakati dengan kepala toko / auditee..."
                                class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                            ></textarea>
                            <div v-if="actionPlanForm.errors.action_plan" class="text-red-600 text-[11px] mt-1">{{ actionPlanForm.errors.action_plan }}</div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block font-medium text-gray-700 mb-1">PIC / Penanggung Jawab Toko</label>
                                <input
                                    v-model="actionPlanForm.pic"
                                    type="text"
                                    placeholder="Contoh: Kepala Toko / Supervisor"
                                    class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                                />
                            </div>

                            <div>
                                <label class="block font-medium text-gray-700 mb-1">Target Tanggal Selesai (Deadline)</label>
                                <input
                                    v-model="actionPlanForm.deadline"
                                    type="date"
                                    class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 tabular-nums"
                                />
                            </div>
                        </div>

                        <div>
                            <label class="block font-medium text-gray-700 mb-1">Catatan Tambahan / Kesepakatan LHP</label>
                            <input
                                v-model="actionPlanForm.notes"
                                type="text"
                                placeholder="Catatan klarifikasi lapangan atau komitmen tambahan..."
                                class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                            />
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-2">
                            <button
                                v-if="finding.action_plan?.action_plan"
                                type="button"
                                @click="editingActionPlan = false"
                                class="px-3.5 py-1.5 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 font-medium"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="actionPlanForm.processing"
                                class="px-4 py-1.5 rounded bg-blue-600 text-white hover:bg-blue-700 font-medium disabled:opacity-50 shadow-xs"
                            >
                                {{ actionPlanForm.processing ? 'Menyimpan...' : 'Simpan Tindak Lanjut' }}
                            </button>
                        </div>
                    </form>

                    <div v-else-if="finding.action_plan?.action_plan" class="space-y-3">
                        <div class="bg-gray-50 p-3.5 rounded border border-gray-200">
                            <div class="text-gray-500 font-medium mb-1">Komitmen Tindakan Perbaikan:</div>
                            <p class="text-gray-900 leading-relaxed font-medium whitespace-pre-line">{{ finding.action_plan.action_plan }}</p>
                        </div>

                        <div class="grid grid-cols-2 gap-4 bg-gray-50/70 p-3 rounded border border-gray-200/60">
                            <div>
                                <span class="text-gray-500 font-medium">PIC:</span>
                                <div class="font-semibold text-gray-900 mt-0.5">{{ finding.action_plan.pic || '—' }}</div>
                            </div>
                            <div>
                                <span class="text-gray-500 font-medium">Target Deadline:</span>
                                <div class="tabular-nums font-semibold text-gray-900 mt-0.5">{{ formatDate(finding.action_plan.deadline, finding.severity === 'CONTINUOUS' ? 'Dalam Monitoring' : (finding.severity === 'KESESUAIAN' ? 'Tidak Ada Temuan' : '—')) }}</div>
                            </div>
                        </div>

                        <div v-if="finding.action_plan.response" class="text-gray-600 bg-gray-50 p-2.5 rounded border border-gray-200">
                            <span class="font-medium text-gray-700">Catatan: </span> {{ finding.action_plan.response }}
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Severity Review & Audit Info -->
            <div class="space-y-6">
                <!-- Severity Review Card (Koordinator Form) -->
                <div class="bg-white rounded-lg border border-gray-200 p-5 shadow-xs space-y-4">
                    <div class="flex items-center justify-between pb-2 border-b border-gray-100">
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-800">
                            Review Severity
                        </h3>
                        <span
                            v-if="finding.is_severity_locked"
                            class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-gray-100 text-gray-800 border border-gray-300"
                        >
                            Terkunci
                        </span>
                        <span
                            v-else
                            class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-300"
                        >
                            Pending Review
                        </span>
                    </div>

                    <div v-if="finding.is_severity_locked" class="bg-gray-50 p-3 rounded border border-gray-200 space-y-2">
                        <div class="text-gray-900 font-medium">
                            Status: <span class="font-bold">{{ finding.severity_status }}</span>
                        </div>
                        <div class="text-[11px] text-gray-600">
                            Direview oleh: <strong class="text-gray-900">{{ finding.severity_reviewed_by || 'Koordinator' }}</strong>
                            <span v-if="finding.severity_reviewed_at"> • {{ finding.severity_reviewed_at }}</span>
                        </div>
                        <div v-if="finding.severity_notes" class="text-[11px] text-gray-700 bg-white p-2 rounded border border-gray-200">
                            "{{ finding.severity_notes }}"
                        </div>
                    </div>

                    <form @submit.prevent="submitSeverityReview" class="space-y-3 pt-1">
                        <div>
                            <label class="block font-medium text-gray-700 mb-1">
                                {{ finding.is_severity_locked ? 'Ubah Tingkat Severity' : 'Tentukan / Setujui Severity' }} <span class="text-red-500">*</span>
                            </label>
                            <select
                                v-model="severityForm.severity"
                                required
                                class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 font-medium mb-2"
                            >
                                <option value="MINOR">Minor (Timeline SLA: 3 - 7 hari)</option>
                                <option value="MEDIUM">Medium (Timeline SLA: 8 - 14 hari)</option>
                                <option value="MAJOR">Major (Timeline SLA: 15 - 30 hari)</option>
                                <option value="CONTINUOUS">Continuous (Dalam Monitoring)</option>
                                <option value="KESESUAIAN">Kesesuaian (Tidak Ada Temuan)</option>
                            </select>

                            <!-- Severity SLA Quick Select Cards -->
                            <div class="grid grid-cols-2 gap-1.5 text-center text-xs">
                                <button
                                    type="button"
                                    @click="severityForm.severity = 'MINOR'"
                                    class="p-1.5 rounded border text-center transition-all cursor-pointer select-none"
                                    :class="severityForm.severity === 'MINOR'
                                        ? 'bg-emerald-100 border-emerald-500 ring-1 ring-emerald-400 text-emerald-950 font-bold shadow-xs'
                                        : 'bg-emerald-50/70 border-emerald-200 text-emerald-800 hover:bg-emerald-100/60'"
                                >
                                    <div class="text-[11px] font-semibold">Minor</div>
                                    <div class="text-[10px] text-emerald-700/80 tabular-nums">3 - 7 hr</div>
                                </button>
                                <button
                                    type="button"
                                    @click="severityForm.severity = 'MEDIUM'"
                                    class="p-1.5 rounded border text-center transition-all cursor-pointer select-none"
                                    :class="severityForm.severity === 'MEDIUM'
                                        ? 'bg-amber-100 border-amber-500 ring-1 ring-amber-400 text-amber-950 font-bold shadow-xs'
                                        : 'bg-amber-50/70 border-amber-200 text-amber-800 hover:bg-amber-100/60'"
                                >
                                    <div class="text-[11px] font-semibold">Medium</div>
                                    <div class="text-[10px] text-amber-700/80 tabular-nums">8 - 14 hr</div>
                                </button>
                                <button
                                    type="button"
                                    @click="severityForm.severity = 'MAJOR'"
                                    class="p-1.5 rounded border text-center transition-all cursor-pointer select-none"
                                    :class="severityForm.severity === 'MAJOR'
                                        ? 'bg-rose-100 border-rose-500 ring-1 ring-rose-400 text-rose-950 font-bold shadow-xs'
                                        : 'bg-rose-50/70 border-rose-200 text-rose-800 hover:bg-rose-100/60'"
                                >
                                    <div class="text-[11px] font-semibold">Major</div>
                                    <div class="text-[10px] text-rose-700/80 tabular-nums">15 - 30 hr</div>
                                </button>
                                <button
                                    type="button"
                                    @click="severityForm.severity = 'CONTINUOUS'"
                                    class="p-1.5 rounded border text-center transition-all cursor-pointer select-none"
                                    :class="severityForm.severity === 'CONTINUOUS'
                                        ? 'bg-purple-100 border-purple-500 ring-1 ring-purple-400 text-purple-950 font-bold shadow-xs'
                                        : 'bg-purple-50/70 border-purple-200 text-purple-800 hover:bg-purple-100/60'"
                                >
                                    <div class="text-[11px] font-semibold">Continuous</div>
                                    <div class="text-[10px] text-purple-700/80">Monitoring</div>
                                </button>
                                <button
                                    type="button"
                                    @click="severityForm.severity = 'KESESUAIAN'"
                                    class="col-span-2 p-1.5 rounded border text-center transition-all cursor-pointer select-none"
                                    :class="severityForm.severity === 'KESESUAIAN'
                                        ? 'bg-sky-100 border-sky-500 ring-1 ring-sky-400 text-sky-950 font-bold shadow-xs'
                                        : 'bg-sky-50/70 border-sky-200 text-sky-800 hover:bg-sky-100/60'"
                                >
                                    <div class="text-[11px] font-semibold">Kesesuaian</div>
                                    <div class="text-[10px] text-sky-700/80">Tidak Ada Temuan</div>
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="block font-medium text-gray-700 mb-1">Catatan Koordinator (Opsional)</label>
                            <textarea
                                v-model="severityForm.severity_notes"
                                rows="2"
                                placeholder="Alasan penyesuaian atau catatan severity..."
                                class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                            ></textarea>
                        </div>

                        <button
                            type="submit"
                            :disabled="severityForm.processing"
                            class="w-full py-2 px-3 rounded bg-blue-600 text-white hover:bg-blue-700 font-semibold text-xs shadow-xs disabled:opacity-50 flex items-center justify-center gap-1.5 transition-colors cursor-pointer"
                        >
                            <span>{{ severityForm.processing ? 'Menyimpan...' : 'Simpan & Kunci Severity' }}</span>
                        </button>

                        <button
                            v-if="finding.can_close"
                            type="button"
                            @click="closeFinding"
                            class="w-full py-2 px-3 rounded bg-emerald-600 text-white hover:bg-emerald-700 font-semibold text-xs shadow-xs flex items-center justify-center gap-1.5 transition-colors cursor-pointer"
                        >
                            <span>Tutup Temuan (Close Finding)</span>
                        </button>
                    </form>
                </div>

                <!-- Audit Info Card -->
                <div class="bg-white rounded-lg border border-gray-200 p-5 shadow-xs space-y-3">
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-700 pb-2 border-b border-gray-100">
                        Informasi Audit
                    </h3>

                    <div>
                        <div class="text-gray-400">Nomor Audit:</div>
                        <div class="tabular-nums font-semibold text-gray-900 mt-0.5">{{ finding.audit.audit_number }}</div>
                    </div>

                    <div>
                        <div class="text-gray-400">Unit / Toko:</div>
                        <div class="font-semibold text-gray-900 mt-0.5">{{ finding.store.name }} ({{ finding.store.code }})</div>
                    </div>

                    <div>
                        <div class="text-gray-400">Auditor Pelapor:</div>
                        <div class="font-semibold text-gray-900 mt-0.5">{{ finding.auditor.name }}</div>
                        <div v-if="finding.auditor.phone" class="text-[11px] text-gray-500 tabular-nums">{{ finding.auditor.phone }}</div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <div class="text-gray-400">NBH (Nilai Barang Hilang):</div>
                            <div class="text-sm font-bold text-gray-900 tabular-nums mt-0.5">{{ formatRupiah(finding.loss_amount) }}</div>
                        </div>
                        <div>
                            <div class="text-gray-400">NBL (Nilai Barang Lebih):</div>
                            <div class="text-sm font-bold text-gray-900 tabular-nums mt-0.5">{{ formatRupiah(finding.surplus_amount) }}</div>
                        </div>
                    </div>

                    <div>
                        <div class="text-gray-400">Status Finding:</div>
                        <div class="mt-1"><StatusBadge :status="finding.status" /></div>
                    </div>
                </div>

                <!-- Workflow Step Tracker -->
                <WorkflowTracker
                    :status="finding.status"
                    :has-documents="finding.has_documents || (finding.audit && finding.audit.documents_count > 0)"
                    :documents-count="finding.documents_count || (finding.audit ? finding.audit.documents_count : 0)"
                    :has-action-plan="finding.has_action_plan || !!finding.action_plan?.action_plan"
                />
            </div>
        </div>

        <!-- Confirmation Modal -->
        <ConfirmModal
            :show="confirmModal.show"
            :title="confirmModal.title"
            :message="confirmModal.message"
            :confirm-text="confirmModal.confirmText"
            :type="confirmModal.type"
            @confirm="handleConfirm"
            @close="confirmModal.show = false"
        />
    </AppLayout>
</template>
