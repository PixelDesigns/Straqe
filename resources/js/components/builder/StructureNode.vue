<script setup lang="ts">
import {
    ArrowDown,
    ArrowUp,
    ChevronRight,
    Copy,
    GripVertical,
    ListPlus,
    Lock,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { elementIcon, elementTone } from '@/builder/icons';
import { elementLabel } from '@/builder/labels';
import type { Position } from '@/builder/tree';
import type { BuilderNode } from '@/builder/types';
import { useBuilder } from '@/composables/useBuilder';
import { t } from '@/lib/i18n';
import { dragging } from './dragState';

const props = defineProps<{ node: BuilderNode; depth: number }>();
const builder = useBuilder();
const open = ref(true);
const dropAt = ref<Position | null>(null);

const name = computed(() => props.node.label || elementLabel(props.node.type));
const canHold = computed(() => builder.nestable(props.node.type));
const isSelected = computed(() =>
    builder.selectedIds.value.includes(props.node.id),
);
const hasChildren = computed(() => (props.node.children?.length ?? 0) > 0);
/** A client moves and deletes unlocked top-level sections only. */
const canRestructure = computed(() => builder.canRestructure(props.node.id));

function start(event: DragEvent): void {
    dragging.value = props.node.id;
    event.dataTransfer?.setData('application/x-builder-node', props.node.id);

    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move';
    }
}

/** Upper quarter: before, lower quarter: after, middle: inside when it can hold others. */
function over(event: DragEvent): void {
    const box = (event.currentTarget as HTMLElement).getBoundingClientRect();
    const ratio = (event.clientY - box.top) / box.height;

    // An element cannot go into itself or below itself; a client's section
    // only next to another top-level one.
    if (
        (dragging.value !== null &&
            !builder.canDrop(dragging.value, props.node.id)) ||
        (!builder.asDeveloper && props.depth > 0)
    ) {
        dropAt.value = null;

        return;
    }

    event.preventDefault();
    dropAt.value = !builder.asDeveloper
        ? ratio < 0.5
            ? 'before'
            : 'after'
        : canHold.value
          ? ratio < 0.25
              ? 'before'
              : ratio > 0.75
                ? 'after'
                : 'inside'
          : ratio < 0.5
            ? 'before'
            : 'after';
}

/** Cmd or Ctrl adds one to the selection, Shift everything up to it. */
function pick(event: MouseEvent): void {
    if (event.metaKey || event.ctrlKey) {
        builder.toggleSelected(props.node.id);
    } else if (event.shiftKey) {
        builder.selectTo(props.node.id);
    } else {
        builder.selectedId.value = props.node.id;
    }
}

function drop(event: DragEvent): void {
    event.preventDefault();
    const position = dropAt.value;
    dropAt.value = null;

    if (!position) {
        return;
    }

    const newType = event.dataTransfer?.getData('application/x-builder-new');
    const moved = event.dataTransfer?.getData('application/x-builder-node');

    if (newType) {
        builder.add(newType, props.node.id, position);
    } else if (moved && builder.move(moved, props.node.id, position)) {
        open.value = open.value || position === 'inside';
    }

    dragging.value = null;
}
</script>

<template>
    <li>
        <div
            class="group relative flex h-8 items-center gap-1 rounded-md pr-1 text-sm"
            :class="[
                isSelected
                    ? 'bg-accent font-medium shadow-[inset_3px_0_0_var(--ring)]'
                    : 'hover:bg-accent/60',
                dropAt === 'inside' && 'ring-2 ring-primary ring-inset',
            ]"
            :style="{ paddingLeft: `${depth * 0.875 + 0.25}rem` }"
            :draggable="canRestructure"
            @dragstart.stop="start"
            @dragend="dragging = null"
            @dragover.stop="over"
            @dragleave="dropAt = null"
            @drop.stop="drop"
            @mouseenter="builder.hoveredId.value = node.id"
            @mouseleave="builder.hoveredId.value = null"
        >
            <span
                v-if="dropAt === 'before' || dropAt === 'after'"
                class="pointer-events-none absolute inset-x-1 h-0.5 rounded bg-primary"
                :class="dropAt === 'before' ? 'top-0' : 'bottom-0'"
            />
            <button
                v-if="hasChildren"
                type="button"
                class="flex size-5 shrink-0 items-center justify-center rounded text-muted-foreground hover:bg-background"
                :aria-label="t(open ? 'builder.collapse' : 'builder.expand')"
                :aria-expanded="open"
                @click="open = !open"
            >
                <ChevronRight
                    class="size-3.5 transition-transform"
                    :class="{ 'rotate-90': open }"
                />
            </button>
            <span v-else class="size-5 shrink-0" />
            <GripVertical
                class="size-3.5 shrink-0 cursor-grab text-muted-foreground/60"
                :class="{ invisible: !canRestructure }"
                :aria-label="t('builder.drag', { name })"
            />
            <button
                type="button"
                class="flex min-w-0 flex-1 items-center gap-1.5 text-left outline-none focus-visible:underline"
                :data-node="node.id"
                :aria-pressed="isSelected"
                @click="pick"
            >
                <component
                    :is="elementIcon(node.type)"
                    :class="[
                        'duo-icon size-4 shrink-0',
                        elementTone(node.type),
                    ]"
                />
                <span class="truncate">{{ name }}</span>
                <Lock
                    v-if="node.locked"
                    class="size-3 shrink-0 text-muted-foreground"
                    :aria-label="t('builder.client.locked_short')"
                />
            </button>
            <div
                class="hidden shrink-0 gap-0.5 group-focus-within:flex group-hover:flex"
            >
                <button
                    v-if="builder.asDeveloper"
                    type="button"
                    class="flex size-6 items-center justify-center rounded text-muted-foreground hover:bg-background hover:text-foreground aria-pressed:text-primary"
                    :title="t('builder.selection.toggle')"
                    :aria-label="`${t('builder.selection.toggle')}: ${name}`"
                    :aria-pressed="isSelected"
                    @click="builder.toggleSelected(node.id)"
                >
                    <ListPlus class="size-3.5" />
                </button>
                <button
                    v-for="by in [-1, 1] as const"
                    v-show="canRestructure"
                    :key="by"
                    type="button"
                    class="flex size-6 items-center justify-center rounded text-muted-foreground hover:bg-background hover:text-foreground disabled:opacity-30"
                    :disabled="!builder.canMoveBy(node.id, by)"
                    :title="t(by < 0 ? 'builder.move_up' : 'builder.move_down')"
                    :aria-label="`${t(by < 0 ? 'builder.move_up' : 'builder.move_down')}: ${name}`"
                    @click="builder.moveBy(node.id, by)"
                >
                    <component
                        :is="by < 0 ? ArrowUp : ArrowDown"
                        class="size-3.5"
                    />
                </button>
                <button
                    v-if="builder.asDeveloper"
                    type="button"
                    class="flex size-6 items-center justify-center rounded text-muted-foreground hover:bg-background hover:text-foreground"
                    :title="t('builder.duplicate')"
                    :aria-label="`${t('builder.duplicate')}: ${name}`"
                    @click="builder.duplicate(node.id)"
                >
                    <Copy class="size-3.5" />
                </button>
                <button
                    v-if="canRestructure"
                    type="button"
                    class="flex size-6 items-center justify-center rounded text-muted-foreground hover:bg-background hover:text-destructive"
                    :title="t('builder.delete')"
                    :aria-label="`${t('builder.delete')}: ${name}`"
                    @click="builder.remove(node.id)"
                >
                    <Trash2 class="size-3.5" />
                </button>
            </div>
        </div>
        <ul v-if="hasChildren && open">
            <StructureNode
                v-for="child in node.children"
                :key="child.id"
                :node="child"
                :depth="depth + 1"
            />
        </ul>
    </li>
</template>
