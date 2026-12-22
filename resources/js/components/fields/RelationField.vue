<script setup lang="ts">
import { ArrowDown, ArrowUp, Plus, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import EntryPicker from '@/components/content/EntryPicker.vue';
import { Button } from '@/components/ui/button';
import { useEditorContext } from '@/composables/useEditorContext';
import { t } from '@/lib/i18n';
import { moveItem } from '@/lib/lists';
import type { EntryOption, FieldDefinition, FieldValue } from '@/types/content';

const props = defineProps<{ field: FieldDefinition }>();
const value = defineModel<FieldValue>();

const context = useEditorContext();
const pickerOpen = ref(false);
const ids = computed(() =>
    Array.isArray(value.value) ? (value.value as string[]) : [],
);
const title = (id: string): string =>
    context.linked[id]?.title ?? t('fields.missing_entry');

function add(entry: EntryOption): void {
    context.linked[entry.id] = entry;
    value.value = props.field.options.multiple
        ? [...ids.value, entry.id]
        : [entry.id];
}
</script>

<template>
    <div class="space-y-2">
        <ul v-if="ids.length" class="divide-y rounded-md border">
            <li
                v-for="(id, index) in ids"
                :key="id"
                class="flex items-center gap-1 py-1 pr-1 pl-3 text-sm"
            >
                <span class="min-w-0 flex-1 truncate">{{ title(id) }}</span>
                <template v-if="ids.length > 1">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        :disabled="index === 0"
                        :aria-label="`${t('common.move_up')}: ${title(id)}`"
                        @click="value = moveItem(ids, index, index - 1)"
                    >
                        <ArrowUp />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        :disabled="index === ids.length - 1"
                        :aria-label="`${t('common.move_down')}: ${title(id)}`"
                        @click="value = moveItem(ids, index, index + 1)"
                    >
                        <ArrowDown />
                    </Button>
                </template>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :aria-label="`${t('common.remove')}: ${title(id)}`"
                    @click="value = ids.filter((item) => item !== id)"
                >
                    <X />
                </Button>
            </li>
        </ul>
        <Button
            type="button"
            variant="outline"
            size="sm"
            @click="pickerOpen = true"
        >
            <Plus />
            {{ t(field.options.multiple ? 'common.add' : 'common.choose') }}
        </Button>
        <EntryPicker
            v-model:open="pickerOpen"
            :types="field.options.to"
            :exclude="ids"
            @pick="add"
        />
    </div>
</template>
