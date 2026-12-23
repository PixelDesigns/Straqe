<script setup lang="ts">
import { Search } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import {
    ListboxContent,
    ListboxFilter,
    ListboxItem,
    ListboxRoot,
} from 'reka-ui';
import { ref, watch } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { EntryOption } from '@/types/content';

const props = defineProps<{ types?: string[]; exclude?: string[] }>();
const emit = defineEmits<{ pick: [entry: EntryOption] }>();
const open = defineModel<boolean>('open', { required: true });

const query = ref('');
const results = ref<EntryOption[]>([]);
let lastRequest = 0;

async function load(): Promise<void> {
    const request = ++lastRequest;
    const parameters = new URLSearchParams({ q: query.value });
    props.types?.forEach((type) => parameters.append('types[]', type));
    const result = await requestJson<{ entries: EntryOption[] }>(
        'GET',
        `${urls.contentLookup}?${parameters.toString()}`,
    );

    // An older answer may come later than a newer one.
    if (result.ok && request === lastRequest) {
        results.value = result.data.entries.filter(
            (entry) => !props.exclude?.includes(entry.id),
        );
    }
}

watch(query, useDebounceFn(load, 200));
watch(open, (isOpen) => {
    if (isOpen) {
        query.value = '';
        void load();
    }
});

function pick(entry: EntryOption): void {
    emit('pick', entry);
    open.value = false;
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="gap-0 overflow-hidden p-0 sm:max-w-lg">
            <DialogTitle class="sr-only">
                {{ t('fields.pick_entry') }}
            </DialogTitle>
            <DialogDescription class="sr-only">
                {{ t('fields.pick_help') }}
            </DialogDescription>
            <ListboxRoot highlight-on-hover>
                <div class="flex items-center gap-2 border-b px-4">
                    <Search class="size-4 shrink-0 text-muted-foreground" />
                    <ListboxFilter
                        v-model="query"
                        auto-focus
                        :placeholder="t('fields.pick_help')"
                        class="h-12 w-full bg-transparent pr-8 text-sm outline-none placeholder:text-muted-foreground"
                    />
                </div>
                <ListboxContent class="max-h-80 overflow-y-auto p-2">
                    <p
                        v-if="results.length === 0"
                        class="py-6 text-center text-sm text-muted-foreground"
                    >
                        {{ t('common.no_results') }}
                    </p>
                    <ListboxItem
                        v-for="entry in results"
                        :key="entry.id"
                        :value="entry.id"
                        class="flex cursor-pointer items-center justify-between gap-3 rounded-md px-2 py-2 text-sm outline-none data-highlighted:bg-accent data-highlighted:text-accent-foreground"
                        @select="pick(entry)"
                    >
                        <span class="truncate">{{ entry.title }}</span>
                        <span class="shrink-0 text-muted-foreground">
                            {{ entry.type }}
                        </span>
                    </ListboxItem>
                </ListboxContent>
            </ListboxRoot>
        </DialogContent>
    </Dialog>
</template>
