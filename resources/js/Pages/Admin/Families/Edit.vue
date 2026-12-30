<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const currentLocale = computed(() => page.props.locale || 'ar');

const props = defineProps({
    family: Object,
});

const form = useForm({
    name: props.family.name ?? '',
    phone: props.family.phone ?? '',
    notification_email: props.family.notification_email ?? '',
});

const t = (key) => {
    const translations = {
        en: {
            edit_family: 'Edit Family',
            back: 'Back to families',
            name: 'Family name',
            phone: 'Phone number',
            notification_email: 'Notification email',
            optional: 'Optional',
            notification_help: 'All student notifications for this family will be sent to this email. Leave empty to keep each student\'s own notification email.',
            save: 'Save changes',
            cancel: 'Cancel',
        },
        ar: {
            edit_family: 'تعديل العائلة',
            back: 'العودة للعائلات',
            name: 'اسم العائلة',
            phone: 'رقم الجوال',
            notification_email: 'بريد الإشعارات',
            optional: 'اختياري',
            notification_help: 'تُرسل إشعارات طلاب هذه العائلة إلى هذا البريد. اتركه فارغاً للإبقاء على بريد إشعارات كل طالب.',
            save: 'حفظ التغييرات',
            cancel: 'إلغاء',
        },
    };
    return translations[currentLocale.value]?.[key] || key;
};

const submit = () => {
    form.put(route('admin.families.update', props.family.id));
};
</script>

<template>
    <Head :title="t('edit_family')" />

    <AdminLayout>
        <div class="mb-8 flex items-center justify-between flex-wrap gap-4">
            <div>
                <h1 class="text-3xl font-bold text-gray-900">{{ t('edit_family') }}</h1>
                <p class="text-gray-600 mt-2">{{ family.name }}</p>
            </div>
            <Link :href="route('admin.families.index')" class="bg-gray-600 text-white px-6 py-3 rounded-lg hover:bg-gray-700">
                {{ t('back') }}
            </Link>
        </div>

        <div class="bg-white rounded-2xl shadow-xl overflow-hidden">
            <form @submit.prevent="submit" class="p-8 space-y-6">
                <div>
                    <label for="name" class="block text-sm font-semibold text-gray-800 mb-2">{{ t('name') }}</label>
                    <input
                        id="name"
                        v-model="form.name"
                        type="text"
                        required
                        class="w-full px-4 py-3 rounded-xl bg-gray-50 focus:bg-white focus:ring-2 focus:ring-indigo-500"
                        :class="{ 'ring-2 ring-red-500 bg-red-50': form.errors.name }"
                    >
                    <div v-if="form.errors.name" class="mt-2 text-sm text-red-600">{{ form.errors.name }}</div>
                </div>

                <div>
                    <label for="phone" class="block text-sm font-semibold text-gray-800 mb-2">{{ t('phone') }}</label>
                    <input
                        id="phone"
                        v-model="form.phone"
                        type="text"
                        required
                        autocomplete="tel"
                        class="w-full px-4 py-3 rounded-xl bg-gray-50 focus:bg-white focus:ring-2 focus:ring-indigo-500"
                        :class="{ 'ring-2 ring-red-500 bg-red-50': form.errors.phone }"
                    >
                    <div v-if="form.errors.phone" class="mt-2 text-sm text-red-600">{{ form.errors.phone }}</div>
                </div>

                <div>
                    <label for="notification_email" class="block text-sm font-semibold text-gray-800 mb-2">
                        {{ t('notification_email') }}
                        <span class="text-gray-400 font-normal text-xs">({{ t('optional') }})</span>
                    </label>
                    <input
                        id="notification_email"
                        v-model="form.notification_email"
                        type="email"
                        class="w-full px-4 py-3 rounded-xl bg-gray-50 focus:bg-white focus:ring-2 focus:ring-indigo-500"
                        :class="{ 'ring-2 ring-red-500 bg-red-50': form.errors.notification_email }"
                    >
                    <p class="mt-2 text-xs text-gray-500">{{ t('notification_help') }}</p>
                    <div v-if="form.errors.notification_email" class="mt-2 text-sm text-red-600">{{ form.errors.notification_email }}</div>
                </div>

                <div class="flex items-center justify-between pt-4">
                    <Link :href="route('admin.families.show', family.id)" class="px-6 py-3 text-gray-600 bg-white border border-gray-300 rounded-xl hover:bg-gray-50">
                        {{ t('cancel') }}
                    </Link>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="px-8 py-3 bg-gradient-to-r from-indigo-600 to-purple-600 text-white rounded-xl disabled:opacity-50"
                    >
                        {{ t('save') }}
                    </button>
                </div>
            </form>
        </div>
    </AdminLayout>
</template>
