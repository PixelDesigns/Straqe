import { describe, expect, it } from 'vitest';
import {
    assess,
    fileName,
    formatBytes,
    formatMs,
    oversize,
} from './performance';
import type { Measurement } from './performance';

const good: Measurement = {
    lcp: 900,
    cls: 0.01,
    ttfb: 40,
    requests: 14,
    weight: 300 * 1024,
    types: {
        image: 200 * 1024,
        script: 20 * 1024,
        style: 20 * 1024,
        font: 40 * 1024,
        other: 20 * 1024,
    },
    hosts: [],
    oversized: [],
    unsized: [],
    lazy_lcp: null,
    server: { ms: 90, queries: 18, repeated: 1, query_ms: 12, memory_mb: 24 },
};

describe('assess', () => {
    it('finds nothing wrong with a light page', () => {
        expect(assess(good)).toEqual({ score: 100, findings: [] });
    });

    it('grades by the limits, the faults first', () => {
        const { score, findings } = assess({
            ...good,
            lcp: 3000,
            cls: 0.4,
            hosts: ['www.example.com'],
        });

        expect(findings.map((item) => [item.key, item.level])).toEqual([
            ['cls', 'error'],
            ['lcp', 'warning'],
            ['hosts', 'warning'],
        ]);
        expect(score).toBe(100 - 18 - 7 - 7);
        expect(findings[0].values).toEqual({ value: '0,40' });
    });

    it('does not guess what the browser or the server did not tell', () => {
        expect(
            assess({ ...good, lcp: null, cls: null, server: null }).findings,
        ).toEqual([]);
    });

    it('never goes below zero', () => {
        expect(
            assess({
                ...good,
                lcp: 9000,
                cls: 1,
                requests: 900,
                weight: 1e8,
                types: { ...good.types, script: 1e8, font: 1e8 },
                server: {
                    ms: 9000,
                    queries: 900,
                    repeated: 900,
                    query_ms: 1,
                    memory_mb: 1,
                },
            }).score,
        ).toBe(0);
    });
});

describe('oversize', () => {
    it('counts what a right-sized picture would save', () => {
        expect(oversize('/media/a.jpg', 2000, 1000, 400 * 1024)).toEqual({
            url: '/media/a.jpg',
            natural: 2000,
            needed: 1000,
            wasted: 300 * 1024,
        });
    });

    it('leaves alone what is nearly right, small or not shown', () => {
        expect(oversize('/a.jpg', 1400, 1000, 9e6)).toBeNull();
        expect(oversize('/a.jpg', 400, 100, 10 * 1024)).toBeNull();
        expect(oversize('/a.jpg', 2000, 0, 9e6)).toBeNull();
    });
});

it('writes the values the Hungarian way', () => {
    expect(formatBytes(1.5 * 1024 * 1024)).toBe('1,5 MB');
    expect(formatBytes(2048)).toBe('2 KB');
    expect(formatMs(1234)).toBe('1,2 s');
    expect(formatMs(87.4)).toBe('87 ms');
    expect(fileName('/media/2026/12/nyári%20kép.jpg?v=2')).toBe(
        'nyári kép.jpg',
    );
    expect(fileName('/media/100%.jpg')).toBe('100%.jpg');
});
