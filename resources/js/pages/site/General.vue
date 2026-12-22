<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import FormField from '@/components/FormField.vue';
import MediaPicker from '@/components/media/MediaPicker.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { ref } from 'vue';
import { formatDate } from '@/lib/dates';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { MediaSummary } from '@/types/media';
import type { DateFormat } from '@/types/ui';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: t('site.general_title'), href: urls.siteGeneral },
        ],
    },
});

type Values = {
    name: string;
    locale: string;
    timezone: string;
    date_format: DateFormat;
    icon: string;
};

const props = defineProps<{
    values: Values;
    locales: Record<string, string>;
    timezones: string[];
    dateFormats: DateFormat[];
}>();

const form = useForm<Values>({ ...props.values });
const now = new Date().toISOString();
const picking = ref(false);

function pickIcon(items: MediaSummary[]): void {
    form.icon = items[0]?.url ?? form.icon;
}
</script>

<template>
    <form
        class="max-w-2xl space-y-6 px-4 py-6"
        @submit.prevent="form.put(urls.siteGeneral)"
    >
        <PageHeader
            :title="t('site.general_title')"
            :description="t('site.general_description')"
        />
        <FormField
            :label="t('site.name')"
            :error="form.errors.name"
            v-slot="{ field }"
        >
            <Input v-bind="field" v-model="form.name" required />
        </FormField>
        <FormField
            :label="t('site.locale')"
            :help="t('site.locale_help')"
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
            <p
                v-if="form.locale !== props.values.locale"
                class="text-sm text-destructive"
                role="alert"
            >
                {{ t('site.locale_warning') }}
            </p>
        </FormField>
        <p class="-mt-4 text-sm">
            <Link :href="urls.profile" class="underline underline-offset-4">
                {{ t('site.locale_profile') }}
            </Link>
        </p>
        <FormField
            :label="t('site.timezone')"
            :error="form.errors.timezone"
            v-slot="{ field }"
        >
            <NativeSelect
                v-bind="field"
                v-model="form.timezone"
                :options="timezones.map((value) => ({ value, label: value }))"
            />
        </FormField>
        <FormField
            :label="t('site.date_format')"
            :error="form.errors.date_format"
            v-slot="{ field }"
        >
            <NativeSelect
                v-bind="field"
                v-model="form.date_format"
                :options="
                    dateFormats.map((value) => ({
                        value,
                        label: formatDate(now, {
                            timezone: form.timezone,
                            date: value,
                        }),
                    }))
                "
            />
        </FormField>
        <div class="grid gap-2">
            <span id="admin-icon-label" class="text-sm font-medium">{{
                t('site.admin_icon')
            }}</span>
            <div class="flex items-center gap-3">
                <img
                    v-if="form.icon"
                    :src="form.icon"
                    alt=""
                    class="size-10 rounded-md border object-contain"
                />
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    aria-describedby="admin-icon-label"
                    @click="picking = true"
                    >{{ t('site.admin_icon_pick') }}</Button
                >
                <Button
                    v-if="form.icon"
                    type="button"
                    variant="ghost"
                    size="sm"
                    @click="form.icon = ''"
                    >{{ t('common.remove') }}</Button
                >
            </div>
            <p class="text-sm text-muted-foreground">
                {{ t('site.admin_icon_help') }}
            </p>
            <p v-if="form.errors.icon" class="text-sm text-destructive">
                {{ form.errors.icon }}
            </p>
        </div>
        <Button type="submit" :disabled="form.processing">
            {{ t('common.save') }}
        </Button>
        <MediaPicker
            v-model:open="picking"
            :accept="['image']"
            @pick="pickIcon"
        />
    </form>
</template>
