/**
 * What the admin's performance check (D-124) makes of a measurement: the
 * findings in the order of their weight, and a score of our own, 0–100.
 * The limits of LCP and CLS are Google's Core Web Vitals.
 */
export type Oversized = {
    url: string;
    /** Pixels of the file's width, and as many as the screen can show. */
    natural: number;
    needed: number;
    /** Bytes that a file of the right size would save. */
    wasted: number;
};
export type Measurement = {
    /** Milliseconds; null where the browser does not tell. */
    lcp: number | null;
    cls: number | null;
    ttfb: number;
    requests: number;
    /** Bytes that came over the network, of this site's own files. */
    weight: number;
    types: Record<'image' | 'script' | 'style' | 'font' | 'other', number>;
    /** Other sites the page asked something from. */
    hosts: string[];
    oversized: Oversized[];
    unsized: string[];
    /** The address of the largest picture when it is loaded late. */
    lazy_lcp: string | null;
    /** What making the page cost without the cache; null when not told. */
    server: {
        ms: number;
        queries: number;
        repeated: number;
        query_ms: number;
        memory_mb: number;
    } | null;
};
export type Level = 'error' | 'warning';
export type FindingKey =
    | 'lcp'
    | 'cls'
    | 'server'
    | 'queries'
    | 'repeated'
    | 'weight'
    | 'scripts'
    | 'fonts'
    | 'requests'
    | 'hosts'
    | 'oversized'
    | 'unsized'
    | 'lazy_lcp';
export type Finding = {
    key: FindingKey;
    level: Level;
    values: Record<string, string>;
    /** The files it is about. */
    items: string[];
};

const KB = 1024;
const MB = 1024 * KB;
/** Off the score: a real fault, and something worth a look. */
const COST: Record<Level, number> = { error: 18, warning: 7 };

/** Beyond the second limit it is a fault, beyond the first a warning. */
function grade(value: number, warning: number, error: number): Level | null {
    return value > error ? 'error' : value > warning ? 'warning' : null;
}

export function formatBytes(bytes: number): string {
    return bytes >= MB
        ? `${(bytes / MB).toFixed(1).replace('.', ',')} MB`
        : `${Math.round(bytes / KB)} KB`;
}

export function formatMs(ms: number): string {
    return ms >= 1000
        ? `${(ms / 1000).toFixed(1).replace('.', ',')} s`
        : `${Math.round(ms)} ms`;
}

export function formatCls(cls: number): string {
    return cls.toFixed(2).replace('.', ',');
}

export function assess(m: Measurement): { score: number; findings: Finding[] } {
    const findings: Finding[] = [];
    const add = (
        key: FindingKey,
        level: Level | null,
        values: Record<string, string> = {},
        items: string[] = [],
    ): void => {
        if (level !== null) {
            findings.push({ key, level, values, items });
        }
    };

    if (m.lcp !== null) {
        add('lcp', grade(m.lcp, 2500, 4000), { value: formatMs(m.lcp) });
    }

    if (m.cls !== null) {
        add('cls', grade(m.cls, 0.1, 0.25), { value: formatCls(m.cls) });
    }

    if (m.server !== null) {
        add('server', grade(m.server.ms, 500, 1500), {
            value: formatMs(m.server.ms),
        });
        add('queries', grade(m.server.queries, 60, 200), {
            count: String(m.server.queries),
            time: formatMs(m.server.query_ms),
        });
        add('repeated', grade(m.server.repeated, 10, 100), {
            count: String(m.server.repeated),
        });
    }

    add('weight', grade(m.weight, 1.5 * MB, 4 * MB), {
        value: formatBytes(m.weight),
    });

    const wasted = m.oversized.reduce((sum, image) => sum + image.wasted, 0);
    add(
        'oversized',
        m.oversized.length === 0
            ? null
            : wasted > 500 * KB
              ? 'error'
              : 'warning',
        { count: String(m.oversized.length), wasted: formatBytes(wasted) },
        m.oversized.map(
            (image) =>
                `${fileName(image.url)} (${image.natural} → ${image.needed} px, ${formatBytes(image.wasted)})`,
        ),
    );
    add(
        'unsized',
        m.unsized.length === 0 ? null : 'warning',
        { count: String(m.unsized.length) },
        m.unsized.map(fileName),
    );
    add('lazy_lcp', m.lazy_lcp === null ? null : 'warning', {
        file: m.lazy_lcp === null ? '' : fileName(m.lazy_lcp),
    });
    add('scripts', grade(m.types.script, 400 * KB, 1.2 * MB), {
        value: formatBytes(m.types.script),
    });
    add('fonts', grade(m.types.font, 300 * KB, MB), {
        value: formatBytes(m.types.font),
    });
    add('requests', grade(m.requests, 80, 200), { count: String(m.requests) });
    add(
        'hosts',
        m.hosts.length === 0 ? null : 'warning',
        { count: String(m.hosts.length) },
        m.hosts,
    );

    findings.sort((a, b) => COST[b.level] - COST[a.level]);

    return {
        score: Math.max(
            0,
            100 - findings.reduce((sum, item) => sum + COST[item.level], 0),
        ),
        findings,
    };
}

export function fileName(url: string): string {
    const path = url.split(/[?#]/)[0];

    return decodeURIComponentSafe(path.slice(path.lastIndexOf('/') + 1)) || url;
}

function decodeURIComponentSafe(text: string): string {
    try {
        return decodeURIComponent(text);
    } catch {
        return text;
    }
}

/** A picture wider than the screen can show it: what a right-sized one would save. */
export function oversize(
    url: string,
    natural: number,
    needed: number,
    bytes: number,
): Oversized | null {
    if (needed < 1 || natural <= needed * 1.5) {
        return null;
    }

    const wasted = Math.round(bytes * (1 - (needed / natural) ** 2));

    return wasted < 20 * KB
        ? null
        : { url, natural, needed: Math.round(needed), wasted };
}
