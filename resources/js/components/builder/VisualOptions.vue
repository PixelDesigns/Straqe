<script setup lang="ts">
import { optionLabel } from '@/builder/labels';
import { mockup } from '@/builder/mockups';

/**
 * The choices of a setting as small drawings, two in a row (a gallery's
 * layouts): what a list of names cannot show. One of them is always chosen.
 */
defineProps<{
    /** The element type and the setting, which pick the drawings. */
    element: string;
    setting: string;
    options: string[];
    modelValue: string;
    labelledby: string;
}>();
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

/** Arrow keys move the choice, like in a group of radio buttons. */
function step(event: KeyboardEvent, options: string[], current: string): void {
    const by = ['ArrowRight', 'ArrowDown'].includes(event.key)
        ? 1
        : ['ArrowLeft', 'ArrowUp'].includes(event.key)
          ? -1
          : 0;

    if (by === 0) {
        return;
    }

    event.preventDefault();
    const next =
        options[
            (options.indexOf(current) + by + options.length) % options.length
        ];
    emit('update:modelValue', next);
    const group = (event.currentTarget as HTMLElement | null)?.parentElement;
    void Promise.resolve().then(() =>
        group
            ?.querySelector<HTMLElement>(`[data-option="${CSS.escape(next)}"]`)
            ?.focus(),
    );
}
</script>

<template>
    <div
        role="radiogroup"
        :aria-labelledby="labelledby"
        class="grid grid-cols-2 gap-2"
    >
        <button
            v-for="option in options"
            :key="option"
            type="button"
            role="radio"
            :data-option="option"
            :aria-checked="option === modelValue"
            :tabindex="option === modelValue ? 0 : -1"
            class="group flex flex-col items-stretch gap-1.5 rounded-lg border border-input bg-muted/40 p-2 text-muted-foreground outline-none hover:border-ring hover:text-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring aria-checked:border-primary aria-checked:bg-primary/10 aria-checked:text-primary"
            @click="emit('update:modelValue', option)"
            @keydown="step($event, options, modelValue)"
        >
            <svg
                viewBox="0 0 48 36"
                class="aspect-[4/3] w-full overflow-hidden rounded"
                fill="currentColor"
                aria-hidden="true"
            >
                <template
                    v-for="(shape, index) in mockup(element, setting, option) ??
                    []"
                    :key="index"
                >
                    <rect
                        v-if="shape.kind === 'box'"
                        :x="shape.x"
                        :y="shape.y"
                        :width="shape.w"
                        :height="shape.h"
                        :rx="shape.r"
                        :fill-opacity="shape.o"
                    />
                    <circle
                        v-else-if="shape.kind === 'dot'"
                        :cx="shape.x"
                        :cy="shape.y"
                        :r="shape.r"
                        :fill-opacity="shape.o"
                    />
                    <path
                        v-else
                        :d="shape.d"
                        :fill="shape.d.endsWith('Z') ? 'currentColor' : 'none'"
                        :fill-opacity="shape.o"
                        :stroke="
                            shape.d.endsWith('Z') ? 'none' : 'currentColor'
                        "
                        :stroke-opacity="shape.o"
                        stroke-width="1.4"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />
                </template>
            </svg>
            <span
                class="line-clamp-2 text-center text-xs leading-tight font-medium text-balance text-foreground group-aria-checked:text-primary"
                >{{ optionLabel(option, setting, element) }}</span
            >
        </button>
    </div>
</template>
