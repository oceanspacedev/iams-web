<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ExecutiveDashboard from '@/Components/ExecutiveDashboard.vue';

defineProps({
    filters: { type: Object, default: () => ({}) },
    filter_options: { type: Object, default: () => ({}) },
    stats: { type: Object, required: true },
    by_entity: { type: Array, default: () => [] },
    follow_up_findings: { type: Array, default: () => [] },
    recent_audits: { type: Array, default: () => [] },
});
</script>

<template>
    <AppLayout title="Koordinator Dashboard">
        <Head title="Dashboard — Koordinator" />
        <ExecutiveDashboard
            route-prefix="coordinator."
            :filters="filters"
            :filter_options="filter_options"
            :stats="stats"
            :by_entity="by_entity"
            :follow_up_findings="follow_up_findings"
            :recent_audits="recent_audits"
        />
    </AppLayout>
</template>
