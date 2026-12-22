<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import FormField from '@/components/FormField.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

defineOptions({
    layout: { breadcrumbs: [{ title: t('roles.title'), href: urls.roles }] },
});

const props = defineProps<{
    role: {
        id: number;
        name: string;
        capabilities: string[];
        requires_two_factor: boolean;
        two_factor_is_fixed: boolean;
    } | null;
    groups: { label: string; items: { key: string; label: string }[] }[];
}>();

const form = useForm({
    name: props.role?.name ?? '',
    capabilities: [...(props.role?.capabilities ?? [])],
    requires_two_factor: props.role?.requires_two_factor ?? false,
});

function toggle(key: string, checked: boolean): void {
    form.capabilities = checked
        ? [...form.capabilities, key]
        : form.capabilities.filter((item) => item !== key);
}

function submit(): void {
    if (props.role) {
        form.put(urls.role(props.role.id));
    } else {
        form.post(urls.roles);
    }
}
</script>

<template>
    <form class="max-w-2xl space-y-8 px-4 py-6" @submit.prevent="submit">
        <PageHeader :title="t(role ? 'roles.edit' : 'roles.create')" />

        <FormField
            :label="t('common.name')"
            :error="form.errors.name"
            v-slot="{ field }"
        >
            <Input v-bind="field" v-model="form.name" required />
        </FormField>

        <fieldset v-for="group in groups" :key="group.label" class="space-y-3">
            <legend class="mb-3 text-sm font-semibold">
                {{ group.label }}
            </legend>
            <Label
                v-for="item in group.items"
                :key="item.key"
                class="flex items-center gap-3 font-normal"
            >
                <Checkbox
                    :model-value="form.capabilities.includes(item.key)"
                    @update:model-value="
                        (checked) => toggle(item.key, checked === true)
                    "
                />
                {{ item.label }}
            </Label>
        </fieldset>
        <InputError :message="form.errors.capabilities" />

        <div class="space-y-2">
            <Label class="flex items-center gap-3">
                <Checkbox
                    v-model="form.requires_two_factor"
                    :disabled="role?.two_factor_is_fixed"
                />
                {{ t('roles.two_factor') }}
            </Label>
            <p
                v-if="role?.two_factor_is_fixed"
                class="text-sm text-muted-foreground"
            >
                {{ t('roles.two_factor_fixed') }}
            </p>
        </div>

        <div class="flex gap-3">
            <Button type="submit" :disabled="form.processing">
                {{ t('common.save') }}
            </Button>
            <Button variant="outline" as-child>
                <Link :href="urls.roles">{{ t('common.cancel') }}</Link>
            </Button>
        </div>
    </form>
</template>
