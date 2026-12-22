<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AlertError from '@/components/AlertError.vue';
import FormField from '@/components/FormField.vue';
import Heading from '@/components/Heading.vue';
import MailLook from '@/components/site/MailLook.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('site.mail_title'), href: urls.siteMail }],
    },
});

type Values = {
    host: string;
    port: number;
    encryption: string;
    username: string;
    from_address: string;
    from_name: string;
};

const props = defineProps<{
    values: Values;
    hasPassword: boolean;
    configured: boolean;
    look: { brand_color: string; logo: string; footer: string };
}>();

const form = useForm({
    ...props.values,
    password: '',
    current_password: '',
});
/** Every letter goes through the server: another one needs the person's own password. */
const moved = computed(
    () =>
        props.values.host !== '' &&
        (form.host !== props.values.host ||
            Number(form.port) !== props.values.port ||
            (form.username ?? '') !== props.values.username),
);
const test = useForm<{ test?: string }>({});

const encryptions = [
    { value: 'tls', label: t('site.mail_encryption_tls') },
    { value: 'starttls', label: t('site.mail_encryption_starttls') },
    { value: 'none', label: t('site.mail_encryption_none') },
];

function submit(): void {
    form.put(urls.siteMail, {
        preserveScroll: true,
        onSuccess: () => form.reset('password', 'current_password'),
    });
}
</script>

<template>
    <div class="max-w-2xl space-y-12 px-4 py-6">
        <form class="space-y-6" @submit.prevent="submit">
            <PageHeader
                :title="t('site.mail_title')"
                :description="t('site.mail_description')"
            />
            <div class="grid gap-6 sm:grid-cols-[1fr_8rem]">
                <FormField
                    :label="t('site.mail_host')"
                    :error="form.errors.host"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="form.host"
                        required
                        autocomplete="off"
                    />
                </FormField>
                <FormField
                    :label="t('site.mail_port')"
                    :error="form.errors.port"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="form.port"
                        inputmode="numeric"
                        required
                    />
                </FormField>
            </div>
            <FormField
                :label="t('site.mail_encryption')"
                :error="form.errors.encryption"
                v-slot="{ field }"
            >
                <NativeSelect
                    v-bind="field"
                    v-model="form.encryption"
                    :options="encryptions"
                />
            </FormField>
            <FormField
                :label="t('site.mail_username')"
                :error="form.errors.username"
                v-slot="{ field }"
            >
                <Input
                    v-bind="field"
                    v-model="form.username"
                    autocomplete="off"
                />
            </FormField>
            <FormField
                :label="t('site.mail_password')"
                :help="hasPassword ? t('site.mail_password_kept') : undefined"
                :error="form.errors.password"
                v-slot="{ field }"
            >
                <PasswordInput
                    v-bind="field"
                    v-model="form.password"
                    autocomplete="new-password"
                />
            </FormField>
            <FormField
                :label="t('site.mail_from_address')"
                :error="form.errors.from_address"
                v-slot="{ field }"
            >
                <Input
                    v-bind="field"
                    v-model="form.from_address"
                    type="email"
                    required
                    autocomplete="off"
                />
            </FormField>
            <FormField
                :label="t('site.mail_from_name')"
                :help="t('site.mail_from_name_help')"
                :error="form.errors.from_name"
                v-slot="{ field }"
            >
                <Input
                    v-bind="field"
                    v-model="form.from_name"
                    autocomplete="off"
                />
            </FormField>
            <FormField
                v-if="moved"
                :label="t('site.mail_confirm')"
                :error="form.errors.current_password"
                v-slot="{ field }"
            >
                <PasswordInput
                    v-bind="field"
                    v-model="form.current_password"
                    autocomplete="current-password"
                />
            </FormField>
            <Button type="submit" :disabled="form.processing">
                {{ t('common.save') }}
            </Button>
        </form>

        <MailLook :look="look" />

        <section class="space-y-4">
            <Heading
                variant="small"
                :title="t('site.mail_test_title')"
                :description="t('site.mail_test_description')"
            />
            <AlertError v-if="test.errors.test" :errors="[test.errors.test]" />
            <Button
                variant="outline"
                :disabled="!configured || test.processing"
                @click="test.post(urls.siteMailTest, { preserveScroll: true })"
            >
                <Spinner v-if="test.processing" />
                {{ t('site.mail_test_button') }}
            </Button>
        </section>
    </div>
</template>
