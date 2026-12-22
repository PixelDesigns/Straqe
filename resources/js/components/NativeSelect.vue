<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';

defineOptions({ inheritAttrs: false });

// The browser's own select: long lists get type-ahead search and the native
// picker on phones for free.
defineProps<{ options: { value: string | number; label: string }[] }>();

const model = defineModel<string | number>();
</script>

<template>
    <!-- The width belongs to the whole, or the arrow stays outside. -->
    <div class="relative" :class="$attrs.class as string">
        <select
            v-model="model"
            v-bind="{ ...$attrs, class: undefined }"
            class="h-9 w-full appearance-none rounded-md border border-input bg-background px-3 pr-9 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50 aria-invalid:border-destructive"
        >
            <option
                v-for="option in options"
                :key="option.value"
                :value="option.value"
            >
                {{ option.label }}
            </option>
        </select>
        <ChevronDown
            class="pointer-events-none absolute top-2.5 right-3 size-4 text-muted-foreground"
        />
    </div>
</template>
