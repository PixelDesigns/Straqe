<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Ellipsis, GripVertical } from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import StatusBadge from '@/components/content/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { t } from '@/lib/i18n';
import { dropMove, stepMove } from '@/lib/tree';
import type { TreeMove, TreeRow } from '@/lib/tree';
import { urls } from '@/lib/urls';
import type { EntryStatus } from '@/types/content';

type Row = TreeRow & {
    title: string;
    path: string | null;
    status: EntryStatus;
    can_edit: boolean;
};

const props = defineProps<{ type: string; rows: Row[]; canArrange: boolean }>();

type Zone = 'before' | 'inside' | 'after';

const dragged = ref<string | null>(null);
const target = ref<{ id: string; zone: Zone } | null>(null);

function over(event: DragEvent, row: Row): void {
    if (!dragged.value) {
        return;
    }

    const box = (event.currentTarget as HTMLElement).getBoundingClientRect();
    const position = (event.clientY - box.top) / box.height;
    const zone: Zone =
        position < 0.3 ? 'before' : position > 0.7 ? 'after' : 'inside';

    if (dropMove(props.rows, dragged.value, row.id, zone)) {
        event.preventDefault();
        target.value = { id: row.id, zone };
    } else {
        target.value = null;
    }
}

function drop(): void {
    if (dragged.value && target.value) {
        const { id, zone } = target.value;
        move(dragged.value, dropMove(props.rows, dragged.value, id, zone));
    }

    end();
}

function end(): void {
    dragged.value = null;
    target.value = null;
}

function move(id: string, destination: TreeMove | null): void {
    if (destination) {
        router.post(urls.entry(props.type, id, 'move'), destination, {
            preserveScroll: true,
            onError: (errors) => toast.error(Object.values(errors)[0] ?? ''),
        });
    }
}

const steps = [
    { step: 'up', label: t('common.move_up') },
    { step: 'down', label: t('common.move_down') },
    { step: 'indent', label: t('content.indent') },
    { step: 'outdent', label: t('content.outdent') },
] as const;
</script>

<template>
    <p v-if="canArrange" class="text-sm text-muted-foreground">
        {{ t('content.tree_help') }}
    </p>
    <ul class="rounded-lg border">
        <li
            v-for="row in rows"
            :key="row.id"
            class="relative flex items-center gap-2 border-b px-2 py-2 text-sm last:border-b-0"
            :class="{
                'opacity-40': dragged === row.id,
                'bg-accent': target?.id === row.id && target.zone === 'inside',
                'before:absolute before:inset-x-0 before:-top-px before:h-0.5 before:bg-primary':
                    target?.id === row.id && target.zone === 'before',
                'after:absolute after:inset-x-0 after:-bottom-px after:h-0.5 after:bg-primary':
                    target?.id === row.id && target.zone === 'after',
            }"
            :style="{ paddingLeft: `${row.depth * 1.75 + 0.5}rem` }"
            @dragover="over($event, row)"
            @drop.prevent="drop"
        >
            <span
                v-if="canArrange"
                draggable="true"
                class="cursor-grab text-muted-foreground"
                :title="t('content.drag', { name: row.title })"
                @dragstart="
                    ($event.dataTransfer?.setData('text/plain', row.id),
                    (dragged = row.id))
                "
                @dragend="end"
            >
                <GripVertical class="size-4" aria-hidden="true" />
            </span>
            <div class="min-w-0 flex-1">
                <Link
                    v-if="row.can_edit"
                    :href="urls.entry(type, row.id)"
                    class="font-medium underline-offset-4 hover:underline"
                >
                    {{ row.title }}
                </Link>
                <span v-else class="font-medium">{{ row.title }}</span>
                <span class="ml-2 text-muted-foreground">{{ row.path }}</span>
            </div>
            <StatusBadge :status="row.status" />
            <DropdownMenu v-if="canArrange">
                <DropdownMenuTrigger as-child>
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        :aria-label="`${t('common.actions')}: ${row.title}`"
                    >
                        <Ellipsis />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem
                        v-for="{ step, label } in steps"
                        :key="step"
                        :disabled="!stepMove(rows, row.id, step)"
                        @select="move(row.id, stepMove(rows, row.id, step))"
                    >
                        {{ label }}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </li>
    </ul>
</template>
