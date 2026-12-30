<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const page = usePage();
const currentLocale = computed(() => page.props.locale || 'ar');

const props = defineProps({
    students: Object,
    filters: Object,
});

const searchForm = ref({
    search: props.filters?.search ?? '',
});

const search = () => {
    router.get(route('admin.students.index'), searchForm.value, {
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
            students_management: 'Students Management',
            students_subtitle: 'View and manage student accounts',
            add_new_student: 'Add New Student',
            search_students: 'Search by name, email, or phone...',
            name: 'Name',
            email: 'Email',
            phone: 'Phone',
            grade_level: 'Grade',
            family: 'Family',
            courses: 'Courses',
            created_at: 'Created At',
            actions: 'Actions',
            empty_cell: '—',
            edit: 'Edit',
            delete: 'Delete',
            view: 'View',
            no_students: 'No students found',
            search: 'Search',
            clear: 'Clear',
            confirm_delete: 'Are you sure you want to delete this student?',
            showing: 'Showing',
            to: 'to',
            of: 'of',
            results: 'results',
            courses_count: 'courses',
        },
        ar: {
            students_management: 'إدارة الطلاب',
            students_subtitle: 'عرض حسابات الطلاب وإدارتها',
            add_new_student: 'إضافة طالب جديد',
            search_students: 'البحث بالاسم أو البريد أو الجوال...',
            name: 'الاسم',
            email: 'البريد الإلكتروني',
            phone: 'الجوال',
            grade_level: 'الصف',
            family: 'العائلة',
            courses: 'الكورسات',
            created_at: 'تاريخ الإنشاء',
            actions: 'الإجراءات',
            empty_cell: '—',
            edit: 'تعديل',
            delete: 'حذف',
            view: 'عرض',
            no_students: 'لا يوجد طلاب',
            search: 'بحث',
            clear: 'مسح',
            confirm_delete: 'هل أنت متأكد من حذف هذا الطالب؟',
            showing: 'عرض',
            to: 'إلى',
            of: 'من',
            results: 'نتيجة',
            courses_count: 'كورس',
        },
    };
    return translations[currentLocale.value]?.[key] || key;
};

const display = (value) => {
    const text = String(value ?? '').trim();
    return text !== '' ? text : null;
};

const formatDate = (value) => {
    if (!value) return t('empty_cell');
    return new Date(value).toLocaleDateString(currentLocale.value === 'ar' ? 'ar-SA-u-ca-gregory' : 'en-US');
};

const deleteStudent = (student) => {
    if (confirm(`${t('confirm_delete')} (${student.name})`)) {
        router.delete(route('admin.users.destroy', student.id));
    }
};
</script>

<template>
    <Head :title="t('students_management')" />

    <AdminLayout>
        <div class="mb-8 flex items-center justify-between flex-wrap gap-4">
            <div>
                <h1 class="text-3xl font-bold text-gray-900">{{ t('students_management') }}</h1>
                <p class="text-gray-600 mt-2">{{ t('students_subtitle') }}</p>
            </div>
            <Link
                :href="route('admin.users.create', { from: 'students' })"
                class="bg-gradient-to-r from-indigo-600 to-purple-600 text-white px-6 py-3 rounded-lg hover:from-indigo-700 hover:to-purple-700 transition-all duration-200 shadow-md hover:shadow-lg"
            >
                <svg class="w-5 h-5 inline mr-2 rtl:mr-0 rtl:ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                </svg>
                {{ t('add_new_student') }}
            </Link>
        </div>

        <div class="bg-white rounded-2xl shadow-lg border-0 p-6 mb-6 backdrop-blur-sm bg-white/95">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-2">{{ t('search') }}</label>
                    <input
                        v-model="searchForm.search"
                        type="text"
                        :placeholder="t('search_students')"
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

        <div class="bg-white rounded-2xl shadow-xl border-0 overflow-hidden backdrop-blur-sm bg-white/95">
            <div v-if="students.data?.length" class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                {{ t('name') }}
                            </th>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                {{ t('email') }}
                            </th>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                {{ t('phone') }}
                            </th>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                {{ t('grade_level') }}
                            </th>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                {{ t('family') }}
                            </th>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                {{ t('courses') }}
                            </th>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                {{ t('created_at') }}
                            </th>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                {{ t('actions') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <tr v-for="student in students.data" :key="student.id" class="hover:bg-gray-50">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center">
                                    <div class="flex-shrink-0 h-10 w-10">
                                        <div class="h-10 w-10 rounded-full bg-gradient-to-r from-indigo-500 to-purple-600 flex items-center justify-center text-white font-semibold">
                                            {{ student.name.charAt(0) }}
                                        </div>
                                    </div>
                                    <div class="ml-4 rtl:ml-0 rtl:mr-4">
                                        <div class="text-sm font-medium text-gray-900">{{ student.name }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                {{ student.email }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm" :class="display(student.phone) ? 'text-gray-700' : 'text-gray-400'">
                                {{ display(student.phone) ?? t('empty_cell') }}
                            </td>
                            <td class="px-6 py-4 text-sm max-w-xs break-words" :class="display(student.grade_level) ? 'text-gray-800' : 'text-gray-400'">
                                {{ display(student.grade_level) ?? t('empty_cell') }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                <Link
                                    v-if="student.family"
                                    :href="route('admin.families.show', student.family.id)"
                                    class="text-indigo-600 hover:text-indigo-900"
                                >
                                    {{ student.family.name }}
                                </Link>
                                <span v-else class="text-gray-400">{{ t('empty_cell') }}</span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                {{ student.enrolled_courses_count ?? 0 }} {{ t('courses_count') }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                {{ formatDate(student.created_at) }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-right rtl:text-left text-sm font-medium">
                                <div class="flex space-x-2 rtl:space-x-reverse">
                                    <Link :href="route('admin.users.show', { user: student.id, from: 'students' })" class="text-indigo-600 hover:text-indigo-900">
                                        {{ t('view') }}
                                    </Link>
                                    <Link :href="route('admin.users.edit', { user: student.id, from: 'students' })" class="text-green-600 hover:text-green-900">
                                        {{ t('edit') }}
                                    </Link>
                                    <button @click="deleteStudent(student)" class="text-red-600 hover:text-red-900">
                                        {{ t('delete') }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-else class="text-center py-12">
                <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a.75.75 0 01-.75.75H5.25a.75.75 0 010-1.5h13.5a.75.75 0 01.75.75z"></path>
                </svg>
                <h3 class="mt-2 text-sm font-medium text-gray-900">{{ t('no_students') }}</h3>
            </div>

            <div v-if="students.links && students.links.length > 3" class="bg-white px-4 py-3 border-t border-gray-200 sm:px-6">
                <div class="flex items-center justify-between flex-wrap gap-3">
                    <div class="text-sm text-gray-700">
                        {{ t('showing') }} {{ students.from }} {{ t('to') }} {{ students.to }} {{ t('of') }} {{ students.total }} {{ t('results') }}
                    </div>
                    <div class="flex space-x-1 rtl:space-x-reverse">
                        <Link
                            v-for="link in students.links"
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
    </AdminLayout>
</template>
