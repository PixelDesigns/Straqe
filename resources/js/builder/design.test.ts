import { readdirSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { expect, test } from 'vite-plus/test';
import { compileDesign } from './design';
import type { Design, StyleClass } from './design';

/* The browser has to give the same design CSS as the server (DesignParityTest.php). */
const folder = resolve(__dirname, '../../../tests/fixtures/builder-design');
const samples = readdirSync(folder)
    .filter((file) => file.endsWith('.json'))
    .map((file) => file.slice(0, -5));

test.each(samples)('%s gives the same design CSS as the server', (name) => {
    const sample = JSON.parse(
        readFileSync(`${folder}/${name}.json`, 'utf8'),
    ) as {
        design: Partial<Design>;
        classes: StyleClass[];
        media: Record<string, { url: string }>;
    };

    expect(compileDesign(sample.design, sample.classes, sample.media)).toBe(
        readFileSync(`${folder}/${name}.css`, 'utf8'),
    );
});
