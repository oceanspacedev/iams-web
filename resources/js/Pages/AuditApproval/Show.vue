<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import SeverityBadge from '@/Components/SeverityBadge.vue';

const props = defineProps({
    closureRequest: {
        type: Object,
        required: true,
    },
    audit: {
        type: Object,
        required: true,
    },
    coordinators: {
        type: Array,
        default: () => [],
    },
    authReviewer: {
        type: Object,
        default: null,
    },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success);
const flashMessage = computed(() => page.props.flash?.message);

const reviewerId = ref(
    props.authReviewer?.id
        ? String(props.authReviewer.id)
        : (props.coordinators[0]?.id ? String(props.coordinators[0].id) : '')
);
const reviewNote = ref('');
const processing = ref(false);

const formatRp = (val) => {
    const num = Number(val || 0);
    if (!num) return 'Rp 0';
    const hasDecimal = Math.abs(num - Math.round(num)) > 0.001;
    return 'Rp ' + num.toLocaleString('id-ID', {
        minimumFractionDigits: hasDecimal ? 2 : 0,
        maximumFractionDigits: hasDecimal ? 2 : 0,
    });
};

const submitDecision = (action) => {
    if (processing.value || props.closureRequest.status !== 'PENDING') return;
    processing.value = true;
    const targetRoute = action === 'approve' ? 'audit-approval.approve' : 'audit-approval.reject';

    router.post(
        route(targetRoute, props.closureRequest.token),
        {
            reviewer_id: reviewerId.value || null,
            review_note: reviewNote.value || null,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                processing.value = false;
            },
        }
    );
};
</script>

<template>
    <Head :title="`Approval Audit ${audit.audit_number}`" />

    <div class="min-h-screen bg-slate-50 py-5 px-4 sm:py-8">
        <div class="max-w-lg mx-auto space-y-4">
            <!-- Top Brand Header -->
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <div class="h-8 w-8 rounded-lg bg-slate-900 text-white flex items-center justify-center font-bold text-xs tracking-wide">
                        IA
                    </div>
                    <div>
                        <div class="text-xs font-bold text-gray-900 leading-tight">IAMS Approval</div>
                        <div class="text-[11px] text-gray-500">Internal Audit Management System</div>
                    </div>
                </div>

                <Link
                    :href="route('dashboard')"
                    class="text-[11px] font-medium text-blue-600 hover:text-blue-800"
                >
                    Buka Portal →
                </Link>
            </div>

            <!-- Flash Banner -->
            <div
                v-if="flashSuccess || flashMessage"
                class="rounded-lg border px-3.5 py-2.5 text-xs font-medium"
                :class="flashSuccess ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-blue-200 bg-blue-50 text-blue-800'"
            >
                {{ flashSuccess || flashMessage }}
            </div>

            <!-- Main Approval Card -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-xs overflow-hidden">
                <!-- Status Header Banner -->
                <div
                    class="px-4 py-3 border-b flex items-center justify-between gap-2"
                    :class="{
                        'bg-amber-50/70 border-amber-200': closureRequest.status === 'PENDING',
                        'bg-emerald-50 border-emerald-200': closureRequest.status === 'APPROVED',
                        'bg-rose-50 border-rose-200': closureRequest.status === 'REJECTED',
                    }"
                >
                    <div class="text-xs font-semibold"
                        :class="{
                            'text-amber-900': closureRequest.status === 'PENDING',
                            'text-emerald-900': closureRequest.status === 'APPROVED',
                            'text-rose-900': closureRequest.status === 'REJECTED',
                        }"
                    >
                        <span v-if="closureRequest.status === 'PENDING'">Menunggu Approval Closed</span>
                        <span v-else-if="closureRequest.status === 'APPROVED'">Approved · Audit Closed</span>
                        <span v-else>Dikembalikan ke Auditor</span>
                    </div>
                    <StatusBadge :status="audit.status" />
                </div>

                <!-- Audit Metadata -->
                <div class="p-4 space-y-3 text-xs">
                    <div>
                        <div class="text-[11px] text-gray-500">Nomor Surat Tugas</div>
                        <div class="text-base font-bold text-gray-900 tabular-nums mt-0.5">{{ audit.audit_number }}</div>
                        <div v-if="audit.title" class="text-xs text-gray-600 mt-0.5">{{ audit.title }}</div>
                    </div>

                    <div class="grid grid-cols-2 gap-3 pt-2 border-t border-gray-100">
                        <div>
                            <div class="text-[10.5px] text-gray-500">Toko / Unit</div>
                            <div class="font-semibold text-gray-900 mt-0.5">{{ audit.store_name }}</div>
                            <div v-if="audit.business_entity" class="text-[10.5px] text-gray-500">{{ audit.business_entity }}</div>
                        </div>
                        <div>
                            <div class="text-[10.5px] text-gray-500">Tanggal & Kategori</div>
                            <div class="font-semibold text-gray-900 mt-0.5 tabular-nums">{{ audit.audit_date }}</div>
                            <div class="text-[10.5px] text-gray-500">{{ audit.category }}</div>
                        </div>
                        <div>
                            <div class="text-[10.5px] text-gray-500">Diajukan Oleh</div>
                            <div class="font-medium text-gray-900 mt-0.5">{{ closureRequest.requester_name }}</div>
                            <div class="text-[10px] text-gray-400 tabular-nums">{{ closureRequest.requested_at }}</div>
                        </div>
                        <div>
                            <div class="text-[10.5px] text-gray-500">Tim Auditor</div>
                            <div class="font-medium text-gray-900 mt-0.5">
                                {{ audit.auditor_names.length ? audit.auditor_names.join(', ') : '—' }}
                            </div>
                        </div>
                    </div>

                    <!-- Mini KPI Summary -->
                    <div class="grid grid-cols-3 gap-2 pt-2">
                        <div class="rounded-lg bg-slate-50 border border-gray-200/80 p-2.5 text-center">
                            <div class="text-[10px] text-gray-500 uppercase">Temuan</div>
                            <div class="text-sm font-bold text-gray-900 tabular-nums mt-0.5">{{ audit.findings_count }}</div>
                            <div class="text-[10px] text-gray-500 tabular-nums">{{ audit.open_count }} belum closed</div>
                        </div>
                        <div class="rounded-lg bg-slate-50 border border-gray-200/80 p-2.5 text-center">
                            <div class="text-[10px] text-gray-500 uppercase">Dokumen</div>
                            <div class="text-sm font-bold text-gray-900 tabular-nums mt-0.5">{{ audit.documents_count }}</div>
                            <div class="text-[10px] text-gray-500">LHP / BAP</div>
                        </div>
                        <div class="rounded-lg bg-slate-50 border border-gray-200/80 p-2.5 text-center">
                            <div class="text-[10px] text-gray-500 uppercase">Total NBH</div>
                            <div class="text-xs font-bold text-gray-900 tabular-nums mt-1 truncate" :title="formatRp(audit.total_nbh)">
                                {{ formatRp(audit.total_nbh) }}
                            </div>
                            <div class="text-[10px] text-gray-500 truncate">NBL {{ formatRp(audit.total_nbl) }}</div>
                        </div>
                    </div>

                    <!-- Ringkasan Daftar Temuan -->
                    <div v-if="audit.findings.length > 0" class="pt-2 border-t border-gray-100 space-y-2">
                        <div class="text-[11px] font-semibold text-gray-700">Ringkasan Temuan ({{ audit.findings.length }})</div>
                        <div class="max-h-56 overflow-y-auto divide-y divide-gray-100 rounded-lg border border-gray-200">
                            <div v-for="f in audit.findings" :key="f.id" class="p-2.5 space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[10.5px] font-medium text-gray-500">{{ f.category }}</span>
                                    <div class="flex items-center gap-1 shrink-0">
                                        <SeverityBadge :severity="f.severity" />
                                        <StatusBadge :status="f.status" />
                                    </div>
                                </div>
                                <p class="text-[11.5px] text-gray-800 leading-snug line-clamp-2">{{ f.finding }}</p>
                            </div>
                        </div>
                    </div>

                    <!-- Decision Section (When Pending) -->
                    <div v-if="closureRequest.status === 'PENDING'" class="pt-3 border-t border-gray-200 space-y-3">
                        <div v-if="authReviewer" class="text-[11px] text-gray-600">
                            Menyetujui sebagai: <strong class="text-gray-900">{{ authReviewer.name }}</strong>
                        </div>
                        <div v-else-if="coordinators.length > 0">
                            <label class="block text-[11px] font-medium text-gray-700 mb-1">Penyetuju (Koordinator)</label>
                            <select
                                v-model="reviewerId"
                                class="w-full h-9 rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-blue-500 focus:ring-blue-500"
                            >
                                <option v-for="c in coordinators" :key="c.id" :value="String(c.id)">
                                    {{ c.name }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label for="review-note" class="block text-[11px] font-medium text-gray-700 mb-1">
                                Catatan Approval / Penolakan (Opsional)
                            </label>
                            <textarea
                                id="review-note"
                                v-model="reviewNote"
                                rows="2"
                                placeholder="Tambahkan catatan jika diperlukan..."
                                class="w-full rounded-lg border-gray-300 bg-white text-xs text-gray-800 focus:border-blue-500 focus:ring-blue-500"
                            ></textarea>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-1">
                            <button
                                type="button"
                                :disabled="processing"
                                @click="submitDecision('approve')"
                                class="w-full h-11 rounded-lg bg-emerald-600 text-white font-semibold text-xs hover:bg-emerald-700 active:bg-emerald-800 transition-colors shadow-xs disabled:opacity-50 cursor-pointer"
                            >
                                {{ processing ? 'Memproses...' : 'Approve Closed Audit' }}
                            </button>
                            <button
                                type="button"
                                :disabled="processing"
                                @click="submitDecision('reject')"
                                class="w-full h-11 rounded-lg border border-gray-300 bg-white text-gray-700 font-semibold text-xs hover:bg-rose-50 hover:text-rose-700 hover:border-rose-200 transition-colors disabled:opacity-50 cursor-pointer"
                            >
                                Tolak / Kembalikan
                            </button>
                        </div>
                    </div>

                    <!-- Result Info (When Already Processed) -->
                    <div v-else class="pt-3 border-t border-gray-200 space-y-1 text-xs">
                        <div class="text-gray-600">
                            Diproses oleh: <strong class="text-gray-900">{{ closureRequest.reviewer_name || 'Koordinator Audit' }}</strong>
                        </div>
                        <div v-if="closureRequest.reviewed_at" class="text-[11px] text-gray-400 tabular-nums">
                            {{ closureRequest.reviewed_at }}
                        </div>
                        <div v-if="closureRequest.review_note" class="mt-2 rounded-md bg-slate-50 border border-gray-200 p-2.5 text-[11.5px] text-gray-700">
                            <span class="font-medium text-gray-500">Catatan:</span> {{ closureRequest.review_note }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
