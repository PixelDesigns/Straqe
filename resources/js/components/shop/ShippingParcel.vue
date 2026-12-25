<script setup lang="ts">
import { computed } from 'vue';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Input } from '@/components/ui/input';
import { t, type TranslationKey } from '@/lib/i18n';

/** What a shipping method carries, and whose page the parcel is followed on. */
const props = defineProps<{
    carriers: string[];
    /** It goes by a courier the shop chooses. */
    followed: boolean;
    errors: Record<string, string>;
    /** Of the method in the errors. */
    name: string;
}>();
const minWeight = defineModel<number | null>('minWeight', { required: true });
const maxWeight = defineModel<number | null>('maxWeight', { required: true });
const carrier = defineModel<string>('carrier', { required: true });
const trackingUrl = defineModel<string>('trackingUrl', { required: true });

const options = computed(() => [
    { value: '', label: t('common.none') },
    ...[...props.carriers, 'other'].map((key) => ({
        value: key,
        label: t(`shop.checkout.carriers.${key}` as TranslationKey),
    })),
]);
const grams = (value: string | number): number | null =>
    value === '' ? null : Number(value);
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-4">
        <FormField
            :label="t('shop.checkout.min_weight')"
            :error="errors[`${name}.min_weight`]"
            v-slot="{ field }"
        >
            <Input
                v-bind="field"
                :model-value="minWeight ?? ''"
                type="number"
                min="0"
                @update:model-value="(value) => (minWeight = grams(value))"
            />
        </FormField>
        <FormField
            :label="t('shop.checkout.max_weight')"
            :error="errors[`${name}.max_weight`]"
            v-slot="{ field }"
        >
            <Input
                v-bind="field"
                :model-value="maxWeight ?? ''"
                type="number"
                min="1"
                @update:model-value="(value) => (maxWeight = grams(value))"
            />
        </FormField>
        <FormField
            v-if="followed"
            class="sm:col-span-2"
            :label="t('shop.checkout.carrier')"
            v-slot="{ field }"
        >
            <NativeSelect v-bind="field" v-model="carrier" :options="options" />
        </FormField>
    </div>
    <p
        v-if="minWeight !== null || maxWeight !== null"
        class="text-sm text-muted-foreground"
    >
        {{ t('shop.checkout.weight_help') }}
    </p>
    <template v-if="followed && carrier === 'other'">
        <FormField
            :label="t('shop.checkout.tracking_url')"
            :help="t('shop.checkout.tracking_url_help')"
            :error="errors[`${name}.tracking_url`]"
            v-slot="{ field }"
        >
            <Input v-bind="field" v-model="trackingUrl" maxlength="300" />
        </FormField>
    </template>
</template>
