<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import FormField from '@/components/FormField.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

defineProps<{ passwordRules: string }>();
</script>

<template>
    <PageHeader
        :title="t('install.account_title')"
        :description="t('install.account_description')"
    />

    <Form
        :action="urls.installAccount"
        method="post"
        class="mt-8 space-y-6"
        v-slot="{ errors, processing }"
    >
        <FormField
            :label="t('common.name')"
            :error="errors.name"
            v-slot="{ field }"
        >
            <Input
                v-bind="field"
                name="name"
                required
                autocomplete="name"
                v-focus
            />
        </FormField>
        <FormField
            :label="t('common.email')"
            :error="errors.email"
            v-slot="{ field }"
        >
            <Input
                v-bind="field"
                type="email"
                name="email"
                required
                autocomplete="username"
            />
        </FormField>
        <FormField
            :label="t('common.password')"
            :help="t('auth.reset_description')"
            :error="errors.password"
            v-slot="{ field }"
        >
            <PasswordInput
                v-bind="field"
                name="password"
                required
                autocomplete="new-password"
                :passwordrules="passwordRules"
            />
        </FormField>
        <FormField
            :label="t('auth.password_confirmation')"
            :error="errors.password_confirmation"
            v-slot="{ field }"
        >
            <PasswordInput
                v-bind="field"
                name="password_confirmation"
                required
                autocomplete="new-password"
                :passwordrules="passwordRules"
            />
        </FormField>
        <InputError :message="errors.install" />
        <Button type="submit" :disabled="processing">
            <Spinner v-if="processing" />
            {{
                t(processing ? 'install.installing' : 'install.account_button')
            }}
        </Button>
    </Form>
</template>
