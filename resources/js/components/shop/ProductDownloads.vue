<script setup lang="ts">
import { FileDown, Plus, X } from '@lucide/vue';
import { ref } from 'vue';
import FormField from '@/components/FormField.vue';
import MediaPicker from '@/components/media/MediaPicker.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useEditorContext } from '@/composables/useEditorContext';
import { t } from '@/lib/i18n';

/** The files of a product to download: protected files of the media library. */
defineProps<{
    defaults: { days: number; count: number };
    errors: Record<string, string | undefined>;
}>();
const files = defineModel<string[]>('files', { required: true });
const days = defineModel<number | null>('days', { required: true });
const count = defineModel<number | null>('count', { required: true });

const context = useEditorContext();
const open = ref(false);
const numberOrNull = (value: string | number): number | null =>
    String(value).trim() === ''
        ? null
        : Math.max(1, Math.round(Number(value)) || 1);
</script>

<template>
    <div class="space-y-3 rounded-md border p-3">
        <div>
            <p class="text-sm font-medium">{{ t('shop.downloads.title') }}</p>
            <p class="text-sm text-muted-foreground">
                {{ t('shop.downloads.help') }}
            </p>
        </div>
        <ul v-if="files.length" class="space-y-1 text-sm">
            <li
                v-for="(id, index) in files"
                :key="id"
                class="flex items-center gap-2"
            >
                <FileDown class="size-4 text-muted-foreground" />
                <span>{{ context.media[id]?.name ?? id }}</span>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :aria-label="`${t('common.remove')}: ${context.media[id]?.name ?? id}`"
                    @click="files.splice(index, 1)"
                    ><X
                /></Button>
                <span
                    v-if="errors[`downloads.${index}`]"
                    class="text-destructive"
                    >{{ errors[`downloads.${index}`] }}</span
                >
            </li>
        </ul>
        <p v-if="errors.downloads" class="text-sm text-destructive">
            {{ errors.downloads }}
        </p>
        <Button type="button" variant="outline" size="sm" @click="open = true">
            <Plus />{{ t('shop.downloads.add') }}
        </Button>
        <div class="grid max-w-md grid-cols-2 gap-3">
            <FormField
                :label="t('shop.downloads.days')"
                :error="errors.download_days"
                v-slot="{ field }"
            >
                <Input
                    v-bind="field"
                    :model-value="days ?? ''"
                    inputmode="numeric"
                    :placeholder="String(defaults.days)"
                    @update:model-value="
                        (value) => (days = numberOrNull(value))
                    "
                />
            </FormField>
            <FormField
                :label="t('shop.downloads.count')"
                :error="errors.download_count"
                v-slot="{ field }"
            >
                <Input
                    v-bind="field"
                    :model-value="count ?? ''"
                    inputmode="numeric"
                    :placeholder="String(defaults.count)"
                    @update:model-value="
                        (value) => (count = numberOrNull(value))
                    "
                />
            </FormField>
        </div>
        <p class="text-xs text-muted-foreground">
            {{ t('shop.downloads.defaults', defaults) }}
        </p>
        <MediaPicker
            v-model:open="open"
            multiple
            @pick="
                (items) => {
                    items.forEach((picked) => {
                        context.media[picked.id] = picked;

                        if (!files.includes(picked.id)) {
                            files.push(picked.id);
                        }
                    });
                }
            "
        />
    </div>
</template>
