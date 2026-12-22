<script setup lang="ts">
import { computed } from 'vue';
import type { FieldDefinition, FieldValue } from '@/types/content';

defineProps<{ field: FieldDefinition }>();
const value = defineModel<FieldValue>();

const text = computed({
    get: () => String(value.value ?? ''),
    set: (input: string) => {
        value.value = input === '' ? null : input;
    },
});
</script>

<template>
    <textarea
        v-model="text"
        rows="4"
        :maxlength="field.options.max"
        class="field-sizing-content min-h-24 w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive md:text-sm dark:bg-input/30"
    />
</template>
