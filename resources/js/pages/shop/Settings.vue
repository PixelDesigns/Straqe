<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Plus, Trash2, X } from '@lucide/vue';
import { computed } from 'vue';
import FormField from '@/components/FormField.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t, type TranslationKey } from '@/lib/i18n';
import { urls } from '@/lib/urls';

type Rate = { key: string | null; name: string; percent: number | string };

const props = defineProps<{
    values: {
        currency: string;
        vat_exempt: boolean;
        low_stock: number;
        download_days: number;
        download_count: number;
        show_net: boolean;
        reminders: boolean;
        rates: Rate[];
        country: string;
        /** Where it sells beside its own country. */
        countries: string[];
        vat_destination: boolean;
        vat_companies: boolean;
        vat_abroad: Record<string, Record<string, number | string>>;
    };
    /** How many products use a rate, by its key. */
    used: Record<string, number>;
    currencies: string[];
    countries: { code: string; name: string }[];
    /** The standard VAT rates of the EU countries, in percent. */
    standard: Record<string, number>;
    hasProducts: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: t('shop.products'), href: urls.content('product') },
            { title: t('shop.settings.title'), href: urls.shopSettings },
        ],
    },
});

const copy = (): typeof props.values => ({
    ...props.values,
    rates: props.values.rates.map((rate) => ({ ...rate })),
    countries: [...props.values.countries],
    // A row for every EU country, so each has its inputs.
    vat_abroad: Object.fromEntries(
        Object.keys(props.standard).map((code) => [
            code,
            { ...props.values.vat_abroad[code] },
        ]),
    ),
});
const form = useForm(copy());
const errors = computed(() => form.errors as Record<string, string>);
const names = Object.fromEntries(
    props.countries.map(({ code, name }) => [code, name]),
);
const others = computed(() =>
    props.countries.filter(
        ({ code }) => code !== form.country && !form.countries.includes(code),
    ),
);
const abroadInEu = computed(() =>
    form.countries.filter(
        (code) => code in props.standard && code !== form.country,
    ),
);

function addCountries(codes: string[]): void {
    form.countries = props.countries
        .map(({ code }) => code)
        .filter(
            (code) =>
                code !== form.country &&
                (form.countries.includes(code) || codes.includes(code)),
        );
}

function save(): void {
    form.put(urls.shopSettings, {
        preserveScroll: true,
        // The new rates have their keys now.
        onSuccess: () => {
            form.defaults(copy());
            form.reset();
        },
    });
}
</script>

<template>
    <form class="max-w-3xl space-y-6 px-4 py-6" @submit.prevent="save">
        <PageHeader
            :title="t('shop.settings.title')"
            :description="t('shop.settings.description')"
        />
        <FormField
            :label="t('shop.settings.currency')"
            :help="hasProducts ? t('shop.settings.currency_help') : undefined"
            :error="errors.currency"
            v-slot="{ field }"
        >
            <NativeSelect
                v-bind="field"
                v-model="form.currency"
                class="max-w-60"
                :options="
                    currencies.map((currency) => ({
                        value: currency,
                        label: t(
                            `shop.settings.currencies.${currency}` as TranslationKey,
                        ),
                    }))
                "
            />
        </FormField>

        <section class="space-y-4 rounded-lg border p-4">
            <div>
                <h2 class="font-medium">{{ t('shop.settings.vat') }}</h2>
                <p class="text-sm text-muted-foreground">
                    {{ t('shop.settings.vat_help') }}
                </p>
            </div>
            <Label class="flex items-center gap-2 font-normal">
                <Checkbox v-model="form.vat_exempt" />
                {{ t('shop.settings.exempt') }}
            </Label>
            <div v-if="!form.vat_exempt">
                <Label class="flex items-center gap-2 font-normal">
                    <Checkbox v-model="form.show_net" />
                    {{ t('shop.settings.show_net') }}
                </Label>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('shop.settings.show_net_help') }}
                </p>
            </div>
            <template v-if="!form.vat_exempt">
                <div
                    v-for="(rate, index) in form.rates"
                    :key="rate.key ?? `new-${index}`"
                    class="flex items-end gap-2"
                >
                    <FormField
                        :label="t('shop.settings.rate_name')"
                        :error="errors[`rates.${index}.name`]"
                        class="flex-1"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="rate.name"
                            maxlength="40"
                            required
                        />
                    </FormField>
                    <FormField
                        :label="t('shop.settings.percent')"
                        :error="errors[`rates.${index}.percent`]"
                        class="w-28"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="rate.percent"
                            type="number"
                            min="0"
                            max="100"
                            step="0.01"
                            required
                        />
                    </FormField>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        :disabled="
                            form.rates.length === 1 ||
                            (rate.key !== null && !!used[rate.key])
                        "
                        :title="
                            rate.key !== null && used[rate.key]
                                ? t('shop.settings.rate_used', {
                                      count: used[rate.key],
                                  })
                                : t('common.remove')
                        "
                        :aria-label="`${t('common.remove')}: ${rate.name}`"
                        @click="form.rates.splice(index, 1)"
                    >
                        <Trash2 />
                    </Button>
                </div>
                <InputError :message="errors.rates" />
                <Button
                    v-if="form.rates.length < 10"
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="
                        form.rates.push({ key: null, name: '', percent: '' })
                    "
                >
                    <Plus />
                    {{ t('shop.settings.add_rate') }}
                </Button>
            </template>
        </section>

        <section class="space-y-4 rounded-lg border p-4">
            <h2 class="font-medium">{{ t('shop.settings.sales') }}</h2>
            <FormField
                :label="t('shop.settings.country')"
                :error="errors.country"
                v-slot="{ field }"
            >
                <NativeSelect
                    v-bind="field"
                    v-model="form.country"
                    class="max-w-72"
                    :options="
                        countries.map(({ code, name }) => ({
                            value: code,
                            label: name,
                        }))
                    "
                />
            </FormField>
            <FormField
                :label="t('shop.settings.countries')"
                :help="t('shop.settings.countries_help')"
                :error="errors.countries"
                v-slot="{ field }"
            >
                <ul v-if="form.countries.length" class="flex flex-wrap gap-2">
                    <li
                        v-for="code in form.countries"
                        :key="code"
                        class="flex items-center gap-1 rounded-md border bg-muted/40 py-1 pr-1 pl-2 text-sm"
                    >
                        {{ names[code] }}
                        <button
                            type="button"
                            class="text-muted-foreground hover:text-foreground"
                            :aria-label="`${t('common.remove')}: ${names[code]}`"
                            @click="
                                form.countries = form.countries.filter(
                                    (item) => item !== code,
                                )
                            "
                        >
                            <X class="size-4" />
                        </button>
                    </li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">
                    {{ t('shop.settings.only_home') }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <NativeSelect
                        v-bind="field"
                        model-value=""
                        class="w-64"
                        :options="[
                            {
                                value: '',
                                label: t('shop.settings.add_country'),
                            },
                            ...others.map(({ code, name }) => ({
                                value: code,
                                label: name,
                            })),
                        ]"
                        @update:model-value="
                            (code) => code && addCountries([String(code)])
                        "
                    />
                    <Button
                        type="button"
                        variant="outline"
                        @click="addCountries(Object.keys(standard))"
                    >
                        {{ t('shop.settings.add_eu') }}
                    </Button>
                </div>
            </FormField>
        </section>

        <section
            v-if="form.countries.length && !form.vat_exempt"
            class="space-y-4 rounded-lg border p-4"
        >
            <div>
                <h2 class="font-medium">{{ t('shop.settings.abroad') }}</h2>
                <p class="text-sm text-muted-foreground">
                    {{ t('shop.settings.abroad_help') }}
                </p>
            </div>
            <div
                v-for="key in ['vat_companies', 'vat_destination'] as const"
                :key="key"
            >
                <Label class="flex items-center gap-2 font-normal">
                    <Checkbox v-model="form[key]" />
                    {{ t(`shop.settings.${key}`) }}
                </Label>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t(`shop.settings.${key}_help`) }}
                </p>
            </div>
            <div
                v-if="form.vat_destination && abroadInEu.length"
                class="space-y-2"
            >
                <h3 class="text-sm font-medium">
                    {{ t('shop.settings.rates_abroad') }}
                </h3>
                <p class="text-sm text-muted-foreground">
                    {{ t('shop.settings.rates_abroad_help') }}
                </p>
                <div class="overflow-x-auto rounded-md border">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b text-left">
                                <th class="p-2 font-medium">
                                    {{ t('shop.settings.country_column') }}
                                </th>
                                <th
                                    v-for="rate in values.rates"
                                    :key="rate.key ?? ''"
                                    class="p-2 font-medium"
                                >
                                    {{ rate.name }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="code in abroadInEu"
                                :key="code"
                                class="border-b last:border-0"
                            >
                                <td class="p-2">{{ names[code] }}</td>
                                <td
                                    v-for="rate in values.rates"
                                    :key="rate.key ?? ''"
                                    class="p-1.5"
                                >
                                    <Input
                                        v-model="
                                            form.vat_abroad[code][
                                                rate.key ?? ''
                                            ]
                                        "
                                        type="number"
                                        min="0"
                                        max="100"
                                        step="0.01"
                                        class="w-24"
                                        :placeholder="String(standard[code])"
                                        :aria-label="`${names[code]}: ${rate.name}`"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <InputError
                    :message="
                        Object.entries(errors).find(([key]) =>
                            key.startsWith('vat_abroad'),
                        )?.[1]
                    "
                />
            </div>
        </section>

        <FormField
            :label="t('shop.settings.low_stock')"
            :help="t('shop.settings.low_stock_help')"
            :error="errors.low_stock"
            v-slot="{ field }"
        >
            <Input
                v-bind="field"
                v-model="form.low_stock"
                type="number"
                min="0"
                required
                class="max-w-40"
            />
        </FormField>
        <section class="space-y-3">
            <div>
                <h2 class="font-medium">{{ t('shop.settings.downloads') }}</h2>
                <p class="text-sm text-muted-foreground">
                    {{ t('shop.settings.downloads_help') }}
                </p>
            </div>
            <div class="grid max-w-md grid-cols-2 gap-4">
                <FormField
                    :label="t('shop.settings.download_days')"
                    :error="errors.download_days"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="form.download_days"
                        type="number"
                        min="1"
                        required
                    />
                </FormField>
                <FormField
                    :label="t('shop.settings.download_count')"
                    :error="errors.download_count"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="form.download_count"
                        type="number"
                        min="1"
                        required
                    />
                </FormField>
            </div>
        </section>
        <section class="space-y-1">
            <Label class="flex items-center gap-2 font-normal">
                <Checkbox v-model="form.reminders" />
                {{ t('shop.settings.reminders') }}
            </Label>
            <p class="text-sm text-muted-foreground">
                {{ t('shop.settings.reminders_help') }}
            </p>
        </section>
        <Button type="submit" :disabled="form.processing">
            {{ t('common.save') }}
        </Button>
    </form>
</template>
