<script setup lang="ts">
import { ArrowUp, Plus, X } from '@lucide/vue';
import { computed } from 'vue';
import {
    DIRECTIONS,
    joinColor,
    MAX_STOPS,
    parseGradient,
    SHAPES,
    splitColor,
    writeGradient,
} from '@/builder/gradient';
import type { Gradient, GradientStop } from '@/builder/gradient';
import { variableName } from '@/builder/variables';
import { useStyleEditor } from '@/composables/useStyleEditor';
import { t } from '@/lib/i18n';
import VariablePicker from './VariablePicker.vue';

/** A gradient: straight or round, which way it runs, and its colors with how solid each is. */
const value = defineModel<string>({ required: true });
const editor = useStyleEditor();

const gradient = computed(() => parseGradient(value.value));
const choices = computed(() => {
    const property = editor.property('background-color');

    return property ? editor.variables(property) : [];
});
/** The admin page does not know the design's variables: the preview gets their values. */
const preview = computed(() =>
    value.value.replace(
        /var\(--([a-z0-9-]+)\)/g,
        (all, name: string) =>
            choices.value
                .flatMap((group) => group.items)
                .find((item) => item.name === name)?.shown ?? all,
    ),
);

function change(patch: Partial<Gradient>): void {
    if (gradient.value) {
        value.value = writeGradient({ ...gradient.value, ...patch });
    }
}

function setStop(index: number, patch: Partial<GradientStop>): void {
    change({
        stops: (gradient.value?.stops ?? []).map((stop, at) =>
            at === index ? { ...stop, ...patch } : stop,
        ),
    });
}

const removeStop = (index: number): void =>
    change({
        stops: (gradient.value?.stops ?? []).filter((_, at) => at !== index),
    });

const addStop = (): void =>
    change({
        stops: [
            ...(gradient.value?.stops ?? []),
            { color: '#ffffff', at: null },
        ],
    });

const shownHex = (color: string): string =>
    splitColor(
        choices.value
            .flatMap((group) => group.items)
            .find((item) => item.value === color)?.shown ?? color,
    )?.hex ?? '#000000';

/** Typed by hand: a color keeps how solid it was only if it is chosen with the swatch. */
const number = (event: Event): number | null => {
    const typed = (event.target as HTMLInputElement).value.trim();

    return typed === '' || Number.isNaN(Number(typed))
        ? null
        : Math.max(0, Math.min(100, Math.round(Number(typed))));
};

const small =
    'h-8 min-w-0 rounded-md border border-input bg-muted/70 px-1.5 text-[13px] outline-none focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring';
</script>

<template>
    <div class="grid min-w-0 gap-2">
        <div
            class="h-8 rounded-md border border-input bg-[repeating-conic-gradient(#ccc_0_25%,#fff_0_50%)] bg-size-[12px_12px]"
            aria-hidden="true"
        >
            <div class="h-full rounded-md" :style="{ background: preview }" />
        </div>
        <template v-if="gradient">
            <div
                role="group"
                :aria-label="t('builder.gradient.kind')"
                class="grid grid-cols-2 gap-1"
            >
                <button
                    v-for="kind in ['linear', 'radial'] as const"
                    :key="kind"
                    type="button"
                    :aria-pressed="gradient.kind === kind"
                    class="h-8 rounded-md border border-input bg-muted/70 text-xs outline-none hover:border-ring focus-visible:ring-2 focus-visible:ring-ring aria-pressed:border-primary aria-pressed:bg-primary/10 aria-pressed:text-primary"
                    @click="change({ kind })"
                >
                    {{ t(`builder.gradient.kinds.${kind}`) }}
                </button>
            </div>
            <div
                v-if="gradient.kind === 'linear'"
                role="group"
                :aria-label="t('builder.gradient.direction')"
                class="flex items-center gap-0.5"
            >
                <button
                    v-for="angle in DIRECTIONS"
                    :key="angle"
                    type="button"
                    :aria-pressed="gradient.angle === angle"
                    :aria-label="t('builder.gradient.angle', { angle })"
                    :title="t('builder.gradient.angle', { angle })"
                    class="flex h-8 min-w-0 flex-1 items-center justify-center rounded-md text-muted-foreground outline-none hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring aria-pressed:bg-primary/10 aria-pressed:text-primary"
                    @click="change({ angle })"
                >
                    <ArrowUp
                        class="size-4"
                        :style="{ transform: `rotate(${angle}deg)` }"
                    />
                </button>
                <input
                    type="number"
                    min="-360"
                    max="360"
                    :class="[small, 'ml-1 w-14']"
                    :aria-label="t('builder.gradient.degrees')"
                    :title="t('builder.gradient.degrees')"
                    :value="gradient.angle"
                    @change="
                        change({
                            angle:
                                Number(
                                    ($event.target as HTMLInputElement).value,
                                ) || 0,
                        })
                    "
                />
            </div>
            <select
                v-else
                :class="[small, 'cursor-pointer']"
                :aria-label="t('builder.gradient.shape')"
                :value="gradient.shape"
                @change="
                    change({
                        shape: ($event.target as HTMLSelectElement).value,
                    })
                "
            >
                <option
                    v-if="!SHAPES.includes(gradient.shape)"
                    :value="gradient.shape"
                >
                    {{ gradient.shape }}
                </option>
                <option
                    v-for="(shape, index) in SHAPES"
                    :key="shape"
                    :value="shape"
                >
                    {{
                        [
                            t('builder.gradient.shapes.center'),
                            t('builder.gradient.shapes.top_left'),
                            t('builder.gradient.shapes.top_right'),
                            t('builder.gradient.shapes.bottom_left'),
                            t('builder.gradient.shapes.bottom_right'),
                        ][index]
                    }}
                </option>
            </select>
            <div
                class="grid grid-cols-[1.75rem_minmax(0,1fr)_3.25rem_3.25rem_1.5rem_1.5rem] items-center gap-1 text-[11px] text-muted-foreground"
            >
                <span class="col-span-2">{{
                    t('builder.gradient.color')
                }}</span>
                <span>{{ t('builder.gradient.opacity') }}</span>
                <span>{{ t('builder.gradient.place') }}</span>
                <span class="col-span-2" />
                <template v-for="(stop, index) in gradient.stops" :key="index">
                    <input
                        type="color"
                        class="size-7 cursor-pointer rounded border border-input bg-transparent p-0.5"
                        :aria-label="
                            t('builder.gradient.pick', { number: index + 1 })
                        "
                        :value="shownHex(stop.color)"
                        @input="
                            setStop(index, {
                                color: joinColor(
                                    ($event.target as HTMLInputElement).value,
                                    splitColor(stop.color)?.alpha ?? 100,
                                ),
                            })
                        "
                    />
                    <span
                        v-if="variableName(stop.color)"
                        class="truncate text-[13px] font-medium text-primary"
                        :title="stop.color"
                        >{{ variableName(stop.color) }}</span
                    >
                    <input
                        v-else
                        :class="[small, 'text-foreground']"
                        :aria-label="
                            t('builder.gradient.value', { number: index + 1 })
                        "
                        :value="splitColor(stop.color)?.hex ?? stop.color"
                        spellcheck="false"
                        @change="
                            setStop(index, {
                                color:
                                    ($event.target as HTMLInputElement).value
                                        .trim()
                                        .replaceAll(/\s+/g, '') || '#000000',
                            })
                        "
                    />
                    <input
                        type="number"
                        min="0"
                        max="100"
                        :class="[small, 'text-foreground disabled:opacity-40']"
                        :disabled="splitColor(stop.color) === null"
                        :aria-label="
                            t('builder.gradient.opacity_of', {
                                number: index + 1,
                            })
                        "
                        :value="splitColor(stop.color)?.alpha ?? 100"
                        @change="
                            setStop(index, {
                                color: joinColor(
                                    splitColor(stop.color)?.hex ?? stop.color,
                                    number($event) ?? 100,
                                ),
                            })
                        "
                    />
                    <input
                        type="number"
                        min="0"
                        max="100"
                        :class="[small, 'text-foreground']"
                        :aria-label="
                            t('builder.gradient.place_of', {
                                number: index + 1,
                            })
                        "
                        :value="stop.at ?? ''"
                        @change="setStop(index, { at: number($event) })"
                    />
                    <VariablePicker
                        class="mr-0"
                        :choices="choices"
                        :current="stop.color"
                        :label="
                            t('builder.gradient.value', { number: index + 1 })
                        "
                        @pick="setStop(index, { color: $event })"
                    />
                    <button
                        type="button"
                        class="flex size-6 items-center justify-center rounded text-muted-foreground outline-none hover:text-destructive focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-30"
                        :disabled="gradient.stops.length <= 2"
                        :aria-label="
                            t('builder.gradient.remove', { number: index + 1 })
                        "
                        @click="removeStop(index)"
                    >
                        <X class="size-3.5" />
                    </button>
                </template>
            </div>
            <button
                v-if="gradient.stops.length < MAX_STOPS"
                type="button"
                class="inline-flex h-7 items-center gap-1 justify-self-start rounded-md px-1.5 text-xs text-muted-foreground outline-none hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
                @click="addStop"
            >
                <Plus class="size-3.5" />
                {{ t('builder.gradient.add') }}
            </button>
        </template>
        <input
            v-else
            v-model.lazy="value"
            :class="small"
            :aria-label="t('builder.gradient.typed')"
            spellcheck="false"
        />
    </div>
</template>
