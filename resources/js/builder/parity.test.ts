import { readdirSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { expect, test } from 'vite-plus/test';
import { registerSiteElements } from './definitions';
import { renderTree } from './render';
import { compileStyles } from './styles';
import type {
    BuilderMedia,
    BuilderNode,
    DynamicValue,
    ElementDefinition,
    QueryResult,
    ShownPage,
} from './types';

/*
 * The shared samples of tests/fixtures/builder: the browser has to give the
 * same bytes as the server (tests/Unit/Builder/ParityTest.php).
 */
const folder = resolve(__dirname, '../../../tests/fixtures/builder');

// The example site's own elements, as the server reads them in the tests.
const siteFolder = resolve(__dirname, '../../../site.example/components');
registerSiteElements(
    readdirSync(siteFolder).map((key) => {
        const json = JSON.parse(
            readFileSync(`${siteFolder}/${key}/component.json`, 'utf8'),
        ) as Partial<ElementDefinition> & { tags?: string[] };

        return {
            group: 'site',
            icon: 'site',
            nestable: false,
            tags: ['div'],
            defaultTag: json.tags?.[0] ?? 'div',
            settings: [],
            ...json,
            type: key,
            template: readFileSync(
                `${siteFolder}/${key}/template.liquid`,
                'utf8',
            ).replace(/\n+$/, ''),
            css: readFileSync(`${siteFolder}/${key}/style.css`, 'utf8').trim(),
        };
    }),
);
const samples = readdirSync(folder)
    .filter((file) => file.endsWith('.json'))
    .map((file) => file.slice(0, -5));

test('there are enough samples', () => {
    expect(samples.length).toBeGreaterThanOrEqual(50);
});

test.each(samples)('%s gives the same HTML and CSS as the server', (name) => {
    const sample = JSON.parse(
        readFileSync(`${folder}/${name}.json`, 'utf8'),
    ) as {
        tree: BuilderNode[];
        media: Record<string, BuilderMedia>;
        classes?: Record<string, string>;
        sections?: Record<string, BuilderNode[]>;
        data?: Record<string, DynamicValue>;
        queries?: Record<string, QueryResult>;
        menus?: Record<string, string>;
        embeds?: Record<string, string>;
        prefix?: string;
        languages?: string;
        social?: string;
        breadcrumbs?: string;
        sets?: Record<string, string[]>;
        share?: { url: string; title: string };
        locale?: string;
        now?: string;
        page?: Partial<ShownPage>;
    };

    expect(
        renderTree(sample.tree, {
            media: sample.media,
            classes: sample.classes,
            sections: sample.sections,
            data: sample.data,
            queries: sample.queries,
            menus: sample.menus,
            embeds: sample.embeds,
            prefix: sample.prefix,
            languages: sample.languages,
            social: sample.social,
            breadcrumbs: sample.breadcrumbs,
            sets: sample.sets,
            share: sample.share,
            locale: sample.locale,
            now: sample.now,
            page: sample.page,
        }),
    ).toBe(readFileSync(`${folder}/${name}.html`, 'utf8'));
    expect(compileStyles(sample.tree, sample.media, sample.sections)).toBe(
        readFileSync(`${folder}/${name}.css`, 'utf8'),
    );
});
