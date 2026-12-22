<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import FormField from '@/components/FormField.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';

defineOptions({
    layout: {
        title: t('auth.invitation_title'),
        description: t('auth.invitation_description'),
    },
});

defineProps<{
    name: string;
    email: string;
    passwordRules: string;
    action: string;
}>();
</script>

<template>
    <Head :title="t('auth.invitation_title')" />

    <Form
        :action="action"
        method="post"
        class="space-y-6"
        v-slot="{ errors, processing }"
    >
        <FormField :label="t('common.email')" v-slot="{ field }">
            <Input
                v-bind="field"
                type="email"
                :default-value="email"
                autocomplete="username"
                readonly
            />
        </FormField>
        <FormField
            :label="t('common.name')"
            :error="errors.name"
            v-slot="{ field }"
        >
            <Input
                v-bind="field"
                name="name"
                :default-value="name"
                required
                autocomplete="name"
            />
        </FormField>
        <FormField
            :label="t('common.password')"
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
        <Button type="submit" class="w-full" :disabled="processing">
            <Spinner v-if="processing" />
            {{ t('auth.invitation_button') }}
        </Button>
    </Form>
</template>
