<script setup lang="ts">
import { computed, useId } from 'vue';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';

const props = defineProps<{
    label: string;
    error?: string;
    help?: string;
}>();

const id = useId();
const describedBy = computed(
    () =>
        [props.help && `${id}-help`, props.error && `${id}-error`]
            .filter(Boolean)
            .join(' ') || undefined,
);
</script>

<template>
    <div class="grid gap-2">
        <Label :for="id">{{ label }}</Label>
        <slot
            :field="{
                id,
                'aria-describedby': describedBy,
                'aria-invalid': error ? true : undefined,
            }"
        />
        <p
            v-if="help"
            :id="`${id}-help`"
            class="text-sm break-words text-muted-foreground"
        >
            {{ help }}
        </p>
        <InputError v-if="error" :id="`${id}-error`" :message="error" />
    </div>
</template>
