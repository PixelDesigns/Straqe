<script setup lang="ts">
import { X } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import type { FieldValue } from '@/types/content';

defineOptions({ inheritAttrs: false });

const value = defineModel<FieldValue>();

const text = computed({
    get: () => String(value.value ?? ''),
    set: (input: string | number) => {
        value.value = input === '' ? null : input;
    },
});

// The browser's picker only understands #rrggbb.
const picker = computed(() =>
    /^#[0-9a-f]{6}/i.test(text.value) ? text.value.slice(0, 7) : '#000000',
);
</script>

<template>
    <div class="flex items-center gap-2">
        <input
            type="color"
            :value="picker"
            :aria-labelledby="String($attrs['aria-labelledby'])"
            class="size-9 shrink-0 cursor-pointer rounded-md border border-input bg-transparent p-1"
            @input="text = ($event.target as HTMLInputElement).value"
        />
        <Input
            v-model="text"
            v-bind="$attrs"
            placeholder="#1a2b3c"
            maxlength="9"
            spellcheck="false"
            class="max-w-32 font-mono"
        />
        <Button
            v-if="text"
            type="button"
            variant="ghost"
            size="icon"
            :aria-label="t('fields.color_clear')"
            @click="value = null"
        >
            <X />
        </Button>
    </div>
</template>
