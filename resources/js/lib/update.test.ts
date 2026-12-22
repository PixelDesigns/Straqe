import { expect, test } from 'vite-plus/test';
import { driveRunner, uploadInChunks } from './update';
import type { RunnerStatus, UpdatePhase } from './update';

const status = (
    phase: UpdatePhase,
    changes: Partial<RunnerStatus> = {},
): RunnerStatus => ({
    phase,
    busy: false,
    stuck: false,
    error: null,
    ...changes,
});

const noWait = (): Promise<void> => Promise.resolve();

test('uploads every byte exactly once', async () => {
    const parts: [number, number][] = [];
    const size = 2.5 * 1024 * 1024;

    await uploadInChunks(
        new Blob([new Uint8Array(size)]),
        async (offset, chunk) => {
            parts.push([offset, chunk.size]);
        },
        () => {},
    );

    expect(parts).toEqual([
        [0, 1048576],
        [1048576, 1048576],
        [2097152, 524288],
    ]);
});

test('goes on after a broken answer', async () => {
    const answers = [
        status('swap'),
        null,
        status('migrate', { busy: true }),
        status('done'),
    ];
    const seen: string[] = [];

    const result = await driveRunner(
        async () => {
            const answer = answers.shift();

            if (!answer) {
                throw new Error('502');
            }

            return answer;
        },
        ({ phase }) => seen.push(phase),
        noWait,
    );

    expect(seen).toEqual(['swap', 'migrate', 'done']);
    expect(result?.phase).toBe('done');
});

test('gives up when the server stays silent or the rollback is stuck', async () => {
    expect(
        await driveRunner(
            () => Promise.reject(new Error('down')),
            () => {},
            noWait,
        ),
    ).toBeNull();

    const stuck = await driveRunner(
        async () => status('restore_files', { stuck: true }),
        () => {},
        noWait,
    );
    expect(stuck?.stuck).toBe(true);
});
