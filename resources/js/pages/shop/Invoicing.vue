<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

type Values = {
    provider: '' | 'szamlazz' | 'billingo';
    electronic: boolean;
    prefix: string;
    block: number | null;
    secrets: Record<'szamlazz_key' | 'billingo_key', string>;
};

const props = defineProps<{
    values: Values;
    /** Only whether a key is saved: it never comes back. */
    hasSecret: Record<'szamlazz_key' | 'billingo_key', boolean>;
    /** Billingo's invoice pads, when its key is saved and it answered. */
    blocks: { id: number; name: string }[] | null;
    blocksProblem: string | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: t('shop.invoicing.title'), href: urls.shopInvoicing },
        ],
    },
});

const form = useForm<Values>(
    JSON.parse(JSON.stringify(props.values)) as Values,
);
const providers = [
    { value: '', label: t('shop.invoicing.none') },
    { value: 'szamlazz', label: t('shop.invoicing.providers.szamlazz') },
    { value: 'billingo', label: t('shop.invoicing.providers.billingo') },
];

function save(): void {
    form.put(urls.shopInvoicing, {
        preserveScroll: true,
        onSuccess: () => {
            form.secrets = { szamlazz_key: '', billingo_key: '' };
        },
    });
}
</script>

<template>
    <form class="max-w-3xl space-y-8 px-4 py-6" @submit.prevent="save">
        <PageHeader
            :title="t('shop.invoicing.title')"
            :description="t('shop.invoicing.description')"
        />

        <section class="space-y-4">
            <FormField
                :label="t('shop.invoicing.provider')"
                :error="form.errors.provider"
                v-slot="{ field }"
            >
                <NativeSelect
                    v-bind="field"
                    v-model="form.provider"
                    :options="providers"
                    class="max-w-sm"
                />
            </FormField>

            <template v-if="form.provider === 'szamlazz'">
                <FormField
                    :label="t('shop.invoicing.szamlazz_key')"
                    :help="t('shop.invoicing.szamlazz_key_help')"
                    :error="form.errors['secrets.szamlazz_key']"
                    v-slot="{ field }"
                >
                    <PasswordInput
                        v-bind="field"
                        v-model="form.secrets.szamlazz_key"
                        maxlength="200"
                        autocomplete="new-password"
                        :placeholder="
                            hasSecret.szamlazz_key
                                ? t('shop.invoicing.saved')
                                : ''
                        "
                    />
                </FormField>
                <FormField
                    :label="t('shop.invoicing.prefix')"
                    :help="t('shop.invoicing.prefix_help')"
                    :error="form.errors.prefix"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="form.prefix"
                        maxlength="20"
                        class="max-w-40"
                    />
                </FormField>
                <p class="text-sm text-muted-foreground">
                    {{ t('shop.invoicing.duplicate') }}
                </p>
            </template>

            <template v-if="form.provider === 'billingo'">
                <FormField
                    :label="t('shop.invoicing.billingo_key')"
                    :help="t('shop.invoicing.billingo_key_help')"
                    :error="form.errors['secrets.billingo_key']"
                    v-slot="{ field }"
                >
                    <PasswordInput
                        v-bind="field"
                        v-model="form.secrets.billingo_key"
                        maxlength="200"
                        autocomplete="new-password"
                        :placeholder="
                            hasSecret.billingo_key
                                ? t('shop.invoicing.saved')
                                : ''
                        "
                    />
                </FormField>
                <FormField
                    :label="t('shop.invoicing.block')"
                    :help="blocks ? undefined : t('shop.invoicing.block_help')"
                    :error="form.errors.block"
                    v-slot="{ field }"
                >
                    <NativeSelect
                        v-if="blocks"
                        v-bind="field"
                        :model-value="
                            form.block === null ? '' : String(form.block)
                        "
                        :options="[
                            {
                                value: '',
                                label: t('shop.invoicing.block_none'),
                            },
                            ...blocks.map((block) => ({
                                value: String(block.id),
                                label: block.name,
                            })),
                        ]"
                        class="max-w-sm"
                        @update:model-value="
                            (value) =>
                                (form.block = value ? Number(value) : null)
                        "
                    />
                    <Input
                        v-else
                        v-bind="field"
                        :model-value="
                            form.block === null ? '' : String(form.block)
                        "
                        inputmode="numeric"
                        class="max-w-40"
                        @update:model-value="
                            (value) =>
                                (form.block = String(value).trim()
                                    ? Number(value)
                                    : null)
                        "
                    />
                </FormField>
                <p v-if="blocksProblem" class="text-sm text-destructive">
                    {{
                        t('shop.invoicing.block_problem', {
                            error: blocksProblem,
                        })
                    }}
                </p>
            </template>

            <div v-if="form.provider" class="space-y-1">
                <Label class="flex items-center gap-2">
                    <Checkbox v-model="form.electronic" />
                    {{ t('shop.invoicing.electronic') }}
                </Label>
                <p class="text-sm text-muted-foreground">
                    {{ t('shop.invoicing.electronic_help') }}
                </p>
            </div>
            <p v-if="form.provider" class="text-sm text-muted-foreground">
                {{ t('shop.invoicing.vat') }}
            </p>
        </section>

        <Button type="submit" :disabled="form.processing">
            {{ t('common.save') }}
        </Button>
    </form>
</template>
