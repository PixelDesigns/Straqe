<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

type Values = {
    name: string;
    locale: string;
    timezone: string;
    admin_path: string;
};

const props = defineProps<{
    values: Values;
    locales: Record<string, string>;
    timezones: string[];
}>();

/** The browser's own zone, until somebody picks another. */
const here = Intl.DateTimeFormat().resolvedOptions().timeZone;
const form = useForm<Values>({
    ...props.values,
    timezone:
        props.values.timezone ||
        (props.timezones.includes(here) ? here : 'UTC'),
});
const loginUrl = computed(
    () => `${window.location.origin}/${form.admin_path}/login`,
);
</script>

<template>
    <PageHeader
        :title="t('install.site_title')"
        :description="t('install.site_description')"
    />

    <form class="mt-8 space-y-6" @submit.prevent="form.post(urls.installSite)">
        <FormField
            :label="t('site.name')"
            :error="form.errors.name"
            v-slot="{ field }"
        >
            <Input v-bind="field" v-model="form.name" required v-focus />
        </FormField>
        <div class="grid gap-6 sm:grid-cols-2">
            <FormField
                :label="t('site.locale')"
                :error="form.errors.locale"
                v-slot="{ field }"
            >
                <NativeSelect
                    v-bind="field"
                    v-model="form.locale"
                    :options="
                        Object.entries(locales).map(([value, label]) => ({
                            value,
                            label,
                        }))
                    "
                />
            </FormField>
            <FormField
                :label="t('site.timezone')"
                :error="form.errors.timezone"
                v-slot="{ field }"
            >
                <NativeSelect
                    v-bind="field"
                    v-model="form.timezone"
                    :options="
                        timezones.map((value) => ({ value, label: value }))
                    "
                />
            </FormField>
        </div>
        <FormField
            :label="t('install.admin_path')"
            :help="t('install.admin_path_help', { url: loginUrl })"
            :error="form.errors.admin_path"
            v-slot="{ field }"
        >
            <Input
                v-bind="field"
                v-model="form.admin_path"
                required
                autocomplete="off"
                spellcheck="false"
            />
        </FormField>
        <Button type="submit" :disabled="form.processing">
            <Spinner v-if="form.processing" />
            {{ t('common.continue') }}
        </Button>
    </form>
</template>
