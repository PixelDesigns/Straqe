<script setup lang="ts">
import { computed } from 'vue';
import { propertyLabel } from '@/builder/labels';
import type { SegmentOption } from '@/builder/styleLayout';
import { useStyleEditor } from '@/composables/useStyleEditor';
import { t } from '@/lib/i18n';

/**
 * A keyword property as a row of icon buttons. A second click on the chosen
 * one clears it. Values without a button stay reachable in the small select.
 */
const props = defineProps<{ name: string; options: SegmentOption[] }>();
const editor = useStyleEditor();

const label = computed(() => propertyLabel(props.name));
const value = computed(() => editor.current(props.name));
const inherited = computed(() => editor.inherited(props.name));
const rest = computed(() =>
    (editor.property(props.name)?.values ?? []).filter(
        (item) => !props.options.some((option) => option.value === item),
    ),
);

function choose(option: string): void {
    editor.set(props.name, value.value === option ? '' : option);
}
</script>

<template>
    <div
        role="group"
        :aria-label="label"
        :title="`${label} (${name})`"
        class="flex h-8 min-w-0 items-center gap-0.5 rounded-md bg-muted/70 p-0.5"
    >
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            class="flex h-7 min-w-0 flex-1 items-center justify-center rounded text-muted-foreground hover:text-foreground aria-pressed:bg-background aria-pressed:text-foreground aria-pressed:shadow-sm"
            :class="{
                'ring-1 ring-border ring-inset':
                    value === '' && inherited === option.value,
            }"
            :aria-pressed="value === option.value"
            :title="option.value"
            @click="choose(option.value)"
        >
            <component
                :is="option.icon"
                v-if="option.icon"
                class="size-4"
                aria-hidden="true"
            />
            <span v-else class="text-xs">{{ option.text }}</span>
            <span class="sr-only">{{ option.value }}</span>
        </button>
        <select
            v-if="rest.length"
            :value="rest.includes(value) ? value : ''"
            :aria-label="t('builder.more_values', { name: label })"
            :title="t('builder.more_values', { name: label })"
            class="h-7 w-7 shrink-0 cursor-pointer appearance-none rounded bg-transparent text-center text-xs text-muted-foreground outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring aria-[current=true]:bg-background aria-[current=true]:text-foreground"
            :aria-current="rest.includes(value) || undefined"
            @change="
                editor.set(name, ($event.target as HTMLSelectElement).value)
            "
        >
            <option value="">…</option>
            <option v-for="item in rest" :key="item" :value="item">
                {{ item }}
            </option>
        </select>
    </div>
</template>
