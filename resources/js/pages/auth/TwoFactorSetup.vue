<script setup lang="ts">
import { Form, Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import AlertError from '@/components/AlertError.vue';
import FormField from '@/components/FormField.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { copyToClipboard } from '@/composables/useCopy';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

const props = defineProps<{
    started: boolean;
    enabled: boolean;
    nextUrl: string;
}>();

const {
    qrCodeSvg,
    manualSetupKey,
    recoveryCodesList,
    errors: loadErrors,
    fetchSetupData,
    fetchRecoveryCodes,
} = useTwoFactorAuth();
const code = ref('');

watch(
    props,
    async ({ started, enabled }) => {
        setLayoutProps({
            title: t(enabled ? 'auth.setup_done_title' : 'auth.setup_title'),
            description: t(
                enabled
                    ? 'auth.setup_done_description'
                    : 'auth.setup_description',
            ),
        });

        if (enabled) {
            await fetchRecoveryCodes();
        } else if (started) {
            await fetchSetupData();
        }
    },
    { immediate: true },
);
</script>

<template>
    <Head :title="t('auth.setup_title')" />

    <AlertError v-if="loadErrors.length" :errors="loadErrors" class="mb-6" />

    <div v-if="enabled" class="space-y-6">
        <ul
            class="grid grid-cols-1 gap-1 rounded-lg bg-muted p-4 text-center font-mono text-sm"
        >
            <li v-for="item in recoveryCodesList" :key="item">{{ item }}</li>
        </ul>
        <div class="grid gap-3">
            <Button
                variant="outline"
                @click="copyToClipboard(recoveryCodesList.join('\n'))"
            >
                {{ t('common.copy') }}
            </Button>
            <Button as-child>
                <Link :href="nextUrl">{{ t('auth.setup_saved') }}</Link>
            </Button>
        </div>
    </div>

    <Form
        v-else-if="!started"
        :action="urls.twoFactor"
        method="post"
        v-slot="{ processing }"
    >
        <Button type="submit" class="w-full" :disabled="processing">
            <Spinner v-if="processing" />
            {{ t('auth.setup_start') }}
        </Button>
    </Form>

    <div v-else class="space-y-6">
        <div
            class="mx-auto flex aspect-square w-56 items-center justify-center rounded-lg border bg-white p-4"
        >
            <Spinner v-if="!qrCodeSvg" class="text-black" />
            <div v-else v-html="qrCodeSvg" class="[&>svg]:size-full" />
        </div>
        <div class="space-y-1 text-center text-sm">
            <p class="text-muted-foreground">
                {{ t('two_factor.setup_manual') }}
            </p>
            <p class="font-mono break-all">{{ manualSetupKey }}</p>
        </div>
        <Form
            :action="urls.twoFactorConfirm"
            method="post"
            error-bag="confirmTwoFactorAuthentication"
            class="space-y-4"
            @error="code = ''"
            v-slot="{ errors, processing }"
        >
            <FormField
                :label="t('auth.setup_verify')"
                :error="errors.code"
                v-slot="{ field }"
            >
                <Input
                    v-bind="field"
                    v-model="code"
                    name="code"
                    required
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="6"
                    class="text-center font-mono tracking-widest"
                />
            </FormField>
            <Button type="submit" class="w-full" :disabled="processing">
                <Spinner v-if="processing" />
                {{ t('two_factor.verify_button') }}
            </Button>
        </Form>
    </div>

    <p class="mt-6 text-center text-sm">
        <Link
            v-if="!enabled"
            :href="urls.logout"
            method="post"
            as="button"
            class="cursor-pointer text-muted-foreground underline underline-offset-4 hover:text-foreground"
        >
            {{ t('nav.log_out') }}
        </Link>
    </p>
</template>
