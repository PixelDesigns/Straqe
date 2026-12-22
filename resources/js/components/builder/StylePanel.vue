<script setup lang="ts">
import { ChevronRight } from '@lucide/vue';
import { useLocalStorage } from '@vueuse/core';
import { elementLabel } from '@/builder/labels';
import { useBuilder } from '@/composables/useBuilder';
import { t } from '@/lib/i18n';
import AdvancedSettings from './AdvancedSettings.vue';
import StyleSettings from './StyleSettings.vue';

/** The right panel: the style of the selected element, its advanced settings below. */
const builder = useBuilder();
const advancedOpen = useLocalStorage('cms.builder.advanced-open', false);
</script>

<template>
    <div v-if="builder.selected.value" class="flex min-h-0 flex-1 flex-col">
        <div
            class="flex h-10 shrink-0 items-center gap-2 border-b px-3 text-sm font-medium"
        >
            {{ t('builder.style_tab') }}
            <span class="truncate text-xs font-normal text-muted-foreground">
                {{
                    builder.selected.value.label ||
                    elementLabel(builder.selected.value.type)
                }}
            </span>
        </div>
        <div class="relative min-h-0 flex-1 overflow-y-auto">
            <StyleSettings :node="builder.selected.value" />
            <section class="border-t">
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
