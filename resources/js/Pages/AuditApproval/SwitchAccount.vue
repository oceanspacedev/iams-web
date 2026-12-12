<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';

defineProps({ switchUrl: { type: String, required: true } });
const page = usePage();
</script>

<template>
    <GuestLayout>
        <Head title="Akses approval audit" />
        <h1 class="text-lg font-semibold text-gray-900 dark:text-gray-100">Masuk sebagai koordinator audit</h1>
        <p class="mt-3 text-sm text-gray-700 dark:text-gray-300">
            Anda sedang masuk sebagai <strong>{{ page.props.auth.user.name }}</strong>.
            Persetujuan penutupan hanya tersedia untuk koordinator aktif sesuai kategori audit atau yang terdaftar di Tim Auditor pada jadwal ini.
        </p>
        <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">
            Jika akun Anda sudah benar, minta pengelola jadwal memeriksa penugasan Anda.
        </p>
        <div class="mt-5 flex flex-wrap items-center gap-4">
            <Link :href="switchUrl" method="post" as="button"
                class="rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                Ganti akun
            </Link>
            <Link :href="route('dashboard')" class="text-sm text-blue-700 underline dark:text-blue-300">Kembali ke dashboard</Link>
        </div>
    </GuestLayout>
</template>
