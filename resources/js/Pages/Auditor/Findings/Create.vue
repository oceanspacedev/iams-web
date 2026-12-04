<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import OperationalFindingMatrix from '@/Components/OperationalFindingMatrix.vue';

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
    findingTemplates: {
        type: Array,
        default: () => [],
    },
    defaultTemplateKey: {
        type: String,
        default: null,
    },
    existingFindings: {
        type: Array,
        default: () => [],
    },
    routePrefix: {
        type: String,
        default: '',
    },
});

const inputMode = ref(props.defaultTemplateKey ? 'template' : 'single');

const currentPrefix = computed(() => {
    if (props.routePrefix) return props.routePrefix;
    if (typeof route === 'function' && route().current('coordinator.*')) return 'coordinator.';
    return 'auditor.';
});

const form = useForm({
    category_id: props.audit.category_id || (props.categories.length > 0 ? props.categories[0].id : ''),
    finding_topic: '',
    sop_id: '',
    finding: '',
    loss_amount: '',
    surplus_amount: '',
    auditor_opinion: '',
    recommendation: '',
    severity: 'MINOR',
});

const selectedCategory = computed(() => {
    return props.categories.find(c => Number(c.id) === Number(form.category_id)) || null;
});

const availableFindingTopics = computed(() => {
    return Array.isArray(selectedCategory.value?.finding_topics) ? selectedCategory.value.finding_topics : [];
});

const topicMode = ref('preset');

const selectedTopicOption = computed({
    get: () => {
        if (topicMode.value === 'custom') return '__CUSTOM__';
        return availableFindingTopics.value.includes(form.finding_topic) ? form.finding_topic : '';
    },
    set: (val) => {
        if (val === '__CUSTOM__') {
            topicMode.value = 'custom';
            if (availableFindingTopics.value.includes(form.finding_topic)) {
                form.finding_topic = '';
            }
        } else {
            topicMode.value = 'preset';
            form.finding_topic = val;
        }
    },
});

watch(() => form.category_id, () => {
    const topics = availableFindingTopics.value;
    if (topicMode.value === 'preset' && !topics.includes(form.finding_topic)) {
        form.finding_topic = '';
    }
});

const submit = () => {
    form.post(route(`${currentPrefix.value}findings.store`, props.audit.id));
};
</script>

<template>
    <AppLayout title="Buat Finding Baru">
        <Head :title="`Tambah Finding - ${audit.audit_number}`" />

        <div class="mb-6 flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
            <div>
                <div class="flex items-center gap-2 text-xs text-gray-500 mb-1">
                    <Link :href="route(`${currentPrefix}audits.index`)" class="hover:text-blue-600">Audits</Link>
                    <span>/</span>
                    <Link :href="route(`${currentPrefix}audits.show`, audit.id)" class="hover:text-blue-600">{{ audit.audit_number }}</Link>
                    <span>/</span>
                    <span class="text-gray-900 font-medium">Buat Finding</span>
                </div>
                <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">Tambah Temuan Audit (Finding)</h1>
                <p class="text-xs text-gray-500 mt-1">
                    Audit No: {{ audit.audit_number }}
                    <span v-if="audit.audit_type">• {{ audit.audit_type }}</span>
                    • Toko: {{ audit.store.name }}
                </p>
            </div>

            <div class="inline-flex rounded-md border border-gray-200 bg-white p-0.5 text-xs shadow-2xs self-start sm:self-auto">
                <button
                    type="button"
                    @click="inputMode = 'template'"
                    class="px-3 py-1.5 rounded font-medium transition-colors cursor-pointer"
                    :class="
                        inputMode === 'template'
                            ? 'bg-slate-800 text-white'
                            : 'text-gray-600 hover:text-gray-900'
                    "
                >
                    Template Checklist (Operasional &amp; Virtual)
                </button>
                <button
                    type="button"
                    @click="inputMode = 'single'"
                    class="px-3 py-1.5 rounded font-medium transition-colors cursor-pointer"
                    :class="
                        inputMode === 'single'
                            ? 'bg-slate-800 text-white'
                            : 'text-gray-600 hover:text-gray-900'
                    "
                >
                    Input Satuan
                </button>
            </div>
        </div>

        <OperationalFindingMatrix
            v-if="inputMode === 'template' && findingTemplates.length > 0"
            :audit="audit"
            :categories="categories"
            :sops="sops"
            :finding-templates="findingTemplates"
            :default-template-key="defaultTemplateKey"
            :existing-findings="existingFindings"
            :current-prefix="currentPrefix"
        />

        <div v-else class="bg-white rounded border border-gray-200 p-6 shadow-xs w-full">
            <form @submit.prevent="submit" class="space-y-6 text-xs">
                <!-- Row 1: Category & Kelompok Temuan -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block font-medium text-gray-700 mb-1.5">
                            Kategori Audit (Divisi) <span class="text-red-500">*</span>
                        </label>
                        <select
                            v-model="form.category_id"
                            required
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        >
                            <option value="" disabled>Pilih Kategori</option>
                            <option v-for="cat in categories" :key="cat.id" :value="cat.id">
                                {{ cat.name }}
                            </option>
                        </select>
                        <div v-if="form.errors.category_id" class="text-red-600 text-[11px] mt-1">{{ form.errors.category_id }}</div>
                    </div>

                    <div>
                        <label class="block font-medium text-gray-700 mb-1.5">
                            Kelompok / Item Temuan
                            <span v-if="availableFindingTopics.length > 0" class="text-red-500">*</span>
                        </label>
                        <select
                            v-model="selectedTopicOption"
                            :required="availableFindingTopics.length > 0 && topicMode === 'preset'"
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        >
                            <option value="" disabled>
                                {{ availableFindingTopics.length > 0
                                    ? '-- Pilih Kelompok Temuan --'
                                    : `-- Belum ada item master (${selectedCategory?.name || 'divisi ini'}) --` }}
                            </option>
                            <option v-for="topic in availableFindingTopics" :key="topic" :value="topic">
                                {{ topic }}
                            </option>
                            <option value="__CUSTOM__">+ Lainnya (Ketik Manual)</option>
                        </select>
                        <input
                            v-if="topicMode === 'custom'"
                            v-model="form.finding_topic"
                            type="text"
                            :required="availableFindingTopics.length > 0"
                            placeholder="Ketik nama kelompok temuan lainnya..."
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 mt-2"
                        />
                        <p v-if="availableFindingTopics.length === 0" class="text-[11px] text-amber-700 mt-1">
                            Daftar pilihan untuk <strong>{{ selectedCategory?.name || 'divisi ini' }}</strong> belum diisi Admin di menu Master Data &rarr; Jenis &amp; Item Temuan.
                        </p>
                        <div v-if="form.errors.finding_topic" class="text-red-600 text-[11px] mt-1">{{ form.errors.finding_topic }}</div>
                    </div>
                </div>

                <!-- Row 2: SOP & Severity -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block font-medium text-gray-700 mb-1.5">
                            SOP / Surat Edaran Terkait
                        </label>
                        <select
                            v-model="form.sop_id"
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        >
                            <option value="">Pilih SOP/SE (Opsional)</option>
                            <option v-for="sop in sops" :key="sop.id" :value="sop.id">
                                {{ sop.code }} - {{ sop.title }}
                            </option>
                        </select>
                        <div v-if="form.errors.sop_id" class="text-red-600 text-[11px] mt-1">{{ form.errors.sop_id }}</div>
                    </div>

                    <div>
                        <label class="block font-medium text-gray-700 mb-1.5">
                            Severity / Dampak <span class="text-red-500">*</span>
                        </label>
                        <select
                            v-model="form.severity"
                            required
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 font-medium"
                        >
                            <option value="MINOR">Minor (Timeline SLA: 3 - 7 hari)</option>
                            <option value="MEDIUM">Medium (Timeline SLA: 8 - 14 hari)</option>
                            <option value="MAJOR">Major (Timeline SLA: 15 - 30 hari)</option>
                            <option value="CONTINUOUS">Continuous (Dalam Monitoring)</option>
                            <option value="KESESUAIAN">Kesesuaian (Tidak Ada Temuan)</option>
                        </select>
                        <div v-if="form.errors.severity" class="text-red-600 text-[11px] mt-1">{{ form.errors.severity }}</div>
                    </div>
                </div>

                <!-- Severity SLA Info Guide -->
                <div class="bg-gray-50/80 border border-gray-200 rounded-lg p-3 grid grid-cols-2 sm:grid-cols-5 gap-2.5 text-center text-xs">
                    <!-- Minor Card -->
                    <button
                        type="button"
                        @click="form.severity = 'MINOR'"
                        class="p-2.5 rounded-lg border text-center transition-all cursor-pointer select-none"
                        :class="form.severity === 'MINOR'
                            ? 'bg-emerald-100 border-emerald-500 ring-2 ring-emerald-400 text-emerald-950 font-bold shadow-xs'
                            : 'bg-emerald-50/70 border-emerald-200 text-emerald-800 hover:bg-emerald-100/60 hover:border-emerald-300'"
                    >
                        <div class="text-xs font-semibold flex items-center justify-center gap-1">
                            <span>Minor</span>
                            <span v-if="form.severity === 'MINOR'" class="text-emerald-700 text-[11px]">✓</span>
                        </div>
                        <div class="text-[11px] text-emerald-700/90 tabular-nums mt-0.5 font-medium">3 - 7 hari</div>
                    </button>

                    <!-- Medium Card -->
                    <button
                        type="button"
                        @click="form.severity = 'MEDIUM'"
                        class="p-2.5 rounded-lg border text-center transition-all cursor-pointer select-none"
                        :class="form.severity === 'MEDIUM'
                            ? 'bg-amber-100 border-amber-500 ring-2 ring-amber-400 text-amber-950 font-bold shadow-xs'
                            : 'bg-amber-50/70 border-amber-200 text-amber-800 hover:bg-amber-100/60 hover:border-amber-300'"
                    >
                        <div class="text-xs font-semibold flex items-center justify-center gap-1">
                            <span>Medium</span>
                            <span v-if="form.severity === 'MEDIUM'" class="text-amber-700 text-[11px]">✓</span>
                        </div>
                        <div class="text-[11px] text-amber-700/90 tabular-nums mt-0.5 font-medium">8 - 14 hari</div>
                    </button>

                    <!-- Major Card -->
                    <button
                        type="button"
                        @click="form.severity = 'MAJOR'"
                        class="p-2.5 rounded-lg border text-center transition-all cursor-pointer select-none"
                        :class="form.severity === 'MAJOR'
                            ? 'bg-rose-100 border-rose-500 ring-2 ring-rose-400 text-rose-950 font-bold shadow-xs'
                            : 'bg-rose-50/70 border-rose-200 text-rose-800 hover:bg-rose-100/60 hover:border-rose-300'"
                    >
                        <div class="text-xs font-semibold flex items-center justify-center gap-1">
                            <span>Major</span>
                            <span v-if="form.severity === 'MAJOR'" class="text-rose-700 text-[11px]">✓</span>
                        </div>
                        <div class="text-[11px] text-rose-700/90 tabular-nums mt-0.5 font-medium">15 - 30 hari</div>
                    </button>

                    <!-- Continuous Card -->
                    <button
                        type="button"
                        @click="form.severity = 'CONTINUOUS'"
                        class="p-2.5 rounded-lg border text-center transition-all cursor-pointer select-none"
                        :class="form.severity === 'CONTINUOUS'
                            ? 'bg-purple-100 border-purple-500 ring-2 ring-purple-400 text-purple-950 font-bold shadow-xs'
                            : 'bg-purple-50/70 border-purple-200 text-purple-800 hover:bg-purple-100/60 hover:border-purple-300'"
                    >
                        <div class="text-xs font-semibold flex items-center justify-center gap-1">
                            <span>Continuous</span>
                            <span v-if="form.severity === 'CONTINUOUS'" class="text-purple-700 text-[11px]">✓</span>
                        </div>
                        <div class="text-[11px] text-purple-700/90 mt-0.5 font-medium">Monitoring</div>
                    </button>

                    <!-- Kesesuaian Card -->
                    <button
                        type="button"
                        @click="form.severity = 'KESESUAIAN'"
                        class="col-span-2 sm:col-span-1 p-2.5 rounded-lg border text-center transition-all cursor-pointer select-none"
                        :class="form.severity === 'KESESUAIAN'
                            ? 'bg-sky-100 border-sky-500 ring-2 ring-sky-400 text-sky-950 font-bold shadow-xs'
                            : 'bg-sky-50/70 border-sky-200 text-sky-800 hover:bg-sky-100/60 hover:border-sky-300'"
                    >
                        <div class="text-xs font-semibold flex items-center justify-center gap-1">
                            <span>Kesesuaian</span>
                            <span v-if="form.severity === 'KESESUAIAN'" class="text-sky-700 text-[11px]">✓</span>
                        </div>
                        <div class="text-[11px] text-sky-700/90 mt-0.5 font-medium">Tidak Ada Temuan</div>
                    </button>
                </div>

                <!-- Row 2: NBH (Nilai Barang Hilang) & NBL (Nilai Barang Lebih) -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block font-medium text-gray-700 mb-1.5">
                            NBH - Nilai Barang Hilang (Rp)
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-500 text-xs">Rp</span>
                            <input
                                v-model="form.loss_amount"
                                type="number"
                                min="0"
                                step="0.01"
                                placeholder="0"
                                class="w-full pl-9 text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                            />
                        </div>
                        <div v-if="form.errors.loss_amount" class="text-red-600 text-[11px] mt-1">{{ form.errors.loss_amount }}</div>
                    </div>
                    <div>
                        <label class="block font-medium text-gray-700 mb-1.5">
                            NBL - Nilai Barang Lebih (Rp)
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-500 text-xs">Rp</span>
                            <input
                                v-model="form.surplus_amount"
                                type="number"
                                min="0"
                                step="0.01"
                                placeholder="0"
                                class="w-full pl-9 text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                            />
                        </div>
                        <div v-if="form.errors.surplus_amount" class="text-red-600 text-[11px] mt-1">{{ form.errors.surplus_amount }}</div>
                    </div>
                </div>

                <!-- Row 3: Finding Description -->
                <div>
                    <label class="block font-medium text-gray-700 mb-1.5">
                        Uraian Temuan (Finding) <span class="text-red-500">*</span>
                    </label>
                    <textarea
                        v-model="form.finding"
                        rows="4"
                        required
                        placeholder="Jelaskan kondisi temuan audit secara objektif dan faktual..."
                        class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                    ></textarea>
                    <div v-if="form.errors.finding" class="text-red-600 text-[11px] mt-1">{{ form.errors.finding }}</div>
                </div>

                <!-- Row 4: Auditor Opinion & Recommendation -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block font-medium text-gray-700 mb-1.5">
                            Opini Auditor
                        </label>
                        <textarea
                            v-model="form.auditor_opinion"
                            rows="3"
                            placeholder="Analisis penyebab atau penilaian auditor terhadap dampak temuan..."
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        ></textarea>
                        <div v-if="form.errors.auditor_opinion" class="text-red-600 text-[11px] mt-1">{{ form.errors.auditor_opinion }}</div>
                    </div>

                    <div>
                        <label class="block font-medium text-gray-700 mb-1.5">
                            Rekomendasi Perbaikan <span class="text-red-500">*</span>
                        </label>
                        <textarea
                            v-model="form.recommendation"
                            rows="3"
                            required
                            placeholder="Langkah-langkah perbaikan yang disarankan untuk unit / auditee..."
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        ></textarea>
                        <div v-if="form.errors.recommendation" class="text-red-600 text-[11px] mt-1">{{ form.errors.recommendation }}</div>
                    </div>
                </div>

                <!-- Actions -->
                <div class="pt-4 border-t border-gray-200 flex items-center justify-end gap-3">
                    <Link
                        :href="route(`${currentPrefix}audits.show`, audit.id)"
                        class="px-4 py-2 text-xs font-medium rounded border border-gray-300 text-gray-700 bg-white hover:bg-gray-50 transition-colors"
                    >
                        Batal
                    </Link>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex items-center gap-2 px-5 py-2 text-xs font-medium rounded bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50 transition-colors shadow-xs"
                    >
                        <svg v-if="form.processing" class="animate-spin -ml-1 mr-1 h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                        <span>{{ form.processing ? 'Menyimpan...' : 'Simpan Finding' }}</span>
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
