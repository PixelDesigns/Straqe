<script setup lang="ts">
import { computed } from 'vue';
import { clipShapes, overlays } from '@/builder/filters';
import { propertyLabel } from '@/builder/labels';
import { useStyleEditor } from '@/composables/useStyleEditor';
import { findText, t } from '@/lib/i18n';
import StyleInput from './StyleInput.vue';

/** A value from a list of ready ones (shapes to cut to, overlays), and the value itself to fine-tune. */
const props = defineProps<{ name: string; presets?: 'clips' | 'overlays' }>();
const group = computed(() => props.presets ?? 'clips');
const list = computed(() =>
    group.value === 'overlays' ? overlays : clipShapes,
);
const editor = useStyleEditor();

const value = computed(() => editor.current(props.name));
const chosen = computed(() =>
    value.value === ''
        ? ''
        : (Object.keys(list.value).find(
              (key) => list.value[key] === value.value,
          ) ?? 'custom'),
);

function choose(key: string): void {
    if (key !== 'custom') {
        editor.set(props.name, list.value[key] ?? '');
    }
}
</script>

<template>
    <div class="grid min-w-0 gap-1.5">
        <select
            :value="chosen"
            :aria-label="propertyLabel(name)"
            class="h-8 min-w-0 cursor-pointer rounded-md border border-transparent bg-muted/70 px-2.5 text-[13px] outline-none hover:border-input focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/40"
            @change="choose(($event.target as HTMLSelectElement).value)"
        >
            <option value="">{{ t('builder.clips.none') }}</option>
            <option v-for="(shape, key) in list" :key="key" :value="key">
                {{ findText(`builder.${group}.${key}`) ?? key }}
            </option>
            <option v-if="chosen === 'custom'" value="custom">
                {{ t('builder.clips.custom') }}
            </option>
        </select>
        <StyleInput v-if="value !== ''" :name="name" />
    </div>
</template>
