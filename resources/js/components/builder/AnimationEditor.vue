<script setup lang="ts">
import { Play, X } from '@lucide/vue';
import { computed, ref, useId, watch } from 'vue';
import {
    ANIMATION_DELAYS,
    ANIMATION_DURATIONS,
    ANIMATION_EASES,
    ANIMATION_STAGGERS,
    ANIMATION_STRENGTHS,
    MOTION_TYPES,
    SCROLL_TYPES,
    TEXT_TYPES,
    WIDE_TYPES,
    animationKeyframes,
    cleanAnimation,
    isMotionType,
    isScrollType,
    isTextType,
    optionsOf,
} from '@/builder/animation';
import type { Animation } from '@/builder/animation';
import { elementsByType } from '@/builder/definitions';
import { easeOf } from '@/builder/design';
import { mockup } from '@/builder/mockups';
import type { BuilderNode } from '@/builder/types';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { findText, t } from '@/lib/i18n';
import MockupDrawing from './MockupDrawing.vue';
import VisualOptions from './VisualOptions.vue';

/**
 * How an element moves (M12.4, D-145): how it comes in, its text piece by
 * piece, or along with the scrolling or the mouse. Picked from drawings;
 * "Lejátszás" shows on the canvas what can be shown there.
 */
const props = defineProps<{ node: BuilderNode }>();
const animation = computed(() => cleanAnimation(props.node.animation));
const picking = ref(false);
const id = useId();

watch(
    () => props.node.id,
    () => (picking.value = false),
);

const allGroups = [
    {
        key: 'enter',
        types: [
            'fade',
            'slide-up',
            'slide-down',
            'slide-left',
            'slide-right',
            'zoom',
            'blur',
            'clip',
        ],
    },
    { key: 'text', types: [...TEXT_TYPES, 'lit'] },
    {
        key: 'scroll',
        types: [
            ...SCROLL_TYPES,
            ...MOTION_TYPES.filter((type) =>
                ['frame', 'expand', 'window', 'frost', 'color'].includes(type),
            ),
        ],
    },
    { key: 'mouse', types: ['pointer', 'tilt', 'light'] },
];
/** Only what makes sense on the element: a text in pieces, a picture that opens, a box with a background. */
const groups = computed(() => {
    const definition = elementsByType[props.node.type];
    const box = definition?.nestable === true;
    const fits = (type: string): boolean =>
        type === animation.value?.type ||
        (isTextType(type) || type === 'lit'
            ? ['text', 'heading'].includes(definition?.styles ?? '') && !box
            : type === 'window'
              ? props.node.type === 'image'
              : type === 'expand' || type === 'frost' || type === 'color'
                ? box
                : true);

    return allGroups
        .map((group) => ({ ...group, types: group.types.filter(fits) }))
        .filter((group) => group.types.length > 0);
});

/** The choices come from builder/animation.ts, so their keys are only known at run time. */
const text = (path: string): string => findText(`builder.${path}`) ?? path;

/** Played once or again, with a time of its own; the rest follows the visitor. */
const plays = computed(
    () =>
        animation.value !== null &&
        !isScrollType(animation.value.type) &&
        !isMotionType(animation.value.type),
);

function set(patch: Partial<Animation>): void {
    props.node.animation = cleanAnimation({
        ...animation.value,
        ...patch,
    });
}

function pick(type: string): void {
    // Opening takes its time; everything else is fine as it was.
    set({
        type: type as Animation['type'],
        ...(type === 'clip' && animation.value?.type !== 'clip'
            ? { duration: '1500', ease: 'smooth' }
            : {}),
    });
    picking.value = false;
}

const keyframes = computed(() =>
    animation.value ? animationKeyframes(animation.value) : null,
);

function play(): void {
    const current = animation.value;
    const frame = document.querySelector<HTMLIFrameElement>(
        'iframe[data-builder-canvas], iframe',
    );
    const element = frame?.contentDocument?.querySelector(
        `[data-bid="${props.node.id}"]`,
    );

    if (current && element && keyframes.value) {
        element.animate(keyframes.value, {
            duration: plays.value ? Number(current.duration) : 1400,
            delay: plays.value ? Number(current.delay) : 0,
            easing: easeOf(current.ease),
            fill: 'backwards',
        });
    }
}
</script>

<template>
    <fieldset class="space-y-3">
        <legend class="sr-only">
            {{ t('builder.animation.title') }}
        </legend>
        <p class="text-xs text-muted-foreground">
            {{ t('builder.animation.help') }}
        </p>
        <div
            v-if="animation"
            class="flex items-center gap-2.5 rounded-lg border bg-muted/40 p-2"
        >
            <MockupDrawing
                :shapes="mockup('animation', 'type', animation.type) ?? []"
                class="w-14 shrink-0 text-primary"
            />
            <span class="min-w-0 flex-1 text-sm font-medium">{{
                text(`own.animation.type.${animation.type}`)
            }}</span>
            <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                :aria-label="t('builder.animation.remove')"
                @click="delete node.animation"
            >
                <X aria-hidden="true" />
            </Button>
        </div>
        <Button
            type="button"
            variant="outline"
            size="sm"
            :aria-expanded="picking"
            @click="picking = !picking"
        >
            {{
                picking
                    ? t('builder.animation.close')
                    : animation
                      ? t('builder.animation.other')
                      : t('builder.animation.choose')
            }}
        </Button>
        <div v-if="picking" class="space-y-4">
            <div v-for="group in groups" :key="group.key" class="space-y-2">
                <h4
                    :id="`${id}-${group.key}`"
                    class="text-xs font-medium text-muted-foreground"
                >
                    {{ text(`animation.groups.${group.key}`) }}
                </h4>
                <VisualOptions
                    element="animation"
                    setting="type"
                    :options="group.types"
                    :model-value="animation?.type ?? ''"
                    :labelledby="`${id}-${group.key}`"
                    @update:model-value="pick"
                />
            </div>
        </div>

        <template v-if="animation && !picking">
            <p
                v-if="isMotionType(animation.type)"
                class="text-xs text-muted-foreground"
            >
                {{ text(`animation.about.${animation.type}`) }}
            </p>
            <div
                v-for="[key, choices] in optionsOf(animation.type)"
                :key="key"
                class="space-y-1.5"
            >
                <span :id="`${id}-option-${key}`" class="text-xs font-medium">{{
                    text(`animation.options.${key}.name`)
                }}</span>
                <VisualOptions
                    v-if="key === 'shape'"
                    element="animation"
                    setting="shape"
                    :options="[...choices]"
                    :model-value="animation.shape ?? 'up'"
                    :labelledby="`${id}-option-${key}`"
                    @update:model-value="set({ shape: $event })"
                />
                <NativeSelect
                    v-else
                    :model-value="animation[key] ?? choices[0]"
                    :aria-labelledby="`${id}-option-${key}`"
                    :options="
                        choices.map((value) => ({
                            value,
                            label: text(`animation.options.${key}.${value}`),
                        }))
                    "
                    @update:model-value="set({ [key]: String($event) })"
                />
            </div>
            <NativeSelect
                v-if="!plays && animation.type !== 'color'"
                :model-value="animation.strength"
                :aria-label="t('builder.animation.strength')"
                :options="
                    ANIMATION_STRENGTHS.map((value) => ({
                        value,
                        label: t(`builder.animation.strengths.${value}`),
                    }))
                "
                @update:model-value="set({ strength: String($event) })"
            />
            <p
                v-if="isScrollType(animation.type)"
                class="text-xs text-muted-foreground"
            >
                {{ t('builder.animation.scroll_help') }}
            </p>
            <label
                v-if="WIDE_TYPES.includes(animation.type)"
                class="flex items-center gap-2 text-sm"
            >
                <Checkbox
                    :model-value="animation.small === true"
                    @update:model-value="set({ small: $event === true })"
                />
                {{ t('builder.animation.small') }}
            </label>

            <template v-if="plays">
                <div class="grid grid-cols-2 gap-2">
                    <NativeSelect
                        :model-value="animation.duration"
                        :aria-label="t('builder.animation.duration')"
                        :options="
                            ANIMATION_DURATIONS.map((value) => ({
                                value,
                                label: t(
                                    `builder.animation.durations.${value}`,
                                ),
                            }))
                        "
                        @update:model-value="set({ duration: String($event) })"
                    />
                    <NativeSelect
                        :model-value="animation.delay"
                        :aria-label="t('builder.animation.delay')"
                        :options="
                            ANIMATION_DELAYS.map((value) => ({
                                value,
                                label: t(`builder.animation.delays.${value}`),
                            }))
                        "
                        @update:model-value="set({ delay: String($event) })"
                    />
                </div>
                <NativeSelect
                    :model-value="animation.ease ?? ''"
                    :aria-label="t('builder.animation.ease')"
                    :options="[
                        { value: '', label: t('builder.animation.eases.site') },
                        ...ANIMATION_EASES.map((value) => ({
                            value,
                            label: t(`builder.animation.eases.${value}`),
                        })),
                    ]"
                    @update:model-value="
                        set({ ease: String($event) || undefined })
                    "
                />
                <NativeSelect
                    v-if="!isTextType(animation.type)"
                    :model-value="animation.stagger"
                    :aria-label="t('builder.animation.stagger')"
                    :options="
                        ANIMATION_STAGGERS.map((value) => ({
                            value,
                            label: t(`builder.animation.staggers.${value}`),
                        }))
                    "
                    @update:model-value="set({ stagger: String($event) })"
                />
                <label class="flex items-center gap-2 text-sm">
                    <Checkbox
                        :model-value="animation.repeat"
                        @update:model-value="set({ repeat: $event === true })"
                    />
                    {{ t('builder.animation.repeat') }}
                </label>
            </template>
            <Button
                v-if="keyframes"
                type="button"
                size="sm"
                variant="outline"
                @click="play"
            >
                <Play />
                {{ t('builder.animation.play') }}
            </Button>
            <p v-else class="text-xs text-muted-foreground">
                {{ t('builder.animation.page_only') }}
            </p>
        </template>
    </fieldset>
</template>
