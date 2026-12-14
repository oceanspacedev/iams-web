<script setup>
import { Head, router, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';

const props = defineProps({
    rules: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();
const roles = computed(() => page.props.auth?.user?.roles || []);
const routePrefix = computed(() =>
    roles.value.includes('admin') || roles.value.includes('chief') ? 'admin' : 'coordinator'
);

const initialTab = typeof window !== 'undefined'
    && new URLSearchParams(window.location.search).get('tab') === 'audit_schedule'
    ? 'AUDIT_SCHEDULE'
    : 'ACTION_PLAN';

const activeTab = ref(initialTab);

const actionPlanRules = computed(() =>
    props.rules.filter((r) => r.rule_scope === 'ACTION_PLAN')
);
const auditScheduleRules = computed(() =>
    props.rules.filter((r) => r.rule_scope !== 'ACTION_PLAN')
);

const displayedRules = computed(() =>
    activeTab.value === 'ACTION_PLAN' ? actionPlanRules.value : auditScheduleRules.value
);

const severityLabels = {
    MINOR: 'Minor',
    MEDIUM: 'Medium',
    MAJOR: 'Major',
    ALL: 'Semua SLA (Minor / Medium / Major)',
    OVERDUE: 'Overdue (Lewat Deadline)',
    UNFILLED: 'Belum Diisi (> 24 Jam)',
};

const recipientLabels = {
    all: 'Auditor & Koordinator',
    auditor: 'Auditor Saja',
    coordinator: 'Koordinator Saja',
    auditee: 'Auditee Toko',
};

const formatRuleTiming = (rule) => {
    if (rule.rule_scope === 'ACTION_PLAN') {
        if (rule.severity === 'OVERDUE') return 'Setiap hari saat Overdue';
        if (rule.severity === 'UNFILLED') return 'Temuan aktif > 24 jam';
        return rule.days_before === 0
            ? 'Hari H Deadline'
            : `${rule.days_before} hari sebelum deadline (H-${rule.days_before})`;
    }
    return rule.days_before === 0
        ? 'Hari H Audit'
        : `${rule.days_before} hari sebelum audit (H-${rule.days_before})`;
};

const formatRecipientLabel = (rule) => {
    if (rule.rule_scope === 'ACTION_PLAN') {
        if (rule.recipient_type === 'auditee') return 'Auditor & Koordinator';
        return recipientLabels[rule.recipient_type] || 'Auditor & Koordinator';
    }
    return rule.recipient_type === 'all' ? 'Semua (Toko & Auditor)' : (recipientLabels[rule.recipient_type] || rule.recipient_type);
};

const isModalOpen = ref(false);
const isEditing = ref(false);
const currentRuleId = ref(null);

const form = ref({
    name: '',
    rule_scope: 'ACTION_PLAN',
    severity: 'MINOR',
    days_before: 1,
    send_time: '08:00',
    channel: 'whatsapp',
    recipient_type: 'all',
    is_active: true,
});

const isEventOnlySeverity = computed(() =>
    form.value.rule_scope === 'ACTION_PLAN'
    && (form.value.severity === 'OVERDUE' || form.value.severity === 'UNFILLED')
);

const resetForm = (scope = activeTab.value) => {
    const isActionPlan = scope === 'ACTION_PLAN';
    form.value = {
        name: '',
        rule_scope: isActionPlan ? 'ACTION_PLAN' : 'AUDIT_SCHEDULE',
        severity: isActionPlan ? 'MINOR' : 'ALL',
        days_before: isActionPlan ? 1 : 0,
        send_time: '08:00',
        channel: 'whatsapp',
        recipient_type: 'all',
        is_active: true,
    };
    isEditing.value = false;
    currentRuleId.value = null;
};

const openCreateModal = () => {
    resetForm(activeTab.value);
    isModalOpen.value = true;
};

const openEditModal = (rule) => {
    form.value = {
        name: rule.name,
        rule_scope: rule.rule_scope || 'AUDIT_SCHEDULE',
        severity: rule.severity || 'ALL',
        days_before: rule.days_before ?? 0,
        send_time: rule.send_time || '08:00',
        channel: rule.channel || 'whatsapp',
        recipient_type: rule.recipient_type || 'all',
        is_active: Boolean(rule.is_active),
    };
    currentRuleId.value = rule.id;
    isEditing.value = true;
    isModalOpen.value = true;
};

const submitForm = () => {
    const payload = {
        ...form.value,
        days_before: isEventOnlySeverity.value ? 0 : form.value.days_before,
    };

    if (isEditing.value) {
        router.put(route(`${routePrefix.value}.notification-rules.update`, currentRuleId.value), payload, {
            preserveScroll: true,
            onSuccess: () => {
                activeTab.value = payload.rule_scope;
                isModalOpen.value = false;
                resetForm(activeTab.value);
            },
        });
    } else {
        router.post(route(`${routePrefix.value}.notification-rules.store`), payload, {
            preserveScroll: true,
            onSuccess: () => {
                activeTab.value = payload.rule_scope;
                isModalOpen.value = false;
                resetForm(activeTab.value);
            },
        });
    }
};

const toggleActive = (rule) => {
    router.patch(route(`${routePrefix.value}.notification-rules.toggle-active`, rule.id), {}, {
        preserveScroll: true,
    });
};

const confirmModal = ref({
    show: false,
    title: '',
    message: '',
    confirmText: '',
    type: 'primary',
    action: null,
});

const currentPage = ref(1);

const paginatedRules = computed(() => {
    const start = (currentPage.value - 1) * 10;
    return displayedRules.value.slice(start, start + 10);
});

const switchTab = (tab) => {
    activeTab.value = tab;
    currentPage.value = 1;
};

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

const deleteRule = (rule) => {
    openConfirm({
        title: 'Hapus Aturan Notifikasi',
        message: `Apakah Anda yakin ingin menghapus aturan "${rule.name}"?`,
        confirmText: 'Hapus Aturan',
        type: 'danger',
        action: () => router.delete(route(`${routePrefix.value}.notification-rules.destroy`, rule.id), { preserveScroll: true }),
    });
};
</script>

<template>
    <AppLayout title="Jadwal Notifikasi">
        <Head title="Jadwal Notifikasi" />

        <!-- Header -->
        <div class="mb-4 sm:mb-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 sm:gap-4">
            <div>
                <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">Jadwal Notifikasi WhatsApp</h1>
                <p class="text-xs text-gray-500 mt-1">
                    Atur jadwal reminder otomatis untuk Action Plan (per Severity / Overdue) dan jadwal pelaksanaan audit.
                </p>
            </div>

            <div class="flex items-center gap-3">
                <button
                    @click="openCreateModal"
                    type="button"
                    class="inline-flex items-center justify-center w-full sm:w-auto gap-1.5 px-3.5 py-2 text-xs font-medium rounded bg-blue-600 text-white hover:bg-blue-700 transition-colors shadow-xs cursor-pointer"
                >
                    + Tambah Aturan
                </button>
            </div>
        </div>

        <!-- Clean Tabs -->
        <div class="mb-4 border-b border-gray-200 flex items-center gap-6 text-xs">
            <button
                type="button"
                @click="switchTab('ACTION_PLAN')"
                class="pb-2.5 border-b-2 font-medium transition-colors cursor-pointer"
                :class="activeTab === 'ACTION_PLAN'
                    ? 'border-blue-600 text-blue-600'
                    : 'border-transparent text-gray-500 hover:text-gray-800'"
            >
                Reminder Action Plan ({{ actionPlanRules.length }})
            </button>
            <button
                type="button"
                @click="switchTab('AUDIT_SCHEDULE')"
                class="pb-2.5 border-b-2 font-medium transition-colors cursor-pointer"
                :class="activeTab === 'AUDIT_SCHEDULE'
                    ? 'border-blue-600 text-blue-600'
                    : 'border-transparent text-gray-500 hover:text-gray-800'"
            >
                Jadwal Audit ({{ auditScheduleRules.length }})
            </button>
        </div>

        <!-- Clean Dual View (Mobile Cards vs Desktop Table) -->
        <div class="bg-white rounded-lg border border-gray-200 shadow-2xs overflow-hidden">
            <!-- 1. MOBILE CARD VIEW -->
            <div class="block md:hidden divide-y divide-gray-200">
                <div v-if="displayedRules.length === 0" class="p-8 text-center text-gray-400 text-xs">
                    Belum ada aturan notifikasi untuk kategori ini.
                </div>
                <div
                    v-for="rule in paginatedRules"
                    :key="'m-rule-' + rule.id"
                    class="p-4 space-y-2.5"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-semibold text-gray-900 text-xs">{{ rule.name }}</div>
                            <div v-if="rule.rule_scope === 'ACTION_PLAN'" class="text-[11px] text-blue-700 font-medium mt-0.5">
                                Pemicu: {{ severityLabels[rule.severity] || rule.severity }}
                            </div>
                            <div class="text-[11px] text-gray-500 mt-0.5">
                                Penerima: <strong class="text-gray-700">{{ formatRecipientLabel(rule) }}</strong>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="toggleActive(rule)"
                            class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[10px] font-medium border cursor-pointer"
                            :class="rule.is_active ? 'text-emerald-700 bg-emerald-50/60 border-emerald-200' : 'text-gray-500 bg-gray-50 border-gray-200'"
                        >
                            <span class="w-1.5 h-1.5 rounded-full" :class="rule.is_active ? 'bg-emerald-600' : 'bg-gray-400'"></span>
                            {{ rule.is_active ? 'Aktif' : 'Nonaktif' }}
                        </button>
                    </div>

                    <div class="flex items-center justify-between text-[11px] text-gray-600 pt-1.5 border-t border-gray-100">
                        <span class="font-medium text-gray-700">{{ formatRuleTiming(rule) }}</span>
                        <div class="flex items-center gap-2">
                            <span class="tabular-nums text-gray-500 text-[10px]">{{ rule.send_time }} WIB</span>
                            <span class="inline-block px-1.5 py-0.5 rounded text-[10px] font-medium uppercase border bg-slate-50 text-slate-700 border-slate-200">
                                {{ rule.channel }}
                            </span>
                        </div>
                    </div>

                    <div class="pt-2 flex items-center justify-end gap-2 border-t border-gray-100">
                        <button
                            @click="openEditModal(rule)"
                            class="px-2.5 py-1 rounded border border-gray-200 bg-white hover:bg-gray-50 text-gray-700 font-medium text-[11px] cursor-pointer"
                        >
                            Edit
                        </button>
                        <button
                            @click="toggleActive(rule)"
                            class="px-2.5 py-1 rounded border border-gray-200 bg-white hover:bg-gray-50 text-gray-700 font-medium text-[11px] cursor-pointer"
                        >
                            {{ rule.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                        </button>
                        <button
                            @click="deleteRule(rule)"
                            class="px-2.5 py-1 rounded bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 font-medium text-[11px] cursor-pointer"
                        >
                            Hapus
                        </button>
                    </div>
                </div>
            </div>

            <!-- 2. DESKTOP TABLE VIEW -->
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50 text-slate-700 uppercase text-[11px] font-semibold tracking-wider border-b border-gray-200">
                        <tr>
                            <th class="px-4 py-3 whitespace-nowrap">Nama Aturan</th>
                            <th v-if="activeTab === 'ACTION_PLAN'" class="px-4 py-3 whitespace-nowrap">Severity / Kondisi</th>
                            <th class="px-4 py-3 whitespace-nowrap">Waktu Pengiriman</th>
                            <th class="px-4 py-3 whitespace-nowrap">Jam Kirim</th>
                            <th class="px-4 py-3 whitespace-nowrap">Channel</th>
                            <th class="px-4 py-3 whitespace-nowrap">Penerima</th>
                            <th class="px-4 py-3 whitespace-nowrap text-center">Status</th>
                            <th class="px-4 py-3 whitespace-nowrap text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        <tr v-if="displayedRules.length === 0">
                            <td :colspan="activeTab === 'ACTION_PLAN' ? 8 : 7" class="px-4 py-10 text-center text-gray-500">
                                Belum ada aturan notifikasi untuk kategori ini.
                            </td>
                        </tr>
                        <tr v-for="rule in paginatedRules" :key="rule.id" class="hover:bg-slate-50/70 transition-colors">
                            <td class="px-4 py-3 font-semibold text-gray-900">
                                {{ rule.name }}
                            </td>
                            <td v-if="activeTab === 'ACTION_PLAN'" class="px-4 py-3 whitespace-nowrap">
                                <span
                                    class="text-xs font-medium"
                                    :class="rule.severity === 'OVERDUE' ? 'text-red-600' : (rule.severity === 'MAJOR' ? 'text-amber-700' : 'text-blue-700')"
                                >
                                    {{ severityLabels[rule.severity] || rule.severity }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-gray-700">
                                {{ formatRuleTiming(rule) }}
                            </td>
                            <td class="px-4 py-3 tabular-nums text-gray-800">
                                {{ rule.send_time }} WIB
                            </td>
                            <td class="px-4 py-3">
                                <span
                                    class="inline-block px-2 py-0.5 rounded text-[11px] font-medium uppercase border"
                                    :class="{
                                        'bg-emerald-50 text-emerald-700 border-emerald-200': rule.channel === 'whatsapp',
                                        'bg-blue-50 text-blue-700 border-blue-200': rule.channel === 'email',
                                        'bg-slate-100 text-slate-700 border-slate-200': rule.channel !== 'whatsapp' && rule.channel !== 'email',
                                    }"
                                >
                                    {{ rule.channel }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-gray-700">
                                {{ formatRecipientLabel(rule) }}
                            </td>
                            <td class="px-4 py-3 text-center">
                                <button
                                    @click="toggleActive(rule)"
                                    class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-medium transition-colors border cursor-pointer"
                                    :class="rule.is_active ? 'text-emerald-700 bg-emerald-50/60 border-emerald-200 hover:bg-emerald-100' : 'text-gray-500 bg-gray-50 border-gray-200 hover:bg-gray-100'"
                                >
                                    <span class="w-1.5 h-1.5 rounded-full" :class="rule.is_active ? 'bg-emerald-600' : 'bg-gray-400'"></span>
                                    {{ rule.is_active ? 'Aktif' : 'Nonaktif' }}
                                </button>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-2">
                                    <button
                                        @click="openEditModal(rule)"
                                        class="text-blue-600 hover:underline font-medium text-xs cursor-pointer"
                                    >
                                        Edit
                                    </button>
                                    <span class="text-slate-300">|</span>
                                    <button
                                        @click="deleteRule(rule)"
                                        class="text-red-600 hover:underline font-medium text-xs cursor-pointer"
                                    >
                                        Hapus
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Footer -->
            <Pagination
                :current-page="currentPage"
                :per-page="10"
                :total-items="displayedRules.length"
                @update:current-page="currentPage = $event"
            />
        </div>

        <!-- Modal Form Create / Edit Rule -->
        <div
            v-if="isModalOpen"
            class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4 bg-black/40 backdrop-blur-xs"
        >
            <div class="bg-white rounded-lg max-w-md w-full p-6 shadow-xl border border-gray-200">
                <div class="flex items-center justify-between mb-4 border-b pb-3">
                    <h3 class="text-sm font-semibold text-gray-900">
                        {{ isEditing ? 'Edit Aturan Notifikasi' : 'Tambah Aturan Notifikasi Baru' }}
                    </h3>
                    <button @click="isModalOpen = false" class="text-gray-400 hover:text-gray-600 text-lg leading-none cursor-pointer">
                        &times;
                    </button>
                </div>

                <form @submit.prevent="submitForm" class="space-y-4 text-xs">
                    <div>
                        <label class="block font-medium text-gray-700 mb-1">Jenis Jadwal</label>
                        <select
                            v-model="form.rule_scope"
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        >
                            <option value="ACTION_PLAN">Reminder Action Plan</option>
                            <option value="AUDIT_SCHEDULE">Jadwal Audit</option>
                        </select>
                    </div>

                    <div>
                        <label class="block font-medium text-gray-700 mb-1">Nama Aturan</label>
                        <input
                            v-model="form.name"
                            type="text"
                            :placeholder="form.rule_scope === 'ACTION_PLAN' ? 'Contoh: Action Plan Minor (H-1)' : 'Contoh: H-7, H-3, H-1, Hari H'"
                            required
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        />
                    </div>

                    <div v-if="form.rule_scope === 'ACTION_PLAN'">
                        <label class="block font-medium text-gray-700 mb-1">Severity / Kondisi Pemicu</label>
                        <select
                            v-model="form.severity"
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        >
                            <option value="MINOR">Minor (Deadline SLA)</option>
                            <option value="MEDIUM">Medium (Deadline SLA)</option>
                            <option value="MAJOR">Major (Deadline SLA)</option>
                            <option value="ALL">Semua SLA (Minor / Medium / Major)</option>
                            <option value="OVERDUE">Overdue (Melewati Deadline)</option>
                            <option value="UNFILLED">Belum Diisi (&gt; 24 Jam)</option>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-medium text-gray-700 mb-1">
                                {{ form.rule_scope === 'ACTION_PLAN' ? 'Hari Sebelum Deadline' : 'Hari Sebelum Audit' }}
                            </label>
                            <input
                                v-model.number="form.days_before"
                                type="number"
                                min="0"
                                max="90"
                                :disabled="isEventOnlySeverity"
                                required
                                class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 disabled:bg-gray-100 disabled:text-gray-400"
                            />
                            <span class="text-[10px] text-gray-400 mt-0.5 block">
                                {{ isEventOnlySeverity ? 'Otomatis harian selama kondisi aktif' : '0 = Hari H, 1 = H-1, 3 = H-3, 5 = H-5' }}
                            </span>
                        </div>

                        <div>
                            <label class="block font-medium text-gray-700 mb-1">Jam Kirim (WIB)</label>
                            <input
                                v-model="form.send_time"
                                type="time"
                                required
                                class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 tabular-nums"
                            />
                            <span class="text-[10px] text-gray-400 mt-0.5 block">Format 24 Jam WIB</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-medium text-gray-700 mb-1">Channel</label>
                            <select
                                v-model="form.channel"
                                class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                            >
                                <option value="whatsapp">WhatsApp</option>
                                <option value="email">Email</option>
                                <option value="dashboard">Dashboard</option>
                            </select>
                        </div>

                        <div>
                            <label class="block font-medium text-gray-700 mb-1">Target Penerima</label>
                            <select
                                v-model="form.recipient_type"
                                class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                            >
                                <template v-if="form.rule_scope === 'ACTION_PLAN'">
                                    <option value="all">Auditor &amp; Koordinator</option>
                                    <option value="auditor">Auditor Saja</option>
                                    <option value="coordinator">Koordinator Saja</option>
                                </template>
                                <template v-else>
                                    <option value="all">Semua (Toko &amp; Auditor)</option>
                                    <option value="auditor">Staff Audit</option>
                                    <option value="auditee">Auditee Toko</option>
                                </template>
                            </select>
                        </div>
                    </div>

                    <div class="pt-2">
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input
                                v-model="form.is_active"
                                type="checkbox"
                                class="rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                            />
                            <span class="text-xs text-gray-700 font-medium">Status Aturan Aktif</span>
                        </label>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-4 border-t border-gray-100">
                        <button
                            @click="isModalOpen = false"
                            type="button"
                            class="px-3 py-1.5 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            class="px-3.5 py-1.5 rounded bg-blue-600 text-white hover:bg-blue-700 font-medium cursor-pointer"
                        >
                            {{ isEditing ? 'Simpan Perubahan' : 'Tambah Aturan' }}
                        </button>
                    </div>
                </form>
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
