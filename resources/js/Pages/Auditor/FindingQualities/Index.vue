<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import SeverityBadge from '@/Components/SeverityBadge.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import Pagination from '@/Components/Pagination.vue';
import { qualityCategoryColor } from '@/Utils/qualityCategoryColors';

const props = defineProps({
    qualityFindings: {
        type: Array,
        default: () => [],
    },
    stats: {
        type: Object,
        default: () => ({}),
    },
    categories: {
        type: Object,
        default: () => ({}),
    },
    selectedCategory: {
        type: String,
        default: '',
    },
    routePrefix: {
        type: String,
        default: '',
    },
});

const page = usePage();
const currentPrefix = computed(() => {
    if (props.routePrefix) return props.routePrefix;
    if (typeof route === 'function' && route().current('coordinator.*')) return 'coordinator.';
    if (typeof route === 'function' && route().current('auditor.*')) return 'auditor.';
    return (page.props.auth?.user?.roles || []).includes('auditor') ? 'auditor.' : 'coordinator.';
});

const currentPage = ref(1);

const formatRupiah = (number) => {
    if (!number) return 'Rp 0';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(number);
};

const filterByCategory = (categoryKey) => {
    router.get(
        route(`${currentPrefix.value}finding-qualities.index`),
        { category: categoryKey === props.selectedCategory ? '' : categoryKey },
        { preserveState: true, replace: true }
    );
};

watch(() => props.selectedCategory, () => {
    currentPage.value = 1;
});

const paginatedQualityFindings = computed(() => {
    const start = (currentPage.value - 1) * 10;
    return props.qualityFindings.slice(start, start + 10);
});
const categoryColor = qualityCategoryColor;
</script>

<template>
    <AppLayout title="Laporan Finding Quality">
        <Head title="Laporan Finding Quality" />

        <!-- Header -->
        <div class="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">Laporan Finding Quality</h1>
                <p class="text-xs text-gray-500 mt-1">
                    Monitoring dan eskalasi temuan audit berdampak tinggi (High-Impact Audit Findings)
                </p>
            </div>

            <Link
                :href="route(`${currentPrefix.value || currentPrefix}finding-qualities.create`)"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-medium rounded bg-blue-600 text-white hover:bg-blue-700 transition-colors shadow-xs"
            >
                + Buat Laporan Baru
            </Link>
        </div>

        <!-- 4 Kategori Finding Quality (klik untuk filter) -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mb-6">
            <button
                v-for="(cat, key) in categories"
                :key="key"
                type="button"
                @click="filterByCategory(key)"
                class="flex flex-col text-left p-4 rounded-lg border transition-colors text-xs cursor-pointer select-none"
                :class="selectedCategory === key ? categoryColor(key).selected : categoryColor(key).card"
            >
                <div class="font-medium truncate" :class="categoryColor(key).label" :title="cat.label || cat.title">
                    {{ cat.label || cat.title }}
                </div>
                <div class="mt-2 flex items-baseline gap-1.5">
                    <span class="text-2xl font-semibold text-gray-900 tabular-nums leading-tight">{{ stats[key] || 0 }}</span>
                    <span class="text-gray-500">temuan</span>
                </div>
                <p class="mt-1 text-[11px] leading-relaxed line-clamp-2" :class="categoryColor(key).desc" :title="cat.description">
                    {{ cat.description }}
                </p>
            </button>
        </div>

        <!-- Active Filter Indicator -->
        <div v-if="selectedCategory" class="mb-4 flex items-center justify-between bg-slate-100 px-4 py-2 rounded text-xs text-slate-800 border border-slate-200">
            <div class="flex items-center gap-2">
                <span>Filter Kategori: <strong>{{ categories[selectedCategory]?.label || selectedCategory }}</strong></span>
            </div>
            <button @click="filterByCategory('')" class="text-slate-600 hover:text-slate-900 font-medium text-xs">
                Reset Filter ✕
            </button>
        </div>

        <!-- Clean Table / List of Quality Findings with 10-Item Pagination -->
        <div v-if="qualityFindings.length === 0" class="bg-white rounded-lg border border-gray-200 p-12 text-center text-xs text-gray-500">
            <p class="font-medium text-gray-700">Belum ada data laporan Finding Quality.</p>
            <p class="text-gray-400 mt-1">Klik tombol "Buat Laporan Baru" di atas untuk menambahkan temuan berkualitas tinggi.</p>
        </div>

        <div v-else class="space-y-3">
            <div
                v-for="item in paginatedQualityFindings"
                :key="item.id"
                class="bg-white rounded-lg border border-gray-200 p-4 shadow-2xs hover:border-gray-300 transition-colors"
            >
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-3 mb-3 border-b border-gray-100">
                    <div class="flex items-center flex-wrap gap-2 text-xs">
                        <template v-if="item.quality_categories && item.quality_categories.length">
                            <span
                                v-for="catKey in item.quality_categories"
                                :key="catKey"
                                class="inline-flex items-center gap-1.5 font-medium text-gray-800 px-2 py-0.5 rounded border border-gray-200"
                            >
                                <span class="w-1.5 h-1.5 rounded-full" :class="categoryColor(catKey).dot"></span>
                                {{ categories[catKey]?.label || catKey }}
                            </span>
                        </template>
                        <span v-else class="inline-flex items-center gap-1.5 font-medium text-gray-800 px-2 py-0.5 rounded border border-gray-200">
                            <span class="w-1.5 h-1.5 rounded-full" :class="categoryColor(item.quality_category).dot"></span>
                            {{ categories[item.quality_category]?.label || item.quality_category }}
                        </span>
                        <span class="tabular-nums text-gray-700 bg-gray-50 px-2 py-0.5 rounded border border-gray-200">
                            {{ item.audit.audit_number }}
                        </span>
                        <span class="text-gray-500">• {{ item.audit.store_name }} ({{ item.audit.store_code }})</span>
                    </div>

                    <Link
                        :href="route(`${currentPrefix}finding-qualities.show`, item.id)"
                        class="inline-flex items-center px-2.5 py-1 text-xs font-medium rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 transition-colors"
                    >
                        Lihat Laporan →
                    </Link>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-5 text-xs">
                    <div class="md:col-span-2 space-y-2">
                        <div>
                            <h3 class="text-sm font-semibold text-gray-900">{{ item.title }}</h3>
                        </div>

                        <div class="text-gray-700 bg-gray-50 p-2.5 rounded border border-gray-100 line-clamp-2">
                            {{ item.finding.finding }}
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1 text-[11px]">
                            <div>
                                <span class="text-gray-500 font-medium">Root Cause: </span>
                                <span class="text-gray-800">{{ item.root_cause }}</span>
                            </div>
                            <div>
                                <span class="text-gray-500 font-medium">Rekomendasi: </span>
                                <span class="text-gray-800">{{ item.recommendation }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="border-t md:border-t-0 md:border-l md:border-gray-100 md:pl-5 space-y-2">
                        <div>
                            <div class="text-[11px] text-gray-500 font-medium">Nilai Dampak / Kerugian</div>
                            <div class="text-sm font-semibold text-gray-900 tabular-nums mt-0.5">
                                {{ formatRupiah(item.impact_amount || item.finding.loss_amount) }}
                            </div>
                        </div>

                        <div>
                            <div class="text-[11px] text-gray-500 font-medium">Severity Finding</div>
                            <div class="mt-1">
                                <SeverityBadge :severity="item.finding.severity" :show-timeline="true" />
                            </div>
                        </div>

                        <div class="pt-2 border-t border-gray-100 text-[11px] text-gray-400 space-y-0.5">
                            <div>Pelapor: <span class="text-gray-700">{{ item.reported_by }}</span></div>
                            <div>Tanggal: <span class="tabular-nums text-gray-600">{{ item.created_at }}</span></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pagination Footer -->
            <Pagination
                :current-page="currentPage"
                :per-page="10"
                :total-items="qualityFindings.length"
                @update:current-page="currentPage = $event"
            />
        </div>
    </AppLayout>
</template>
