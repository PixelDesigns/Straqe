<script setup lang="ts">
import { ArrowLeft, ArrowRight, Plus, RefreshCw, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import MediaPicker from '@/components/media/MediaPicker.vue';
import MediaThumb from '@/components/media/MediaThumb.vue';
import { Button } from '@/components/ui/button';
import { useEditorContext } from '@/composables/useEditorContext';
import { t } from '@/lib/i18n';
import { moveItem } from '@/lib/lists';
import type { FieldDefinition, FieldValue } from '@/types/content';
import type { MediaSummary } from '@/types/media';

const props = defineProps<{ field: FieldDefinition }>();
const value = defineModel<FieldValue>();

const context = useEditorContext();
const pickerOpen = ref(false);
const multiple = computed(() => props.field.options.multiple === true);
const ids = computed(() =>
    Array.isArray(value.value) ? (value.value as string[]) : [],
);
const missing = (id: string): MediaSummary => ({
    id,
    name: t('fields.media_missing'),
    kind: 'document',
    extension: '?',
    url: '',
    thumb: null,
    width: null,
    height: null,
    alt: '',
    status: 'ready',
    protected: false,
});
const items = computed(() =>
    ids.value.map((id) => context.media[id] ?? missing(id)),
);

function add(picked: MediaSummary[]): void {
    picked.forEach((item) => (context.media[item.id] = item));
    const chosen = picked.map((item) => item.id);

    value.value = multiple.value
        ? [...ids.value, ...chosen.filter((id) => !ids.value.includes(id))]
        : chosen.slice(0, 1);
}
</script>

<template>
    <div class="space-y-2">
        <ul
            v-if="items.length"
            class="grid grid-cols-[repeat(auto-fill,minmax(7.5rem,1fr))] gap-2"
        >
            <li
                v-for="(item, index) in items"
                :key="item.id"
                class="overflow-hidden rounded-md border"
            >
                <div class="aspect-square">
                    <MediaThumb :item="item" />
                </div>
                <div class="flex items-center gap-0.5 border-t p-0.5">
                    <span
                        class="min-w-0 flex-1 truncate px-1 text-xs"
                        :title="item.name"
                    >
                        {{ item.name }}
                    </span>
                    <template v-if="items.length > 1">
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            :disabled="index === 0"
                            :aria-label="`${t('common.move_up')}: ${item.name}`"
                            @click="value = moveItem(ids, index, index - 1)"
                        >
                            <ArrowLeft />
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            :disabled="index === items.length - 1"
                            :aria-label="`${t('common.move_down')}: ${item.name}`"
                            @click="value = moveItem(ids, index, index + 1)"
                        >
                            <ArrowRight />
                        </Button>
                    </template>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        :aria-label="`${t('common.remove')}: ${item.name}`"
                        @click="value = ids.filter((id) => id !== item.id)"
                    >
                        <X />
                    </Button>
                </div>
            </li>
        </ul>
        <Button
            type="button"
            variant="outline"
            size="sm"
            @click="pickerOpen = true"
        >
            <RefreshCw v-if="!multiple && items.length" />
            <Plus v-else />
            {{
                t(
                    multiple
                        ? 'fields.media_add_many'
                        : items.length
                          ? 'fields.media_change'
                          : 'fields.media_add',
                )
            }}
        </Button>
        <MediaPicker
            v-model:open="pickerOpen"
            :multiple="multiple"
            :accept="field.options.accept ?? []"
            @pick="add"
        />
    </div>
</template>
