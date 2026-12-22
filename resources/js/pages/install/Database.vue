<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
</script>

<template>
    <PageHeader
        :title="t('install.database_title')"
        :description="t('install.database_description')"
    />

    <Form
        :action="urls.installDatabase"
        method="post"
        class="mt-8 space-y-6"
        v-slot="{ errors, processing }"
    >
        <FormField
            :label="t('install.database_name')"
            :error="errors.database"
            v-slot="{ field }"
        >
            <Input
                v-bind="field"
                name="database"
                required
                autocomplete="off"
                v-focus
            />
        </FormField>
        <FormField
            :label="t('install.database_username')"
            :error="errors.username"
            v-slot="{ field }"
        >
            <Input v-bind="field" name="username" required autocomplete="off" />
        </FormField>
        <FormField
            :label="t('install.database_password')"
            :error="errors.password"
            v-slot="{ field }"
        >
            <PasswordInput v-bind="field" name="password" autocomplete="off" />
        </FormField>
        <div class="grid gap-6 sm:grid-cols-[1fr_8rem]">
            <FormField
                :label="t('install.database_host')"
                :error="errors.host"
                v-slot="{ field }"
            >
                <Input
                    v-bind="field"
                    name="host"
                    default-value="localhost"
                    required
                />
            </FormField>
            <FormField
                :label="t('install.database_port')"
                :error="errors.port"
                v-slot="{ field }"
            >
                <Input
                    v-bind="field"
                    name="port"
                    inputmode="numeric"
                    default-value="3306"
                    required
                />
            </FormField>
        </div>
        <Button type="submit" :disabled="processing">
            <Spinner v-if="processing" />
            {{ t('common.continue') }}
        </Button>
    </Form>
</template>
