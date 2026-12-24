<script setup lang="ts">
import { ChevronRight, Copy, GripVertical, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import { elementsByType } from '@/builder/definitions';
import { elementLabel } from '@/builder/labels';
import type { BuilderNode } from '@/builder/types';
import { useBuilder } from '@/composables/useBuilder';
import { t } from '@/lib/i18n';

/**
 * The items of an element in its own panel (a list's rows, an accordion's
 * panels, the slides): each opens in place to be edited, and can be copied,
 * removed and put elsewhere in the order, without looking for it in the
 * structure. The slot draws an item's settings.
 */
const props = defineProps<{
    node: BuilderNode;
    /** The type a new item gets. */
    itemType: string;
    /** Adding, copying, removing and reordering: not for a client, nor in a locked part. */
    editable: boolean;
}>();
const builder = useBuilder();
const opened = ref<string | null>(null);
const dragged = ref<string | null>(null);
const over = ref<{ id: string; after: boolean } | null>(null);

const items = computed(() => props.node.children ?? []);

/** The first text an element holds, itself or the first of those inside it. */
function said(item: BuilderNode): string {
    for (const setting of elementsByType[item.type]?.settings ?? []) {
        const value = item.settings[setting.key];

        if (
            ['text', 'textarea', 'richtext'].includes(setting.type) &&
            typeof value === 'string'
        ) {
            const plain = value
                .replace(/<[^>]*>/g, ' ')
                .replace(/\s+/g, ' ')
                .trim();

            if (plain !== '') {
                return plain;
            }
        }
    }

    for (const child of item.children ?? []) {
        const inside = said(child);

        if (inside !== '') {
            return inside;
        }
    }

    return '';
}

/** What an item says, or its number when it says nothing yet. */
function title(item: BuilderNode, index: number): string {
    return said(item) || `${elementLabel(item.type)} #${index + 1}`;
}

/** The panel stays on this element, whatever the action selects. */
function staying(action: () => void): void {
    const selected = builder.selectedIds.value;
    action();
    builder.selectedIds.value = selected;
}

function add(): void {
    const before = new Set(items.value.map((item) => item.id));
    staying(() => builder.add(props.itemType, props.node.id, 'inside'));
    opened.value =
        (props.node.children ?? []).find((item) => !before.has(item.id))?.id ??
        opened.value;
}

function copy(id: string): void {
    staying(() => builder.duplicate(id));
}

function remove(id: string): void {
    if (opened.value === id) {
        opened.value = null;
    }

    builder.remove(id);
}

/** Alt and an arrow move the item, for those who do not drag. */
function nudge(event: KeyboardEvent, id: string): void {
    const by =
        event.altKey && event.key === 'ArrowUp'
            ? -1
            : event.altKey && event.key === 'ArrowDown'
              ? 1
              : 0;

    if (by === 0 || !props.editable) {
        return;
    }

    event.preventDefault();
    const button = event.currentTarget as HTMLElement | null;
    staying(() => builder.moveBy(id, by));
    void Promise.resolve().then(() => button?.focus());
}

function dragOver(event: DragEvent, id: string): void {
    if (dragged.value === null || dragged.value === id) {
        over.value = null;

        return;
    }

    event.preventDefault();
    const box = (event.currentTarget as HTMLElement).getBoundingClientRect();
    over.value = { id, after: event.clientY > box.top + box.height / 2 };
}

function drop(): void {
    const from = dragged.value;
    const to = over.value;
    dragged.value = null;
    over.value = null;

    if (from && to) {
        staying(() => builder.move(from, to.id, to.after ? 'after' : 'before'));
    }
}
</script>

<template>
    <div class="grid gap-1.5">
        <span class="text-sm font-medium">{{ t('builder.items.title') }}</span>
        <ul
            v-if="items.length"
            class="grid gap-1 rounded-lg border border-input p-1"
        >
            <li
                v-for="(item, index) in items"
                :key="item.id"
                class="rounded-md bg-muted/60"
                :class="{
                    'opacity-50': dragged === item.id,
                    'shadow-[0_-2px_0_0_var(--primary)]':
                        over?.id === item.id && !over.after,
                    'shadow-[0_2px_0_0_var(--primary)]':
                        over?.id === item.id && over.after,
                }"
                @dragover="dragOver($event, item.id)"
                @drop.prevent="drop"
                @mouseenter="builder.hoveredId.value = item.id"
                @mouseleave="builder.hoveredId.value = null"
            >
                <div class="flex min-h-9 items-stretch">
                    <span
                        v-if="editable"
                        class="flex w-6 shrink-0 cursor-grab items-center justify-center text-muted-foreground active:cursor-grabbing"
                        draggable="true"
                        :title="t('builder.items.drag')"
                        aria-hidden="true"
                        @dragstart="dragged = item.id"
                        @dragend="
                            dragged = null;
                            over = null;
                        "
                    >
                        <GripVertical class="size-3.5" />
                    </span>
                    <button
                        type="button"
                        class="flex min-w-0 flex-1 items-center gap-1.5 rounded-md py-1.5 pr-2 text-left text-[13px] font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        :class="{ 'pl-2': !editable }"
                        :aria-expanded="opened === item.id"
                        :title="
                            editable ? t('builder.items.move_hint') : undefined
                        "
                        @click="opened = opened === item.id ? null : item.id"
                        @keydown="nudge($event, item.id)"
                    >
                        <ChevronRight
                            class="size-3.5 shrink-0 text-muted-foreground transition-transform"
                            :class="{ 'rotate-90': opened === item.id }"
                        />
                        <span class="truncate">{{ title(item, index) }}</span>
                    </button>
                    <template v-if="editable">
                        <button
                            type="button"
                            class="flex w-8 shrink-0 items-center justify-center border-l border-background text-muted-foreground hover:text-foreground"
                            :aria-label="
                                t('builder.items.duplicate', {
                                    name: title(item, index),
                                })
                            "
                            :title="t('builder.duplicate')"
                            @click="copy(item.id)"
                        >
                            <Copy class="size-3.5" />
                        </button>
                        <button
                            type="button"
                            class="flex w-8 shrink-0 items-center justify-center border-l border-background text-muted-foreground hover:text-destructive"
                            :aria-label="
                                t('builder.items.remove', {
                                    name: title(item, index),
                                })
                            "
                            :title="t('builder.delete')"
                            @click="remove(item.id)"
                        >
                            <Trash2 class="size-3.5" />
                        </button>
                    </template>
                </div>
                <div
                    v-if="opened === item.id"
                    class="border-t border-background"
                >
                    <slot name="item" :item="item" />
                </div>
            </li>
        </ul>
        <button
            v-if="editable"
            type="button"
            class="inline-flex h-8 items-center justify-center gap-1.5 justify-self-start rounded-md bg-muted px-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase hover:bg-muted/70 hover:text-foreground"
            @click="add"
        >
            <Plus class="size-3.5" />
            {{ t('builder.items.add') }}
        </button>
    </div>
</template>
