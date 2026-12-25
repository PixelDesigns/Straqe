<script setup lang="ts">
import { t } from '@/lib/i18n';

/** The colour of a swatch; empty until one is chosen. */
defineProps<{ label: string }>();
const model = defineModel<string | null>({ required: true });
</script>

<template>
    <label
        class="relative size-7 shrink-0 cursor-pointer overflow-hidden rounded-full border"
        :class="model === null && 'border-dashed'"
        :title="t('shop.color')"
    >
        <span
            class="block size-full"
            :style="{ background: model ?? 'transparent' }"
        />
        <input
            type="color"
            class="absolute inset-0 size-full cursor-pointer opacity-0"
            :value="model ?? '#ffffff'"
            :aria-label="`${t('shop.color')}: ${label}`"
            @input="
                (event) => (model = (event.target as HTMLInputElement).value)
            "
        />
    </label>
</template>
