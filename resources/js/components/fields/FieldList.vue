<script setup lang="ts">
import FieldInput from '@/components/fields/FieldInput.vue';
import type { FieldDefinition, FieldValues } from '@/types/content';

/** Draws fields in a grid. Works on the reactive values of the form. */
defineProps<{
    fields: FieldDefinition[];
    /** Where the values are in the form, for finding their errors. */
    path: string;
    errors: Record<string, string | undefined>;
}>();

const values = defineModel<FieldValues>({ required: true });

const widths = {
    full: 'sm:col-span-6',
    half: 'sm:col-span-3',
    third: 'sm:col-span-2',
};
</script>

<template>
    <div class="grid grid-cols-1 gap-6 sm:grid-cols-6">
        <FieldInput
            v-for="field in fields"
            :key="field.key"
            v-model="values[field.key]"
            :field="field"
            :path="`${path}.${field.key}`"
            :errors="errors"
            :class="widths[field.width]"
        />
    </div>
</template>
