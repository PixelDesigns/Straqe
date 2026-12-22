<script setup lang="ts">
import { computed, ref, useTemplateRef } from 'vue';
import { toast } from 'vue-sonner';
import MediaBrowser from '@/components/media/MediaBrowser.vue';
import MediaDetails from '@/components/media/MediaDetails.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { confirm } from '@/composables/useConfirm';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type {
    MediaFilters,
    MediaFolder,
    MediaPage,
    MediaSummary,
    UploadOptions,
} from '@/types/media';

defineOptions({
    layout: { breadcrumbs: [{ title: t('media.title'), href: urls.media }] },
});

const props = defineProps<{
    folders: MediaFolder[];
    filters: MediaFilters;
    page: MediaPage;
    upload: UploadOptions;
}>();

const browser = useTemplateRef('browser');
const selected = ref<string[]>([]);
const opened = ref<string | null>(null);
const target = ref('');
const folders = computed(() => browser.value?.folders ?? props.folders);
const targetOptions = computed(() => [
    { value: '', label: t('media.no_folder') },
    ...folders.value.map((folder) => ({
        value: folder.id,
        label: `${'– '.repeat(folder.depth)}${folder.name}`,
    })),
]);

/** Keeps the filters in the address, so going back finds them again. */
function remember(filters: MediaFilters): void {
    const query = new URLSearchParams();
    Object.entries(filters).forEach(
        ([key, value]) => value && query.set(key, value),
    );
    const search = query.toString();
    window.history.replaceState(
        window.history.state,
        '',
        `${urls.media}${search ? `?${search}` : ''}`,
    );
}

async function move(): Promise<void> {
    const result = await requestJson<{ moved: number }>(
        'POST',
        urls.mediaMove,
        {
            ids: selected.value,
            folder_id: target.value || null,
        },
    );

    if (result.ok) {
        toast.success(t('media.moved', { count: result.data.moved }));
        selected.value = [];
        void browser.value?.reload();
    } else {
        toast.error(result.message ?? t('common.error_title'));
    }
}

async function removeSelected(): Promise<void> {
    const confirmed = await confirm({
        title: t('media.delete_title'),
        text: t('media.delete_text', { count: selected.value.length }),
        button: t('common.delete'),
        destructive: true,
    });

    if (!confirmed) {
        return;
    }

    const result = await requestJson<{ deleted: string[]; in_use: string[] }>(
        'POST',
        urls.mediaDeleteMany,
        { ids: selected.value },
    );

    if (!result.ok) {
        toast.error(result.message ?? t('common.error_title'));

        return;
    }

    browser.value?.remove(result.data.deleted);

    if (result.data.deleted.length) {
        toast.success(
            t('media.deleted', { count: result.data.deleted.length }),
        );
    }

    if (result.data.in_use.length) {
        toast.warning(
            t('media.in_use_many', { names: result.data.in_use.join(', ') }),
            { duration: 10000 },
        );
    }
}

function changed(media: MediaSummary): void {
    browser.value?.replace(media);
}

function deleted(id: string): void {
    browser.value?.remove([id]);
    opened.value = null;
}
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 px-4 py-6">
        <PageHeader
            :title="t('media.title')"
            :description="t('media.description')"
        />

        <MediaBrowser
            ref="browser"
            v-model:selected="selected"
            mode="library"
            :initial="{ ...page, folders, upload, filters }"
            @open="(item) => (opened = item.id)"
            @filters="remember"
        >
            <template #toolbar>
                <div
                    v-if="selected.length"
                    class="flex flex-wrap items-center gap-2 rounded-lg border bg-muted/40 p-2 text-sm"
                >
                    <span class="px-1 font-medium">
                        {{ t('media.selected', { count: selected.length }) }}
                    </span>
                    <template v-if="upload.can.edit">
                        <NativeSelect
                            v-model="target"
                            :options="targetOptions"
                            :aria-label="t('media.folder')"
                            class="w-48"
                        />
                        <Button variant="outline" size="sm" @click="move">
                            {{ t('media.move') }}
                        </Button>
                    </template>
                    <Button
                        v-if="upload.can.delete"
                        variant="destructive"
                        size="sm"
                        @click="removeSelected"
                    >
                        {{ t('media.delete') }}
                    </Button>
                    <Button variant="ghost" size="sm" @click="selected = []">
                        {{ t('media.clear_selection') }}
                    </Button>
                </div>
            </template>
        </MediaBrowser>

        <MediaDetails
            :id="opened"
            :folders="folders"
            :upload="upload"
            @changed="changed"
            @deleted="deleted"
            @close="opened = null"
        />
    </div>
</template>
