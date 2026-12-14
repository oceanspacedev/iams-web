<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import SeverityBadge from '@/Components/SeverityBadge.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';

const props = defineProps({
    action_plans: {
        type: Array,
        default: () => [],
    },
    reminder_schedule_summary: {
        type: String,
        default: '',
    },
    notification_rules_url: {
        type: String,
        default: '',
    },
});

const searchQuery = ref('');
const statusFilter = ref('');
const severityFilter = ref('');

const summary = computed(() => {
    const all = props.action_plans;
    return {
        total: all.length,
        overdue: all.filter((ap) => ap.effective_status === 'OVERDUE').length,
        active: all.filter((ap) => ap.effective_status === 'OPEN' || ap.effective_status === 'IN_PROGRESS').length,
        completed: all.filter((ap) => ap.effective_status === 'COMPLETED').length,
    };
});

const filteredPlans = computed(() => {
    return props.action_plans.filter((ap) => {
        const query = searchQuery.value.toLowerCase().trim();
        const matchesSearch =
            !query ||
            (ap.action_plan && ap.action_plan.toLowerCase().includes(query)) ||
            (ap.store && ap.store.toLowerCase().includes(query)) ||
            (ap.audit_number && ap.audit_number.toLowerCase().includes(query)) ||
            (ap.pic && ap.pic.toLowerCase().includes(query)) ||
            (ap.auditor_name && ap.auditor_name.toLowerCase().includes(query)) ||
            (ap.finding && ap.finding.toLowerCase().includes(query));

        let matchesStatus = true;
        if (statusFilter.value === 'ACTIVE') {
            matchesStatus = ap.effective_status === 'OPEN' || ap.effective_status === 'IN_PROGRESS';
        } else if (statusFilter.value) {
            matchesStatus = ap.effective_status === statusFilter.value;
        }

        const matchesSeverity = !severityFilter.value || ap.severity === severityFilter.value;

        return matchesSearch && matchesStatus && matchesSeverity;
    });
});

const deadlineHint = (ap) => {
    if (ap.effective_status === 'COMPLETED') return '';
    if (ap.days_until_deadline === null || ap.days_until_deadline === undefined) return '';
    if (ap.days_until_deadline < 0) return `Terlambat ${Math.abs(ap.days_until_deadline)} hari`;
    if (ap.days_until_deadline === 0) return 'Deadline hari ini';
    return `H-${ap.days_until_deadline}`;
};

const reminderRuleTags = (ruleText) => {
    if (!ruleText || ruleText === '—') return [];
    return String(ruleText)
        .split(',')
        .map((part) => part.trim())
        .filter(Boolean);
};

const formatAuditSegments = (value) => {
    const text = String(value || '').trim();
    if (!text) return [];
    const parts = text.split('/');
    return parts.map((part, idx) => (idx < parts.length - 1 ? `${part}/` : part));
};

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
        title: config.title || 'Konfirmasi',
        message: config.message || 'Apakah Anda yakin ingin melanjutkan?',
        confirmText: config.confirmText || 'Lanjutkan',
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

const sendSingleReminder = (ap) => {
    const recipientText = ap.recipient_names?.length
        ? ap.recipient_names.join(', ')
        : 'Auditor & Koordinator terkait';
    openConfirm({
        title: 'Kirim Pengingat WhatsApp',
        message: `Kirim pengingat WA untuk audit ${ap.audit_number} (${ap.store}) ke: ${recipientText}?`,
        confirmText: 'Kirim WA',
        type: 'primary',
        action: () => router.post(route('coordinator.action-plans.send-reminder', ap.id), {}, { preserveScroll: true }),
    });
};

const broadcastAllReminders = () => {
    openConfirm({
        title: 'Jalankan Pengingat WA Otomatis',
        message: 'Sistem akan mengirim pengingat WA ke Auditor & Koordinator untuk Action Plan yang masuk jadwal hari ini (Minor H-1, Medium H-3, Major H-5, Hari H, dan Overdue).',
        confirmText: 'Jalankan Sekarang',
        type: 'primary',
        action: () => router.post(route('coordinator.action-plans.broadcast-reminders'), {}, { preserveScroll: true }),
    });
};
</script>

<template>
    <AppLayout title="Action Plans">
        <Head title="Action Plans — Koordinator" />

        <!-- Header -->
        <div class="mb-4 sm:mb-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 sm:gap-4">
            <div>
                <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">Manajemen Action Plans</h1>
                <p class="text-xs text-gray-500 mt-1">
                    {{ reminder_schedule_summary || 'Pengingat WA otomatis ke Auditor & Koordinator diatur di menu Jadwal Notifikasi.' }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Link
                    v-if="notification_rules_url"
                    :href="notification_rules_url"
                    class="w-full sm:w-auto text-center px-3.5 py-2 text-xs font-medium rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 transition-colors shadow-2xs"
                >
                    Atur Jadwal Notifikasi
                </Link>
                <button
                    @click="broadcastAllReminders"
                    type="button"
                    class="w-full sm:w-auto px-3.5 py-2 text-xs font-medium rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 transition-colors shadow-2xs cursor-pointer"
                >
                    Jalankan Pengingat WA
                </button>
            </div>
        </div>

        <!-- Summary Strip -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 mb-4">
            <button
                type="button"
                @click="statusFilter = ''"
                class="text-left bg-white px-3.5 py-2.5 rounded-lg border transition-colors cursor-pointer"
                :class="statusFilter === '' ? 'border-blue-400 bg-blue-50/40' : 'border-gray-200 hover:border-gray-300'"
            >
                <div class="text-[11px] font-medium text-gray-500 uppercase tracking-wide">Total Plan</div>
                <div class="text-lg font-semibold text-gray-900 tabular-nums mt-0.5">{{ summary.total }}</div>
            </button>
            <button
                type="button"
                @click="statusFilter = 'OVERDUE'"
                class="text-left bg-white px-3.5 py-2.5 rounded-lg border transition-colors cursor-pointer"
                :class="statusFilter === 'OVERDUE' ? 'border-red-400 bg-red-50/40' : 'border-gray-200 hover:border-gray-300'"
            >
                <div class="text-[11px] font-medium text-gray-500 uppercase tracking-wide">Overdue</div>
                <div class="text-lg font-semibold tabular-nums mt-0.5" :class="summary.overdue > 0 ? 'text-red-600' : 'text-gray-900'">
                    {{ summary.overdue }}
                </div>
            </button>
            <button
                type="button"
                @click="statusFilter = 'ACTIVE'"
                class="text-left bg-white px-3.5 py-2.5 rounded-lg border transition-colors cursor-pointer"
                :class="statusFilter === 'ACTIVE' ? 'border-blue-400 bg-blue-50/40' : 'border-gray-200 hover:border-gray-300'"
            >
                <div class="text-[11px] font-medium text-gray-500 uppercase tracking-wide">Aktif</div>
                <div class="text-lg font-semibold text-gray-900 tabular-nums mt-0.5">{{ summary.active }}</div>
            </button>
            <button
                type="button"
                @click="statusFilter = 'COMPLETED'"
                class="text-left bg-white px-3.5 py-2.5 rounded-lg border transition-colors cursor-pointer"
                :class="statusFilter === 'COMPLETED' ? 'border-blue-400 bg-blue-50/40' : 'border-gray-200 hover:border-gray-300'"
            >
                <div class="text-[11px] font-medium text-gray-500 uppercase tracking-wide">Completed</div>
                <div class="text-lg font-semibold text-gray-900 tabular-nums mt-0.5">{{ summary.completed }}</div>
            </button>
        </div>

        <!-- Filter Bar -->
        <div class="bg-white p-3 sm:p-3.5 rounded-lg border border-gray-200 shadow-2xs mb-4 text-xs">
            <div class="flex flex-col sm:flex-row items-center gap-2.5">
                <div class="relative flex-1 w-full">
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari rencana, toko, no. audit, PIC, auditor..."
                        class="w-full py-2 px-3 text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                    />
                </div>
                <div class="w-full sm:w-44 shrink-0">
                    <select
                        v-model="severityFilter"
                        class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 py-2 px-3"
                    >
                        <option value="">Semua Severity</option>
                        <option value="MINOR">Minor (H-1)</option>
                        <option value="MEDIUM">Medium (H-3)</option>
                        <option value="MAJOR">Major (H-5)</option>
                        <option value="CONTINUOUS">Continuous</option>
                        <option value="KESESUAIAN">Kesesuaian</option>
                    </select>
                </div>
                <div class="w-full sm:w-48 shrink-0">
                    <select
                        v-model="statusFilter"
                        class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 py-2 px-3"
                    >
                        <option value="">Semua Status Plan</option>
                        <option value="OVERDUE">Overdue</option>
                        <option value="ACTIVE">Aktif (Open / In Progress)</option>
                        <option value="OPEN">Open</option>
                        <option value="IN_PROGRESS">In Progress</option>
                        <option value="COMPLETED">Completed</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Dual View (Mobile Cards vs Desktop Table) -->
        <div class="bg-white rounded-lg border border-gray-200 shadow-2xs overflow-hidden">
            <!-- 1. MOBILE CARD VIEW -->
            <div class="block md:hidden divide-y divide-gray-200">
                <div v-if="filteredPlans.length === 0" class="p-8 text-center text-gray-400 text-xs">
                    Tidak ada data action plan.
                </div>
                <div
                    v-for="ap in filteredPlans"
                    :key="'m-ap-' + ap.id"
                    class="p-4 space-y-2.5"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-semibold text-gray-900 text-xs">{{ ap.store }}</div>
                            <div class="tabular-nums text-[11px] text-gray-500 mt-0.5">{{ ap.audit_number }}</div>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <SeverityBadge v-if="ap.severity && ap.severity !== '—'" :severity="ap.severity" />
                            <StatusBadge :status="ap.effective_status" />
                        </div>
                    </div>

                    <div class="text-xs text-gray-800 line-clamp-2">
                        <span class="font-medium text-gray-500">Temuan:</span> {{ ap.finding }}
                    </div>

                    <div class="p-2.5 bg-slate-50 rounded border border-gray-100 text-[11px] space-y-1">
                        <div class="text-gray-800 font-medium">Rencana Perbaikan:</div>
                        <div v-if="ap.action_plan" class="text-gray-700 line-clamp-2">{{ ap.action_plan }}</div>
                        <div v-else class="text-gray-400 italic">Belum diisi</div>
                    </div>

                    <div class="flex items-center justify-between text-[11px] text-gray-600 pt-1.5 border-t border-gray-100">
                        <span>PIC: <strong class="text-gray-800 font-medium">{{ ap.pic || '—' }}</strong></span>
                        <div class="text-right tabular-nums">
                            <span :class="ap.is_overdue ? 'text-red-600 font-semibold' : 'text-gray-700'">
                                {{ ap.deadline || '—' }}
                            </span>
                            <span v-if="deadlineHint(ap)" class="ml-1 text-[10px]" :class="ap.is_overdue ? 'text-red-600 font-medium' : 'text-blue-600'">
                                ({{ deadlineHint(ap) }})
                            </span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between text-[11px] text-gray-500">
                        <span>Jadwal WA: <strong class="text-gray-700">{{ ap.reminder_rule }}</strong></span>
                        <span v-if="ap.last_reminder_sent_at" class="tabular-nums">WA: {{ ap.last_reminder_sent_at }}</span>
                    </div>

                    <div class="pt-2 flex items-center justify-end gap-2 border-t border-gray-100">
                        <button
                            v-if="ap.effective_status !== 'COMPLETED'"
                            @click="sendSingleReminder(ap)"
                            type="button"
                            class="px-2.5 py-1 text-xs rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 font-medium cursor-pointer"
                        >
                            Ingatkan WA
                        </button>
                        <Link
                            :href="route('coordinator.findings.show', ap.finding_id)"
                            class="px-2.5 py-1 text-xs rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 font-medium"
                        >
                            Detail
                        </Link>
                    </div>
                </div>
            </div>

            <!-- 2. DESKTOP TABLE VIEW -->
            <div class="hidden md:block">
                <table class="w-full table-fixed text-left text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-700 uppercase text-[11px] font-semibold tracking-wide border-b border-gray-200">
                        <tr>
                            <th class="w-[18%] px-2.5 lg:px-3 py-2.5">No. Audit &amp; Unit</th>
                            <th class="w-[25%] px-2.5 lg:px-3 py-2.5">Temuan &amp; Rencana</th>
                            <th class="w-[11.5%] px-2 lg:px-2.5 py-2.5">Severity</th>
                            <th class="w-[12%] px-2 lg:px-2.5 py-2.5">PIC &amp; Deadline</th>
                            <th class="w-[10.5%] px-2 lg:px-2.5 py-2.5">Status Plan</th>
                            <th class="w-[10.5%] px-2 lg:px-2.5 py-2.5">Reminder WA</th>
                            <th class="w-[12.5%] px-2.5 lg:px-3 py-2.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <tr v-if="filteredPlans.length === 0">
                            <td colspan="7" class="px-4 py-8 text-center text-gray-500">
                                Tidak ada data action plan.
                            </td>
                        </tr>
                        <tr
                            v-for="ap in filteredPlans"
                            :key="ap.id"
                            class="hover:bg-gray-50/70"
                        >
                            <td class="px-2.5 lg:px-3 py-3 align-top">
                                <div class="tabular-nums font-medium text-gray-900 leading-snug break-words">
                                    <template v-for="(seg, sIdx) in formatAuditSegments(ap.audit_number)" :key="sIdx">{{ seg }}<wbr v-if="sIdx < formatAuditSegments(ap.audit_number).length - 1" /></template>
                                </div>
                                <div class="text-[11px] text-gray-600 mt-0.5 leading-snug break-words">{{ ap.store }}</div>
                                <div class="text-[11px] text-gray-400 mt-0.5 leading-snug break-words">{{ ap.auditor_name }}</div>
                            </td>

                            <td class="px-2.5 lg:px-3 py-3 align-top">
                                <div class="text-gray-900 line-clamp-2 leading-snug break-words">{{ ap.finding }}</div>
                                <div v-if="ap.action_plan" class="text-[11px] text-gray-600 mt-1 line-clamp-2 leading-snug break-words">
                                    <span class="font-medium text-gray-500">Plan:</span> {{ ap.action_plan }}
                                </div>
                                <div v-else class="text-[11px] text-gray-400 italic mt-1">
                                    Rencana perbaikan belum diisi
                                </div>
                            </td>

                            <td class="px-2 lg:px-2.5 py-3 align-top">
                                <SeverityBadge v-if="ap.severity && ap.severity !== '—'" :severity="ap.severity" />
                                <span v-else class="text-gray-400">—</span>
                                <div v-if="reminderRuleTags(ap.reminder_rule).length" class="mt-1 space-y-0.5">
                                    <div
                                        v-for="(tag, tIdx) in reminderRuleTags(ap.reminder_rule)"
                                        :key="`rt-${ap.id}-${tIdx}`"
                                        class="text-[11px] text-gray-500 tabular-nums leading-tight"
                                    >
                                        {{ tag }}
                                    </div>
                                </div>
                            </td>

                            <td class="px-2 lg:px-2.5 py-3 align-top">
                                <div class="text-gray-900 font-medium leading-snug break-words">{{ ap.pic || '—' }}</div>
                                <div
                                    class="text-[11px] mt-0.5 tabular-nums leading-snug"
                                    :class="ap.is_overdue ? 'text-red-600 font-semibold' : 'text-gray-600'"
                                >
                                    {{ ap.deadline || '—' }}
                                </div>
                                <div
                                    v-if="deadlineHint(ap)"
                                    class="text-[11px] mt-0.5 leading-snug"
                                    :class="ap.is_overdue ? 'text-red-600 font-medium' : 'text-blue-600'"
                                >
                                    {{ deadlineHint(ap) }}
                                </div>
                            </td>

                            <td class="px-2 lg:px-2.5 py-3 align-top">
                                <StatusBadge :status="ap.effective_status" />
                                <div class="text-[11px] text-gray-400 mt-1 leading-snug break-words">{{ ap.finding_status }}</div>
                            </td>

                            <td class="px-2 lg:px-2.5 py-3 align-top">
                                <template v-if="ap.last_reminder_sent_at">
                                    <div class="text-[11px] font-medium text-gray-800 leading-snug">{{ ap.last_reminder_type || 'Terkirim' }}</div>
                                    <div class="text-[11px] text-gray-500 tabular-nums mt-0.5 leading-snug">{{ ap.last_reminder_sent_at }}</div>
                                </template>
                                <span v-else class="text-[11px] text-gray-400">Belum dikirim</span>
                            </td>

                            <td class="px-2.5 lg:px-3 py-3 align-top text-right">
                                <div class="flex flex-col items-end gap-1">
                                    <button
                                        v-if="ap.effective_status !== 'COMPLETED'"
                                        @click="sendSingleReminder(ap)"
                                        type="button"
                                        class="w-full max-w-[88px] px-2 py-1 text-[11px] rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 font-medium text-center cursor-pointer"
                                    >
                                        Ingatkan WA
                                    </button>
                                    <Link
                                        :href="route('coordinator.findings.show', ap.finding_id)"
                                        class="w-full max-w-[88px] px-2 py-1 text-[11px] rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 font-medium text-center cursor-pointer"
                                    >
                                        Detail
                                    </Link>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Confirm Modal -->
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
