<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: t('content_settings.title'), href: urls.siteContent },
        ],
    },
});

const props = defineProps<{
    values: {
        revisions: number;
        trash_days: number;
        home: string;
        not_found: string;
    };
    pages: { id: string; title: string; path: string | null }[];
}>();
const form = useForm({ ...props.values });
const pageOptions = [
    { value: '', label: t('content_settings.no_page') },
    ...props.pages.map((page) => ({
        value: page.id,
        label: page.path ? `${page.title} (${page.path})` : page.title,
    })),
];
</script>

<template>
    <form
        class="max-w-2xl space-y-6 px-4 py-6"
        @submit.prevent="form.put(urls.siteContent)"
    >
        <PageHeader
            :title="t('content_settings.title')"
            :description="t('content_settings.description')"
        />
        <FormField
            v-for="key in ['revisions', 'trash_days'] as const"
            :key="key"
            :label="t(`content_settings.${key}`)"
            :error="form.errors[key]"
            v-slot="{ field }"
        >
            <Input
                v-bind="field"
                v-model="form[key]"
                type="number"
                min="1"
                required
                class="max-w-40"
            />
        </FormField>
        <FormField
            v-for="key in ['home', 'not_found'] as const"
            :key="key"
            :label="t(`content_settings.${key}`)"
            :help="t(`content_settings.${key}_help`)"
            :error="form.errors[key]"
            v-slot="{ field }"
        >
            <NativeSelect
                v-bind="field"
                v-model="form[key]"
                :options="pageOptions"
                class="max-w-md"
            />
        </FormField>
        <Button type="submit" :disabled="form.processing">
            {{ t('common.save') }}
        </Button>
    </form>
</template>
