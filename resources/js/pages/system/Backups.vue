<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Archive, Download, History, Trash2, Upload } from '@lucide/vue';
import { useIntervalFn } from '@vueuse/core';
import { computed, ref } from 'vue';
import NativeSelect from '@/components/NativeSelect.vue';
import BackupDestinations, {
    type BackupPlaces,
} from '@/components/system/BackupDestinations.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { requestJson, xsrfToken } from '@/lib/http';
import { confirm } from '@/composables/useConfirm';
import { useFormats } from '@/composables/useFormats';
import { t } from '@/lib/i18n';
import { formatBytes } from '@/lib/media';
import { urls } from '@/lib/urls';

type Kind = 'manual' | 'scheduled' | 'safety' | 'uploaded';
type Status = 'pending' | 'running' | 'done' | 'failed';
type Phase = 'start' | 'database' | 'files' | 'finish';

type CopyStatus = 'running' | 'done' | 'failed';
type PlaceKey = 's3' | 'ftp' | 'google' | 'dropbox';

const props = defineProps<{
    backups: {
        id: string;
        kind: Kind;
        status: Status;
        size: number | null;
        error: string | null;
        phase: Phase | 'done' | null;
        progress: number | null;
        by: string | null;
        /** Its copies elsewhere, by place (M14.3). */
        remote: Record<string, { status: CopyStatus; error: string | null }>;
        created_at: string;
        finished_at: string | null;
    }[];
    schedule: {
        schedule: 'off' | 'daily' | 'weekly';
        keep: number;
        encrypted: boolean;
    };
    free: number | null;
    destinations: BackupPlaces;
    can: { restore: boolean };
    /** The last restore, when it failed. */
    restore: { file: string; error: string } | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('backups.title'), href: urls.backups }],
    },
});

const formats = useFormats();
const form = useForm({
    schedule: props.schedule.schedule,
    keep: props.schedule.keep,
    password: '',
    remove_password: false,
});
const kinds: Record<Kind, string> = {
    manual: t('backups.kinds.manual'),
    scheduled: t('backups.kinds.scheduled'),
    safety: t('backups.kinds.safety'),
    uploaded: t('backups.kinds.uploaded'),
};
const statuses: Record<Status, string> = {
    pending: t('backups.statuses.pending'),
    running: t('backups.statuses.running'),
    done: t('backups.statuses.done'),
    failed: t('backups.statuses.failed'),
};
const phases: Record<Phase, string> = {
    start: t('backups.phases.start'),
    database: t('backups.phases.database'),
    files: t('backups.phases.files'),
    finish: t('backups.phases.finish'),
};
const copyStatuses: Record<CopyStatus, string> = {
    running: t('backups.remote.statuses.running'),
    done: t('backups.remote.statuses.done'),
    failed: t('backups.remote.statuses.failed'),
};
const placeNames: Record<PlaceKey, string> = {
    s3: t('backups.remote.names.s3'),
    ftp: t('backups.remote.names.ftp'),
    google: t('backups.remote.names.google'),
    dropbox: t('backups.remote.names.dropbox'),
};
const places: PlaceKey[] = ['s3', 'ftp', 'google', 'dropbox'];
const copying = computed(() =>
    props.backups.some((backup) =>
        Object.values(backup.remote).some((copy) => copy.status === 'running'),
    ),
);

function send(id: string, place: PlaceKey): void {
    router.post(
        `${urls.backups}/${id}/send/${place}`,
        {},
        { preserveScroll: true },
    );
}

const busy = computed(() =>
    props.backups.some(
        (backup) => backup.status === 'pending' || backup.status === 'running',
    ),
);

// While one is being made, the list looks again every few seconds.
useIntervalFn(() => {
    if (busy.value || copying.value) {
        router.reload({ only: ['backups'] });
    }
}, 4000);

const size = (bytes: number | null): string =>
    bytes === null ? '—' : formatBytes(bytes);

/* A backup from the computer, in 2 MB pieces (M14.2). */
const fileInput = ref<HTMLInputElement | null>(null);
const uploading = ref<number | null>(null);
const uploadError = ref<string | null>(null);
const CHUNK = 2 * 1024 * 1024;

async function upload(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';

    if (!file) {
        return;
    }

    uploadError.value = null;
    uploading.value = 0;

    for (let offset = 0; offset < file.size; offset += CHUNK) {
        const response = await fetch(
            `${urls.backups}/upload?offset=${offset}`,
            {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/octet-stream',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                body: file.slice(offset, offset + CHUNK),
            },
        ).catch(() => null);

        if (!response?.ok) {
            uploading.value = null;
            uploadError.value = t('backups.uploading', { percent: 0 });

            return;
        }

        uploading.value = Math.round(
            (100 * Math.min(file.size, offset + CHUNK)) / file.size,
        );
    }

    router.post(
        `${urls.backups}/uploaded`,
        {},
        {
            preserveScroll: true,
            onError: (errors) => (uploadError.value = errors.file ?? null),
            onFinish: () => (uploading.value = null),
        },
    );
}

/* Bringing one back: the password, then a page that waits (M14.2). */
const restoring = ref<(typeof props.backups)[number] | null>(null);
const password = ref('');
const restoreError = ref<string | null>(null);
const starting = ref(false);
const progress = ref<{
    status: 'running' | 'done' | 'failed';
    phase: string;
    progress: number;
    error: string | null;
} | null>(null);
let token = '';

const restorePhases: Record<string, string> = {
    safety: t('backups.restore_phases.safety'),
    check: t('backups.restore_phases.check'),
    tables: t('backups.restore_phases.tables'),
    database: t('backups.restore_phases.database'),
    migrate: t('backups.restore_phases.migrate'),
    files: t('backups.restore_phases.files'),
    swap: t('backups.restore_phases.swap'),
    finish: t('backups.restore_phases.finish'),
    done: t('backups.restore_phases.done'),
};

function openRestore(backup: (typeof props.backups)[number]): void {
    restoring.value = backup;
    password.value = '';
    restoreError.value = null;
}

async function startRestore(): Promise<void> {
    if (!restoring.value) {
        return;
    }

    starting.value = true;
    const response = await requestJson<{ token: string }>(
        'POST',
        `${urls.backups}/${restoring.value.id}/restore`,
        { password: password.value },
    );
    starting.value = false;

    if (!response.ok) {
        restoreError.value =
            response.errors.password?.[0] ??
            response.errors.backup?.[0] ??
            response.message ??
            null;

        return;
    }

    token = response.data.token;
    restoring.value = null;
    progress.value = {
        status: 'running',
        phase: 'safety',
        progress: 0,
        error: null,
    };
    poll.resume();
}

const poll = useIntervalFn(
    async () => {
        const response = await fetch(`${urls.restoreStatus}/${token}`, {
            headers: { Accept: 'application/json' },
        }).catch(() => null);

        if (response?.ok) {
            progress.value = (await response.json()) as NonNullable<
                typeof progress.value
            >;

            if (progress.value.status !== 'running') {
                poll.pause();
            }
        }
    },
    2000,
    { immediate: false },
);

function start(): void {
    router.post(`${urls.backups}`, {}, { preserveScroll: true });
}

async function remove(id: string, created: string): Promise<void> {
    if (
        await confirm({
            title: t('backups.delete_title'),
            text: t('backups.delete_text', {
                date: formats.dateTime(created),
            }),
            button: t('backups.delete'),
            destructive: true,
        })
    ) {
        router.delete(`${urls.backups}/${id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <div class="max-w-4xl space-y-8 px-4 py-6">
        <PageHeader
            :title="t('backups.title')"
            :description="t('backups.description')"
        >
            <div class="flex flex-wrap gap-2">
                <template v-if="can.restore">
                    <Button
                        variant="outline"
                        :disabled="uploading !== null"
                        @click="fileInput?.click()"
                    >
                        <Spinner v-if="uploading !== null" />
                        <Upload v-else />
                        {{
                            uploading === null
                                ? t('backups.upload')
                                : t('backups.uploading', { percent: uploading })
                        }}
                    </Button>
                    <input
                        ref="fileInput"
                        type="file"
                        accept=".zip,application/zip"
                        class="hidden"
                        @change="upload"
                    />
                </template>
                <Button :disabled="busy" @click="start">
                    <Archive />
                    {{ t('backups.now') }}
                </Button>
            </div>
        </PageHeader>

        <p v-if="uploadError" role="alert" class="text-sm text-destructive">
            {{ uploadError }}
        </p>
        <p
            v-if="restore && !progress"
            role="alert"
            class="rounded-lg border border-destructive/40 px-4 py-3 text-sm text-destructive"
        >
            {{
                t('backups.restore_failed_last', {
                    file: restore.file,
                    error: restore.error,
                })
            }}
        </p>

        <section
            v-if="progress"
            role="status"
            aria-live="polite"
            class="space-y-3 rounded-lg border p-5"
        >
            <h2 class="font-semibold">{{ t('backups.restoring_title') }}</h2>
            <template v-if="progress.status === 'running'">
                <p class="text-sm text-muted-foreground">
                    {{ t('backups.restoring_text') }}
                </p>
                <div class="h-2 overflow-hidden rounded-full bg-muted">
                    <div
                        class="h-full bg-primary transition-all"
                        :style="{ width: `${progress.progress}%` }"
                    />
                </div>
                <p class="text-sm">
                    {{ restorePhases[progress.phase] ?? progress.phase }}
                </p>
            </template>
            <template v-else-if="progress.status === 'done'">
                <p class="text-sm">{{ t('backups.restored') }}</p>
                <Button as-child>
                    <a :href="urls.login">{{ t('backups.login') }}</a>
                </Button>
            </template>
            <template v-else>
                <p class="text-sm text-destructive">
                    {{
                        t('backups.restore_failed', {
                            error: progress.error ?? '',
                        })
                    }}
                </p>
                <Button variant="outline" @click="router.reload()">
                    {{ t('backups.reload') }}
                </Button>
            </template>
        </section>

        <form
            class="grid gap-4 rounded-lg border p-5 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
            @submit.prevent="
                form.put(`${urls.backups}/schedule`, {
                    preserveScroll: true,
                    onSuccess: () => form.reset('password', 'remove_password'),
                })
            "
        >
            <label class="grid gap-1 text-sm">
                {{ t('backups.schedule') }}
                <NativeSelect
                    v-model="form.schedule"
                    :options="[
                        { value: 'off', label: t('backups.schedules.off') },
                        { value: 'daily', label: t('backups.schedules.daily') },
                        {
                            value: 'weekly',
                            label: t('backups.schedules.weekly'),
                        },
                    ]"
                />
            </label>
            <label class="grid gap-1 text-sm">
                {{ t('backups.keep') }}
                <Input
                    v-model.number="form.keep"
                    type="number"
                    min="1"
                    max="60"
                    :aria-invalid="!!form.errors.keep"
                />
            </label>
            <div class="grid gap-1 text-sm sm:col-span-3">
                <label class="grid gap-1" for="backup-password">
                    {{ t('backups.password') }}
                </label>
                <Input
                    id="backup-password"
                    v-model="form.password"
                    type="password"
                    autocomplete="new-password"
                    class="sm:max-w-sm"
                    :placeholder="
                        schedule.encrypted ? t('backups.password_set') : ''
                    "
                    aria-describedby="backup-password-help"
                    :aria-invalid="!!form.errors.password"
                />
                <p
                    v-if="form.errors.password"
                    role="alert"
                    class="text-xs text-destructive"
                >
                    {{ form.errors.password }}
                </p>
                <p
                    id="backup-password-help"
                    class="text-xs text-muted-foreground"
                >
                    {{ t('backups.password_help') }}
                </p>
                <label
                    v-if="schedule.encrypted"
                    class="flex items-center gap-2 text-sm"
                >
                    <input v-model="form.remove_password" type="checkbox" />
                    {{ t('backups.password_remove') }}
                </label>
            </div>
            <Button
                type="submit"
                variant="outline"
                :disabled="form.processing || !form.isDirty"
            >
                {{ t('backups.save') }}
            </Button>
            <p class="text-xs text-muted-foreground sm:col-span-3">
                {{ t('backups.keep_help') }} {{ t('backups.cron') }}
            </p>
        </form>

        <BackupDestinations :places="destinations" />

        <section class="space-y-3">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="text-sm font-semibold">{{ t('backups.list') }}</h2>
                <p v-if="free !== null" class="text-xs text-muted-foreground">
                    {{ t('backups.free', { size: size(free) }) }}
                </p>
            </div>
            <p v-if="!backups.length" class="text-sm text-muted-foreground">
                {{ t('backups.none') }}
            </p>
            <ul v-else class="divide-y rounded-lg border">
                <li
                    v-for="backup in backups"
                    :key="backup.id"
                    class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 text-sm"
                >
                    <div class="min-w-0 flex-1">
                        <p class="font-medium">
                            {{ formats.dateTime(backup.created_at) }}
                            <span class="font-normal text-muted-foreground">
                                · {{ kinds[backup.kind] }}
                                <template v-if="backup.by">
                                    · {{ backup.by }}</template
                                >
                            </span>
                        </p>
                        <p
                            v-if="backup.status === 'failed'"
                            class="text-destructive"
                        >
                            {{ statuses.failed }}: {{ backup.error }}
                        </p>
                        <ul
                            v-else-if="
                                backup.status === 'done' &&
                                (Object.keys(backup.remote).length ||
                                    places.some(
                                        (place) => destinations[place].enabled,
                                    ))
                            "
                            class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground"
                        >
                            <template v-for="place in places" :key="place">
                                <li
                                    v-if="
                                        backup.remote[place] ||
                                        destinations[place].enabled
                                    "
                                    class="flex items-center gap-1.5"
                                >
                                    <span
                                        v-if="backup.remote[place]"
                                        :class="
                                            backup.remote[place].status ===
                                            'failed'
                                                ? 'text-destructive'
                                                : ''
                                        "
                                    >
                                        {{ placeNames[place] }}:
                                        {{
                                            copyStatuses[
                                                backup.remote[place].status
                                            ]
                                        }}
                                        <template
                                            v-if="backup.remote[place].error"
                                        >
                                            – {{ backup.remote[place].error }}
                                        </template>
                                    </span>
                                    <button
                                        v-if="
                                            destinations[place].enabled &&
                                            (!backup.remote[place] ||
                                                backup.remote[place].status ===
                                                    'failed')
                                        "
                                        type="button"
                                        class="underline underline-offset-2 hover:text-foreground"
                                        @click="send(backup.id, place)"
                                    >
                                        {{
                                            backup.remote[place]
                                                ? t('backups.remote.again')
                                                : t('backups.remote.send', {
                                                      name: placeNames[place],
                                                  })
                                        }}
                                    </button>
                                </li>
                            </template>
                        </ul>
                        <div
                            v-else-if="backup.status !== 'done'"
                            class="mt-1 flex items-center gap-2 text-muted-foreground"
                        >
                            <div
                                class="h-1.5 w-40 overflow-hidden rounded-full bg-muted"
                                role="progressbar"
                                :aria-valuenow="backup.progress ?? 0"
                                aria-valuemin="0"
                                aria-valuemax="100"
                                :aria-label="statuses[backup.status]"
                            >
                                <div
                                    class="h-full bg-primary transition-all"
                                    :style="{
                                        width: `${backup.progress ?? 0}%`,
                                    }"
                                />
                            </div>
                            {{ statuses[backup.status] }}
                            <template
                                v-if="
                                    backup.phase &&
                                    backup.phase !== 'done' &&
                                    backup.status === 'running'
                                "
                            >
                                · {{ phases[backup.phase] }}</template
                            >
                        </div>
                    </div>
                    <span class="text-muted-foreground tabular-nums">
                        {{ size(backup.size) }}
                    </span>
                    <div class="flex gap-1">
                        <Button
                            v-if="backup.status === 'done'"
                            variant="outline"
                            size="sm"
                            as-child
                        >
                            <a :href="`${urls.backups}/${backup.id}/download`">
                                <Download />
                                {{ t('backups.download') }}
                            </a>
                        </Button>
                        <Button
                            v-if="can.restore && backup.status === 'done'"
                            variant="outline"
                            size="sm"
                            :disabled="busy || progress !== null"
                            @click="openRestore(backup)"
                        >
                            <History />
                            {{ t('backups.restore') }}
                        </Button>
                        <Button
                            v-if="
                                backup.status === 'done' ||
                                backup.status === 'failed'
                            "
                            variant="ghost"
                            size="icon"
                            :aria-label="t('backups.delete')"
                            @click="remove(backup.id, backup.created_at)"
                        >
                            <Trash2 />
                        </Button>
                    </div>
                </li>
            </ul>
        </section>

        <Dialog
            :open="restoring !== null"
            @update:open="(open) => !open && (restoring = null)"
        >
            <DialogContent class="sm:max-w-lg">
                <form class="space-y-4" @submit.prevent="startRestore">
                    <DialogHeader>
                        <DialogTitle>{{
                            t('backups.restore_title')
                        }}</DialogTitle>
                        <DialogDescription>
                            {{
                                t('backups.restore_text', {
                                    date: restoring
                                        ? formats.dateTime(restoring.created_at)
                                        : '',
                                })
                            }}
                        </DialogDescription>
                    </DialogHeader>
                    <label class="grid gap-1 text-sm">
                        {{ t('backups.password') }}
                        <Input
                            v-model="password"
                            type="password"
                            autocomplete="current-password"
                            required
                            :aria-invalid="!!restoreError"
                        />
                    </label>
                    <p
                        v-if="restoreError"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ restoreError }}
                    </p>
                    <DialogFooter>
                        <Button
                            type="submit"
                            variant="destructive"
                            :disabled="starting || !password"
                        >
                            <Spinner v-if="starting" />
                            {{ t('backups.restore_start') }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
