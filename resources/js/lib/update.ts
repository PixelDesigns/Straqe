import { xsrfToken } from '@/lib/http';

export type UpdatePhase =
    | 'backup'
    | 'swap'
    | 'migrate'
    | 'check'
    | 'finish'
    | 'restore_files'
    | 'restore_database'
    | 'done'
    | 'rolled_back';

export type RunnerStatus = {
    phase: UpdatePhase;
    busy: boolean;
    stuck: boolean;
    error: string | null;
};

const CHUNK_BYTES = 1024 * 1024;
const MAX_FAILURES = 30;

export class UpdateError extends Error {}

const sleep = (ms: number): Promise<void> =>
    new Promise((resolve) => setTimeout(resolve, ms));

/** Calls the admin; a refusal becomes an UpdateError with its message. */
export async function post<T>(
    url: string,
    messages: { expired: string; lost: string },
    body?: Blob,
): Promise<T> {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': xsrfToken(),
            ...(body ? { 'Content-Type': 'application/octet-stream' } : {}),
        },
        body,
    }).catch(() => null);

    if (response === null) {
        throw new UpdateError(messages.lost);
    }

    if ([401, 403, 419, 423].includes(response.status)) {
        throw new UpdateError(messages.expired);
    }

    const data = (await response.json().catch(() => null)) as
        | (T & { message?: string })
        | null;

    if (!response.ok || data === null) {
        throw new UpdateError(data?.message ?? messages.lost);
    }

    return data;
}

/** In small parts, so the upload limit of the hosting does not matter. */
export async function uploadInChunks(
    file: Blob,
    send: (offset: number, chunk: Blob) => Promise<unknown>,
    onProgress: (fraction: number) => void,
): Promise<void> {
    for (let offset = 0; offset < file.size; offset += CHUNK_BYTES) {
        await send(offset, file.slice(offset, offset + CHUNK_BYTES));
        onProgress(Math.min(1, (offset + CHUNK_BYTES) / file.size));
    }
}

/**
 * Asks the runner for one step after the other until the update is finished
 * or undone. While files are being replaced a broken answer is normal: the
 * runner notices the interrupted step itself when it is asked again.
 */
export async function driveRunner(
    ask: () => Promise<RunnerStatus>,
    onStatus: (status: RunnerStatus) => void,
    wait: (ms: number) => Promise<void> = sleep,
): Promise<RunnerStatus | null> {
    let failures = 0;

    while (failures < MAX_FAILURES) {
        try {
            const status = await ask();
            failures = 0;
            onStatus(status);

            if (
                status.stuck ||
                status.phase === 'done' ||
                status.phase === 'rolled_back'
            ) {
                return status;
            }

            if (status.busy) {
                await wait(1000);
            }
        } catch {
            failures++;
            await wait(2000);
        }
    }

    return null;
}
