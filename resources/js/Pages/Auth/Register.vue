<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import InputError from '@/Components/InputError.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';

const props = defineProps({
    availableRoles: {
        type: Array,
        default: () => [],
    },
});

const form = useForm({
    name: '',
    phone: '',
    email: '',
    requested_role: 'auditor',
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('register'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <div class="min-h-screen bg-slate-100 flex flex-col items-center justify-center p-3 sm:p-5 font-sans antialiased text-slate-800">
        <Head title="Pendaftaran Akun Baru — Sistem Audit (IAMS)" />

        <div class="w-full max-w-[460px] bg-white rounded-2xl shadow-sm border border-slate-200 p-6 sm:p-7 my-auto">
            <!-- Centered Logo & System Name -->
            <div class="flex flex-col items-center text-center mb-5">
                <ApplicationLogo size="w-10 h-10" />
                <h1 class="mt-2.5 text-lg font-bold text-slate-900 tracking-tight leading-tight">
                    IAMS
                </h1>
                <p class="text-xs text-slate-500 mt-0.5">
                    Internal Audit Management
                </p>
            </div>

            <form @submit.prevent="submit" class="space-y-3">
                <!-- Nama Lengkap -->
                <div>
                    <label for="name" class="block text-xs font-medium text-slate-700 mb-1">
                        Nama Lengkap <span class="text-red-500">*</span>
                    </label>
                    <input
                        id="name"
                        type="text"
                        v-model="form.name"
                        required
                        autofocus
                        placeholder="Nama sesuai identitas kantor"
                        class="w-full text-xs rounded-lg border border-slate-200 bg-slate-50/60 px-3 py-1.5 text-slate-900 placeholder:text-slate-400 focus:bg-white focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 outline-none transition"
                    />
                    <InputError class="mt-1" :message="form.errors.name" />
                </div>

                <!-- Baris 2: Nomor WhatsApp & Email -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="phone" class="block text-xs font-medium text-slate-700 mb-1">
                            Nomor WhatsApp <span class="text-red-500">*</span>
                        </label>
                        <input
                            id="phone"
                            type="text"
                            v-model="form.phone"
                            required
                            placeholder="Contoh: 081234567890"
                            class="w-full text-xs rounded-lg border border-slate-200 bg-slate-50/60 px-3 py-1.5 text-slate-900 placeholder:text-slate-400 focus:bg-white focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 outline-none transition"
                        />
                        <InputError class="mt-1" :message="form.errors.phone" />
                    </div>
                    <div>
                        <label for="email" class="block text-xs font-medium text-slate-700 mb-1">
                            Alamat Email <span class="text-red-500">*</span>
                        </label>
                        <input
                            id="email"
                            type="email"
                            v-model="form.email"
                            required
                            placeholder="nama@perusahaan.com"
                            class="w-full text-xs rounded-lg border border-slate-200 bg-slate-50/60 px-3 py-1.5 text-slate-900 placeholder:text-slate-400 focus:bg-white focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 outline-none transition"
                        />
                        <InputError class="mt-1" :message="form.errors.email" />
                    </div>
                </div>

                <!-- Pengajuan Jabatan / Role -->
                <div>
                    <label for="requested_role" class="block text-xs font-medium text-slate-700 mb-1">
                        Pengajuan Jabatan / Role <span class="text-red-500">*</span>
                    </label>
                    <select
                        id="requested_role"
                        v-model="form.requested_role"
                        required
                        class="w-full text-xs rounded-lg border border-slate-200 bg-slate-50/60 px-3 py-1.5 text-slate-900 focus:bg-white focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 outline-none transition"
                    >
                        <option v-for="r in availableRoles" :key="r.value" :value="r.value">
                            {{ r.label }}
                        </option>
                    </select>
                    <InputError class="mt-1" :message="form.errors.requested_role" />
                </div>

                <!-- Kata Sandi & Konfirmasi -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="password" class="block text-xs font-medium text-slate-700 mb-1">
                            Kata Sandi <span class="text-red-500">*</span>
                        </label>
                        <input
                            id="password"
                            type="password"
                            v-model="form.password"
                            required
                            autocomplete="new-password"
                            placeholder="Minimal 8 karakter"
                            class="w-full text-xs rounded-lg border border-slate-200 bg-slate-50/60 px-3 py-1.5 text-slate-900 placeholder:text-slate-400 focus:bg-white focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 outline-none transition"
                        />
                        <InputError class="mt-1" :message="form.errors.password" />
                    </div>
                    <div>
                        <label for="password_confirmation" class="block text-xs font-medium text-slate-700 mb-1">
                            Konfirmasi Kata Sandi <span class="text-red-500">*</span>
                        </label>
                        <input
                            id="password_confirmation"
                            type="password"
                            v-model="form.password_confirmation"
                            required
                            autocomplete="new-password"
                            placeholder="Ketik ulang kata sandi"
                            class="w-full text-xs rounded-lg border border-slate-200 bg-slate-50/60 px-3 py-1.5 text-slate-900 placeholder:text-slate-400 focus:bg-white focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 outline-none transition"
                        />
                        <InputError class="mt-1" :message="form.errors.password_confirmation" />
                    </div>
                </div>

                <!-- Notice -->
                <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-600 leading-relaxed">
                    Akun baru akan diverifikasi oleh Administrator sebelum dapat login ke sistem.
                </div>

                <!-- Submit Button -->
                <div class="pt-1">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full py-2 px-4 rounded-lg bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white text-xs font-semibold transition disabled:opacity-50 cursor-pointer shadow-xs"
                    >
                        {{ form.processing ? 'Memproses Pendaftaran...' : 'Daftar Sekarang' }}
                    </button>
                </div>

                <!-- Link to Login -->
                <div class="text-center text-xs text-slate-500 pt-1">
                    Sudah memiliki akun?
                    <Link :href="route('login')" class="text-blue-600 hover:text-blue-700 font-semibold hover:underline ml-1">
                        Masuk di sini
                    </Link>
                </div>
            </form>
        </div>
    </div>
</template>
