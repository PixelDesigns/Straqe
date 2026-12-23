<script setup lang="ts">
import { ref, useTemplateRef, watch } from 'vue';
import MediaBrowser from '@/components/media/MediaBrowser.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { t } from '@/lib/i18n';
import type { MediaKind, MediaSummary } from '@/types/media';

/** Choose from the library or upload new files, for fields and rich text. */
const props = withDefaults(
    defineProps<{ multiple?: boolean; accept?: MediaKind[] }>(),
    { multiple: false, accept: () => [] },
);
const emit = defineEmits<{ pick: [items: MediaSummary[]] }>();
const open = defineModel<boolean>('open', { required: true });

const browser = useTemplateRef('browser');
const selected = ref<string[]>([]);

watch(open, (isOpen) => {
    if (isOpen) {
        selected.value = [];
    }
});

function pick(): void {
    const items = browser.value?.selectedItems() ?? [];

    // Before it closes: whoever opened it for one of several fields still knows for which.
    if (items.length) {
        emit('pick', items);
    }

    open.value = false;
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="flex max-h-[90vh] flex-col gap-4 sm:max-w-5xl"
            @drop.prevent
        >
            <DialogHeader>
                <DialogTitle>
                    {{
                        t(
                            props.multiple
                                ? 'media.pick_many_title'
                                : 'media.pick_title',
                        )
                    }}
                </DialogTitle>
                <DialogDescription>{{
                    t('media.pick_help')
                }}</DialogDescription>
            </DialogHeader>
            <div class="-mx-6 min-h-0 flex-1 overflow-y-auto px-6 py-1">
                <MediaBrowser
                    v-if="open"
                    ref="browser"
                    v-model:selected="selected"
                    mode="pick"
                    :multiple="props.multiple"
                    :accept="props.accept"
                />
            </div>
            <DialogFooter>
                <Button variant="outline" @click="open = false">
                    {{ t('common.cancel') }}
                </Button>
                <Button :disabled="selected.length === 0" @click="pick">
                    {{
                        props.multiple && selected.length > 1
                            ? t('media.pick_count', { count: selected.length })
                            : t('media.pick')
                    }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
