import { expect, test } from 'vite-plus/test';
import { parsePaste, parseStyle } from './clipboard';

test('only what the builder copied can be pasted', () => {
    const copied = JSON.stringify({
        cms: 'elements',
        version: 1,
        nodes: [
            {
                id: 'abc123',
                type: 'heading',
                settings: { text: 'x' },
                style: {},
            },
            'nonsense',
        ],
        classes: [
            {
                id: '01jfxaaaaaaaaaaaaaaaaaaaaa',
                name: 'gomb',
                style: {},
                css: null,
            },
            { name: 'no id' },
        ],
    });

    expect(parsePaste(copied)).toEqual({
        nodes: [
            {
                id: 'abc123',
                type: 'heading',
                settings: { text: 'x' },
                style: {},
            },
        ],
        classes: [
            {
                id: '01jfxaaaaaaaaaaaaaaaaaaaaa',
                name: 'gomb',
                style: {},
                css: null,
            },
        ],
    });
    expect(parsePaste('<p>Valami szöveg</p>')).toBeNull();
    expect(parsePaste(JSON.stringify({ cms: 'design' }))).toBeNull();
});

test('a copied style is only a style', () => {
    const copied = JSON.stringify({
        cms: 'style',
        version: 1,
        style: { base: { color: '#000', gap: 4 }, ':hover': 'nonsense' },
        css: null,
        nodeClasses: ['01jfxaaaaaaaaaaaaaaaaaaaaa', 5],
        classes: [],
    });

    expect(parseStyle(copied)).toEqual({
        style: { base: { color: '#000' } },
        css: null,
        nodeClasses: ['01jfxaaaaaaaaaaaaaaaaaaaaa'],
        classes: [],
    });
    expect(parseStyle(JSON.stringify({ cms: 'elements', nodes: [] }))).toBe(
        null,
    );
    expect(parsePaste(copied)).toBeNull();
});
