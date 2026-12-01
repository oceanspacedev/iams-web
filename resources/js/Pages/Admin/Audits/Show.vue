<script setup>
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import SearchableSelect from '@/Components/SearchableSelect.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import SeverityBadge from '@/Components/SeverityBadge.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';

const props = defineProps({
    audit: {
        type: Object,
        required: true,
    },
    categories: {
        type: Array,
        default: () => [],
    },
    sops: {
        type: Array,
        default: () => [],
    },
});

const isFindingModalOpen = ref(false);

const findingForm = useForm({
    category_id: '',
    sop_id: '',
    finding: '',
    loss_amount: '',
    surplus_amount: '',
    auditor_opinion: '',
    recommendation: '',
    severity: 'MINOR',
    status: 'OPEN',
});

const openFindingModal = () => {
    findingForm.reset();
    findingForm.severity = 'MINOR';
    findingForm.status = 'OPEN';
    isFindingModalOpen.value = true;
};

const closeFindingModal = () => {
    isFindingModalOpen.value = false;
    findingForm.reset();
};

const submitFinding = () => {
    findingForm.post(route('admin.audits.findings.store', props.audit.id), {
        onSuccess: () => closeFindingModal(),
    });
};

const formatRupiah = (number) => {
    if (!number) return 'Rp 0';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(number);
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
        title: config.title || 'Konfirmasi tindakan',
        message: config.message || 'Apakah Anda yakin ingin melanjutkan?',
        confirmText: config.confirmText || 'Ya, lanjutkan',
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

const deleteAudit = () => {
    openConfirm({
        title: 'Hapus penugasan audit',
        message: `Apakah Anda yakin ingin menghapus audit ${props.audit.audit_number}? Seluruh temuan terkait akan ikut terhapus.`,
        confirmText: 'Ya, hapus audit',
        type: 'danger',
        action: () => router.delete(route('admin.audits.destroy', props.audit.id)),
    });
};

const sendNotificationNow = (notif) => {
    openConfirm({
        title: `Kirim notifikasi ${notif.rule_name}`,
        message: `Kirim notifikasi WhatsApp sekarang untuk aturan "${notif.rule_name}" ke penerima terkait?`,
        confirmText: 'Kirim sekarang',
        type: 'primary',
        action: () => router.post(route('admin.audits.notifications.send-now', notif.id), {}, { preserveScroll: true }),
    });
};

const sopSelectOptions = computed(() => [
    { value: '', label: 'Tanpa SOP / SE' },
    ...(props.sops || []).map((sop) => ({ value: sop.id, label: `${sop.code} - ${sop.title}` })),
]);
</script>

<template>
    <AppLayout :title="`Audit ${audit.audit_number}`">
        <Head :title="`Audit ${audit.audit_number}`" />

        <!-- Header: breadcrumb + judul + status + aksi dalam satu baris -->
        <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
            <div class="flex min-w-0 flex-wrap items-center gap-3">
                <Link :href="route('admin.audits.index')" class="text-2xl leading-8 text-gray-400 transition-colors duration-150 hover:text-blue-600">Audit</Link>
                <span class="text-2xl leading-8 text-gray-400" aria-hidden="true">/</span>
                <h1 class="text-2xl font-semibold leading-8 text-gray-900 tabular-nums">{{ audit.audit_number }}</h1>
                <StatusBadge :status="audit.status" />
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    @click="openFindingModal"
                    class="inline-flex h-9 items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 text-sm font-medium text-white transition-colors duration-150 hover:bg-blue-700 shadow-sm"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true">
                        <path d="M12 5v14M5 12h14" />
                    </svg>
                    Tambah finding
                </button>
                <Link
                    :href="route('admin.audits.edit', audit.id)"
                    title="Edit audit"
                    aria-label="Edit audit"
                    class="inline-flex h-9 items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 shadow-sm transition-colors duration-150 hover:bg-gray-50"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L18.5 9.5a2.1 2.1 0 0 0-3-3L5 17v3Z" /><path d="m14.5 7.5 3 3" /></svg>
                    <span>Edit</span>
                </Link>
                <button
                    @click="deleteAudit"
                    title="Hapus audit"
                    aria-label="Hapus audit"
                    class="inline-flex h-9 cursor-pointer items-center gap-2 rounded-lg border border-red-300 bg-white px-3 text-sm font-medium text-red-600 shadow-sm transition-colors duration-150 hover:border-red-600 hover:bg-red-600 hover:text-white"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 13h12l1-13M9 7V4h6v3" /></svg>
                    <span>Hapus</span>
                </button>
            </div>
        </div>

        <!-- Fakta audit -->
        <div class="mb-6 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <dl class="grid grid-cols-2 gap-x-6 gap-y-4 md:grid-cols-4">
                <div>
                    <dt class="text-xs text-gray-500">Toko</dt>
                    <dd class="mt-1 text-sm font-medium text-gray-900">{{ audit.store.name }}</dd>
                    <dd class="text-xs text-gray-500 tabular-nums">{{ audit.store.code }} · {{ audit.store.area || '-' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500">Tanggal</dt>
                    <dd class="mt-1 text-sm font-medium text-gray-900 tabular-nums">{{ audit.audit_date }}</dd>
                    <dd class="text-xs text-gray-500 tabular-nums">{{ audit.audit_time }} WIB</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500">Auditor</dt>
                    <dd class="mt-1 text-sm font-medium text-gray-900">{{ audit.auditor.name }}</dd>
                    <dd class="truncate text-xs text-gray-500">{{ audit.auditor.email }}</dd>
                </div>
                <div v-if="audit.location">
                    <dt class="text-xs text-gray-500">Lokasi</dt>
                    <dd class="mt-1 text-sm font-medium text-gray-800">{{ audit.location }}</dd>
                </div>
                <div v-if="audit.notes" class="col-span-2 md:col-span-4">
                    <dt class="text-xs text-gray-500">Catatan</dt>
                    <dd class="mt-1 text-sm text-gray-700">{{ audit.notes }}</dd>
                </div>
            </dl>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <!-- Temuan -->
            <section class="overflow-hidden rounded-xl border border-gray-200 bg-white lg:col-span-2 shadow-sm">
                <div class="flex h-14 items-center gap-3 border-b border-gray-200 px-5">
                    <h2 class="text-base font-semibold text-gray-900">Temuan</h2>
                    <span class="text-base text-gray-400 tabular-nums">{{ audit.findings.length }}</span>
                </div>

                <div v-if="audit.findings.length === 0" class="p-8 text-center text-sm text-gray-500">
                    Belum ada temuan
                </div>

                <div v-else class="divide-y">
                    <Link
                        v-for="(finding, index) in audit.findings"
                        :key="finding.id"
                        :href="route('admin.findings.show', finding.id)"
                        class="group block px-5 py-4 transition-colors duration-150 hover:bg-gray-50"
                    >
                        <div class="flex items-center gap-3">
                            <span class="text-sm font-medium text-gray-400 tabular-nums">#{{ String(index + 1).padStart(3, '0') }}</span>
                            <span class="min-w-0 truncate text-sm font-medium text-gray-900">{{ finding.category }}</span>
                            <SeverityBadge :severity="finding.severity" />
                            <StatusBadge :status="finding.status" />
                            <svg class="ml-auto h-4 w-4 shrink-0 text-gray-400 transition-colors duration-150 group-hover:text-gray-900" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6" /></svg>
                        </div>

                        <p class="mt-2 text-sm leading-relaxed text-gray-900">{{ finding.finding }}</p>
                        <p v-if="finding.recommendation" class="mt-1 text-sm leading-relaxed text-gray-700">
                            <span class="text-gray-500">Rekomendasi · </span>{{ finding.recommendation }}
                        </p>

                        <div
                            v-if="finding.sop || finding.loss_amount > 0 || finding.surplus_amount > 0"
                            class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs tabular-nums"
                        >
                            <span v-if="finding.sop" class="text-gray-500">{{ finding.sop.code }} - {{ finding.sop.title }}</span>
                            <span v-if="finding.loss_amount > 0" class="text-sm font-medium text-red-600">NBH {{ formatRupiah(finding.loss_amount) }}</span>
                            <span v-if="finding.surplus_amount > 0" class="text-sm font-medium text-blue-700">NBL {{ formatRupiah(finding.surplus_amount) }}</span>
                        </div>
                    </Link>
                </div>
            </section>

            <!-- Jadwal notifikasi -->
            <section class="self-start overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="flex h-14 items-center justify-between gap-4 border-b border-gray-200 px-5">
                    <h2 class="text-base font-semibold text-gray-900">Notifikasi</h2>
                    <span class="text-xs text-gray-400">Otomatis (H-N)</span>
                </div>

                <div v-if="!audit.notifications || audit.notifications.length === 0" class="p-6 text-center text-sm text-gray-400">
                    Belum ada jadwal
                </div>

                <div v-else class="divide-y">
                    <div
                        v-for="notif in audit.notifications"
                        :key="notif.id"
                        class="flex items-center justify-between gap-3 px-5 py-3 text-sm"
                    >
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 font-medium text-gray-900">
                                <span>{{ notif.rule_name }}</span>
                                <span class="text-xs font-normal capitalize text-gray-400">{{ notif.channel }}</span>
                            </div>
                            <div class="mt-0.5 text-xs text-gray-500 tabular-nums">{{ notif.scheduled_at }}</div>
                            <div v-if="notif.sent_at" class="mt-0.5 text-xs text-emerald-600 tabular-nums">Terkirim {{ notif.sent_at }}</div>
                            <div v-if="notif.error_message" class="mt-0.5 max-w-[180px] truncate text-xs text-red-500" :title="notif.error_message">
                                {{ notif.error_message }}
                            </div>
                        </div>

                        <div class="flex shrink-0 items-center gap-2">
                            <span
                                class="inline-block rounded-md border px-2 py-0.5 text-xs font-medium"
                                :class="{
                                    'bg-emerald-50 text-emerald-700 border-emerald-200': notif.status === 'SENT',
                                    'bg-amber-50 text-amber-700 border-amber-200': notif.status === 'PENDING',
                                    'bg-red-50 text-red-700 border-red-200': notif.status === 'FAILED',
                                    'bg-gray-100 text-gray-500 border-gray-200': notif.status === 'INACTIVE',
                                }"
                            >
                                <span v-if="notif.status === 'SENT'">Terkirim</span>
                                <span v-else-if="notif.status === 'PENDING'">Menunggu</span>
                                <span v-else-if="notif.status === 'FAILED'">Gagal</span>
                                <span v-else-if="notif.status === 'INACTIVE'">Nonaktif</span>
                                <span v-else>{{ notif.status }}</span>
                            </span>

                            <button
                                v-if="notif.status !== 'SENT' && notif.status !== 'INACTIVE'"
                                @click="sendNotificationNow(notif)"
                                type="button"
                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-gray-300 bg-white text-gray-600 transition-colors duration-150 hover:bg-blue-50 hover:text-blue-600"
                                title="Kirim sekarang"
                                aria-label="Kirim notifikasi sekarang"
                            >
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <!-- Modal tambah finding -->
        <div
            v-if="isFindingModalOpen"
            class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-black/40 p-4 backdrop-blur-xs"
        >
            <div class="w-full max-w-lg overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-[0_8px_24px_rgba(0,0,0,0.08)]">
                <div class="flex h-14 items-center justify-between border-b border-gray-200 px-5">
                    <h3 class="text-base font-semibold text-gray-900">Tambah finding</h3>
                    <button
                        @click="closeFindingModal"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-lg leading-none text-gray-400 transition-colors duration-150 hover:text-gray-600"
                        aria-label="Tutup"
                    >
                        &times;
                    </button>
                </div>

                <form @submit.prevent="submitFinding" class="text-sm">
                    <div class="space-y-4 p-5">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-2 block text-sm font-medium text-gray-900">Kategori</label>
                                <select
                                    v-model="findingForm.category_id"
                                    required
                                    class="h-10 w-full rounded-lg border-gray-300 bg-white pl-3 pr-9 text-sm focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 shadow-sm"
                                >
                                    <option value="">Pilih kategori</option>
                                    <option v-for="cat in categories" :key="cat.id" :value="cat.id">
                                        {{ cat.name }}
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-medium text-gray-900">SOP / SE (opsional)</label>
                                <SearchableSelect
                                    v-model="findingForm.sop_id"
                                    :options="sopSelectOptions"
                                    placeholder="Pilih SOP / SE"
                                />
                            </div>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-medium text-gray-900">Uraian temuan</label>
                            <textarea
                                v-model="findingForm.finding"
                                rows="3"
                                required
                                class="w-full rounded-lg border-gray-300 bg-white px-3 py-2 text-sm focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 shadow-sm"
                            ></textarea>
                        </div>

                        <div>
                            <label class="mb-2 block text-sm font-medium text-gray-900">Rekomendasi</label>
                            <textarea
                                v-model="findingForm.recommendation"
                                rows="2"
                                required
                                class="w-full rounded-lg border-gray-300 bg-white px-3 py-2 text-sm focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 shadow-sm"
                            ></textarea>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <label class="mb-2 block text-sm font-medium text-gray-900">Severity</label>
                                <select
                                    v-model="findingForm.severity"
                                    required
                                    class="h-10 w-full rounded-lg border-gray-300 bg-white pl-3 pr-9 text-sm focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 shadow-sm"
                                >
                                    <option value="MINOR">Minor</option>
                                    <option value="MEDIUM">Medium</option>
                                    <option value="MAJOR">Major</option>
                                </select>
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-medium text-gray-900">NBH (Rp)</label>
                                <input
                                    v-model.number="findingForm.loss_amount"
                                    type="number"
                                    min="0"
                                    placeholder="0"
                                    title="Nilai Barang Hilang"
                                    class="h-10 w-full rounded-lg border-gray-300 bg-white px-3 text-sm tabular-nums focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 shadow-sm"
                                />
                            </div>

                            <div>
                                <label class="mb-2 block text-sm font-medium text-gray-900">NBL (Rp)</label>
                                <input
                                    v-model.number="findingForm.surplus_amount"
                                    type="number"
                                    min="0"
                                    placeholder="0"
                                    title="Nilai Barang Lebih"
                                    class="h-10 w-full rounded-lg border-gray-300 bg-white px-3 text-sm tabular-nums focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 shadow-sm"
                                />
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-3 border-t border-gray-200 px-5 py-4">
                        <button
                            @click="closeFindingModal"
                            type="button"
                            class="inline-flex h-9 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-medium text-gray-700 transition-colors duration-150 hover:bg-gray-50 shadow-sm"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="findingForm.processing"
                            class="inline-flex h-9 items-center justify-center rounded-lg bg-blue-600 px-4 text-sm font-medium text-white transition-colors duration-150 hover:bg-blue-700 disabled:opacity-50 shadow-sm"
                        >
                            Simpan finding
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Konfirmasi -->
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
