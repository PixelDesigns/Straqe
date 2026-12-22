<script setup lang="ts">
import { BadgePercent } from '@lucide/vue';
import { computed, ref } from 'vue';
import PriceInput from '@/components/shop/PriceInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import type { ShopVariant } from '@/lib/variants';

/**
 * The sale of a product (M15.10): a lower price by variant, in a time
 * window. Beside it the shop shows the lowest price of the 30 days before.
 */
const props = defineProps<{
    nameOf: (variant: ShopVariant) => string;
    rate: number;
    currency: string;
    exempt: boolean;
    /** Begun: since when, and the prices of the 30 days before it by variant. */
    sale: { started: string; references: Record<string, string> } | null;
    errors: Record<string, string | undefined>;
}>();
const variants = defineModel<ShopVariant[]>('variants', { required: true });
const from = defineModel<string | null>('from', { required: true });
const until = defineModel<string | null>('until', { required: true });

const hasSale = computed(
    () =>
        variants.value.some((variant) => variant.sale_price !== null) ||
        from.value !== null ||
        until.value !== null,
);
const open = ref(hasSale.value);
const single = computed(() => variants.value.length === 1);

function setPrice(index: number, price: string | null): void {
    variants.value = variants.value.map((variant, at) =>
        at === index ? { ...variant, sale_price: price || null } : variant,
    );
}

function end(): void {
    variants.value = variants.value.map((variant) => ({
        ...variant,
        sale_price: null,
    }));
    from.value = null;
    until.value = null;
    open.value = false;
}

const errorOf = (index: number): string | undefined =>
    props.errors[`variants.${index}.sale_price`];
</script>

<template>
    <div class="space-y-3 rounded-md border p-3">
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="flex items-center gap-2 text-sm font-medium">
                    <BadgePercent class="size-4" />
                    {{ t('shop.sale.title') }}
                </p>
                <p class="text-sm text-muted-foreground">
                    {{ t('shop.sale.help') }}
                </p>
            </div>
            <Button
                v-if="!open"
                type="button"
                variant="outline"
                size="sm"
                @click="open = true"
                >{{ t('shop.sale.add') }}</Button
            >
            <Button
                v-else-if="hasSale"
                type="button"
                variant="ghost"
                size="sm"
                @click="end"
                >{{ t('shop.sale.end') }}</Button
            >
        </div>

        <template v-if="open">
            <p
                v-if="sale"
                class="rounded-md bg-muted px-3 py-2 text-sm"
                role="status"
            >
                {{
                    t('shop.sale.running', {
                        date: sale.started.replace('T', ' '),
                    })
                }}
            </p>
            <ul class="space-y-2">
                <li
                    v-for="(variant, index) in variants"
                    :key="variant.values.join('-')"
                    :class="[
                        'grid gap-2 sm:items-end',
                        single
                            ? 'max-w-md sm:grid-cols-2'
                            : 'sm:grid-cols-[minmax(8rem,1fr)_repeat(2,minmax(0,10rem))]',
                    ]"
                >
                    <div
                        v-if="
                            !single ||
                            (variant.id && sale?.references[variant.id])
                        "
                        class="text-sm"
                        :class="single && 'order-last sm:col-span-2'"
                    >
                        <span v-if="!single" class="font-medium">{{
                            nameOf(variant) || '–'
                        }}</span>
                        <span
                            v-if="variant.id && sale?.references[variant.id]"
                            class="block text-xs text-muted-foreground"
                            >{{
                                t('shop.sale.reference', {
                                    price: sale.references[variant.id],
                                })
                            }}</span
                        >
                    </div>
                    <label class="grid gap-1">
                        <span class="text-xs text-muted-foreground">{{
                            t('shop.sale.net', { currency })
                        }}</span>
                        <PriceInput
                            :model-value="variant.sale_price"
                            :rate="rate"
                            :currency="currency"
                            :aria-invalid="errorOf(index) ? true : undefined"
                            @update:model-value="
                                (price) => setPrice(index, price)
                            "
                        />
                    </label>
                    <label v-if="!exempt" class="grid gap-1">
                        <span class="text-xs text-muted-foreground">{{
                            t('shop.sale.gross', { currency })
                        }}</span>
                        <PriceInput
                            :model-value="variant.sale_price"
                            gross
                            :rate="rate"
                            :currency="currency"
                            @update:model-value="
                                (price) => setPrice(index, price)
                            "
                        />
                    </label>
                    <p
                        v-if="errorOf(index)"
                        class="text-xs text-destructive sm:col-span-full"
                    >
                        {{ errorOf(index) }}
                    </p>
                </li>
            </ul>
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="grid gap-1">
                    <Label for="sale-from">{{ t('shop.sale.from') }}</Label>
                    <Input
                        id="sale-from"
                        type="datetime-local"
                        :model-value="from ?? ''"
                        :aria-invalid="errors.sale_from ? true : undefined"
                        @update:model-value="
                            (value) => (from = String(value) || null)
                        "
                    />
                    <p v-if="errors.sale_from" class="text-xs text-destructive">
                        {{ errors.sale_from }}
                    </p>
                </div>
                <div class="grid gap-1">
                    <Label for="sale-until">{{ t('shop.sale.until') }}</Label>
                    <Input
                        id="sale-until"
                        type="datetime-local"
                        :model-value="until ?? ''"
                        :aria-invalid="errors.sale_until ? true : undefined"
                        @update:model-value="
                            (value) => (until = String(value) || null)
                        "
                    />
                    <p
                        v-if="errors.sale_until"
                        class="text-xs text-destructive"
                    >
                        {{ errors.sale_until }}
                    </p>
                </div>
            </div>
            <p class="text-xs text-muted-foreground">
                {{ t('shop.sale.time_help') }}
            </p>
        </template>
    </div>
</template>
