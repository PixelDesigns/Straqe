<script setup lang="ts">
import FormField from '@/components/FormField.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';

/** What an online payment provider needs. A saved key never comes back from the server. */
export type GatewayKey = 'barion' | 'simplepay' | 'stripe';
export type Gateway = {
    enabled: boolean;
    test: boolean;
    [field: string]: string | boolean;
};

const FIELDS = {
    barion: ['payee'],
    simplepay: ['merchant', 'company', 'seat'],
    stripe: [],
} as const;
const SECRETS = {
    barion: ['barion_key'],
    simplepay: ['simplepay_key'],
    stripe: ['stripe_key', 'stripe_webhook'],
} as const;
const HELP = {
    payee: 'payments.payee_help',
    merchant: null,
    company: null,
    seat: 'payments.company_help',
} as const;

defineProps<{
    name: GatewayKey;
    hasSecret: Record<string, boolean>;
    notifyUrl: string;
    errors: Record<string, string>;
}>();
const gateway = defineModel<Gateway>('gateway', { required: true });
const secrets = defineModel<Record<string, string>>('secrets', {
    required: true,
});
</script>

<template>
    <div class="space-y-4">
        <div v-if="name !== 'stripe'" class="space-y-1">
            <Label class="flex items-center gap-2">
                <Checkbox v-model="gateway.test" />
                {{ t('payments.test') }}
            </Label>
            <p class="text-sm text-muted-foreground">
                {{ t('payments.test_help') }}
            </p>
        </div>
        <p v-else class="text-sm text-muted-foreground">
            {{ t('payments.stripe_test') }}
        </p>
        <FormField
            v-for="key in FIELDS[name]"
            :key="key"
            :label="t(`payments.${key}`)"
            :help="HELP[key] ? t(HELP[key]) : undefined"
            :error="errors[`gateways.${name}.${key}`]"
            v-slot="{ field }"
        >
            <Input
                v-bind="field"
                :model-value="String(gateway[key] ?? '')"
                maxlength="200"
                autocomplete="off"
                @update:model-value="(value) => (gateway[key] = String(value))"
            />
        </FormField>
        <FormField
            v-for="key in SECRETS[name]"
            :key="key"
            :label="t(`payments.${key}`)"
            :help="t(`payments.${key}_help`)"
            :error="errors[`secrets.${key}`]"
            v-slot="{ field }"
        >
            <PasswordInput
                v-bind="field"
                v-model="secrets[key]"
                maxlength="500"
                autocomplete="new-password"
                :placeholder="hasSecret[key] ? t('payments.saved') : ''"
            />
        </FormField>
        <p v-if="name === 'barion'" class="text-sm text-muted-foreground">
            {{ t('payments.barion_notify') }}
        </p>
        <div v-else class="space-y-1 text-sm">
            <p class="font-medium">
                {{ t('payments.notify_url') }}
            </p>
            <p>
                <code class="break-all select-all">{{ notifyUrl }}</code>
            </p>
            <p class="text-muted-foreground">
                {{ t(`payments.notify_help.${name}`) }}
            </p>
        </div>
    </div>
</template>
