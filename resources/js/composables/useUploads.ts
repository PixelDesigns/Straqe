import { computed, ref } from 'vue';
import { t } from '@/lib/i18n';
import { UploadError, extensionOf, formatBytes, uploadFile } from '@/lib/media';
import { urls } from '@/lib/urls';
import type { MediaSummary, UploadOptions } from '@/types/media';

export type UploadItem = {
    key: number;
    name: string;
    size: number;
    progress: number;
    state: 'waiting' | 'uploading' | 'done' | 'error';
    message: string | null;
    duplicate: boolean;
};

type Finished = { media: MediaSummary; duplicate: boolean };

let lastKey = 0;

/**
 * A queue of uploads, one file after the other. What is obviously not
 * allowed is refused here already, the server checks everything again.
 */
export function useUploads(
    options: () => UploadOptions,
    extra: () => Record<string, unknown>,
    onUploaded: (media: MediaSummary, duplicate: boolean) => void,
) {
    const items = ref<UploadItem[]>([]);
    const queue: [UploadItem, File][] = [];
    const replaceTargets = new Map<number, string | undefined>();
    let running = false;

    const done = computed(
        () => items.value.filter((item) => item.state === 'done').length,
    );
    const busy = computed(() =>
        items.value.some((item) =>
            ['waiting', 'uploading'].includes(item.state),
        ),
    );

    function add(files: Iterable<File>, replace?: string): void {
        for (const file of files) {
            const item: UploadItem = {
                key: ++lastKey,
                name: file.name,
                size: file.size,
                progress: 0,
                state: 'waiting',
                message: null,
                duplicate: false,
            };
            const problem = check(file);
            items.value.push(item);

            if (problem) {
                Object.assign(item, { state: 'error', message: problem });
                continue;
            }

            queue.push([item, file]);
            replaceTargets.set(item.key, replace);
        }

        void run();
    }

    function check(file: File): string | null {
        const settings = options();

        if (!settings.allowed.includes(extensionOf(file.name))) {
            return t('media.not_allowed_type', { name: file.name });
        }

        return file.size > settings.max_bytes
            ? t('media.too_big', {
                  name: file.name,
                  max: formatBytes(settings.max_bytes),
              })
            : null;
    }

    async function run(): Promise<void> {
        if (running) {
            return;
        }

        running = true;

        for (let next = queue.shift(); next; next = queue.shift()) {
            const [item, file] = next;
            // Through the array, so Vue sees the changes.
            const live = items.value.find((one) => one.key === item.key);

            if (!live) {
                continue;
            }

            live.state = 'uploading';

            try {
                const replace = replaceTargets.get(item.key);
                const result = await uploadFile<Finished>(file, {
                    urls: {
                        start: urls.mediaUploadStart,
                        chunk: urls.mediaUploadChunk,
                        finish: urls.mediaUploadFinish,
                    },
                    chunkBytes: options().chunk_bytes,
                    extra: replace ? { replace } : extra(),
                    messages: {
                        lost: t('media.upload_lost'),
                        expired: t('media.upload_expired'),
                    },
                    onProgress: (fraction) => (live.progress = fraction),
                });
                Object.assign(live, {
                    state: 'done',
                    progress: 1,
                    duplicate: result.duplicate,
                });
                onUploaded(result.media, result.duplicate);
            } catch (error) {
                Object.assign(live, {
                    state: 'error',
                    message:
                        error instanceof UploadError
                            ? error.message
                            : t('media.upload_lost'),
                });
            }
        }

        running = false;
    }

    function clearFinished(): void {
        items.value = items.value.filter((item) =>
            ['waiting', 'uploading'].includes(item.state),
        );
    }

    return { items, done, busy, add, clearFinished };
}
