<script setup lang="ts">
import { computed, nextTick, watch } from 'vue';
import { toast } from 'vue-sonner';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PriceInput from '@/components/shop/PriceInput.vue';
import ProductDownloads from '@/components/shop/ProductDownloads.vue';
import ProductFields from '@/components/shop/ProductFields.vue';
import type { ShopField } from '@/components/shop/ProductFields.vue';
import ProductOptions from '@/components/shop/ProductOptions.vue';
import ProductSale from '@/components/shop/ProductSale.vue';
import VariantImage from '@/components/shop/VariantImage.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useEditorContext } from '@/composables/useEditorContext';
import { useNestedForm } from '@/composables/useNestedForm';
import { requestJson } from '@/lib/http';
import { t, type TranslationKey } from '@/lib/i18n';
import {
    newVariant,
    rebuildVariants,
    type ShopOption,
    type ShopVariant,
} from '@/lib/variants';
import type { MediaSummary } from '@/types/media';

type Values = {
    kind: string;
    vat: string;
    track_stock: boolean;
    no_withdrawal: boolean;
    downloads: string[];
    download_days: number | null;
    download_count: number | null;
    sale_from: string | null;
    sale_until: string | null;
    fields: ShopField[];
    options: ShopOption[];
    variants: ShopVariant[];
};
type ProductData = {
    values: Values;
    media: Record<string, MediaSummary>;
    kinds: string[];
    fieldTypes: string[];
    downloadDefaults: { days: number; count: number };
    sale: { started: string; references: Record<string, string> } | null;
    rates: { key: string; name: string; rate: number }[];
    currency: string;
    exempt: boolean;
    url: string;
};

/**
 * Price, stock and variants of a product (M15.1). The editor saves it before
 * the texts, through save().
 */
const props = defineProps<{ data: ProductData }>();

const context = useEditorContext();
// A product without a price yet: one empty variant to fill in.
const start = (data: ProductData): Values => {
    Object.assign(context.media, data.media);

    return {
        ...data.values,
        variants: data.values.variants.length
            ? data.values.variants
            : [newVariant()],
    };
};
const { data: form, isDirty, errors, reset } = useNestedForm(start(props.data));

// Taken over from somebody who saved meanwhile.
watch(
    () => props.data,
    (data) => {
        if (!isDirty.value) {
            reset(start(data));
        }
    },
);

const rate = computed(() =>
    props.data.exempt
        ? 0
        : (props.data.rates.find((item) => item.key === form.vat)?.rate ?? 0),
);
const hasVariants = computed(() => form.options.length > 0);
const isPhysical = computed(() => form.kind === 'physical');

function setOptions(options: ShopOption[]): void {
    form.options = options;
    form.variants = rebuildVariants(options, form.variants);
}

const nameOf = (variant: ShopVariant): string =>
    variant.values
        .map(
            (id) =>
                form.options
                    .flatMap((option) => option.values)
                    .find((value) => value.id === id)?.name ?? '?',
        )
        .join(' / ');

function copyPrice(): void {
    form.variants.forEach(
        (variant) => (variant.price = form.variants[0].price),
    );
}

/** What is wrong with a variant, under its line. */
const messagesOf = (index: number): string[] =>
    Object.entries(errors.value)
        .filter(([key]) => key.startsWith(`variants.${index}.`))
        .map(([, message]) => message ?? '');

const number = (value: string | number): number =>
    Math.max(0, Math.round(Number(value)) || 0);

async function save(): Promise<boolean> {
    if (!isDirty.value) {
        return true;
    }

    const result = await requestJson<ProductData>('PUT', props.data.url, form);

    if (result.ok) {
        reset(start(result.data));

        return true;
    }

    errors.value = Object.fromEntries(
        Object.entries(result.errors).map(([key, [message]]) => [key, message]),
    );
    toast.error(
        errors.value.lock ??
            Object.entries(errors.value).find(([key]) =>
                /^variants(\.\d+\.values)?$/.test(key),
            )?.[1] ??
            t(result.status === 422 ? 'common.fix_errors' : 'shop.save_failed'),
    );
    await nextTick();
    document
        .querySelector('[data-product-panel] [aria-invalid=true]')
        ?.scrollIntoView({ block: 'center', behavior: 'smooth' });

    return false;
}

defineExpose({ isDirty, save });
</script>

<template>
    <section data-product-panel class="space-y-5 rounded-lg border p-4">
        <h2 class="text-sm font-semibold">{{ t('shop.panel') }}</h2>

        <div class="grid gap-4 sm:grid-cols-2">
            <FormField
                :label="t('shop.kind')"
                :error="errors.kind"
                v-slot="{ field }"
            >
                <NativeSelect
                    v-bind="field"
                    v-model="form.kind"
                    :options="
                        data.kinds.map((kind) => ({
                            value: kind,
                            label: t(`shop.kinds.${kind}` as TranslationKey),
                        }))
                    "
                />
            </FormField>
            <FormField
                v-if="!data.exempt"
                :label="t('shop.vat')"
                :error="errors.vat"
                v-slot="{ field }"
            >
                <NativeSelect
                    v-bind="field"
                    v-model="form.vat"
                    :options="
                        data.rates.map((item) => ({
                            value: item.key,
                            label: item.name,
                        }))
                    "
                />
            </FormField>
        </div>

        <div v-if="!hasVariants" class="grid gap-4 sm:grid-cols-2">
            <FormField
                :label="t('shop.net', { currency: data.currency })"
                :error="errors['variants.0.price']"
                v-slot="{ field }"
            >
                <PriceInput
                    v-bind="field"
                    v-model="form.variants[0].price"
                    :rate="rate"
                    :currency="data.currency"
                />
            </FormField>
            <FormField
                v-if="!data.exempt"
                :label="t('shop.gross', { currency: data.currency })"
                v-slot="{ field }"
            >
                <PriceInput
                    v-bind="field"
                    v-model="form.variants[0].price"
                    gross
                    :rate="rate"
                    :currency="data.currency"
                />
            </FormField>
            <FormField
                :label="t('shop.sku')"
                :error="errors['variants.0.sku']"
                v-slot="{ field }"
            >
                <Input
                    v-bind="field"
                    :model-value="form.variants[0].sku ?? ''"
                    maxlength="64"
                    @update:model-value="
                        (sku) => (form.variants[0].sku = String(sku) || null)
                    "
                />
            </FormField>
            <FormField
                v-if="isPhysical"
                :label="t('shop.weight')"
                :error="errors['variants.0.weight']"
                v-slot="{ field }"
            >
                <Input
                    v-bind="field"
                    :model-value="form.variants[0].weight ?? ''"
                    type="number"
                    min="0"
                    @update:model-value="
                        (weight) =>
                            (form.variants[0].weight =
                                weight === '' ? null : number(weight))
                    "
                />
            </FormField>
        </div>

        <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
            <Label class="flex min-h-9 items-center gap-2 font-normal">
                <Checkbox v-model="form.track_stock" />
                {{ t('shop.track_stock') }}
            </Label>
            <div
                v-if="form.track_stock && !hasVariants"
                class="flex items-center gap-2"
            >
                <Label for="product-stock">{{ t('shop.stock') }}</Label>
                <Input
                    id="product-stock"
                    class="w-28"
                    type="number"
                    min="0"
                    :model-value="form.variants[0].stock"
                    :aria-invalid="
                        errors['variants.0.stock'] ? true : undefined
                    "
                    @update:model-value="
                        (stock) => (form.variants[0].stock = number(stock))
                    "
                />
            </div>
        </div>

        <Label
            v-if="form.kind !== 'download'"
            class="flex items-center gap-2 font-normal"
        >
            <Checkbox v-model="form.no_withdrawal" />
            {{ t('shop.no_withdrawal') }}
        </Label>

        <ProductSale
            v-model:variants="form.variants"
            v-model:from="form.sale_from"
            v-model:until="form.sale_until"
            :name-of="nameOf"
            :rate="rate"
            :currency="data.currency"
            :exempt="data.exempt"
            :sale="data.sale"
            :errors="errors"
        />
        <ProductDownloads
            v-if="form.kind === 'download'"
            v-model:files="form.downloads"
            v-model:days="form.download_days"
            v-model:count="form.download_count"
            :defaults="data.downloadDefaults"
            :errors="errors"
        />
        <ProductFields
            v-model="form.fields"
            :types="data.fieldTypes"
            :errors="errors"
        />

        <ProductOptions
            :model-value="form.options"
            :errors="errors"
            @update:model-value="setOptions"
        />

        <div v-if="hasVariants" class="space-y-2">
            <!-- One line each where there is room, two where there is not. -->
            <ul class="@container divide-y rounded-md border">
                <li
                    v-for="(variant, index) in form.variants"
                    :key="variant.values.join('-')"
                    class="grid gap-3 p-3 @3xl:grid-cols-[minmax(9rem,1fr)_3fr] @3xl:items-center"
                    :class="!variant.enabled && 'bg-muted/40'"
                >
                    <div class="flex items-center gap-3">
                        <Checkbox
                            v-model="variant.enabled"
                            :title="t('shop.enabled')"
                            :aria-label="`${t('shop.enabled')}: ${nameOf(variant)}`"
                        />
                        <VariantImage
                            v-model="variant.media"
                            :label="nameOf(variant)"
                        />
                        <span class="text-sm font-medium">
                            {{ nameOf(variant) || '–' }}
                        </span>
                    </div>
                    <div
                        class="grid grid-cols-2 gap-2 @sm:grid-cols-3 @3xl:grid-cols-5"
                    >
                        <div class="grid content-start gap-1">
                            <span
                                class="text-xs text-muted-foreground"
                                aria-hidden="true"
                            >
                                {{ t('shop.net', { currency: data.currency }) }}
                            </span>
                            <PriceInput
                                v-model="variant.price"
                                :rate="rate"
                                :currency="data.currency"
                                :aria-label="`${t('shop.net', { currency: data.currency })}: ${nameOf(variant)}`"
                                :aria-invalid="
                                    errors[`variants.${index}.price`]
                                        ? true
                                        : undefined
                                "
                            />
                        </div>
                        <div
                            v-if="!data.exempt"
                            class="grid content-start gap-1"
                        >
                            <span
                                class="text-xs text-muted-foreground"
                                aria-hidden="true"
                            >
                                {{
                                    t('shop.gross', { currency: data.currency })
                                }}
                            </span>
                            <PriceInput
                                v-model="variant.price"
                                gross
                                :rate="rate"
                                :currency="data.currency"
                                :aria-label="`${t('shop.gross', { currency: data.currency })}: ${nameOf(variant)}`"
                            />
                        </div>
                        <div
                            v-if="form.track_stock"
                            class="grid content-start gap-1"
                        >
                            <span
                                class="text-xs text-muted-foreground"
                                aria-hidden="true"
                            >
                                {{ t('shop.stock') }}
                            </span>
                            <Input
                                type="number"
                                min="0"
                                :model-value="variant.stock"
                                :aria-label="`${t('shop.stock')}: ${nameOf(variant)}`"
                                :aria-invalid="
                                    errors[`variants.${index}.stock`]
                                        ? true
                                        : undefined
                                "
                                @update:model-value="
                                    (stock) => (variant.stock = number(stock))
                                "
                            />
                        </div>
                        <div class="grid content-start gap-1">
                            <span
                                class="text-xs text-muted-foreground"
                                aria-hidden="true"
                            >
                                {{ t('shop.sku') }}
                            </span>
                            <Input
                                :model-value="variant.sku ?? ''"
                                maxlength="64"
                                :aria-label="`${t('shop.sku')}: ${nameOf(variant)}`"
                                :aria-invalid="
                                    errors[`variants.${index}.sku`]
                                        ? true
                                        : undefined
                                "
                                @update:model-value="
                                    (sku) => (variant.sku = String(sku) || null)
                                "
                            />
                        </div>
                        <div v-if="isPhysical" class="grid content-start gap-1">
                            <span
                                class="text-xs text-muted-foreground"
                                aria-hidden="true"
                            >
                                {{ t('shop.weight') }}
                            </span>
                            <Input
                                type="number"
                                min="0"
                                :model-value="variant.weight ?? ''"
                                :aria-label="`${t('shop.weight')}: ${nameOf(variant)}`"
                                @update:model-value="
                                    (weight) =>
                                        (variant.weight =
                                            weight === ''
                                                ? null
                                                : number(weight))
                                "
                            />
                        </div>
                    </div>
                    <p
                        v-for="message in messagesOf(index)"
                        :key="message"
                        class="text-xs text-destructive @3xl:col-span-2"
                    >
                        {{ message }}
                    </p>
                </li>
            </ul>
            <Button
                v-if="form.variants.length > 1"
                type="button"
                variant="ghost"
                size="sm"
                @click="copyPrice"
            >
                {{ t('shop.copy_price') }}
            </Button>
        </div>
        <p class="text-sm text-muted-foreground">{{ t('shop.panel_help') }}</p>
    </section>
</template>
