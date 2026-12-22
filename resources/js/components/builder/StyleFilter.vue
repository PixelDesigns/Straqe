<script setup lang="ts">
import { SlidersHorizontal } from '@lucide/vue';
import { ref } from 'vue';
import {
    filterAmount,
    filterFunctions,
    GLASS,
    glassColor,
    withFilter,
} from '@/builder/filters';
import type { FilterFunction } from '@/builder/filters';
import { useStyleEditor } from '@/composables/useStyleEditor';
import { findText, t } from '@/lib/i18n';
import StyleInput from './StyleInput.vue';

/** filter or backdrop-filter: the value as text, and sliders for the usual functions. */
const props = defineProps<{ name: string; glass?: boolean }>();
const editor = useStyleEditor();
const open = ref(editor.current(props.name) !== '');

const label = (item: FilterFunction): string =>
    findText(`builder.filters.${item.name}`) ?? item.name;
const amount = (item: FilterFunction): number | null =>
    filterAmount(editor.current(props.name), item.name);

function change(item: FilterFunction, event: Event): void {
    editor.set(
        props.name,
        withFilter(
            editor.current(props.name),
            item.name,
            Number((event.target as HTMLInputElement).value),
        ),
    );
}

/** The own color stays, half transparent: behind a solid one nothing would show. */
function makeGlass(): void {
    editor.set('backdrop-filter', GLASS['backdrop-filter']);

    editor.set(
        'background-color',
        glassColor(editor.current('background-color')),
    );

    open.value = true;
}
</script>

<template>
    <div class="grid min-w-0 gap-2">
        <div class="flex min-w-0 items-center gap-1">
            <StyleInput :name="name" class="flex-1" />
            <button
                type="button"
                class="flex size-8 shrink-0 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground aria-expanded:bg-muted aria-expanded:text-foreground"
                :aria-expanded="open"
                :aria-label="t('builder.filters.sliders')"
                :title="t('builder.filters.sliders')"
                @click="open = !open"
            >
                <SlidersHorizontal class="size-4" />
            </button>
        </div>
        <button
            v-if="glass"
            type="button"
            class="h-8 rounded-md border px-2.5 text-left text-xs hover:bg-muted"
            :title="t('builder.filters.glass_help')"
            @click="makeGlass"
        >
            {{ t('builder.filters.glass') }}
        </button>
        <div v-if="open" class="grid gap-1.5 rounded-md bg-muted/50 p-2">
            <label
                v-for="item in filterFunctions"
                :key="item.name"
                class="grid grid-cols-[5rem_minmax(0,1fr)_2.25rem] items-center gap-2 text-xs text-muted-foreground"
            >
                <span class="truncate" :title="label(item)">{{
                    label(item)
                }}</span>
                <input
                    type="range"
                    min="0"
                    :max="item.max"
                    :value="amount(item) ?? item.neutral"
                    :disabled="amount(item) === null"
                    class="min-w-0 accent-primary"
                    @input="change(item, $event)"
                />
                <span class="text-right tabular-nums">{{
                    amount(item) === null ? '–' : `${amount(item)}${item.unit}`
                }}</span>
            </label>
        </div>
    </div>
</template>
