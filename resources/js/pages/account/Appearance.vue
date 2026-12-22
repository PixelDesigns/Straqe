<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: t('settings.appearance'),
                href: urls.appearance,
            },
        ],
    },
});
</script>

<template>
    <Head :title="t('settings.appearance')" />

    <h1 class="sr-only">{{ t('settings.appearance') }}</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            :title="t('settings.appearance')"
            :description="t('settings.appearance_description')"
        />
        <AppearanceTabs />
    </div>
</template>
