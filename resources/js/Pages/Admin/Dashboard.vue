<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const currentLocale = computed(() => page.props.locale || 'ar');
const user = computed(() => page.props.auth.user);

defineProps({
    stats: Object,
    recentActivities: Array
});

// Translation helper
const t = (key) => {
    const translations = {
        en: {
            admin_dashboard: 'Admin Dashboard',
            welcome_message: 'Welcome to the inskola Administration Panel',
            overview: 'System Overview',
            total_users: 'Total Users',
            total_teachers: 'Total Teachers',
            total_students: 'Total Students',
            total_families: 'Families',
            total_courses: 'Total Courses',
            total_enrollments: 'Enrollments',
            total_payments: 'Payments',
            recent_activity: 'Recent Activity',
            system_stats: 'System Statistics',
            user_registrations: 'User Registrations',
            course_enrollments: 'Course Enrollments',
            revenue: 'Revenue',
            view_all: 'View All',
            manage: 'Manage',
            view_reports: 'View Reports',
            system_settings: 'System Settings',
            activity_log: 'Activity Log',
            performance_metrics: 'Performance Metrics',
        },
        ar: {
            admin_dashboard: 'لوحة تحكم الإدارة',
            welcome_message: 'مرحباً بك في لوحة إدارة منصة إنسكولا',
            overview: 'نظرة عامة على النظام',
            total_users: 'إجمالي المستخدمين',
            total_teachers: 'إجمالي المعلمين',
            total_students: 'إجمالي الطلاب',
            total_families: 'العوائل',
            total_courses: 'إجمالي الكورسات',
            total_enrollments: 'التسجيلات',
            total_payments: 'المدفوعات',
            recent_activity: 'النشاط الأخير',
            system_stats: 'إحصائيات النظام',
            user_registrations: 'تسجيلات المستخدمين',
            course_enrollments: 'التسجيل في الكورسات',
            revenue: 'الإيرادات',
            view_all: 'عرض الكل',
            manage: 'إدارة',
            view_reports: 'عرض التقارير',
            system_settings: 'إعدادات النظام',
            activity_log: 'سجل النشاط',
            performance_metrics: 'مقاييس الأداء',
        }
    };
    return translations[currentLocale.value]?.[key] || key;
};

// البيانات تأتي من الخادم عبر props
</script>

<template>
    <Head :title="t('admin_dashboard')" />

    <AdminLayout>
        <!-- Page Header -->
        <div class="mb-8">
            <h1 class="text-3xl font-bold text-gray-900 mb-2">{{ t('admin_dashboard') }}</h1>
            <p class="text-gray-600">{{ t('welcome_message') }}</p>
            <div class="mt-4 text-sm text-gray-500">
                {{ currentLocale === 'en' ? 'Good morning,' : 'صباح الخير،' }} {{ user.name }}
            </div>
        </div>

        <!-- Stats Overview -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6 mb-8">
            <!-- Total Users -->
            <Link :href="route('admin.users.index')" class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 hover:shadow-md transition-shadow block">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="flex items-center justify-center h-12 w-12 rounded-lg bg-gradient-to-r from-brand to-brand-dark text-white">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a.75.75 0 01-.75.75H5.25a.75.75 0 010-1.5h13.5a.75.75 0 01.75.75z"></path>
                            </svg>
                        </div>
                    </div>
                    <div class="ml-4 rtl:ml-0 rtl:mr-4 flex-1 min-w-0">
                        <h3 class="text-lg font-semibold text-gray-900">{{ stats?.totalUsers || 0 }}</h3>
                        <p class="text-sm text-gray-500 truncate">{{ t('total_users') }}</p>
                    </div>
                </div>
            </Link>

            <!-- Total Teachers -->
            <Link :href="route('admin.teachers.index')" class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 hover:shadow-md transition-shadow block">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="flex items-center justify-center h-12 w-12 rounded-lg bg-gradient-to-r from-brand to-brand-dark text-white">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.26 10.147a60.436 60.436 0 00-.491 6.347A48.627 48.627 0 0112 20.904a48.627 48.627 0 018.232-4.41 60.46 60.46 0 00-.491-6.347m-15.482 0a50.57 50.57 0 00-2.658-.813A59.905 59.905 0 0112 3.493a59.902 59.902 0 0110.399 5.84c-.896.248-1.783.52-2.658.814m-15.482 0A50.697 50.697 0 0112 13.489a50.702 50.702 0 017.74-3.342M6.75 15a.75.75 0 100-1.5.75.75 0 000 1.5zm0 0v-3.675A55.378 55.378 0 0112 8.443m-7.007 11.55A5.981 5.981 0 006.75 15.75v-1.5"></path>
                            </svg>
                        </div>
                    </div>
                    <div class="ml-4 rtl:ml-0 rtl:mr-4 flex-1 min-w-0">
                        <h3 class="text-lg font-semibold text-gray-900">{{ stats?.totalTeachers || 0 }}</h3>
                        <p class="text-sm text-gray-500 truncate">{{ t('total_teachers') }}</p>
                    </div>
                </div>
            </Link>

            <!-- Total Students -->
            <Link :href="route('admin.students.index')" class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 hover:shadow-md transition-shadow block">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="flex items-center justify-center h-12 w-12 rounded-lg bg-gradient-to-r from-purple-500 to-pink-600 text-white">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"></path>
                            </svg>
                        </div>
                    </div>
                    <div class="ml-4 rtl:ml-0 rtl:mr-4 flex-1 min-w-0">
                        <h3 class="text-lg font-semibold text-gray-900">{{ stats?.totalStudents || 0 }}</h3>
                        <p class="text-sm text-gray-500 truncate">{{ t('total_students') }}</p>
                    </div>
                </div>
            </Link>

            <!-- Total Families -->
            <Link :href="route('admin.families.index')" class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 hover:shadow-md transition-shadow block">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="flex items-center justify-center h-12 w-12 rounded-lg bg-gradient-to-r from-teal-500 to-emerald-600 text-white">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z"></path>
                            </svg>
                        </div>
                    </div>
                    <div class="ml-4 rtl:ml-0 rtl:mr-4 flex-1 min-w-0">
                        <h3 class="text-lg font-semibold text-gray-900">{{ stats?.totalFamilies || 0 }}</h3>
                        <p class="text-sm text-gray-500 truncate">{{ t('total_families') }}</p>
                    </div>
                </div>
            </Link>

            <!-- Total Courses -->
            <Link :href="route('admin.courses.index')" class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 hover:shadow-md transition-shadow block">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="flex items-center justify-center h-12 w-12 rounded-lg bg-gradient-to-r from-orange-500 to-red-600 text-white">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25"></path>
                            </svg>
                        </div>
                    </div>
                    <div class="ml-4 rtl:ml-0 rtl:mr-4 flex-1 min-w-0">
                        <h3 class="text-lg font-semibold text-gray-900">{{ stats?.totalCourses || 0 }}</h3>
                        <p class="text-sm text-gray-500 truncate">{{ t('total_courses') }}</p>
                    </div>
                </div>
            </Link>

            <!-- Total Enrollments -->
            <Link :href="route('admin.enrollments.index')" class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 hover:shadow-md transition-shadow block">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="flex items-center justify-center h-12 w-12 rounded-lg bg-gradient-to-r from-blue-500 to-indigo-600 text-white">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                            </svg>
                        </div>
                    </div>
                    <div class="ml-4 rtl:ml-0 rtl:mr-4 flex-1 min-w-0">
                        <h3 class="text-lg font-semibold text-gray-900">{{ stats?.totalEnrollments || 0 }}</h3>
                        <p class="text-sm text-gray-500 truncate">{{ t('total_enrollments') }}</p>
                    </div>
                </div>
            </Link>

            <!-- Total Payments -->
            <Link :href="route('admin.payments.index')" class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 hover:shadow-md transition-shadow block">
                <div class="flex items-center">
                    <div class="flex-shrink-0">
                        <div class="flex items-center justify-center h-12 w-12 rounded-lg bg-gradient-to-r from-emerald-500 to-green-600 text-white">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"></path>
                            </svg>
                        </div>
                    </div>
                    <div class="ml-4 rtl:ml-0 rtl:mr-4 flex-1 min-w-0">
                        <h3 class="text-lg font-semibold text-gray-900">{{ stats?.totalPayments || 0 }}</h3>
                        <p class="text-sm text-gray-500 truncate">{{ t('total_payments') }}</p>
                    </div>
                </div>
            </Link>
        </div>

        <!-- Recent Activity Section - Small section at bottom -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-semibold text-gray-900">{{ t('recent_activity') }}</h2>
                <button class="text-sm text-brand hover:text-brand-dark font-medium transition-colors">{{ t('view_all') }}</button>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <div v-for="activity in (recentActivities || []).slice(0, 6)" :key="activity.message" class="flex items-center space-x-3 rtl:space-x-reverse p-3 rounded-lg bg-gray-50 hover:bg-gray-100 transition-colors">
                    <div :class="[
                        'flex items-center justify-center h-8 w-8 rounded-full flex-shrink-0',
                        activity.type === 'user_registered' ? 'bg-brand/10 text-brand' :
                        activity.type === 'course_published' ? 'bg-green-100 text-green-600' :
                        activity.type === 'enrollment' ? 'bg-brand/10 text-brand' :
                        'bg-orange-100 text-orange-600'
                    ]">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path v-if="activity.icon === 'user-plus'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"></path>
                            <path v-else-if="activity.icon === 'book'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25"></path>
                            <path v-else-if="activity.icon === 'users'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a.75.75 0 01-.75.75H5.25a.75.75 0 010-1.5h13.5a.75.75 0 01.75.75z"></path>
                            <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path>
                        </svg>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-medium text-gray-900 truncate">{{ activity.message }}</p>
                        <p class="text-xs text-gray-500">{{ activity.time }}</p>
                    </div>
                </div>
                
                <div v-if="!recentActivities || recentActivities.length === 0" class="col-span-full text-center py-6">
                    <svg class="mx-auto h-12 w-12 text-gray-400 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path>
                    </svg>
                    <p class="text-gray-500 text-sm">{{ currentLocale === 'ar' ? 'لا توجد أنشطة حديثة' : 'No recent activities' }}</p>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
