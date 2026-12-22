<script setup lang="ts">
import { computed } from 'vue';
import { useStyleEditor } from '@/composables/useStyleEditor';
import { t } from '@/lib/i18n';

/**
 * The 3×3 alignment box of Figma's auto layout: a click sets
 * justify-content (along the direction) and align-items (across it) at once.
 */
const editor = useStyleEditor();
const POSITIONS = ['flex-start', 'center', 'flex-end'];

const effective = (name: string): string =>
    editor.current(name) || editor.inherited(name) || '';

const column = computed(() => effective('flex-direction').startsWith('column'));
const justify = computed(() => effective('justify-content') || 'flex-start');
const align = computed(() => effective('align-items') || 'stretch');

/** x: left → right, y: top → bottom on screen. */
function values(x: number, y: number): { justify: string; align: string } {
    return column.value
        ? { justify: POSITIONS[y], align: POSITIONS[x] }
        : { justify: POSITIONS[x], align: POSITIONS[y] };
}

function active(x: number, y: number): boolean {
    const wanted = values(x, y);
    const alignNow = align.value === 'stretch' ? 'flex-start' : align.value;

    return (
        [wanted.justify, wanted.justify.replace('flex-', '')].includes(
            justify.value,
        ) &&
        [wanted.align, wanted.align.replace('flex-', '')].includes(alignNow)
    );
}

function choose(x: number, y: number): void {
    const wanted = values(x, y);
    editor.set('justify-content', wanted.justify);
    editor.set('align-items', wanted.align);
}
</script>

<template>
    <div
        role="group"
        :aria-label="t('builder.alignment')"
        class="grid h-[5.5rem] grid-cols-3 grid-rows-3 gap-0.5 rounded-md bg-muted/70 p-1"
    >
        <template v-for="y in [0, 1, 2]" :key="y">
            <button
                v-for="x in [0, 1, 2]"
                :key="`${x}-${y}`"
                type="button"
                class="group flex items-center justify-center rounded hover:bg-background"
                :aria-pressed="active(x, y)"
                :title="`${values(x, y).justify} · ${values(x, y).align}`"
                @click="choose(x, y)"
            >
                <span
                    class="block rounded-full bg-muted-foreground/40 group-hover:bg-muted-foreground group-aria-pressed:bg-primary"
                    :class="
                        active(x, y)
                            ? column
                                ? 'h-1.5 w-4'
                                : 'h-4 w-1.5'
                            : 'size-1'
                    "
                />
                <span class="sr-only"
                    >{{ values(x, y).justify }}, {{ values(x, y).align }}</span
                >
            </button>
        </template>
    </div>
</template>
