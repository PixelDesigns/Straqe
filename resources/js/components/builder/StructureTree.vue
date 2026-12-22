<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import { useBuilder } from '@/composables/useBuilder';
import { t } from '@/lib/i18n';
import StructureNode from './StructureNode.vue';

const builder = useBuilder();

// Adding or deleting takes away what had the focus (a button of the library, the row itself):
// it goes to the row of the element now selected, not back to the top of the page (WCAG 2.4.3).
watch(builder.selectedId, async (id) => {
    await nextTick();

    if (id !== null && document.activeElement === document.body) {
        document
            .querySelector<HTMLElement>(`[data-node="${id}"]`)
            ?.focus({ preventScroll: true });
    }
});
const overEnd = ref(false);

/** Below the last element: to the end of the page. */
function drop(event: DragEvent): void {
    overEnd.value = false;
    const newType = event.dataTransfer?.getData('application/x-builder-new');
    const moved = event.dataTransfer?.getData('application/x-builder-node');
    const last = builder.tree.value.at(-1);
    // Of several dragged at once the last may be one: after the one before them.
    const target = builder.tree.value.findLast(
        (node) => moved && builder.canDrop(moved, node.id),
    );

    if (newType) {
        builder.add(newType, last?.id ?? null, last ? 'after' : 'inside');
    } else if (moved && target) {
        builder.move(moved, target.id, 'after');
    }
}
</script>

<template>
    <div class="flex min-h-full flex-col p-2">
        <ul
            v-if="builder.tree.value.length"
            role="tree"
            :aria-multiselectable="builder.asDeveloper || undefined"
            :aria-label="t('builder.structure_tab')"
        >
            <StructureNode
                v-for="node in builder.tree.value"
                :key="node.id"
                :node="node"
                :depth="0"
            />
        </ul>
        <p v-else class="p-2 text-sm text-muted-foreground">
            {{ t('builder.empty_page') }}
        </p>
        <div
            class="min-h-12 flex-1 rounded-md"
            :class="{ 'ring-2 ring-primary ring-inset': overEnd }"
            @dragover.prevent="overEnd = true"
            @dragleave="overEnd = false"
            @drop.prevent="drop"
            @click="builder.selectedId.value = null"
        />
    </div>
</template>
