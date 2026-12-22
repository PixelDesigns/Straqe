<script setup lang="ts">
import { computed } from 'vue';
import FieldList from '@/components/fields/FieldList.vue';
import type { FieldDefinition, FieldValue, FieldValues } from '@/types/content';

defineProps<{
    field: FieldDefinition;
    path: string;
    errors: Record<string, string | undefined>;
}>();
const value = defineModel<FieldValue>();
const values = computed(() => (value.value ?? {}) as FieldValues);
</script>

<template>
    <div class="rounded-md border p-4">
        <FieldList
            :model-value="values"
            :fields="field.fields"
            :path="path"
            :errors="errors"
        />
    </div>
</template>
