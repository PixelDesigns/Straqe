<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: t('site.security_title'), href: urls.siteSecurity },
        ],
    },
});

type Values = { session_lifetime: number; log_retention_days: number };

const props = defineProps<{ values: Values }>();
const form = useForm<Values>({ ...props.values });
</script>

<template>
    <form
        class="max-w-2xl space-y-6 px-4 py-6"
        @submit.prevent="form.put(urls.siteSecurity)"
    >
        <PageHeader
            :title="t('site.security_title')"
            :description="t('site.security_description')"
        />
        <FormField
            :label="t('site.session_lifetime')"
            :error="form.errors.session_lifetime"
            v-slot="{ field }"
        >
            <Input
                v-bind="field"
                v-model="form.session_lifetime"
                type="number"
                min="15"
                max="10080"
                required
                class="max-w-40"
            />
        </FormField>
        <FormField
            :label="t('site.log_retention')"
            :error="form.errors.log_retention_days"
            v-slot="{ field }"
        >
            <Input
                v-bind="field"
                v-model="form.log_retention_days"
                type="number"
                min="30"
                max="3650"
                required
                class="max-w-40"
            />
        </FormField>
        <Button type="submit" :disabled="form.processing">
            {{ t('common.save') }}
        </Button>
    </form>
</template>
