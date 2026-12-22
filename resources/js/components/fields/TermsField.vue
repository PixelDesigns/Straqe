<script setup lang="ts">
import { computed } from 'vue';
import TermChecklist from '@/components/content/TermChecklist.vue';
import { useEditorContext } from '@/composables/useEditorContext';
import type { FieldDefinition, FieldValue } from '@/types/content';

const props = defineProps<{ field: FieldDefinition }>();
const value = defineModel<FieldValue>();

const context = useEditorContext();
const taxonomy = computed(() =>
    context.taxonomies.find(({ key }) => key === props.field.options.taxonomy),
);
const ids = computed({
    get: () => (Array.isArray(value.value) ? (value.value as string[]) : []),
    set: (list: string[]) => {
        value.value = list;
    },
});
</script>

<template>
    <TermChecklist
        v-if="taxonomy"
        v-model="ids"
        :taxonomy="taxonomy"
        :multiple="field.options.multiple === true"
    />
</template>
