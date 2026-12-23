<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Copy,
    ExternalLink,
    Link2,
    LockKeyhole,
    RefreshCw,
    Trash2,
} from '@lucide/vue';
import { computed, ref, useTemplateRef, watch } from 'vue';
import { toast } from 'vue-sonner';
import StatusBadge from '@/components/content/StatusBadge.vue';
import FormField from '@/components/FormField.vue';
import MediaThumb from '@/components/media/MediaThumb.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { confirm } from '@/composables/useConfirm';
import { copyToClipboard } from '@/composables/useCopy';
import { useFormats } from '@/composables/useFormats';
import { useUploads } from '@/composables/useUploads';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { focalFromClick, formatBytes } from '@/lib/media';
import { urls } from '@/lib/urls';
import type { EntryStatus } from '@/types/content';
import type {
    MediaDetails,
    MediaFolder,
    MediaSummary,
    UploadOptions,
} from '@/types/media';

const props = defineProps<{
    id: string | null;
    folders: MediaFolder[];
    upload: UploadOptions;
}>();
const emit = defineEmits<{
    changed: [media: MediaSummary];
    deleted: [id: string];
    close: [];
}>();

const formats = useFormats();
const details = ref<MediaDetails | null>(null);
const shareDays = ref(7);
const shared = ref<string | null>(null);

/** A link to a protected file that works without signing in, until it expires (M11.4). */
async function share(): Promise<void> {
    if (!details.value) {
        return;
    }

    const result = await requestJson<{ url: string }>(
        'POST',
        `${urls.media}/${details.value.id}/share`,
        { days: shareDays.value },
    );

    if (result.ok) {
        shared.value = result.data.url;
        await copyToClipboard(result.data.url);
    } else {
        toast.error(result.message ?? t('common.error_title'));
    }
}
const form = ref({ alt: '', title: '', caption: '', folder: '' });
const focal = ref<[number, number] | null>(null);
const saving = ref(false);
const canEdit = computed(() => props.upload.can.edit);
const canFocus = computed(
    () =>
        canEdit.value &&
        details.value?.kind === 'image' &&
        details.value.extension !== 'svg',
);
const folderOptions = computed(() => [
    { value: '', label: t('media.no_folder') },
    ...props.folders.map((folder) => ({
        value: folder.id,
        label: `${'– '.repeat(folder.depth)}${folder.name}`,
    })),
]);
const absoluteUrl = computed(() =>
    details.value
        ? new URL(details.value.url, window.location.origin).href
        : '',
);

async function load(id: string): Promise<void> {
    const result = await requestJson<MediaDetails>('GET', urls.mediaItem(id));

    if (result.ok && props.id === id) {
        show(result.data);
    }
}

function show(data: MediaDetails): void {
    details.value = data;
    form.value = {
        alt: data.alt,
        title: data.title,
        caption: data.caption,
        folder: data.folder_id ?? '',
    };
    focal.value = data.focal;
}

watch(
    () => props.id,
    (id) => {
        details.value = null;

        if (id) {
            void load(id);
        }
    },
    { immediate: true },
);

async function save(): Promise<void> {
    if (!details.value) {
        return;
    }

    saving.value = true;
    const result = await requestJson<MediaDetails>(
        'PUT',
        urls.mediaItem(details.value.id),
        {
            alt: form.value.alt,
            title: form.value.title,
            caption: form.value.caption,
            folder_id: form.value.folder || null,
            ...(canFocus.value ? { focal: focal.value } : {}),
        },
    );
    saving.value = false;

    if (result.ok) {
        show(result.data);
        emit('changed', result.data);
        toast.success(t('media.saved'));
    } else {
        toast.error(
            Object.values(result.errors)[0]?.[0] ??
                result.message ??
                t('common.error_title'),
        );
    }
}

/** The same point typed in, for who cannot click on the picture (WCAG 2.1.1). */
function setFocalAxis(axis: 0 | 1, typed: string | number): void {
    if (typed === '' || Number.isNaN(Number(typed))) {
        return;
    }

    const share = Math.min(100, Math.max(0, Number(typed))) / 100;
    const [x, y] = focal.value ?? [0.5, 0.5];
    focal.value = axis === 0 ? [share, y] : [x, share];
}

function setFocal(event: MouseEvent): void {
    const image = event.currentTarget as HTMLElement;
    const box = image.getBoundingClientRect();
    focal.value = focalFromClick(
        event.clientX - box.left,
        event.clientY - box.top,
        box.width,
        box.height,
    );
}

async function remove(): Promise<void> {
    const media = details.value;

    if (!media) {
        return;
    }

    const confirmed = await confirm({
        title: t('media.delete_one_title'),
        text: t('media.delete_one_text', { name: media.name }),
        button: t('common.delete'),
        destructive: true,
    });

    if (!confirmed) {
        return;
    }

    let result = await requestJson('DELETE', urls.mediaItem(media.id));

    if (!result.ok && result.status === 409) {
        const anyway = await confirm({
            title: t('media.in_use_title'),
            text: t('media.in_use_text', { message: result.message ?? '' }),
            button: t('media.delete_anyway'),
            destructive: true,
        });

        if (!anyway) {
            return;
        }

        result = await requestJson('DELETE', urls.mediaItem(media.id), {
            confirmed: true,
        });
    }

    if (result.ok) {
        emit('deleted', media.id);
        toast.success(t('media.deleted', { count: 1 }));
    } else {
        toast.error(result.message ?? t('common.error_title'));
    }
}

// --- Replacing the file ------------------------------------------------------

const replaceInput = useTemplateRef('replaceInput');
const replacing = useUploads(
    () => props.upload,
    () => ({}),
    (media) => {
        emit('changed', media);
        toast.success(t('media.replaced'));

        if (props.id) {
            void load(props.id);
        }
    },
);
const replaceError = computed(
    () =>
        replacing.items.value.find((item) => item.state === 'error')?.message ??
        null,
);

function replaceWith(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';

    if (file && details.value) {
        replacing.clearFinished();
        replacing.add([file], details.value.id);
    }
}
</script>

<template>
    <Sheet :open="id !== null" @update:open="(open) => !open && emit('close')">
        <SheetContent class="w-full gap-0 overflow-y-auto sm:max-w-lg">
            <SheetHeader class="border-b">
                <SheetTitle class="truncate pr-6">
                    {{ details?.name ?? t('media.details') }}
                </SheetTitle>
                <SheetDescription class="sr-only">
                    {{ t('media.details') }}
                </SheetDescription>
            </SheetHeader>

            <div v-if="!details" class="flex justify-center p-10">
                <Spinner />
            </div>

            <form v-else class="space-y-6 p-4" @submit.prevent="save">
                <div class="space-y-2">
                    <div
                        v-if="details.kind === 'image'"
                        class="relative mx-auto w-fit overflow-hidden rounded-lg border bg-muted"
                    >
                        <img
                            :src="details.url"
                            :alt="details.alt"
                            class="block max-h-80 w-auto max-w-full"
                            :class="{ 'cursor-crosshair': canFocus }"
                            @click="canFocus && setFocal($event)"
                        />
                        <span
                            v-if="canFocus && focal"
                            class="pointer-events-none absolute size-5 -translate-1/2 rounded-full border-2 border-white shadow-[0_0_0_2px_rgba(0,0,0,0.5)]"
                            :style="{
                                left: `${focal[0] * 100}%`,
                                top: `${focal[1] * 100}%`,
                            }"
                        />
                    </div>
                    <div
                        v-else
                        class="mx-auto h-40 w-40 overflow-hidden rounded-lg border"
                    >
                        <MediaThumb :item="details" />
                    </div>
                    <div
                        v-if="canFocus"
                        class="flex items-start justify-between gap-3 text-sm text-muted-foreground"
                    >
                        <p>
                            <span class="font-medium text-foreground"
                                >{{ t('media.focal') }}:</span
                            >
                            {{ t('media.focal_help') }}
                        </p>
                        <Button
                            v-if="focal"
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="focal = null"
                        >
                            {{ t('media.focal_reset') }}
                        </Button>
                    </div>
                    <div v-if="canFocus" class="flex items-end gap-3 text-sm">
                        <label
                            v-for="axis in [0, 1] as const"
                            :key="axis"
                            class="grid gap-1"
                        >
                            {{
                                t(
                                    axis === 0
                                        ? 'media.focal_x'
                                        : 'media.focal_y',
                                )
                            }}
                            <Input
                                type="number"
                                min="0"
                                max="100"
                                class="w-24"
                                :model-value="
                                    focal ? Math.round(focal[axis] * 100) : ''
                                "
                                @update:model-value="setFocalAxis(axis, $event)"
                            />
                        </label>
                    </div>
                </div>

                <p
                    v-if="details.note"
                    class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
                >
                    {{
                        t(
                            details.note === 'too_large'
                                ? 'media.note_too_large'
                                : 'media.note_unreadable',
                        )
                    }}
                </p>

                <fieldset :disabled="!canEdit" class="space-y-4">
                    <FormField
                        v-if="details.kind === 'image'"
                        :label="t('media.alt')"
                        :help="t('media.alt_help')"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="form.alt"
                            maxlength="500"
                        />
                    </FormField>
                    <FormField
                        :label="t('media.title_field')"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="form.title"
                            maxlength="255"
                        />
                    </FormField>
                    <FormField
                        v-if="details.kind === 'image'"
                        :label="t('media.caption')"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="form.caption"
                            maxlength="2000"
                        />
                    </FormField>
                    <FormField :label="t('media.folder')" v-slot="{ field }">
                        <NativeSelect
                            v-bind="field"
                            v-model="form.folder"
                            :options="folderOptions"
                        />
                    </FormField>
                    <Button v-if="canEdit" type="submit" :disabled="saving">
                        {{ t('common.save') }}
                    </Button>
                </fieldset>

                <section class="space-y-2 text-sm">
                    <h3 class="font-medium">{{ t('media.file_info') }}</h3>
                    <ul class="space-y-1 text-muted-foreground">
                        <li class="uppercase">
                            {{ details.extension }} ·
                            {{ formatBytes(details.size) }}
                            <template v-if="details.width && details.height">
                                ·
                                <span class="normal-case">{{
                                    t('media.dimensions', {
                                        width: details.width,
                                        height: details.height,
                                    })
                                }}</span>
                            </template>
                        </li>
                        <li v-if="details.original_name !== details.name">
                            {{
                                t('media.original_name', {
                                    name: details.original_name,
                                })
                            }}
                        </li>
                        <li>
                            {{
                                t('media.uploaded_at', {
                                    date: formats.dateTime(details.created_at),
                                })
                            }}
                        </li>
                        <li v-if="details.uploaded_by">
                            {{
                                t('media.uploaded_by', {
                                    name: details.uploaded_by,
                                })
                            }}
                        </li>
                    </ul>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="copyToClipboard(absoluteUrl)"
                        >
                            <Copy />
                            {{ t('media.copy_url') }}
                        </Button>
                        <Button variant="outline" size="sm" as-child>
                            <a
                                :href="details.url"
                                target="_blank"
                                rel="noopener"
                            >
                                <ExternalLink />
                                {{ t('media.open_file') }}
                            </a>
                        </Button>
                    </div>
                </section>

                <section
                    v-if="Object.keys(details.variants).length"
                    class="space-y-2 text-sm"
                >
                    <h3 class="font-medium">{{ t('media.variants') }}</h3>
                    <ul class="flex flex-wrap gap-1.5">
                        <li
                            v-for="(variant, name) in details.variants"
                            :key="name"
                        >
                            <Badge
                                variant="outline"
                                :title="
                                    Object.keys(variant.files)
                                        .join(', ')
                                        .toUpperCase()
                                "
                            >
                                {{ name }} · {{ variant.width }}×{{
                                    variant.height
                                }}
                            </Badge>
                        </li>
                    </ul>
                </section>

                <section class="space-y-2 text-sm">
                    <h3 class="font-medium">{{ t('media.usages') }}</h3>
                    <p
                        v-if="details.usages.length === 0"
                        class="text-muted-foreground"
                    >
                        {{ t('media.no_usages') }}
                    </p>
                    <ul v-else class="divide-y rounded-md border">
                        <li
                            v-for="usage in details.usages"
                            :key="usage.id"
                            class="flex items-center justify-between gap-3 px-3 py-2"
                        >
                            <div class="min-w-0">
                                <Link
                                    :href="usage.url"
                                    class="block truncate font-medium hover:underline"
                                >
                                    {{ usage.title }}
                                </Link>
                                <p class="truncate text-muted-foreground">
                                    {{ usage.type_label }} ·
                                    {{ usage.fields.join(', ') }}
                                </p>
                            </div>
                            <StatusBadge
                                :status="usage.status as EntryStatus"
                            />
                        </li>
                    </ul>
                </section>

                <section
                    v-if="details.protected"
                    class="space-y-2 border-t pt-4 text-sm"
                >
                    <p class="flex items-center gap-1.5 font-medium">
                        <LockKeyhole class="size-4 text-amber-600" />
                        {{ t('media.protected_file') }}
                    </p>
                    <p class="text-muted-foreground">
                        {{ t('media.protected_help') }}
                    </p>
                    <div
                        v-if="canEdit"
                        class="flex flex-wrap items-center gap-2"
                    >
                        <NativeSelect
                            v-model="shareDays"
                            :aria-label="t('media.share_days')"
                            :options="
                                [1, 7, 30].map((days) => ({
                                    value: days,
                                    label: t('media.share_for', {
                                        days: String(days),
                                    }),
                                }))
                            "
                            class="w-36"
                        />
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            @click="share"
                        >
                            <Link2 />
                            {{ t('media.share') }}
                        </Button>
                    </div>
                    <p v-if="shared" class="text-xs break-all">
                        <code class="rounded bg-muted px-1.5 py-0.5">{{
                            shared
                        }}</code>
                    </p>
                </section>

                <section
                    v-if="canEdit || upload.can.delete"
                    class="space-y-3 border-t pt-4 text-sm"
                >
                    <div v-if="canEdit && upload.can.upload" class="space-y-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="replacing.busy.value"
                            @click="replaceInput?.click()"
                        >
                            <Spinner v-if="replacing.busy.value" />
                            <RefreshCw v-else />
                            {{ t('media.replace') }}
                        </Button>
                        <input
                            ref="replaceInput"
                            type="file"
                            class="hidden"
                            @change="replaceWith"
                        />
                        <p class="text-muted-foreground">
                            {{ t('media.replace_help') }}
                        </p>
                        <p v-if="replaceError" class="text-destructive">
                            {{ replaceError }}
                        </p>
                    </div>
                    <Button
                        v-if="upload.can.delete"
                        type="button"
                        variant="destructive"
                        size="sm"
                        @click="remove"
                    >
                        <Trash2 />
                        {{ t('media.delete') }}
                    </Button>
                </section>
            </form>
        </SheetContent>
    </Sheet>
</template>
