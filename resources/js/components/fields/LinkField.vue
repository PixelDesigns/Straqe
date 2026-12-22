<script setup lang="ts">
import { computed, ref } from 'vue';
import EntryPicker from '@/components/content/EntryPicker.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useEditorContext } from '@/composables/useEditorContext';
import { t } from '@/lib/i18n';
import type { EntryOption, FieldValue, LinkValue } from '@/types/content';

const value = defineModel<FieldValue>();

const context = useEditorContext();
const pickerOpen = ref(false);
const link = computed(
    () =>
        (value.value ?? {
            url: null,
            label: null,
            target: '_self',
        }) as LinkValue,
);
const isInternal = ref(link.value.url?.startsWith('entry:') ?? false);
const entryTitle = computed(() => {
    const id = link.value.url?.startsWith('entry:')
        ? link.value.url.slice('entry:'.length)
        : null;

    return id ? (context.linked[id]?.title ?? t('fields.missing_entry')) : null;
});

function change(changes: Partial<LinkValue>): void {
    value.value = { ...link.value, ...changes };
}

function setKind(kind: string | number | undefined): void {
    isInternal.value = kind === 'internal';
    change({ url: null });
}

function pick(entry: EntryOption): void {
    context.linked[entry.id] = entry;
    change({ url: `entry:${entry.id}` });
}
</script>

<template>
    <div class="grid gap-3 rounded-md border p-3 sm:grid-cols-2">
        <NativeSelect
            :model-value="isInternal ? 'internal' : 'external'"
            :aria-label="t('fields.link_kind')"
            :options="[
                { value: 'external', label: t('fields.external') },
                { value: 'internal', label: t('fields.internal') },
            ]"
            @update:model-value="setKind"
        />
        <Button
            v-if="isInternal"
            type="button"
            variant="outline"
            class="justify-start font-normal"
            @click="pickerOpen = true"
        >
            <span class="truncate">
                {{ entryTitle ?? t('fields.pick_entry') }}
            </span>
        </Button>
        <Input
            v-else
            :model-value="link.url ?? ''"
            :placeholder="t('fields.link_placeholder')"
            :aria-label="t('fields.external')"
            @update:model-value="(url) => change({ url: String(url) || null })"
        />
        <Input
            :model-value="link.label ?? ''"
            :placeholder="t('fields.optional_label')"
            :aria-label="t('fields.optional_label')"
            @update:model-value="
                (label) => change({ label: String(label) || null })
            "
        />
        <Label class="flex items-center gap-2 font-normal">
            <Checkbox
                :model-value="link.target === '_blank'"
                @update:model-value="
                    (checked) =>
                        change({
                            target: checked === true ? '_blank' : '_self',
                        })
                "
            />
            {{ t('fields.new_tab') }}
        </Label>
        <EntryPicker v-model:open="pickerOpen" @pick="pick" />
    </div>
</template>
