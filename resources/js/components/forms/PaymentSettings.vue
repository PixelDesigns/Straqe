<script setup lang="ts">
import { computed } from 'vue';
import FormField from '@/components/FormField.vue';
import type { EditedField } from '@/components/forms/types';
import NativeSelect from '@/components/NativeSelect.vue';
import PriceInput from '@/components/shop/PriceInput.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t, type TranslationKey } from '@/lib/i18n';
import { urls } from '@/lib/urls';

/** What the visitor pays with the form (D-148). */
export type FormPayment = {
    enabled: boolean;
    currency: string;
    gateways: string[];
    amount: string;
    /** A number or calculated field the amount comes from; empty for a fixed one. */
    field: string;
    title: string;
};

const props = defineProps<{
    fields: EditedField[];
    /** The providers that are ready, by currency. */
    gateways: Record<string, string[]>;
}>();
const payment = defineModel<FormPayment>({ required: true });

const ready = computed(() => props.gateways[payment.value.currency] ?? []);
const currencies = Object.keys(props.gateways).map((code) => ({
    value: code,
    label: code,
}));
const sources = computed(() => [
    { value: '', label: t('forms.payment.fixed') },
    ...props.fields
        .filter((field) => ['number', 'calculation'].includes(field.type))
        .map((field) => ({
            value: field.key,
            label: t('forms.payment.from_field', {
                name: field.label || field.key,
            }),
        })),
]);
const amount = computed({
    get: () => payment.value.amount || null,
    set: (value: string | null) => (payment.value.amount = value ?? ''),
});

function toggle(key: string, on: boolean): void {
    payment.value.gateways = on
        ? [...payment.value.gateways, key]
        : payment.value.gateways.filter((other) => other !== key);
}
</script>

<template>
    <div class="grid gap-3 rounded-md border p-3 sm:grid-cols-2">
        <div class="space-y-1 sm:col-span-2">
            <Label class="flex items-center gap-2 font-normal">
                <Checkbox v-model="payment.enabled" />
                {{ t('forms.payment.enabled') }}
            </Label>
            <p class="text-xs text-muted-foreground">
                {{ t('forms.payment.help') }}
            </p>
        </div>
        <template v-if="payment.enabled">
            <FormField :label="t('forms.payment.currency')" v-slot="{ field }">
                <NativeSelect
                    v-bind="field"
                    v-model="payment.currency"
                    :options="currencies"
                />
            </FormField>
            <FormField
                :label="t('forms.payment.source')"
                :help="payment.field ? t('forms.payment.field_help') : ''"
                v-slot="{ field }"
            >
                <NativeSelect
                    v-bind="field"
                    v-model="payment.field"
                    :options="sources"
                />
            </FormField>
            <FormField
                v-if="!payment.field"
                :label="t('forms.payment.amount')"
                :help="t('forms.payment.amount_help')"
                v-slot="{ field }"
            >
                <PriceInput
                    v-bind="field"
                    v-model="amount"
                    :rate="0"
                    :currency="payment.currency"
                />
            </FormField>
            <FormField
                :label="t('forms.payment.name')"
                :help="t('forms.payment.name_help')"
                v-slot="{ field }"
            >
                <Input v-bind="field" v-model="payment.title" maxlength="200" />
            </FormField>
            <p
                v-if="ready.length === 0"
                class="text-sm text-destructive sm:col-span-2"
            >
                {{ t('forms.payment.none') }}
                <a :href="urls.payments" class="underline">{{
                    t('forms.payment.setup')
                }}</a>
            </p>
            <fieldset v-else class="space-y-2 sm:col-span-2">
                <legend class="text-sm font-medium">
                    {{ t('forms.payment.gateways') }}
                </legend>
                <Label
                    v-for="key in ready"
                    :key="key"
                    class="flex items-center gap-2 font-normal"
                >
                    <Checkbox
                        :model-value="payment.gateways.includes(key)"
                        @update:model-value="toggle(key, $event === true)"
                    />
                    {{ t(`payments.gateways.${key}` as TranslationKey) }}
                </Label>
                <p class="text-xs text-muted-foreground">
                    {{ t('forms.payment.gateways_help') }}
                </p>
            </fieldset>
        </template>
    </div>
</template>
