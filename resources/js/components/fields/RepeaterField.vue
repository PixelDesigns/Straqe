<script setup lang="ts">
import { ArrowDown, ArrowUp, Plus, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import FieldList from '@/components/fields/FieldList.vue';
import { Button } from '@/components/ui/button';
import { emptyValues } from '@/lib/fields';
import { t } from '@/lib/i18n';
import { moveItem } from '@/lib/lists';
import type { FieldDefinition, FieldValue, FieldValues } from '@/types/content';

const props = defineProps<{
    field: FieldDefinition;
    path: string;
    errors: Record<string, string | undefined>;
}>();
const value = defineModel<FieldValue>();

const rows = computed(() =>
    Array.isArray(value.value) ? (value.value as FieldValues[]) : [],
);
const isFull = computed(
    () => rows.value.length >= (props.field.options.max_items ?? 200),
);

// Rows have no id of their own. Without one, Vue would mix up the inputs when
// a row is moved or removed.
const keys = new WeakMap<object, number>();
let nextKey = 0;

function keyOf(row: FieldValues): number {
    let key = keys.get(row);

    if (key === undefined) {
        key = nextKey++;
        keys.set(row, key);
    }

    return key;
}
</script>

<template>
    <div class="space-y-3">
        <div
            v-for="(row, index) in rows"
            :key="keyOf(row)"
            class="rounded-md border"
        >
            <div
                class="flex items-center gap-1 border-b bg-muted/40 py-1 pr-1 pl-4 text-sm text-muted-foreground"
            >
                <span class="flex-1">
                    {{ t('fields.row', { number: index + 1 }) }}
                </span>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :disabled="index === 0"
                    :aria-label="`${t('common.move_up')}: ${t('fields.row', { number: index + 1 })}`"
                    @click="value = moveItem(rows, index, index - 1)"
                >
                    <ArrowUp />
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :disabled="index === rows.length - 1"
                    :aria-label="`${t('common.move_down')}: ${t('fields.row', { number: index + 1 })}`"
                    @click="value = moveItem(rows, index, index + 1)"
                >
                    <ArrowDown />
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :aria-label="`${t('fields.remove_row')}: ${index + 1}.`"
                    @click="value = rows.filter((item) => item !== row)"
                >
                    <Trash2 />
                </Button>
            </div>
            <FieldList
                class="p-4"
                :model-value="row"
                :fields="field.fields"
                :path="`${path}.${index}`"
                :errors="errors"
            />
        </div>
        <Button
            type="button"
            variant="outline"
            size="sm"
            :disabled="isFull"
            @click="value = [...rows, emptyValues(field.fields)]"
        >
            <Plus />
            {{ t('fields.add_row') }}
        </Button>
    </div>
</template>
