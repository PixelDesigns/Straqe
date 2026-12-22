import { oversize } from '@/lib/performance';
import type { Measurement, Oversized } from '@/lib/performance';

type FrameWindow = Window & typeof globalThis;
type ShiftEntry = PerformanceEntry & {
    value: number;
    hadRecentInput: boolean;
};
type PaintEntry = PerformanceEntry & { element?: Element | null };

const wait = (ms: number): Promise<void> =>
    new Promise((resolve) => setTimeout(resolve, ms));

/** What one kind of entry says so far, and goes on saying into the list. */
function collect<T extends PerformanceEntry>(
    view: FrameWindow,
    type: string,
    into: T[],
): boolean {
    if (!view.PerformanceObserver?.supportedEntryTypes?.includes(type)) {
        return false;
    }

    new view.PerformanceObserver((list) =>
        into.push(...(list.getEntries() as T[])),
    ).observe({ type, buffered: true });

    return true;
}

function load(frame: HTMLIFrameElement, url: string): Promise<void> {
    return new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error('timeout')), 30000);
        frame.addEventListener(
            'load',
            () => {
                clearTimeout(timer);
                resolve();
            },
            { once: true },
        );
        frame.src = url;
    });
}

/** The real width of the file: naturalWidth of a srcset picture is already divided. */
function fileWidth(url: string): Promise<number> {
    return new Promise((resolve) => {
        const image = new Image();
        image.onload = () => resolve(image.naturalWidth);
        image.onerror = () => resolve(0);
        image.src = url;
    });
}

/**
 * Opens a page of the site in the frame and measures it like a visitor's
 * browser would: first as it opens, then scrolled to its end, so the
 * pictures that load late are seen too.
 */
export async function measurePage(
    frame: HTMLIFrameElement,
    path: string,
    server: Measurement['server'],
): Promise<Measurement> {
    await load(frame, path);

    // Asked again after the load: the first window was the empty page's.
    const view = frame.contentWindow as FrameWindow | null;
    const page = frame.contentDocument;

    if (!view || !page || page.location.pathname !== path) {
        throw new Error('elsewhere');
    }

    const paints: PaintEntry[] = [];
    const shifts: ShiftEntry[] = [];
    const tellsPaint = collect(view, 'largest-contentful-paint', paints);
    const tellsShift = collect(view, 'layout-shift', shifts);

    // The browser tells of its painting when it gets to it, which on a busy
    // or half-seen screen takes seconds: without it a slow page would look fast.
    for (let tries = 0; tellsPaint && paints.length === 0; tries++) {
        if (tries === 50) {
            throw new Error('unseen');
        }

        await wait(200);
    }

    // A larger piece may still follow the first.
    await wait(2000);

    // Before the scrolling: after it the browser does not count any more.
    const largest = paints.at(-1);
    const element = largest?.element;
    const lazy =
        element?.tagName === 'IMG' && element.getAttribute('loading') === 'lazy'
            ? (element as HTMLImageElement).currentSrc
            : null;
    const lcp = largest?.startTime ?? null;

    for (
        let top = 0;
        top < Math.min(page.documentElement.scrollHeight, 30000);
        top += view.innerHeight
    ) {
        view.scrollTo({ top, behavior: 'instant' });
        await wait(120);
    }

    await wait(800);

    const entries = view.performance.getEntriesByType(
        'resource',
    ) as PerformanceResourceTiming[];
    const [navigation] = view.performance.getEntriesByType(
        'navigation',
    ) as PerformanceNavigationTiming[];
    const types: Measurement['types'] = {
        image: 0,
        script: 0,
        style: 0,
        font: 0,
        other: navigation?.encodedBodySize ?? 0,
    };
    const hosts = new Set<string>();
    const sizes = new Map<string, number>();

    for (const entry of entries) {
        const url = new URL(entry.name, page.baseURI);

        if (url.host !== page.location.host && url.host !== '') {
            hosts.add(url.host);
        }

        types[kindOf(url.pathname, entry.initiatorType)] +=
            entry.encodedBodySize;
        sizes.set(url.href, entry.encodedBodySize);
    }

    const oversized: Oversized[] = [];
    const unsized: string[] = [];

    for (const image of Array.from(page.images)) {
        const url = image.currentSrc;
        const style = view.getComputedStyle(image);

        if (url === '' || url.startsWith('data:')) {
            continue;
        }

        if (
            (!image.hasAttribute('width') || !image.hasAttribute('height')) &&
            style.aspectRatio === 'auto' &&
            style.position !== 'absolute'
        ) {
            unsized.push(url);
        }

        if (!/\.svg($|\?)/i.test(url)) {
            // More than two pixels for one nobody sees.
            const needed =
                image.getBoundingClientRect().width *
                Math.min(view.devicePixelRatio, 2);
            const found = oversize(
                url,
                await fileWidth(url),
                needed,
                sizes.get(new URL(url, page.baseURI).href) ?? 0,
            );

            if (found && !oversized.some((item) => item.url === url)) {
                oversized.push(found);
            }
        }
    }

    return {
        lcp: tellsPaint && lcp !== null ? Math.round(lcp) : null,
        cls: tellsShift
            ? Math.round(
                  shifts
                      .filter((entry) => !entry.hadRecentInput)
                      .reduce((sum, entry) => sum + entry.value, 0) * 1000,
              ) / 1000
            : null,
        ttfb: Math.max(0, Math.round(navigation?.responseStart ?? 0)),
        requests: entries.length + 1,
        weight: Object.values(types).reduce((sum, bytes) => sum + bytes, 0),
        types,
        hosts: [...hosts].slice(0, 50),
        oversized: oversized.sort((a, b) => b.wasted - a.wasted).slice(0, 50),
        unsized: [...new Set(unsized)].slice(0, 50),
        lazy_lcp: lazy,
        server,
    };
}

function kindOf(path: string, initiator: string): keyof Measurement['types'] {
    const extension = /\.([a-z0-9]+)$/i.exec(path)?.[1]?.toLowerCase() ?? '';

    if (['woff2', 'woff', 'ttf', 'otf'].includes(extension)) {
        return 'font';
    }

    if (extension === 'css') {
        return 'style';
    }

    if (['js', 'mjs'].includes(extension) || initiator === 'script') {
        return 'script';
    }

    return ['jpg', 'jpeg', 'png', 'webp', 'avif', 'gif', 'svg', 'ico'].includes(
        extension,
    ) || initiator === 'img'
        ? 'image'
        : 'other';
}
