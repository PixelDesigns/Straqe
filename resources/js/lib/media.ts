import { intlLocale } from '@/lib/i18n';
import { xsrfToken } from '@/lib/http';

export class UploadError extends Error {}

type Messages = { lost: string; expired: string };

const sleep = (ms: number): Promise<void> =>
    new Promise((resolve) => setTimeout(resolve, ms));

/** "jpg" for "Nyár.JPEG": the same spelling as App\Media\Uploads\FileTypes. */
export function extensionOf(name: string): string {
    const extension = name.includes('.')
        ? (name.split('.').pop() ?? '').toLowerCase()
        : '';

    return ['jpeg', 'jpe'].includes(extension) ? 'jpg' : extension;
}

export function formatBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    const units = ['KB', 'MB', 'GB'];
    let value = bytes / 1024;
    let unit = 0;

    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit++;
    }

    return `${value.toLocaleString(intlLocale(), { maximumFractionDigits: value < 10 ? 1 : 0 })} ${units[unit]}`;
}

/** Calls the admin; a refusal becomes an UploadError with its message. */
async function send<T>(
    url: string,
    messages: Messages,
    body: Blob | Record<string, unknown>,
): Promise<T> {
    const isBlob = body instanceof Blob;
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': xsrfToken(),
            'Content-Type': isBlob
                ? 'application/octet-stream'
                : 'application/json',
        },
        body: isBlob ? body : JSON.stringify(body),
    }).catch(() => null);

    if (response === null) {
        throw new TypeError('network');
    }

    if ([401, 403, 419].includes(response.status)) {
        throw new UploadError(messages.expired);
    }

    const data = (await response.json().catch(() => null)) as
        | (T & { message?: string })
        | null;

    if (!response.ok || data === null) {
        throw new UploadError(data?.message ?? messages.lost);
    }

    return data;
}

/** A broken connection is tried again a few times, a refusal is not. */
async function withRetries<T>(
    action: () => Promise<T>,
    wait: (ms: number) => Promise<void>,
    messages: Messages,
): Promise<T> {
    for (let attempt = 1; ; attempt++) {
        try {
            return await action();
        } catch (error) {
            if (error instanceof UploadError || attempt >= 4) {
                throw error instanceof UploadError
                    ? error
                    : new UploadError(messages.lost);
            }

            await wait(1000 * attempt);
        }
    }
}

export type UploadUrls = {
    start: string;
    chunk: (token: string, offset: number) => string;
    finish: (token: string) => string;
};

/**
 * Sends a file in parts (App\Media\Uploads\ChunkedUpload), so the upload
 * limit of the hosting does not matter. Returns what finish answered.
 */
export async function uploadFile<T>(
    file: File,
    options: {
        urls: UploadUrls;
        chunkBytes: number;
        extra: Record<string, unknown>;
        messages: Messages;
        onProgress: (fraction: number) => void;
        signal?: AbortSignal;
        wait?: (ms: number) => Promise<void>;
    },
): Promise<T> {
    const wait = options.wait ?? sleep;
    const { token } = await withRetries(
        () =>
            send<{ token: string }>(options.urls.start, options.messages, {
                name: file.name,
                size: file.size,
                ...options.extra,
            }),
        wait,
        options.messages,
    );

    for (let offset = 0; offset < file.size; offset += options.chunkBytes) {
        if (options.signal?.aborted) {
            throw new UploadError('aborted');
        }

        const chunk = file.slice(offset, offset + options.chunkBytes);
        await withRetries(
            () =>
                send(
                    options.urls.chunk(token, offset),
                    options.messages,
                    chunk,
                ),
            wait,
            options.messages,
        );
        options.onProgress(
            Math.min(1, (offset + options.chunkBytes) / file.size),
        );
    }

    return withRetries(
        () => send<T>(options.urls.finish(token), options.messages, {}),
        wait,
        options.messages,
    );
}

/** Keeps the focal point inside the picture, with four decimals like the server. */
export function focalFromClick(
    x: number,
    y: number,
    width: number,
    height: number,
): [number, number] {
    const clamp = (value: number): number =>
        Math.round(Math.min(1, Math.max(0, value)) * 10000) / 10000;

    return [clamp(x / width), clamp(y / height)];
}
