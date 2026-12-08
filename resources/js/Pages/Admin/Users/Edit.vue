<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    user: {
        type: Object,
        required: true,
    },
    roles: {
        type: Array,
        default: () => [],
    },
    auditCategories: {
        type: Array,
        default: () => [],
    },
});

const initialCategoryIds = Array.isArray(props.user.audit_category_ids) && props.user.audit_category_ids.length > 0
    ? props.user.audit_category_ids.map(Number)
    : (props.user.audit_category_id ? [Number(props.user.audit_category_id)] : []);

const form = useForm({
    name: props.user.name,
    email: props.user.email,
    phone: props.user.phone || '',
    password: '',
    audit_category_ids: initialCategoryIds,
    role: props.user.role || 'auditor',
    is_active: Boolean(props.user.is_active),
});

const submit = () => {
    form.put(route('admin.users.update', props.user.id));
};
</script>

<template>
    <AppLayout :title="`Edit User - ${user.name}`">
        <Head :title="`Edit User - ${user.name} — Admin`" />

        <div class="mb-6">
            <div class="flex items-center gap-2 text-xs text-gray-500 mb-1">
                <Link :href="route('admin.users.index')" class="hover:text-blue-600">Users</Link>
                <span>/</span>
                <span class="text-gray-900 font-medium">{{ user.name }}</span>
            </div>
            <h1 class="text-lg sm:text-xl font-semibold text-gray-900 tracking-tight">Edit Data Pengguna</h1>
            <p class="text-xs text-gray-500 mt-1">Perbarui informasi profil, role jabatan, dan status akun</p>
        </div>

        <div class="bg-white rounded-lg border border-gray-200 p-6 shadow-xs w-full text-xs">
            <form @submit.prevent="submit" class="space-y-4">
                <div>
                    <label class="block font-medium text-gray-700 mb-1">Nama Lengkap <span class="text-red-500">*</span></label>
                    <input
                        v-model="form.name"
                        type="text"
                        required
                        class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                    />
                    <div v-if="form.errors.name" class="text-red-600 text-[11px] mt-1">{{ form.errors.name }}</div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block font-medium text-gray-700 mb-1">Email <span class="text-red-500">*</span></label>
                        <input
                            v-model="form.email"
                            type="email"
                            required
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        />
                        <div v-if="form.errors.email" class="text-red-600 text-[11px] mt-1">{{ form.errors.email }}</div>
                    </div>

                    <div>
                        <label class="block font-medium text-gray-700 mb-1">No. WhatsApp</label>
                        <input
                            v-model="form.phone"
                            type="text"
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        />
                        <div v-if="form.errors.phone" class="text-red-600 text-[11px] mt-1">{{ form.errors.phone }}</div>
                    </div>
                </div>

                <div>
                    <label class="block font-medium text-gray-700 mb-1">Password Baru (Biarkan kosong jika tidak diubah)</label>
                    <input
                        v-model="form.password"
                        type="password"
                        placeholder="••••••••"
                        class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                    />
                    <div v-if="form.errors.password" class="text-red-600 text-[11px] mt-1">{{ form.errors.password }}</div>
                </div>

                <div class="grid grid-cols-2 gap-4 pt-1">
                    <div>
                        <label class="block font-medium text-gray-700 mb-1">Role / Jabatan <span class="text-red-500">*</span></label>
                        <select
                            v-model="form.role"
                            required
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500 font-medium"
                        >
                            <option value="admin">Admin (Administrator - Full Access)</option>
                            <option value="chief">Chief Auditor (Head of Audit)</option>
                            <option value="asmen">Asisten Manager (Asmen)</option>
                            <option value="coordinator">Koordinator Audit</option>
                            <option value="auditor">Staff Audit</option>
                        </select>
                        <div v-if="form.errors.role" class="text-red-600 text-[11px] mt-1">{{ form.errors.role }}</div>
                    </div>

                    <div>
                        <label class="block font-medium text-gray-700 mb-1">Status Akun</label>
                        <select
                            v-model="form.is_active"
                            class="w-full text-xs rounded border-gray-300 focus:border-blue-500 focus:ring-blue-500"
                        >
                            <option :value="true">Aktif</option>
                            <option :value="false">Nonaktif</option>
                        </select>
                    </div>
                </div>

                <div v-if="['auditor', 'coordinator'].includes(form.role)">
                    <label class="block font-medium text-gray-700 mb-1.5">Kategori Audit (Bisa pilih lebih dari 1)</label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <label
                            v-for="category in auditCategories"
                            :key="category.id"
                            class="flex items-center gap-2.5 px-3 py-2 rounded border cursor-pointer transition"
                            :class="
                                form.audit_category_ids.includes(category.id)
                                    ? 'border-blue-300 bg-blue-50/70 text-blue-900 font-medium'
                                    : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50'
                            "
                        >
                            <input
                                type="checkbox"
                                :value="category.id"
                                v-model="form.audit_category_ids"
                                class="rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                            />
                            <span>{{ category.name }}</span>
                        </label>
                    </div>
                    <p class="text-[11px] text-gray-500 mt-1.5">
                        Koordinator &amp; Staff memonitor seluruh temuan dan menerima notifikasi pada kategori audit yang dipilih. Role Admin, Chief, dan Asmen melihat semua kategori.
                    </p>
                    <div v-if="form.errors.audit_category_ids || form.errors.audit_category_id" class="text-red-600 text-[11px] mt-1">
                        {{ form.errors.audit_category_ids || form.errors.audit_category_id }}
                    </div>
                </div>
                <div v-else class="rounded border border-emerald-200 bg-emerald-50/70 px-3 py-2 text-[11px] text-emerald-800">
                    Role <strong>{{ form.role.toUpperCase() }}</strong> otomatis memiliki akses monitoring ke <strong>semua kategori audit</strong>.
                </div>

                <div class="pt-4 border-t border-gray-200 flex items-center justify-end gap-3">
                    <Link
                        :href="route('admin.users.index')"
                        class="px-4 py-2 rounded border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 font-medium"
                    >
                        Batal
                    </Link>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-5 py-2 rounded bg-blue-600 text-white hover:bg-blue-700 font-semibold disabled:opacity-50 shadow-xs"
                    >
                        {{ form.processing ? 'Menyimpan...' : 'Perbarui User' }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
