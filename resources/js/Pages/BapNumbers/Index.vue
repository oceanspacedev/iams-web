<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import BapCheckerWorkspace from '@/Components/BapCheckerWorkspace.vue';

defineProps({
    items: { type: Array, default: () => [] },
    salaryRecap: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({}) },
    filters: { type: Object, default: () => ({}) },
    unsyncedBapCount: { type: Number, default: 0 },
    options: { type: Object, default: () => ({}) },
    defaultPic: { type: String, default: '' },
    today: { type: String, default: '' },
    canManageChecker: { type: Boolean, default: false },
});
</script>

<template>
    <Head title="Nomor BAP Audit & Rekap NBH" />

    <AppLayout title="Nomor BAP Audit">
        <BapCheckerWorkspace
            title="Nomor BAP Audit"
            subtitle="Register penomoran BAP dan rekap Checker NBH."
            index-route-name="bap-numbers.index"
            :items="items"
            :salary-recap="salaryRecap"
            :summary="summary"
            :filters="filters"
            :unsynced-bap-count="unsyncedBapCount"
            :options="options"
            :default-pic="defaultPic"
            :today="today"
            :can-manage-checker="canManageChecker"
            show-create-bap-button
        />
    </AppLayout>
</template>
