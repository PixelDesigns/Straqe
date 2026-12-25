<script setup lang="ts">
import { ChevronRight, Paintbrush, PaintRoller } from '@lucide/vue';
import { useLocalStorage } from '@vueuse/core';
import { computed } from 'vue';
import { elementLabel } from '@/builder/labels';
import { Button } from '@/components/ui/button';
import { useBuilder } from '@/composables/useBuilder';
import { useBuilderClipboard } from '@/composables/useBuilderClipboard';
import { t } from '@/lib/i18n';
import AdvancedSettings from './AdvancedSettings.vue';
import AnimationEditor from './AnimationEditor.vue';
import StyleSettings from './StyleSettings.vue';

/** The right panel: the style of the selected element, how it moves, its advanced settings below. */
const builder = useBuilder();
const clipboard = useBuilderClipboard(builder);
/** Tag, attributes and the like belong to one element. */
const several = computed(() => builder.selectedIds.value.length > 1);
const advancedOpen = useLocalStorage('cms.builder.advanced-open', false);
const motionOpen = useLocalStorage('cms.builder.motion-open', false);
</script>

<template>
    <div v-if="builder.selected.value" class="flex min-h-0 flex-1 flex-col">
        <div
            class="flex h-10 shrink-0 items-center gap-2 border-b px-3 text-sm font-medium"
        >
            {{ t('builder.style_tab') }}
            <span class="truncate text-xs font-normal text-muted-foreground">
                {{
                    several
                        ? t('builder.selection.count', {
                              count: builder.selectedIds.value.length,
                          })
                        : builder.selected.value.label ||
                          elementLabel(builder.selected.value.type)
                }}
            </span>
            <Button
                variant="ghost"
                size="icon-sm"
                class="ml-auto"
                :title="t('builder.copy_style')"
                :aria-label="t('builder.copy_style')"
                @click="clipboard.copyStyle"
            >
                <Paintbrush />
            </Button>
            <Button
                variant="ghost"
                size="icon-sm"
                class="-ml-1"
                :title="t('builder.paste_style')"
                :aria-label="t('builder.paste_style')"
                @click="clipboard.pasteStyle"
            >
                <PaintRoller />
            </Button>
        </div>
        <div class="relative min-h-0 flex-1 overflow-y-auto">
            <StyleSettings :node="builder.selected.value" />
            <section v-if="!several" class="border-t">
                <button
                    type="button"
                    class="flex w-full items-center gap-1 px-3 py-2.5 text-sm font-medium"
                    :aria-expanded="motionOpen"
                    @click="motionOpen = !motionOpen"
                >
                    <ChevronRight
                        class="size-4 text-muted-foreground transition-transform"
                        :class="{ 'rotate-90': motionOpen }"
                    />
                    {{ t('builder.animation.title') }}
                    <span
                        v-if="builder.selected.value.animation"
                        class="ml-1 size-1.5 rounded-full bg-primary"
                        :title="t('builder.animation.set')"
                    >
                        <span class="sr-only">{{
                            t('builder.animation.set')
                        }}</span>
                    </span>
                </button>
                <AnimationEditor
                    v-if="motionOpen"
                    :key="`m-${builder.selected.value.id}`"
                    class="px-4 pb-4"
                    :node="builder.selected.value"
                />
            </section>
            <section v-if="!several" class="border-t">
                <button
                    type="button"
                    class="flex w-full items-center gap-1 px-3 py-2.5 text-sm font-medium"
                    :aria-expanded="advancedOpen"
                    @click="advancedOpen = !advancedOpen"
                >
                    <ChevronRight
                        class="size-4 text-muted-foreground transition-transform"
                        :class="{ 'rotate-90': advancedOpen }"
                    />
                    {{ t('builder.advanced_tab') }}
                </button>
                <AdvancedSettings
                    v-if="advancedOpen"
                    :key="`a-${builder.selected.value.id}`"
                    :node="builder.selected.value"
                />
            </section>
        </div>
    </div>
    <p v-else class="p-4 text-sm text-muted-foreground">
        {{ t('builder.style_empty') }}
    </p>
</template>
