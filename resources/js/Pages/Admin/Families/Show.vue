<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const currentLocale = computed(() => page.props.locale || 'ar');

defineProps({
    family: Object,
    students: Array,
});

const t = (key) => {
    const translations = {
        en: {
            family_details: 'Family details',
            back: 'Back to families',
            edit: 'Edit',
            name: 'Family name',
            phone: 'Phone',
            notification_email: 'Notification email',
            students_count: 'Students',
            courses_count: 'Courses',
            family_students: 'Family students',
            student_name: 'Student',
            email: 'Email',
            grade_level: 'Grade',
            courses: 'Courses',
            actions: 'Actions',
            view: 'View',
            no_students: 'No students are linked to this family yet',
            not_set: 'Not set',
            empty_cell: '—',
        },
        ar: {
            family_details: 'تفاصيل العائلة',
            back: 'العودة للعائلات',
            edit: 'تعديل',
            name: 'اسم العائلة',
            phone: 'رقم الجوال',
            notification_email: 'بريد الإشعارات',
            students_count: 'الطلاب',
            courses_count: 'الكورسات',
            family_students: 'طلاب العائلة',
            student_name: 'الطالب',
            email: 'البريد الإلكتروني',
            grade_level: 'الصف',
            courses: 'الكورسات',
            actions: 'الإجراءات',
            view: 'عرض',
            no_students: 'لا يوجد طلاب مرتبطون بهذه العائلة بعد',
            not_set: 'غير محدد',
            empty_cell: '—',
        },
    };
    return translations[currentLocale.value]?.[key] || key;
};

const display = (value) => {
    const text = String(value ?? '').trim();
    return text !== '' ? text : null;
};
</script>

<template>
    <Head :title="family.name" />

    <AdminLayout>
        <div class="mb-8 flex items-center justify-between flex-wrap gap-4">
            <div>
                <h1 class="text-3xl font-bold text-gray-900">{{ t('family_details') }}</h1>
                <p class="text-gray-600 mt-1">{{ family.name }}</p>
            </div>
            <div class="flex gap-3">
                <Link :href="route('admin.families.edit', family.id)" class="bg-indigo-600 text-white px-5 py-2.5 rounded-lg hover:bg-indigo-700">
                    {{ t('edit') }}
                </Link>
                <Link :href="route('admin.families.index')" class="bg-gray-600 text-white px-5 py-2.5 rounded-lg hover:bg-gray-700">
                    {{ t('back') }}
                </Link>
            </div>
        </div>

        <div class="bg-white rounded-2xl shadow-xl overflow-hidden mb-8">
            <div class="p-8 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <div>
                    <p class="text-sm font-medium text-gray-500 mb-1">{{ t('name') }}</p>
                    <p class="text-lg text-gray-900">{{ family.name }}</p>
                </div>
                <div>
                    <p class="text-sm font-medium text-gray-500 mb-1">{{ t('phone') }}</p>
                    <p class="text-lg text-gray-900">{{ family.phone }}</p>
                </div>
                <div>
                    <p class="text-sm font-medium text-gray-500 mb-1">{{ t('notification_email') }}</p>
                    <p class="text-lg text-gray-900">{{ display(family.notification_email) ?? t('not_set') }}</p>
                </div>
                <div>
                    <p class="text-sm font-medium text-gray-500 mb-1">{{ t('students_count') }}</p>
                    <p class="text-lg text-gray-900">{{ family.students_count ?? students.length }}</p>
                </div>
                <div>
                    <p class="text-sm font-medium text-gray-500 mb-1">{{ t('courses_count') }}</p>
                    <p class="text-lg text-gray-900">{{ family.courses_count ?? 0 }}</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-2xl shadow-xl overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100">
                <h2 class="text-lg font-semibold text-gray-900">{{ t('family_students') }}</h2>
            </div>
            <div v-if="students.length" class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ t('student_name') }}</th>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ t('email') }}</th>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ t('phone') }}</th>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ t('grade_level') }}</th>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ t('courses') }}</th>
                            <th class="px-6 py-3 text-left rtl:text-right text-xs font-medium text-gray-500 uppercase tracking-wider">{{ t('actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <tr v-for="student in students" :key="student.id" class="hover:bg-gray-50">
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">{{ student.name }}</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">{{ student.email }}</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm" :class="display(student.phone) ? 'text-gray-700' : 'text-gray-400'">
                                {{ display(student.phone) ?? t('empty_cell') }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm" :class="display(student.grade_level) ? 'text-gray-700' : 'text-gray-400'">
                                {{ display(student.grade_level) ?? t('empty_cell') }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">{{ student.enrolled_courses_count ?? 0 }}</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                <Link :href="route('admin.users.show', student.id)" class="text-indigo-600 hover:text-indigo-900">{{ t('view') }}</Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="text-center py-12 text-sm text-gray-500">
                {{ t('no_students') }}
            </div>
        </div>
    </AdminLayout>
</template>
