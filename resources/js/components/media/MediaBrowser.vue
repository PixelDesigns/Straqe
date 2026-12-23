<script setup lang="ts">
import { Check, LayoutGrid, List, Search, Upload } from '@lucide/vue';
import { useDebounceFn, useLocalStorage } from '@vueuse/core';
import {
    computed,
    onBeforeUnmount,
    reactive,
    ref,
    useTemplateRef,
    watch,
} from 'vue';
import FolderTree from '@/components/media/FolderTree.vue';
import MediaThumb from '@/components/media/MediaThumb.vue';
import UploadList from '@/components/media/UploadList.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useFormats } from '@/composables/useFormats';
import { useUploads } from '@/composables/useUploads';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { formatBytes } from '@/lib/media';
import { urls } from '@/lib/urls';
import type {
    MediaFilters,
    MediaFolder,
    MediaKind,
    MediaPage,
    MediaSummary,
    UploadOptions,
} from '@/types/media';

type Loaded = MediaPage & { folders: MediaFolder[]; upload: UploadOptions };

/**
 * The library itself: on its own page ("library") and in the picker
 * ("pick"), where a click selects instead of opening the details.
 */
const props = withDefaults(
    defineProps<{
        mode: 'library' | 'pick';
        multiple?: boolean;
        /** Kinds a media field takes, empty for all. */
        accept?: MediaKind[];
        initial?: Loaded & { filters: MediaFilters };
    }>(),
    { multiple: true, accept: () => [], initial: undefined },
);
const emit = defineEmits<{
    open: [item: MediaSummary];
    filters: [filters: MediaFilters];
}>();
const selected = defineModel<string[]>('selected', { default: () => [] });

const formats = useFormats();
const filters = reactive<MediaFilters>(
    props.initial?.filters ?? { folder: null, kind: null, q: '' },
);
const items = ref<MediaSummary[]>(props.initial?.items ?? []);
const folders = ref<MediaFolder[]>(props.initial?.folders ?? []);
const upload = ref<UploadOptions>(
    props.initial?.upload ?? {
        allowed: [],
        max_bytes: 0,
        chunk_bytes: 0,
        can: { upload: false, edit: false, delete: false },
    },
);
const page = ref(props.initial?.page ?? 1);
const lastPage = ref(props.initial?.last_page ?? 1);
const total = ref(props.initial?.total ?? 0);
const loading = ref(false);
const view = useLocalStorage<'grid' | 'list'>('cms.media.view', 'grid');
/** Items picked here, kept when the list changes, for the picker. */
const known = new Map<string, MediaSummary>();

const kindOptions = computed(() => {
    const kinds: MediaKind[] = props.accept.length
        ? props.accept
        : ['image', 'video', 'audio', 'document', 'font'];

    return [
        ...(kinds.length > 1
            ? [{ value: '', label: t('media.all_kinds') }]
            : []),
        ...kinds.map((kind) => ({
            value: kind,
            label: t(`media.kinds.${kind}`),
        })),
    ];
});
const folderOptions = computed(() => [
    { value: '', label: t('media.all_folders') },
    { value: 'root', label: t('media.no_folder') },
    ...folders.value.map((folder) => ({
        value: folder.id,
        label: `${'– '.repeat(folder.depth)}${folder.name}`,
    })),
]);
const kindModel = computed({
    get: () => filters.kind ?? '',
    set: (value: string) =>
        (filters.kind = (value || null) as MediaKind | null),
});
const folderModel = computed({
    get: () => filters.folder ?? '',
    set: (value: string) => (filters.folder = value || null),
});

/** Only the files used nowhere (M11.4), to clean up. */
const unused = ref(false);
let lastRequest = 0;

async function load(append = false): Promise<void> {
    const request = ++lastRequest;
    const parameters = new URLSearchParams({
        q: filters.q,
        page: String(append ? page.value + 1 : 1),
    });

    if (filters.folder) {
        parameters.set('folder', filters.folder);
    }

    if (unused.value) {
        parameters.set('unused', '1');
    }

    if (filters.kind) {
        parameters.set('kind', filters.kind);
    } else {
        props.accept.forEach((kind) => parameters.append('kinds[]', kind));
    }

    loading.value = true;
    const result = await requestJson<Loaded>(
        'GET',
        `${urls.mediaBrowse}?${parameters.toString()}`,
    );

    // An older answer may come later than a newer one.
    if (request !== lastRequest) {
        return;
    }

    loading.value = false;

    if (result.ok) {
        items.value = append
            ? [...items.value, ...result.data.items]
            : result.data.items;
        page.value = result.data.page;
        lastPage.value = result.data.last_page;
        total.value = result.data.total;
        folders.value = result.data.folders;
        upload.value = result.data.upload;
    }
}

const reloadSoon = useDebounceFn(() => load(), 250);

watch(
    () => [filters.folder, filters.kind, filters.q, unused.value],
    () => {
        emit('filters', { ...filters });
        void reloadSoon();
    },
);

if (!props.initial) {
    void load();
}

// --- Selection ---------------------------------------------------------------

function toggle(item: MediaSummary): void {
    known.set(item.id, item);

    if (!props.multiple) {
        selected.value = selected.value[0] === item.id ? [] : [item.id];

        return;
    }

    selected.value = selected.value.includes(item.id)
        ? selected.value.filter((id) => id !== item.id)
        : [...selected.value, item.id];
}

function activate(item: MediaSummary): void {
    if (props.mode === 'pick') {
        toggle(item);
    } else {
        emit('open', item);
    }
}

/** The picked files in the order they were picked. */
function selectedItems(): MediaSummary[] {
    return selected.value
        .map(
            (id) => items.value.find((item) => item.id === id) ?? known.get(id),
        )
        .filter((item): item is MediaSummary => item !== undefined);
}

// --- Uploading ---------------------------------------------------------------

const uploads = useUploads(
    () => upload.value,
    () => ({
        folder_id:
            filters.folder && filters.folder !== 'root' ? filters.folder : null,
    }),
    (media, duplicate) => {
        items.value = [
            media,
            ...items.value.filter((item) => item.id !== media.id),
        ];

        if (!duplicate) {
            total.value++;
        }

        if (props.mode === 'pick' && !selected.value.includes(media.id)) {
            toggle(media);
        }
    },
);
const fileInput = useTemplateRef('fileInput');
const dragging = ref(0);

function dropped(event: DragEvent): void {
    dragging.value = 0;

    if (upload.value.can.upload && event.dataTransfer?.files.length) {
        uploads.add(Array.from(event.dataTransfer.files));
    }
}

function chosen(event: Event): void {
    const input = event.target as HTMLInputElement;
    uploads.add(Array.from(input.files ?? []));
    input.value = '';
}

const accepted = computed(() =>
    upload.value.allowed.map((extension) => `.${extension}`).join(','),
);

// --- Processing images -------------------------------------------------------

/** Asks every few seconds about images that are still being resized. */
let timer: ReturnType<typeof setTimeout> | undefined;

async function poll(): Promise<void> {
    const waiting = items.value.filter((item) => item.status === 'pending');

    if (waiting.length === 0) {
        return;
    }

    const parameters = new URLSearchParams();
    waiting
        .slice(0, 100)
        .forEach((item) => parameters.append('ids[]', item.id));
    const result = await requestJson<MediaSummary[]>(
        'GET',
        `${urls.mediaStatus}?${parameters.toString()}`,
    );

    if (result.ok) {
        result.data.forEach(replace);
    }

    timer = setTimeout(poll, 3000);
}

watch(
    () => items.value.some((item) => item.status === 'pending'),
    (waiting) => {
        clearTimeout(timer);

        if (waiting) {
            timer = setTimeout(poll, 3000);
        }
    },
    { immediate: true },
);
onBeforeUnmount(() => clearTimeout(timer));

function replace(changed: MediaSummary): void {
    items.value = items.value.map((item) =>
        item.id === changed.id ? { ...item, ...changed } : item,
    );
}

function remove(ids: string[]): void {
    items.value = items.value.filter((item) => !ids.includes(item.id));
    selected.value = selected.value.filter((id) => !ids.includes(id));
    total.value = Math.max(0, total.value - ids.length);
}

defineExpose({
    reload: () => load(),
    replace,
    remove,
    selectedItems,
    folders,
    uploads,
    openFileDialog: () => fileInput.value?.click(),
});
</script>

<template>
    <div
        class="relative flex min-h-0 flex-1 flex-col gap-4"
        :class="{
            'lg:grid lg:grid-cols-[14rem_minmax(0,1fr)] lg:items-start':
                mode === 'library',
        }"
        @dragenter.prevent="dragging++"
        @dragover.prevent
        @dragleave="dragging = Math.max(0, dragging - 1)"
        @drop.prevent="dropped"
    >
        <FolderTree
            v-if="mode === 'library'"
            v-model:active="filters.folder"
            :folders="folders"
            :can-edit="upload.can.edit"
            class="hidden lg:block"
            @changed="(changed) => (folders = changed)"
        />

        <div class="flex min-h-0 flex-col gap-4">
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative min-w-48 flex-1">
                    <Search
                        class="pointer-events-none absolute top-2.5 left-3 size-4 text-muted-foreground"
                    />
                    <Input
                        v-model="filters.q"
                        type="search"
                        :placeholder="t('media.search')"
                        :aria-label="t('media.search')"
                        class="pl-9"
                    />
                </div>
                <!-- The wrapper hides the arrow too, the select alone would leave it. -->
                <div :class="{ 'lg:hidden': mode === 'library' }">
                    <NativeSelect
                        v-model="folderModel"
                        :options="folderOptions"
                        :aria-label="t('media.folder_filter')"
                        class="w-44"
                    />
                </div>
                <NativeSelect
                    v-if="kindOptions.length > 1"
                    v-model="kindModel"
                    :options="kindOptions"
                    :aria-label="t('media.kind_filter')"
                    class="w-40"
                />
                <label
                    v-if="mode === 'library'"
                    class="flex items-center gap-2 text-sm text-muted-foreground"
                >
                    <input v-model="unused" type="checkbox" class="size-4" />
                    {{ t('media.unused_only') }}
                </label>
                <div
                    role="group"
                    :aria-label="t('media.view')"
                    class="flex rounded-md border"
                >
                    <Button
                        v-for="option in [
                            {
                                value: 'grid',
                                icon: LayoutGrid,
                                label: t('media.grid'),
                            },
                            {
                                value: 'list',
                                icon: List,
                                label: t('media.list'),
                            },
                        ] as const"
                        :key="option.value"
                        variant="ghost"
                        size="icon"
                        class="aria-pressed:bg-primary aria-pressed:text-primary-foreground"
                        :aria-pressed="view === option.value"
                        :title="option.label"
                        :aria-label="option.label"
                        @click="view = option.value"
                    >
                        <component :is="option.icon" />
                    </Button>
                </div>
                <template v-if="upload.can.upload">
                    <Button @click="fileInput?.click()">
                        <Upload />
                        {{ t('media.upload') }}
                    </Button>
                    <input
                        ref="fileInput"
                        type="file"
                        multiple
                        class="hidden"
                        :accept="accepted"
                        @change="chosen"
                    />
                </template>
            </div>

            <slot name="toolbar" />

            <UploadList
                v-if="uploads.items.value.length"
                :items="uploads.items.value"
                :done="uploads.done.value"
                :busy="uploads.busy.value"
                @clear="uploads.clearFinished()"
            />

            <p
                v-if="items.length === 0 && !loading"
                class="rounded-lg border border-dashed px-4 py-12 text-center text-sm text-muted-foreground"
            >
                {{ t('media.empty') }}
                <template v-if="upload.can.upload">
                    <br />
                    {{ t('media.drop_hint') }}
                </template>
            </p>

            <ul
                v-else-if="view === 'grid'"
                class="grid grid-cols-[repeat(auto-fill,minmax(8.5rem,1fr))] gap-3"
            >
                <li v-for="item in items" :key="item.id" class="group relative">
                    <button
                        type="button"
                        class="block w-full overflow-hidden rounded-lg border text-left outline-none focus-visible:ring-[3px] focus-visible:ring-ring"
                        :class="{
                            'ring-2 ring-primary': selected.includes(item.id),
                        }"
                        :aria-pressed="
                            mode === 'pick'
                                ? selected.includes(item.id)
                                : undefined
                        "
                        @click="activate(item)"
                    >
                        <div class="aspect-square">
                            <MediaThumb :item="item" />
                        </div>
                        <p class="truncate border-t px-2 py-1.5 text-xs">
                            {{ item.name }}
                        </p>
                    </button>
                    <div
                        v-if="
                            mode === 'library' &&
                            (upload.can.edit || upload.can.delete)
                        "
                        class="absolute top-1 left-1 flex size-7 items-center justify-center rounded bg-background/90 opacity-0 group-focus-within:opacity-100 group-hover:opacity-100 [@media(pointer:coarse)]:opacity-100"
                        :class="{ 'opacity-100': selected.includes(item.id) }"
                    >
                        <Checkbox
                            :model-value="selected.includes(item.id)"
                            :aria-label="t('media.select', { name: item.name })"
                            @update:model-value="toggle(item)"
                        />
                    </div>
                    <span
                        v-else-if="
                            mode === 'pick' && selected.includes(item.id)
                        "
                        class="absolute top-1.5 right-1.5 flex size-6 items-center justify-center rounded-full bg-primary text-primary-foreground"
                    >
                        <Check class="size-4" />
                    </span>
                </li>
            </ul>

            <div v-else class="overflow-x-auto rounded-lg border">
                <table class="w-full text-sm">
                    <thead
                        class="border-b bg-muted/50 text-left text-muted-foreground"
                    >
                        <tr>
                            <th class="w-10 px-3 py-2">
                                <span class="sr-only">{{
                                    t('common.selected', {
                                        count: selected.length,
                                    })
                                }}</span>
                            </th>
                            <th class="px-3 py-2 font-medium">
                                {{ t('media.name') }}
                            </th>
                            <th
                                class="hidden px-3 py-2 font-medium sm:table-cell"
                            >
                                {{ t('media.kind') }}
                            </th>
                            <th
                                class="hidden px-3 py-2 font-medium md:table-cell"
                            >
                                {{ t('media.size') }}
                            </th>
                            <th
                                class="hidden px-3 py-2 font-medium md:table-cell"
                            >
                                {{ t('media.date') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="item in items"
                            :key="item.id"
                            class="border-b last:border-0 hover:bg-muted/40"
                            :class="{ 'bg-accent': selected.includes(item.id) }"
                        >
                            <td class="px-3 py-2">
                                <Checkbox
                                    v-if="
                                        mode === 'pick' ||
                                        upload.can.edit ||
                                        upload.can.delete
                                    "
                                    :model-value="selected.includes(item.id)"
                                    :aria-label="
                                        t('media.select', { name: item.name })
                                    "
                                    @update:model-value="toggle(item)"
                                />
                            </td>
                            <td class="px-3 py-2">
                                <button
                                    type="button"
                                    class="flex items-center gap-3 text-left hover:underline"
                                    @click="activate(item)"
                                >
                                    <span
                                        class="size-10 shrink-0 overflow-hidden rounded"
                                    >
                                        <MediaThumb :item="item" />
                                    </span>
                                    <span class="truncate">{{
                                        item.name
                                    }}</span>
                                </button>
                            </td>
                            <td
                                class="hidden px-3 py-2 text-muted-foreground uppercase sm:table-cell"
                            >
                                {{ item.extension }}
                                <template v-if="item.width && item.height">
                                    · {{ item.width }} × {{ item.height }}
                                </template>
                            </td>
                            <td
                                class="hidden px-3 py-2 text-muted-foreground md:table-cell"
                            >
                                {{
                                    item.size === undefined
                                        ? ''
                                        : formatBytes(item.size)
                                }}
                            </td>
                            <td
                                class="hidden px-3 py-2 text-muted-foreground md:table-cell"
                            >
                                {{
                                    item.created_at
                                        ? formats.date(item.created_at)
                                        : ''
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                class="flex items-center justify-between gap-4 text-sm text-muted-foreground"
            >
                <span>{{ t('media.count', { count: total }) }}</span>
                <Spinner v-if="loading" />
                <Button
                    v-else-if="page < lastPage"
                    variant="outline"
                    @click="load(true)"
                >
                    {{ t('media.load_more') }}
                </Button>
            </div>
        </div>

        <div
            v-if="dragging > 0 && upload.can.upload"
            class="pointer-events-none absolute inset-0 z-20 flex items-center justify-center rounded-lg border-2 border-dashed border-primary bg-background/80 text-lg font-medium"
        >
            <Upload class="mr-2 size-5" />
            {{ t('media.drop_here') }}
        </div>
    </div>
</template>
