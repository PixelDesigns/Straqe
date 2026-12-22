<script setup lang="ts">
import { Play } from '@lucide/vue';
import { computed } from 'vue';
import {
    ANIMATION_DELAYS,
    ANIMATION_DURATIONS,
    ANIMATION_STAGGERS,
    ANIMATION_STRENGTHS,
    ANIMATION_TYPES,
    animationKeyframes,
    cleanAnimation,
    isScrollType,
} from '@/builder/animation';
import type { Animation } from '@/builder/animation';
import type { BuilderNode } from '@/builder/types';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { t } from '@/lib/i18n';

/** How an element comes in on scrolling (M12.4); "Lejátszás" shows it on the canvas. */
const props = defineProps<{ node: BuilderNode }>();
const animation = computed(() => cleanAnimation(props.node.animation));

function set(patch: Partial<Animation> | null): void {
    if (patch === null) {
        delete props.node.animation;

        return;
    }

    props.node.animation = {
        ...(animation.value ?? {
            type: 'fade',
            duration: '600',
            delay: '0',
            repeat: false,
            stagger: '0',
            strength: '2',
        }),
        ...patch,
    };
}

function play(): void {
    const current = animation.value;
    const frame = document.querySelector<HTMLIFrameElement>(
        'iframe[data-builder-canvas], iframe',
    );
    const element = frame?.contentDocument?.querySelector(
        `[data-bid="${props.node.id}"]`,
    );

    if (current && element) {
        element.animate(animationKeyframes(current.type), {
            duration: Number(current.duration),
            delay: Number(current.delay),
            easing: 'cubic-bezier(.2,.6,.2,1)',
            fill: 'backwards',
        });
    }
}
</script>

<template>
    <fieldset class="space-y-3">
        <legend class="text-sm font-medium">
            {{ t('builder.animation.title') }}
        </legend>
        <p class="text-xs text-muted-foreground">
            {{ t('builder.animation.help') }}
        </p>
        <NativeSelect
            :model-value="animation?.type ?? ''"
            :aria-label="t('builder.animation.type')"
            :options="[
                { value: '', label: t('builder.animation.none') },
                ...ANIMATION_TYPES.map((type) => ({
                    value: type,
                    label: t(`builder.animation.types.${type}`),
                })),
            ]"
            @update:model-value="
                set($event ? { type: $event as Animation['type'] } : null)
            "
        />
        <template v-if="animation && isScrollType(animation.type)">
            <NativeSelect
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
            <p class="text-xs text-muted-foreground">
                {{ t('builder.animation.scroll_help') }}
            </p>
        </template>
        <template v-else-if="animation">
            <div class="grid grid-cols-2 gap-2">
                <NativeSelect
                    :model-value="animation.duration"
                    :aria-label="t('builder.animation.duration')"
                    :options="
                        ANIMATION_DURATIONS.map((value) => ({
                            value,
                            label: t(`builder.animation.durations.${value}`),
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
                v-if="animation.type !== 'lines'"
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
            <Button type="button" size="sm" variant="outline" @click="play">
                <Play />
                {{ t('builder.animation.play') }}
            </Button>
        </template>
    </fieldset>
</template>
