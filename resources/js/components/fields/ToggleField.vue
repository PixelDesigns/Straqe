<script setup lang="ts">
import { computed } from 'vue';
import { Checkbox } from '@/components/ui/checkbox';
import type { FieldValue } from '@/types/content';

const value = defineModel<FieldValue>();

const checked = computed({
    get: () => value.value === true,
    set: (input: boolean | 'indeterminate') => {
        value.value = input === true;
    },
});
</script>

<template>
    <Checkbox v-model="checked" class="my-2.5" />
</template>
