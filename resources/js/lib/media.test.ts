import { afterEach, expect, test, vi } from 'vite-plus/test';
import {
    UploadError,
    extensionOf,
    focalFromClick,
    formatBytes,
    uploadFile,
} from './media';

const urls = {
    start: '/start',
    chunk: (token: string, offset: number) =>
        `/chunk/${token}?offset=${offset}`,
    finish: (token: string) => `/finish/${token}`,
};
const messages = { lost: 'lost', expired: 'expired' };
const noWait = (): Promise<void> => Promise.resolve();
const json = (status: number, data: unknown): Response =>
    new Response(JSON.stringify(data), { status });

afterEach(() => {
    vi.unstubAllGlobals();
});

test('extensions are read like the server reads them', () => {
    expect(extensionOf('Nyár.JPEG')).toBe('jpg');
    expect(extensionOf('kep.php.png')).toBe('png');
    expect(extensionOf('README')).toBe('');
});

test('sizes are short and Hungarian', () => {
    expect(formatBytes(512)).toBe('512 B');
    expect(formatBytes(1536)).toBe('1,5 KB');
    expect(formatBytes(52 * 1024 * 1024)).toBe('52 MB');
});

test('the focal point stays inside the picture', () => {
    expect(focalFromClick(50, 25, 200, 100)).toEqual([0.25, 0.25]);
    expect(focalFromClick(-5, 120, 200, 100)).toEqual([0, 1]);
    expect(focalFromClick(1, 1, 3, 3)).toEqual([0.3333, 0.3333]);
});

test('a file goes up in parts, and a lost part is sent again', async () => {
    const calls: string[] = [];
    let failedOnce = false;
    vi.stubGlobal('document', { cookie: '' });
    vi.stubGlobal(
        'fetch',
        vi.fn(async (url: string) => {
            calls.push(url);

            if (url === '/start') {
                return json(200, { token: 't' });
            }

            if (url === '/chunk/t?offset=4' && !failedOnce) {
                failedOnce = true;
                throw new TypeError('offline');
            }

            return url.startsWith('/finish')
                ? json(200, { media: { id: 'm' } })
                : json(200, { received: 1 });
        }),
    );
    const progress: number[] = [];

    const result = await uploadFile<{ media: { id: string } }>(
        new File(['0123456789'], 'a.pdf'),
        {
            urls,
            chunkBytes: 4,
            extra: {},
            messages,
            onProgress: (fraction) => progress.push(fraction),
            wait: noWait,
        },
    );

    expect(result.media.id).toBe('m');
    expect(calls).toEqual([
        '/start',
        '/chunk/t?offset=0',
        '/chunk/t?offset=4',
        '/chunk/t?offset=4',
        '/chunk/t?offset=8',
        '/finish/t',
    ]);
    expect(progress).toEqual([0.4, 0.8, 1]);
});

test('a refusal is not tried again and keeps its message', async () => {
    vi.stubGlobal('document', { cookie: '' });
    const fetch = vi.fn(async () =>
        json(422, { message: 'Nem engedélyezett.' }),
    );
    vi.stubGlobal('fetch', fetch);

    await expect(
        uploadFile(new File(['x'], 'a.exe'), {
            urls,
            chunkBytes: 4,
            extra: {},
            messages,
            onProgress: () => {},
            wait: noWait,
        }),
    ).rejects.toEqual(new UploadError('Nem engedélyezett.'));
    expect(fetch).toHaveBeenCalledTimes(1);
});
