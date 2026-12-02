<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

defineProps({
    collapsed: {
        type: Boolean,
        default: false,
    },
    mobile: {
        type: Boolean,
        default: false,
    },
});

const page = usePage();
const hiddenMenus = computed(() => page.props.hidden_menus || []);

const auditModuleMenus = [
    {
        key: 'lhp',
        label: 'LHP',
        routeName: 'lhp.index',
        routePattern: 'lhp.*',
        iconPath: 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
    },
    {
        key: 'bap',
        label: 'BAP',
        routeName: 'bap.index',
        routePattern: 'bap.*',
        iconPath: 'M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z',
    },
    {
        key: 'audit_checklists',
        label: 'Form Ceklis Audit',
        routeName: 'audit-checklists.index',
        routePattern: 'audit-checklists.*',
        iconPath: 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
    },
];

const visibleMenus = computed(() =>
    auditModuleMenus.filter((item) => !hiddenMenus.value.includes(item.key))
);

const isActive = (pattern) => route().current(pattern);
</script>

<template>
    <Link
        v-for="item in visibleMenus"
        :key="item.routeName"
        :href="route(item.routeName)"
        :title="!mobile && collapsed ? item.label : ''"
        class="flex items-center gap-3 px-3 py-2 text-xs font-medium rounded transition-colors"
        :class="[
            isActive(item.routePattern)
                ? 'bg-slate-800 text-white font-medium border border-slate-700/60 shadow-2xs'
                : 'text-gray-300 hover:bg-gray-800 hover:text-white',
            !mobile && collapsed ? 'justify-center px-2' : '',
        ]"
    >
        <svg v-if="!mobile" class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="item.iconPath" />
        </svg>
        <span v-if="mobile || !collapsed" class="truncate">{{ item.label }}</span>
    </Link>
</template>
