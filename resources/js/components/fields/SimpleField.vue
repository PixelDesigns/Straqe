<script setup lang="ts">
import { computed } from 'vue';
import { Input } from '@/components/ui/input';
import type { FieldDefinition, FieldValue } from '@/types/content';

const props = defineProps<{ field: FieldDefinition }>();
const value = defineModel<FieldValue>();

const types: Record<string, string> = {
    text: 'text',
    email: 'email',
    url: 'url',
    number: 'number',
    date: 'date',
    time: 'time',
    datetime: 'datetime-local',
};

const attributes = computed(() =>
    props.field.type === 'number'
        ? {
              min: props.field.options.min,
              max: props.field.options.max,
              step: props.field.options.step ?? 'any',
          }
        : { maxlength: props.field.options.max },
);

const text = computed({
    get: () => String(value.value ?? ''),
    set: (input: string | number) => {
        value.value = input === '' ? null : input;
    },
});
</script>

<template>
    <Input v-model="text" :type="types[field.type]" v-bind="attributes" />
</template>
