<script setup lang="ts">
import { Play } from '@lucide/vue';
import { computed, useId, useTemplateRef } from 'vue';
import { MOTION_CHOICES, easeOf, motionOf } from '@/builder/design';
import type { DesignMotion } from '@/builder/design';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { findText, t } from '@/lib/i18n';

/** The movements of the whole site (D-145): their character, and how one page gives way to the next. */
const motion = defineModel<DesignMotion>({ required: true });
const id = useId();
const card = useTemplateRef<HTMLElement>('card');
const keys = ['ease', 'speed', 'distance', 'transition', 'fog'] as const;

function set(key: (typeof keys)[number], value: string): void {
    const next = { ...motion.value };

    if (value === '') {
        delete next[key];
    } else {
        next[key] = value;
    }

    motion.value = next;
}

const look = computed(() => motionOf(motion.value));

function play(): void {
    card.value?.animate(
        [
            {
                opacity: 0,
                transform: `translateY(${look.value.distance ?? '2rem'})`,
            },
            { opacity: 1, transform: 'none' },
        ],
        {
            duration: 600 * Number(look.value.speed ?? 1),
            easing: easeOf(motion.value.ease),
        },
    );
}
</script>

<template>
    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_16rem]">
        <div class="grid gap-4">
            <div v-for="key in keys" :key="key" class="grid gap-1.5">
                <label :for="`${id}-${key}`" class="text-sm font-medium">{{
                    t(`design.motion.${key}.name`)
                }}</label>
                <NativeSelect
                    :id="`${id}-${key}`"
                    :model-value="motion[key] ?? ''"
                    :aria-describedby="`${id}-${key}-help`"
                    :options="
                        ['', ...MOTION_CHOICES[key]].map((value) => ({
                            value,
                            label:
                                findText(
                                    `design.motion.${key}.${value || 'default'}`,
                                ) ?? value,
                        }))
                    "
                    @update:model-value="set(key, String($event))"
                />
                <p
                    :id="`${id}-${key}-help`"
                    class="text-sm text-muted-foreground"
                >
                    {{ t(`design.motion.${key}.help`) }}
                </p>
            </div>
        </div>
        <div class="space-y-3">
            <div class="overflow-hidden rounded-lg border bg-muted/40 p-6">
                <div
                    ref="card"
                    class="space-y-2 rounded-md border bg-card p-4"
                    aria-hidden="true"
                >
                    <div class="h-16 rounded bg-primary/20" />
                    <div class="h-2.5 w-3/4 rounded bg-foreground/30" />
                    <div class="h-2.5 w-1/2 rounded bg-foreground/15" />
                </div>
            </div>
            <Button type="button" variant="outline" size="sm" @click="play">
                <Play aria-hidden="true" />
                {{ t('design.motion.play') }}
            </Button>
        </div>
    </div>
</template>
