<script setup lang="ts">
import { states } from '@/builder/definitions';
import { shortStateLabel, stateLabel } from '@/builder/labels';
import { stateDrawings } from '@/builder/mockups';
import { t } from '@/lib/i18n';
import MockupDrawing from './MockupDrawing.vue';

/**
 * The states a style can be set for (plain, under the mouse, focused …) as
 * small drawings; a dot marks the ones that hold a value.
 */
const props = defineProps<{
    modelValue: string;
    labelledby?: string;
    label?: string;
    /** The style map edited now, for the dots. */
    styleMap?: Record<string, Record<string, string>>;
    breakpoint?: string;
}>();
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
const options = ['', ...states];

function isSet(state: string): boolean {
    const key =
        !props.breakpoint || props.breakpoint === 'desktop'
            ? state || 'base'
            : `@${props.breakpoint}${state}`;

    return Object.keys(props.styleMap?.[key] ?? {}).length > 0;
}

/** Arrow keys move the choice, like in a group of radio buttons. */
function step(event: KeyboardEvent): void {
    const by = ['ArrowRight', 'ArrowDown'].includes(event.key)
        ? 1
        : ['ArrowLeft', 'ArrowUp'].includes(event.key)
          ? -1
          : 0;

    if (by === 0) {
        return;
    }

    event.preventDefault();
    const at =
        (options.indexOf(props.modelValue) + by + options.length) %
        options.length;
    const group = (event.currentTarget as HTMLElement).parentElement;
    emit('update:modelValue', options[at]);
    (group?.children[at] as HTMLElement | undefined)?.focus();
}
</script>

<template>
    <div class="@container">
        <div
            role="radiogroup"
            :aria-labelledby="labelledby"
            :aria-label="label"
            class="grid grid-cols-3 gap-1.5 @md:max-w-2xl @md:grid-cols-6"
        >
            <button
                v-for="option in options"
                :key="option"
                type="button"
                role="radio"
                :aria-checked="option === modelValue"
                :aria-label="
                    isSet(option)
                        ? t('builder.state_has_values', {
                              name: stateLabel(option),
                          })
                        : stateLabel(option)
                "
                :title="stateLabel(option)"
                :tabindex="option === modelValue ? 0 : -1"
                class="group relative flex flex-col items-center gap-1 rounded-lg border border-input bg-muted/40 px-1 py-1.5 text-muted-foreground outline-none hover:border-ring hover:text-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring aria-checked:border-primary aria-checked:bg-primary/10 aria-checked:text-primary"
                @click="emit('update:modelValue', option)"
                @keydown="step"
            >
                <MockupDrawing
                    :shapes="stateDrawings[option] ?? []"
                    class="w-12"
                />
                <span
                    class="text-center text-[11px] leading-tight font-medium text-foreground group-aria-checked:text-primary"
                    >{{ shortStateLabel(option) }}</span
                >
                <span
                    v-if="isSet(option)"
                    class="absolute top-1.5 right-1.5 size-1.5 rounded-full bg-primary"
                />
            </button>
        </div>
    </div>
</template>
