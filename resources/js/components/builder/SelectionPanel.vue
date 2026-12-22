<script setup lang="ts">
import { BoxSelect, ClipboardCopy, Copy, Group, Trash2, X } from '@lucide/vue';
import { elementIcon, elementTone } from '@/builder/icons';
import { elementLabel } from '@/builder/labels';
import { Button } from '@/components/ui/button';
import { useBuilder } from '@/composables/useBuilder';
import { useBuilderClipboard } from '@/composables/useBuilderClipboard';
import { t } from '@/lib/i18n';

/** The left panel while several elements are selected: what can be done with all of them. */
const builder = useBuilder();
const clipboard = useBuilderClipboard(builder);
</script>

<template>
    <div class="flex min-h-0 flex-1 flex-col">
        <div
            class="flex h-10 shrink-0 items-center gap-2 border-b px-3 text-sm font-medium"
        >
            <BoxSelect class="size-4 text-muted-foreground" />
            {{
                t('builder.selection.count', {
                    count: builder.selectedIds.value.length,
                })
            }}
            <Button
                variant="ghost"
                size="icon-sm"
                class="ml-auto"
                :aria-label="t('builder.selection.clear')"
                :title="t('builder.selection.clear')"
                @click="builder.selectedId.value = null"
            >
                <X />
            </Button>
        </div>
        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-3">
            <div class="grid gap-1.5">
                <Button
                    size="sm"
                    :disabled="!builder.canWrap.value"
                    @click="builder.wrapSelected('container')"
                >
                    <Group />
                    {{ t('builder.selection.wrap_container') }}
                </Button>
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="!builder.canWrap.value"
                    @click="builder.wrapSelected('block')"
                >
                    {{ t('builder.selection.wrap_block') }}
                </Button>
                <div class="grid grid-cols-3 gap-1.5">
                    <Button
                        size="sm"
                        variant="outline"
                        :title="t('builder.selection.copy')"
                        :aria-label="t('builder.selection.copy')"
                        @click="clipboard.copy"
                    >
                        <ClipboardCopy />
                    </Button>
                    <Button
                        size="sm"
                        variant="outline"
                        :title="t('builder.duplicate')"
                        :aria-label="t('builder.duplicate')"
                        @click="builder.duplicateSelected"
                    >
                        <Copy />
                    </Button>
                    <Button
                        size="sm"
                        variant="outline"
                        class="text-destructive hover:text-destructive"
                        :title="t('builder.delete')"
                        :aria-label="t('builder.delete')"
                        @click="builder.removeSelected"
                    >
                        <Trash2 />
                    </Button>
                </div>
            </div>
            <ul class="grid gap-0.5">
                <li
                    v-for="node in builder.selectedNodes.value"
                    :key="node.id"
                    class="group flex h-8 items-center gap-2 rounded-md px-2 text-sm hover:bg-accent/60"
                    @mouseenter="builder.hoveredId.value = node.id"
                    @mouseleave="builder.hoveredId.value = null"
                >
                    <component
                        :is="elementIcon(node.type)"
                        :class="[
                            'duo-icon size-4 shrink-0',
                            elementTone(node.type),
                        ]"
                    />
                    <span class="min-w-0 flex-1 truncate">{{
                        node.label || elementLabel(node.type)
                    }}</span>
                    <button
                        type="button"
                        class="flex size-6 items-center justify-center rounded text-muted-foreground hover:bg-background hover:text-foreground"
                        :aria-label="`${t('builder.selection.clear')}: ${node.label || elementLabel(node.type)}`"
                        @click="builder.toggleSelected(node.id)"
                    >
                        <X class="size-3.5" />
                    </button>
                </li>
            </ul>
            <p class="text-xs text-muted-foreground">
                {{ t('builder.selection.help') }}
            </p>
        </div>
    </div>
</template>
