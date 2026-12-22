<script setup lang="ts">
import { Plus, X } from '@lucide/vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t, type TranslationKey } from '@/lib/i18n';

/** What the customer gives for a product made to order: a text or a file. */
export type ShopField = {
    id: string;
    type: string;
    required: boolean;
    label: string;
};

const props = defineProps<{
    types: string[];
    errors: Record<string, string | undefined>;
}>();
const fields = defineModel<ShopField[]>({ required: true });

const newId = (): string =>
    Math.random().toString(36).slice(2, 8).padEnd(6, '0');

function add(): void {
    fields.value.push({ id: newId(), type: 'text', required: true, label: '' });
}
</script>

<template>
    <div class="space-y-3 rounded-md border p-3">
        <div>
            <p class="text-sm font-medium">
                {{ t('shop.fields_panel.title') }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{ t('shop.fields_panel.help') }}
            </p>
        </div>
        <div
            v-for="(field, index) in fields"
            :key="field.id"
            class="flex flex-wrap items-center gap-2"
        >
            <Input
                v-model="field.label"
                class="h-8 min-w-48 flex-1"
                maxlength="100"
                :aria-label="t('shop.fields_panel.label')"
                :placeholder="t('shop.fields_panel.label_placeholder')"
                :aria-invalid="!!errors[`fields.${index}.label`]"
            />
            <NativeSelect
                v-model="field.type"
                class="w-56"
                :aria-label="t('shop.fields_panel.type')"
                :options="
                    props.types.map((type) => ({
                        value: type,
                        label: t(
                            `shop.fields_panel.types.${type}` as TranslationKey,
                        ),
                    }))
                "
            />
            <Label class="flex items-center gap-2 font-normal">
                <Checkbox v-model="field.required" />
                {{ t('shop.fields_panel.required') }}
            </Label>
            <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                :aria-label="`${t('common.remove')}: ${field.label}`"
                @click="fields.splice(index, 1)"
                ><X
            /></Button>
            <p
                v-if="errors[`fields.${index}.label`]"
                class="w-full text-sm text-destructive"
            >
                {{ errors[`fields.${index}.label`] }}
            </p>
        </div>
        <Button
            v-if="fields.length < 10"
            type="button"
            variant="outline"
            size="sm"
            @click="add"
        >
            <Plus />{{ t('shop.fields_panel.add') }}
        </Button>
    </div>
</template>
