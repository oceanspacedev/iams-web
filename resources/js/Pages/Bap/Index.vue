<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import BapCheckerWorkspace from '@/Components/BapCheckerWorkspace.vue';

defineProps({
    baps: {
        type: Array,
        default: () => [],
    },
    entities: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({ search: '', business_entity_id: '' }),
    },
    registry: {
        type: Object,
        required: true,
    },
});
</script>

<template>
    <Head title="Berita Acara Pemeriksaan (BAP)" />

    <AppLayout title="Berita Acara Pemeriksaan (BAP)">
        <BapCheckerWorkspace
            title="Berita Acara Pemeriksaan (BAP)"
            subtitle="Daftar BAP, Checker NBH, dan arsip surat BAP."
            index-route-name="bap.index"
            :items="registry.items"
            :salary-recap="registry.salaryRecap"
            :summary="registry.summary"
            :filters="registry.filters"
            :unsynced-bap-count="registry.unsyncedBapCount"
            :options="registry.options"
            :default-pic="registry.defaultPic"
            :today="registry.today"
            :can-manage-checker="Boolean(registry.canManageChecker)"
            show-create-bap-button
            show-letters-tab
            :letters="baps"
        />
    </AppLayout>
</template>
