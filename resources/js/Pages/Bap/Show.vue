<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import BapDocumentSheet from '@/Components/BapDocumentSheet.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';

const props = defineProps({
    bap: {
        type: Object,
        required: true,
    },
});

const page = usePage();
const isAdmin = computed(() => (page.props.auth?.user?.roles || []).includes('admin'));
const confirmDelete = ref(false);

const destroyBap = () => {
    confirmDelete.value = false;
    router.delete(route('bap.destroy', props.bap.id));
};
</script>

<template>
    <Head :title="`BAP ${bap.number}`" />

    <AppLayout title="Detail Berita Acara Pemeriksaan (BAP)">
        <div class="space-y-5">
            <!-- Top Action Bar -->
            <div class="max-w-[820px] mx-auto flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
                <div>
                    <div class="flex items-center gap-1.5 text-xs text-gray-500 mb-1">
                        <Link :href="route('bap.index')" class="hover:text-blue-600 transition-colors">
                            Daftar BAP
                        </Link>
                        <span>/</span>
                        <span class="text-gray-800 font-medium truncate max-w-[260px]">{{ bap.number }}</span>
                    </div>
                    <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">{{ bap.number }}</h1>
                    <p class="text-xs text-gray-500 mt-0.5">
                        {{ bap.entity?.legal_name || '—' }} • {{ bap.bap_date_label }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        :href="route('bap.index')"
                        class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 transition-colors"
                    >
                        ← Kembali
                    </Link>
                    <Link
                        v-if="isAdmin"
                        :href="route('bap.edit', bap.id)"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 transition-colors"
                    >
                        Edit BAP
                    </Link>

                    <button
                        v-if="isAdmin"
                        type="button"
                        @click="confirmDelete = true"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-300 bg-white text-red-600 hover:bg-red-50 transition-colors cursor-pointer"
                    >
                        Hapus
                    </button>

                    <a
                        :href="route('bap.export-pdf', bap.id)"
                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        Download PDF
                    </a>
                </div>
            </div>

            <!-- Centered A4 Portrait Preview Sheet -->
            <div class="max-w-[820px] mx-auto">
                <BapDocumentSheet :bap="bap" />
            </div>
        </div>

        <ConfirmModal
            :show="confirmDelete"
            title="Hapus Berita Acara Pemeriksaan"
            :message="`Apakah Anda yakin ingin menghapus BAP &quot;${bap.number}&quot;?`"
            confirm-text="Ya, Hapus BAP"
            type="danger"
            @confirm="destroyBap"
            @close="confirmDelete = false"
        />
    </AppLayout>
</template>
