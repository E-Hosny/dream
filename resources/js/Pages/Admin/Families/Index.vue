<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Modal from '@/Components/Modal.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const page = usePage();
const currentLocale = computed(() => page.props.locale || 'ar');

const props = defineProps({
    families: Object,
    filters: Object,
});

const searchForm = ref({
    search: props.filters?.search ?? '',
});

const showCreateModal = ref(false);
const createForm = useForm({
    name: '',
    phone: '',
    notification_email: '',
});

const openCreateModal = () => {
    createForm.clearErrors();
    createForm.reset();
    showCreateModal.value = true;
};

const closeCreateModal = () => {
    if (createForm.processing) {
        return;
    }
    showCreateModal.value = false;
    createForm.clearErrors();
    createForm.reset();
};

const submitCreate = () => {
    createForm.post(route('admin.families.store'), {
        preserveScroll: true,
        onSuccess: () => {
            showCreateModal.value = false;
            createForm.reset();
        },
    });
};

const search = () => {
    router.get(route('admin.families.index'), searchForm.value, {
        preserveState: true,
        replace: true,
    });
};

const clearSearch = () => {
    searchForm.value.search = '';
    search();
};

const t = (key) => {
    const translations = {
        en: {
            families_management: 'Families',
            families_subtitle: 'Group students under the same family and manage contact details',
            add_family: 'Add Family',
            add_family_subtitle: 'Create a family to group related students',
            search_families: 'Search by name, phone, or notification email...',
            name: 'Family name',
            phone: 'Phone',
            notification_email: 'Notification email',
            optional: 'Optional',
            notification_help: 'All student notifications for this family will be sent to this email. Leave empty to keep each student\'s own notification email.',
            save: 'Save family',
            cancel: 'Cancel',
            students: 'Students',
            courses: 'Courses',
            actions: 'Actions',
            empty_cell: '—',
            view: 'View',
            edit: 'Edit',
            delete: 'Delete',
            no_families: 'No families found',
            search: 'Search',
            clear: 'Clear',
            confirm_delete: 'Are you sure you want to delete this family? Students will be unlinked.',
            showing: 'Showing',
            to: 'to',
            of: 'of',
            results: 'results',
        },
        ar: {
            families_management: 'العائلات',
            families_subtitle: 'تجميع الطلاب في عائلات وإدارة بيانات التواصل',
            add_family: 'إضافة عائلة',
            add_family_subtitle: 'إنشاء عائلة لتجميع الطلاب المرتبطين بها',
            search_families: 'البحث بالاسم أو الجوال أو بريد الإشعارات...',
            name: 'اسم العائلة',
            phone: 'رقم الجوال',
            notification_email: 'بريد الإشعارات',
            optional: 'اختياري',
            notification_help: 'تُرسل إشعارات طلاب هذه العائلة إلى هذا البريد. اتركه فارغاً للإبقاء على بريد إشعارات كل طالب.',
            save: 'حفظ العائلة',
            cancel: 'إلغاء',
            students: 'الطلاب',
            courses: 'الكورسات',
            actions: 'الإجراءات',
            empty_cell: '—',
            view: 'عرض',
            edit: 'تعديل',
            delete: 'حذف',
            no_families: 'لا توجد عائلات',
            search: 'بحث',
            clear: 'مسح',
            confirm_delete: 'هل أنت متأكد من حذف هذه العائلة؟ سيتم فصل الطلاب عنها.',
            showing: 'عرض',
            to: 'إلى',
            of: 'من',
            results: 'نتيجة',
        },
    };
    return translations[currentLocale.value]?.[key] || key;
};

const display = (value) => {
    const text = String(value ?? '').trim();
    return text !== '' ? text : null;
};

const deleteFamily = (family) => {
    if (confirm(`${t('confirm_delete')} (${family.name})`)) {
        router.delete(route('admin.families.destroy', family.id));
    }
};
</script>

<template>
    <Head :title="t('families_management')" />

    <AdminLayout>
        <div class="mb-8 flex items-center justify-between flex-wrap gap-4">
            <div>
                <h1 class="text-3xl font-bold text-gray-900">{{ t('families_management') }}</h1>
                <p class="text-gray-600 mt-2">{{ t('families_subtitle') }}</p>
            </div>
            <button
                type="button"
                @click="openCreateModal"
                class="bg-gradient-to-r from-indigo-600 to-purple-600 text-white px-6 py-3 rounded-lg hover:from-indigo-700 hover:to-purple-700 transition-all duration-200 shadow-md hover:shadow-lg"
            >
                {{ t('add_family') }}
            </button>
        </div>

        <div class="bg-white rounded-2xl shadow-lg border-0 p-6 mb-6">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-2">{{ t('search') }}</label>
                    <input
                        v-model="searchForm.search"
                        type="text"
                        :placeholder="t('search_families')"
                        class="w-full rounded-lg border-gray-300 focus:border-indigo-500 focus:ring-indigo-500"
                        @keyup.enter="search"
                    >
                </div>
                <div class="flex items-end space-x-2 rtl:space-x-reverse">
                    <button @click="search" class="bg-indigo-600 text-white px-4 py-2 rounded-lg hover:bg-indigo-700 transition-colors">
                        {{ t('search') }}
                    </button>
                    <button @click="clearSearch" class="bg-gray-300 text-gray-700 px-4 py-2 rounded-lg hover:bg-gray-400 transition-colors">
                        {{ t('clear') }}
                    </button>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-2xl shadow-xl border-0 overflow-hidden">
            <div v-if="families.data?.length" class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ t('name') }}</th>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ t('phone') }}</th>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ t('notification_email') }}</th>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ t('students') }}</th>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ t('courses') }}</th>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ t('actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <tr v-for="family in families.data" :key="family.id" class="hover:bg-gray-50">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <Link :href="route('admin.families.show', family.id)" class="text-sm font-medium text-indigo-700 hover:text-indigo-900">
                                    {{ family.name }}
                                </Link>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">{{ family.phone }}</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm" :class="display(family.notification_email) ? 'text-gray-700' : 'text-gray-400'">
                                {{ display(family.notification_email) ?? t('empty_cell') }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">{{ family.students_count ?? 0 }}</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">{{ family.courses_count ?? 0 }}</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                <div class="flex space-x-2 rtl:space-x-reverse">
                                    <Link :href="route('admin.families.show', family.id)" class="text-indigo-600 hover:text-indigo-900">{{ t('view') }}</Link>
                                    <Link :href="route('admin.families.edit', family.id)" class="text-green-600 hover:text-green-900">{{ t('edit') }}</Link>
                                    <button @click="deleteFamily(family)" class="text-red-600 hover:text-red-900">{{ t('delete') }}</button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-else class="text-center py-12">
                <h3 class="text-sm font-medium text-gray-900">{{ t('no_families') }}</h3>
            </div>

            <div v-if="families.links && families.links.length > 3" class="bg-white px-4 py-3 border-t border-gray-200 sm:px-6">
                <div class="flex items-center justify-between flex-wrap gap-3">
                    <div class="text-sm text-gray-700">
                        {{ t('showing') }} {{ families.from }} {{ t('to') }} {{ families.to }} {{ t('of') }} {{ families.total }} {{ t('results') }}
                    </div>
                    <div class="flex space-x-1 rtl:space-x-reverse">
                        <Link
                            v-for="link in families.links"
                            :key="link.label"
                            :href="link.url || '#'"
                            :class="[
                                'px-3 py-2 text-sm rounded-md',
                                link.active
                                    ? 'bg-indigo-600 text-white'
                                    : link.url
                                        ? 'text-gray-700 hover:text-gray-900 hover:bg-gray-100'
                                        : 'text-gray-400 cursor-not-allowed pointer-events-none'
                            ]"
                            v-html="link.label"
                        />
                    </div>
                </div>
            </div>
        </div>

        <Modal :show="showCreateModal" max-width="lg" @close="closeCreateModal">
            <form @submit.prevent="submitCreate" class="p-6 space-y-5">
                <div>
                    <h3 class="text-lg font-semibold text-gray-900">{{ t('add_family') }}</h3>
                    <p class="text-sm text-gray-500 mt-1">{{ t('add_family_subtitle') }}</p>
                </div>

                <div>
                    <label for="family_name" class="block text-sm font-semibold text-gray-800 mb-2">{{ t('name') }}</label>
                    <input
                        id="family_name"
                        v-model="createForm.name"
                        type="text"
                        required
                        class="w-full px-4 py-3 rounded-xl bg-gray-50 focus:bg-white focus:ring-2 focus:ring-indigo-500"
                        :class="{ 'ring-2 ring-red-500 bg-red-50': createForm.errors.name }"
                    >
                    <div v-if="createForm.errors.name" class="mt-2 text-sm text-red-600">{{ createForm.errors.name }}</div>
                </div>

                <div>
                    <label for="family_phone" class="block text-sm font-semibold text-gray-800 mb-2">{{ t('phone') }}</label>
                    <input
                        id="family_phone"
                        v-model="createForm.phone"
                        type="text"
                        required
                        autocomplete="tel"
                        class="w-full px-4 py-3 rounded-xl bg-gray-50 focus:bg-white focus:ring-2 focus:ring-indigo-500"
                        :class="{ 'ring-2 ring-red-500 bg-red-50': createForm.errors.phone }"
                    >
                    <div v-if="createForm.errors.phone" class="mt-2 text-sm text-red-600">{{ createForm.errors.phone }}</div>
                </div>

                <div>
                    <label for="family_notification_email" class="block text-sm font-semibold text-gray-800 mb-2">
                        {{ t('notification_email') }}
                        <span class="text-gray-400 font-normal text-xs">({{ t('optional') }})</span>
                    </label>
                    <input
                        id="family_notification_email"
                        v-model="createForm.notification_email"
                        type="email"
                        class="w-full px-4 py-3 rounded-xl bg-gray-50 focus:bg-white focus:ring-2 focus:ring-indigo-500"
                        :class="{ 'ring-2 ring-red-500 bg-red-50': createForm.errors.notification_email }"
                    >
                    <p class="mt-2 text-xs text-gray-500">{{ t('notification_help') }}</p>
                    <div v-if="createForm.errors.notification_email" class="mt-2 text-sm text-red-600">{{ createForm.errors.notification_email }}</div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-2">
                    <button
                        type="button"
                        @click="closeCreateModal"
                        class="px-5 py-2.5 text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50"
                    >
                        {{ t('cancel') }}
                    </button>
                    <button
                        type="submit"
                        :disabled="createForm.processing"
                        class="px-5 py-2.5 bg-gradient-to-r from-indigo-600 to-purple-600 text-white rounded-xl disabled:opacity-50"
                    >
                        {{ t('save') }}
                    </button>
                </div>
            </form>
        </Modal>
    </AdminLayout>
</template>
