<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { ChevronDown, ChevronUp, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import EntryPicker from '@/components/content/EntryPicker.vue';
import FormField from '@/components/FormField.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import PriceInput from '@/components/shop/PriceInput.vue';
import ShippingParcel from '@/components/shop/ShippingParcel.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t, type TranslationKey } from '@/lib/i18n';
import { moveItem } from '@/lib/lists';
import { urls } from '@/lib/urls';
import type { EntryOption } from '@/types/content';

type Texts = Record<string, string>;
type Shipping = {
    key: string | null;
    enabled: boolean;
    kind: string;
    names: Texts;
    notes: Texts;
    price: string | null;
    vat: string;
    free_from: string | null;
    /** Where it goes; empty for everywhere the shop sells. */
    countries: string[];
    /** In grams. */
    min_weight: number | null;
    max_weight: number | null;
    /** Whose page the parcel can be followed on. */
    carrier: string;
    tracking_url: string;
};
type Payment = {
    enabled: boolean;
    notes: Texts;
    fee: string | null;
    vat: string;
};
type PageKey = 'terms_page' | 'privacy_page';

const props = defineProps<{
    values: {
        notify: string;
        terms_page: string | null;
        privacy_page: string | null;
        shipping: Shipping[];
        payments: Record<string, Payment>;
        packeta: { key: string; sender: string };
    };
    /** Whether a provider takes the shop's currency, and has its keys (the Online payment page). */
    gateways: Record<string, { takes: boolean; ready: boolean; test: boolean }>;
    pages: Record<PageKey, { id: string; title: string } | null>;
    countries: { code: string; name: string }[];
    /** Of the page of the online withdrawal, for the footer. */
    withdrawalUrl: string;
    languages: { code: string; name: string }[];
    rates: { key: string; name: string; rate: number }[];
    carriers: string[];
    currency: string;
    exempt: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: t('shop.checkout.title'), href: urls.shopCheckout },
        ],
    },
});

const copy = (): typeof props.values =>
    JSON.parse(JSON.stringify(props.values)) as typeof props.values;
const form = useForm(copy());
const errors = computed(() => form.errors as Record<string, string>);
const titles = ref<Record<PageKey, string>>({
    terms_page: props.pages.terms_page?.title ?? '',
    privacy_page: props.pages.privacy_page?.title ?? '',
});
const picking = ref<PageKey | null>(null);
const isPicking = computed({
    get: () => picking.value !== null,
    set: (open: boolean) => {
        if (!open) {
            picking.value = null;
        }
    },
});
const rateOptions = props.rates.map((rate) => ({
    value: rate.key,
    label: rate.name,
}));
const rateOf = (key: string): number =>
    props.exempt
        ? 0
        : (props.rates.find((rate) => rate.key === key)?.rate ?? 0);
const isOnline = (key: string): boolean => key in props.gateways;
const several = props.languages.length > 1;
const inLanguage = (label: string, language: { name: string }): string =>
    several ? `${label} (${language.name})` : label;

function pick(entry: EntryOption): void {
    if (picking.value) {
        form[picking.value] = entry.id;
        titles.value[picking.value] = entry.title;
        picking.value = null;
    }
}

function add(): void {
    form.shipping.push({
        key: null,
        enabled: true,
        kind: 'delivery',
        names: {},
        notes: {},
        price: '0',
        vat: props.rates[0].key,
        free_from: null,
        countries: [],
        min_weight: null,
        max_weight: null,
        carrier: '',
        tracking_url: '',
    });
}

function save(): void {
    form.put(urls.shopCheckout, {
        preserveScroll: true,
        // The new methods have their keys now.
        onSuccess: () => {
            form.defaults(copy());
            form.reset();
        },
    });
}

const textareaClass =
    'w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring';
</script>

<template>
    <form class="max-w-3xl space-y-8 px-4 py-6" @submit.prevent="save">
        <PageHeader
            :title="t('shop.checkout.title')"
            :description="t('shop.checkout.description')"
        />

        <section class="space-y-4">
            <div>
                <h2 class="font-medium">{{ t('shop.checkout.shipping') }}</h2>
                <p class="text-sm text-muted-foreground">
                    {{ t('shop.checkout.shipping_help') }}
                </p>
            </div>
            <div
                v-for="(method, index) in form.shipping"
                :key="method.key ?? `new-${index}`"
                class="space-y-4 rounded-lg border p-4"
            >
                <div class="flex items-center gap-2">
                    <Label class="flex items-center gap-2">
                        <Checkbox v-model="method.enabled" />
                        {{ t('shop.enabled') }}
                    </Label>
                    <div class="ml-auto flex">
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            :disabled="index === 0"
                            :aria-label="t('common.move_up')"
                            @click="
                                form.shipping = moveItem(
                                    form.shipping,
                                    index,
                                    index - 1,
                                )
                            "
                            ><ChevronUp
                        /></Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            :disabled="index === form.shipping.length - 1"
                            :aria-label="t('common.move_down')"
                            @click="
                                form.shipping = moveItem(
                                    form.shipping,
                                    index,
                                    index + 1,
                                )
                            "
                            ><ChevronDown
                        /></Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            :aria-label="t('common.remove')"
                            @click="form.shipping.splice(index, 1)"
                            ><Trash2
                        /></Button>
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField
                        v-for="language in languages"
                        :key="language.code"
                        :label="inLanguage(t('common.name'), language)"
                        :error="
                            errors[`shipping.${index}.names.${language.code}`]
                        "
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="method.names[language.code]"
                            maxlength="100"
                            :placeholder="t('shop.checkout.name_placeholder')"
                        />
                    </FormField>
                    <FormField :label="t('shop.kind')" v-slot="{ field }">
                        <NativeSelect
                            v-bind="field"
                            v-model="method.kind"
                            :options="
                                [
                                    'delivery',
                                    'pickup',
                                    'foxpost',
                                    'gls',
                                    'packeta',
                                ].map((kind) => ({
                                    value: kind,
                                    label: t(
                                        `shop.checkout.kinds.${kind}` as TranslationKey,
                                    ),
                                }))
                            "
                        />
                    </FormField>
                </div>
                <div class="grid gap-4 sm:grid-cols-4">
                    <FormField
                        :label="t('shop.net', { currency })"
                        :error="errors[`shipping.${index}.price`]"
                        v-slot="{ field }"
                    >
                        <PriceInput
                            v-bind="field"
                            v-model="method.price"
                            :rate="rateOf(method.vat)"
                            :currency="currency"
                        />
                    </FormField>
                    <FormField
                        v-if="!exempt"
                        :label="t('shop.gross', { currency })"
                        v-slot="{ field }"
                    >
                        <PriceInput
                            v-bind="field"
                            v-model="method.price"
                            gross
                            :rate="rateOf(method.vat)"
                            :currency="currency"
                        />
                    </FormField>
                    <FormField
                        v-if="!exempt"
                        :label="t('shop.vat')"
                        :error="errors[`shipping.${index}.vat`]"
                        v-slot="{ field }"
                    >
                        <NativeSelect
                            v-bind="field"
                            v-model="method.vat"
                            :options="rateOptions"
                        />
                    </FormField>
                    <FormField
                        :label="t('shop.checkout.free_from')"
                        :error="errors[`shipping.${index}.free_from`]"
                        v-slot="{ field }"
                    >
                        <PriceInput
                            v-bind="field"
                            v-model="method.free_from"
                            :rate="0"
                            :currency="currency"
                        />
                    </FormField>
                </div>
                <ShippingParcel
                    v-model:min-weight="method.min_weight"
                    v-model:max-weight="method.max_weight"
                    v-model:carrier="method.carrier"
                    v-model:tracking-url="method.tracking_url"
                    :followed="method.kind === 'delivery'"
                    :carriers="carriers"
                    :errors="errors"
                    :name="`shipping.${index}`"
                />
                <fieldset
                    v-if="method.kind !== 'pickup' && countries.length > 1"
                    class="space-y-2"
                >
                    <legend class="text-sm font-medium">
                        {{ t('shop.checkout.countries') }}
                    </legend>
                    <div class="flex flex-wrap gap-x-5 gap-y-2">
                        <Label class="flex items-center gap-2 font-normal">
                            <Checkbox
                                :model-value="method.countries.length === 0"
                                @update:model-value="
                                    (all) =>
                                        (method.countries = all
                                            ? []
                                            : [countries[0].code])
                                "
                            />
                            {{ t('shop.checkout.everywhere') }}
                        </Label>
                        <template v-if="method.countries.length">
                            <Label
                                v-for="country in countries"
                                :key="country.code"
                                class="flex items-center gap-2 font-normal"
                            >
                                <Checkbox
                                    :model-value="
                                        method.countries.includes(country.code)
                                    "
                                    @update:model-value="
                                        (on) =>
                                            (method.countries = on
                                                ? [
                                                      ...method.countries,
                                                      country.code,
                                                  ]
                                                : method.countries.filter(
                                                      (code) =>
                                                          code !== country.code,
                                                  ))
                                    "
                                />
                                {{ country.name }}
                            </Label>
                        </template>
                    </div>
                </fieldset>
                <FormField
                    v-for="language in languages"
                    :key="language.code"
                    :label="inLanguage(t('shop.checkout.note'), language)"
                    :error="errors[`shipping.${index}.notes.${language.code}`]"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="method.notes[language.code]"
                        maxlength="500"
                        :placeholder="t('shop.checkout.note_placeholder')"
                    />
                </FormField>
            </div>
            <Button type="button" variant="outline" size="sm" @click="add">
                <Plus />{{ t('shop.checkout.add_shipping') }}
            </Button>
            <p
                v-if="
                    form.shipping.some((method) =>
                        ['foxpost', 'gls', 'packeta'].includes(method.kind),
                    )
                "
                class="text-sm text-muted-foreground"
            >
                {{ t('shop.checkout.point_help') }}
            </p>
            <div
                v-if="form.shipping.some((method) => method.kind === 'packeta')"
                class="grid gap-4 rounded-lg border p-4 sm:grid-cols-2"
            >
                <FormField
                    :label="t('shop.checkout.packeta.key')"
                    :help="t('shop.checkout.packeta.key_help')"
                    :error="errors['packeta.key']"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="form.packeta.key"
                        maxlength="16"
                        autocomplete="off"
                        class="font-mono"
                    />
                </FormField>
                <FormField
                    :label="t('shop.checkout.packeta.sender')"
                    :help="t('shop.checkout.packeta.sender_help')"
                    :error="errors['packeta.sender']"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="form.packeta.sender"
                        maxlength="64"
                    />
                </FormField>
            </div>
        </section>

        <section class="space-y-4">
            <div>
                <h2 class="font-medium">{{ t('shop.checkout.payments') }}</h2>
                <p class="text-sm text-muted-foreground">
                    {{ t('shop.checkout.payments_help') }}
                </p>
            </div>
            <div
                v-for="(payment, key) in form.payments"
                :key="key"
                class="space-y-4 rounded-lg border p-4"
            >
                <Label class="flex items-center gap-2">
                    <Checkbox
                        v-model="payment.enabled"
                        :disabled="
                            isOnline(key) &&
                            !(gateways[key].takes && gateways[key].ready) &&
                            !payment.enabled
                        "
                    />
                    {{ t(`shop.checkout.payment.${key}` as TranslationKey) }}
                </Label>
                <p
                    v-if="isOnline(key) && !gateways[key].takes"
                    class="text-sm text-muted-foreground"
                >
                    {{ t('shop.checkout.online.no_currency', { currency }) }}
                </p>
                <InputError
                    v-if="errors[`payments.${key}.enabled`]"
                    :message="errors[`payments.${key}.enabled`]"
                />
                <div
                    v-if="isOnline(key)"
                    class="space-y-1 text-sm text-muted-foreground"
                >
                    <p v-if="!gateways[key].ready">
                        {{ t('shop.checkout.online.not_ready') }}
                    </p>
                    <template v-else-if="payment.enabled">
                        <p v-if="gateways[key].test">
                            {{ t('shop.checkout.online.is_test') }}
                        </p>
                        <p>{{ t('shop.checkout.online.no_fee') }}</p>
                    </template>
                    <Link :href="urls.payments" class="underline">{{
                        t('shop.checkout.online.settings')
                    }}</Link>
                </div>
                <template v-else-if="payment.enabled">
                    <div class="grid gap-4 sm:grid-cols-3">
                        <FormField
                            :label="t('shop.checkout.fee_net', { currency })"
                            :error="errors[`payments.${key}.fee`]"
                            v-slot="{ field }"
                        >
                            <PriceInput
                                v-bind="field"
                                v-model="payment.fee"
                                :rate="rateOf(payment.vat)"
                                :currency="currency"
                            />
                        </FormField>
                        <FormField
                            v-if="!exempt"
                            :label="t('shop.checkout.fee_gross', { currency })"
                            v-slot="{ field }"
                        >
                            <PriceInput
                                v-bind="field"
                                v-model="payment.fee"
                                gross
                                :rate="rateOf(payment.vat)"
                                :currency="currency"
                            />
                        </FormField>
                        <FormField
                            v-if="!exempt"
                            :label="t('shop.vat')"
                            v-slot="{ field }"
                        >
                            <NativeSelect
                                v-bind="field"
                                v-model="payment.vat"
                                :options="rateOptions"
                            />
                        </FormField>
                    </div>
                    <FormField
                        v-for="language in languages"
                        :key="language.code"
                        :label="
                            inLanguage(
                                t('shop.checkout.instructions'),
                                language,
                            )
                        "
                        :help="
                            t(
                                `shop.checkout.instructions_help.${key}` as TranslationKey,
                            )
                        "
                        :error="
                            errors[`payments.${key}.notes.${language.code}`]
                        "
                        v-slot="{ field }"
                    >
                        <textarea
                            v-bind="field"
                            v-model="payment.notes[language.code]"
                            rows="3"
                            maxlength="2000"
                            :class="textareaClass"
                        />
                    </FormField>
                </template>
            </div>
        </section>

        <section class="space-y-4">
            <h2 class="font-medium">{{ t('shop.checkout.other') }}</h2>
            <FormField
                :label="t('shop.checkout.notify')"
                :help="t('shop.checkout.notify_help')"
                :error="errors.notify"
                v-slot="{ field }"
            >
                <Input
                    v-bind="field"
                    v-model="form.notify"
                    type="email"
                    class="max-w-sm"
                />
            </FormField>
            <div
                v-for="key in ['terms_page', 'privacy_page'] as const"
                :key="key"
                class="space-y-2"
            >
                <p class="text-sm font-medium">
                    {{ t(`shop.checkout.${key}`) }}
                </p>
                <div class="flex items-center gap-2">
                    <span class="text-sm text-muted-foreground">{{
                        form[key] ? titles[key] : t('common.none')
                    }}</span>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="picking = key"
                    >
                        {{ t('common.choose') }}
                    </Button>
                    <Button
                        v-if="form[key]"
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="form[key] = null"
                    >
                        {{ t('common.remove') }}
                    </Button>
                </div>
            </div>
            <p class="text-sm text-muted-foreground">
                {{ t('shop.checkout.pages_help') }}
            </p>
        </section>

        <section class="space-y-2 rounded-lg border p-4 text-sm">
            <h2 class="font-medium">{{ t('shop.checkout.withdrawal') }}</h2>
            <p class="text-muted-foreground">
                {{ t('shop.checkout.withdrawal_help') }}
            </p>
            <p>
                <code class="select-all">{{ withdrawalUrl }}</code>
            </p>
        </section>

        <Button type="submit" :disabled="form.processing">
            {{ t('common.save') }}
        </Button>
        <EntryPicker v-model:open="isPicking" :types="['page']" @pick="pick" />
    </form>
</template>
