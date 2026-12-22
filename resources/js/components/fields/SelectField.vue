<script setup lang="ts">
import { computed } from 'vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import type { FieldDefinition, FieldValue } from '@/types/content';

const props = defineProps<{ field: FieldDefinition }>();
const value = defineModel<FieldValue>();

const options = computed(() =>
    Object.entries(props.field.options.options ?? {}).map(([key, label]) => ({
        value: key,
        label,
    })),
);

const single = computed({
    get: () => String(value.value ?? ''),
    set: (input: string | number) => {
        value.value = input === '' ? null : input;
    },
});

const many = computed(() =>
    Array.isArray(value.value) ? (value.value as string[]) : [],
);

function toggle(key: string, checked: boolean): void {
    value.value = checked
        ? [...many.value, key]
        : many.value.filter((item) => item !== key);
}
</script>

<template>
    <div v-if="field.options.multiple" class="flex flex-wrap gap-x-6 gap-y-3">
        <Label
            v-for="option in options"
            :key="option.value"
            class="flex items-center gap-2 font-normal"
        >
            <Checkbox
                :model-value="many.includes(option.value)"
                @update:model-value="
                    (checked) => toggle(option.value, checked === true)
                "
            />
            {{ option.label }}
        </Label>
    </div>
    <NativeSelect
        v-else
        v-model="single"
        :options="[{ value: '', label: t('common.none') }, ...options]"
    />
</template>
