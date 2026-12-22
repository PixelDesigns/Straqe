<script setup lang="ts">
import {
    ArrowDown,
    ArrowLeft,
    ArrowRight,
    ArrowUp,
    ChevronDown,
    ChevronRight,
    GripVertical,
    Trash2,
    TriangleAlert,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import type { DropPosition, MenuNode } from './types';

/**
 * One item of the menu tree: drag to move (before, after, inside), open to
 * set the label, the address, a new tab and a class.
 */
const props = defineProps<{
    node: MenuNode;
    depth: number;
    maxDepth: number;
    typeLabel: (key: string | null) => string;
}>();
const emit = defineEmits<{
    remove: [uid: string];
    drop: [uid: string, target: string, position: DropPosition];
    shift: [uid: string, direction: 'up' | 'down' | 'in' | 'out'];
}>();
const moves = [
    { direction: 'up', icon: ArrowUp },
    { direction: 'down', icon: ArrowDown },
    { direction: 'out', icon: ArrowLeft },
    { direction: 'in', icon: ArrowRight },
] as const;
const open = ref(false);
const dropAt = ref<DropPosition | null>(null);

const shown = computed(
    () =>
        props.node.label ||
        props.node.target ||
        (props.node.kind === 'archive'
            ? props.typeLabel(props.node.type_key)
            : '') ||
        t('menus.untitled'),
);

function start(event: DragEvent): void {
    event.dataTransfer?.setData('application/x-menu-item', props.node.uid);

    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move';
    }
}

function over(event: DragEvent): void {
    if (!event.dataTransfer?.types.includes('application/x-menu-item')) {
        return;
    }

    event.preventDefault();
    const box = (event.currentTarget as HTMLElement).getBoundingClientRect();
    const ratio = (event.clientY - box.top) / box.height;
    dropAt.value =
        ratio < 0.3
            ? 'before'
            : ratio > 0.7 || props.depth >= props.maxDepth
              ? 'after'
              : 'inside';
}

function drop(event: DragEvent): void {
    event.preventDefault();
    const moved = event.dataTransfer?.getData('application/x-menu-item');

    if (moved && dropAt.value && moved !== props.node.uid) {
        emit('drop', moved, props.node.uid, dropAt.value);
    }

    dropAt.value = null;
}
</script>

<template>
    <li>
        <div
            class="relative rounded-md border bg-background"
            :class="{ 'ring-2 ring-primary': dropAt === 'inside' }"
            draggable="true"
            @dragstart.stop="start"
            @dragover.stop="over"
            @dragleave="dropAt = null"
            @drop.stop="drop"
        >
            <span
                v-if="dropAt === 'before' || dropAt === 'after'"
                class="pointer-events-none absolute inset-x-0 h-0.5 rounded bg-primary"
                :class="dropAt === 'before' ? '-top-1' : '-bottom-1'"
            />
            <div class="flex items-center gap-2 px-2 py-2">
                <GripVertical
                    class="size-4 shrink-0 cursor-grab text-muted-foreground"
                    :aria-label="t('menus.drag')"
                />
                <button
                    type="button"
                    class="flex min-w-0 flex-1 items-center gap-2 text-left text-sm"
                    :aria-expanded="open"
                    @click="open = !open"
                >
                    <component
                        :is="open ? ChevronDown : ChevronRight"
                        class="size-4 shrink-0 text-muted-foreground"
                    />
                    <span class="truncate font-medium">{{ shown }}</span>
                    <span class="shrink-0 text-xs text-muted-foreground">{{
                        t(`menus.kinds.${node.kind}`)
                    }}</span>
                    <TriangleAlert
                        v-if="node.missing"
                        class="size-4 shrink-0 text-destructive"
                        :aria-label="t('menus.missing')"
                    />
                </button>
                <button
                    type="button"
                    class="flex size-7 items-center justify-center rounded text-muted-foreground hover:text-destructive"
                    :aria-label="t('common.delete')"
                    @click="emit('remove', node.uid)"
                >
                    <Trash2 class="size-4" />
                </button>
            </div>
            <div v-if="open" class="grid gap-3 border-t p-3 sm:grid-cols-2">
                <label class="grid gap-1 text-sm">
                    {{ t('menus.label') }}
                    <Input
                        :model-value="node.label ?? ''"
                        maxlength="200"
                        :placeholder="node.target ?? ''"
                        @update:model-value="node.label = String($event)"
                    />
                </label>
                <label v-if="node.kind === 'url'" class="grid gap-1 text-sm">
                    {{ t('menus.url') }}
                    <Input
                        :model-value="node.url ?? ''"
                        maxlength="1000"
                        placeholder="https://"
                        @update:model-value="node.url = String($event)"
                    />
                </label>
                <label class="grid gap-1 text-sm">
                    {{ t('menus.css_class') }}
                    <Input
                        :model-value="node.css_class ?? ''"
                        maxlength="100"
                        @update:model-value="node.css_class = String($event)"
                    />
                </label>
                <label
                    v-if="node.kind !== 'label'"
                    class="flex items-center gap-2 self-end text-sm"
                >
                    <Checkbox
                        :model-value="node.new_tab"
                        @update:model-value="node.new_tab = $event === true"
                    />
                    {{ t('menus.new_tab') }}
                </label>
                <div class="flex items-center gap-1 sm:col-span-2">
                    <span class="mr-1 text-xs text-muted-foreground">{{
                        t('menus.move')
                    }}</span>
                    <button
                        v-for="move in moves"
                        :key="move.direction"
                        type="button"
                        class="flex size-7 items-center justify-center rounded border text-muted-foreground hover:bg-accent hover:text-foreground"
                        :aria-label="t(`menus.moves.${move.direction}`)"
                        :title="t(`menus.moves.${move.direction}`)"
                        @click="emit('shift', node.uid, move.direction)"
                    >
                        <component :is="move.icon" class="size-4" />
                    </button>
                </div>
                <p
                    v-if="node.missing"
                    class="text-sm text-destructive sm:col-span-2"
                >
                    {{ t('menus.missing_help') }}
                </p>
            </div>
        </div>
        <ul
            v-if="node.children.length"
            class="mt-2 ml-6 space-y-2"
            role="group"
        >
            <MenuNodeRow
                v-for="child in node.children"
                :key="child.uid"
                :node="child"
                :depth="depth + 1"
                :max-depth="maxDepth"
                :type-label="typeLabel"
                @remove="emit('remove', $event)"
                @drop="(...args) => emit('drop', ...args)"
                @shift="(...args) => emit('shift', ...args)"
            />
        </ul>
    </li>
</template>
