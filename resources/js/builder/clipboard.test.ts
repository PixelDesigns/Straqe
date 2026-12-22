import { expect, test } from 'vite-plus/test';
import { parsePaste } from './clipboard';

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
