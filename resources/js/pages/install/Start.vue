<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import SystemCheckList from '@/components/SystemCheckList.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { SystemCheck } from '@/types/ui';

defineProps<{ checks: SystemCheck[]; passes: boolean; codeFile: string }>();
</script>

<template>
    <PageHeader
        :title="t('install.start_title')"
        :description="t('install.start_description')"
    />

    <SystemCheckList :checks="checks" class="mt-8" />

    <Form
        :action="urls.install"
        method="post"
        class="mt-8 space-y-6"
        v-slot="{ errors, processing }"
    >
        <FormField
            :label="t('install.code')"
            :help="t('install.code_help', { file: codeFile })"
            :error="errors.code"
            v-slot="{ field }"
        >
            <Input
                v-bind="field"
                name="code"
                required
                autocomplete="off"
                spellcheck="false"
                class="max-w-48 font-mono uppercase"
                :disabled="!passes"
            />
        </FormField>
        <Button type="submit" :disabled="processing || !passes">
            <Spinner v-if="processing" />
            {{ t('common.continue') }}
        </Button>
    </Form>
</template>
