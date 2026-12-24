import { expect, test } from 'vite-plus/test';
import { elementsByType } from './definitions';
import { History } from './history';
import {
    create,
    duplicate,
    duplicateAll,
    find,
    ids,
    insert,
    move,
    newId,
    normalize,
    remove,
    rootOf,
    topmost,
    unwrap,
    wrap,
} from './tree';
import type { BuilderNode } from './types';

const nestable = (type: string): boolean =>
    elementsByType[type]?.nestable ?? false;
const node = (
    id: string,
    type = 'block',
    children?: BuilderNode[],
): BuilderNode => ({
    id,
    type,
    settings: {},
    style: {},
    ...(children ? { children } : {}),
});
const shape = (tree: BuilderNode[]): unknown =>
    tree.map((item) =>
        item.children ? [item.id, shape(item.children)] : item.id,
    );

test('ids are short, valid and unique', () => {
    const taken = new Set(['aaaaaa']);
    let calls = 0;
    // The first try collides, the second does not.
    const id = newId(taken, () => (calls++ < 6 ? 0 : 0.5));

    expect(id).toMatch(/^[a-z0-9]{6}$/);
    expect(id).not.toBe('aaaaaa');
    expect(taken.has(id)).toBe(true);
});

test('elements go before, after and into others', () => {
    const tree = [node('sect01', 'section', [node('head01', 'heading')])];

    expect(insert(tree, node('new001'), 'head01', 'before', nestable)).toBe(
        true,
    );
    expect(insert(tree, node('new002'), 'sect01', 'inside', nestable)).toBe(
        true,
    );
    expect(insert(tree, node('new003'), 'sect01', 'after', nestable)).toBe(
        true,
    );
    expect(insert(tree, node('new004'), 'head01', 'inside', nestable)).toBe(
        false,
    );
    expect(insert(tree, node('new005'), null, 'inside', nestable)).toBe(true);

    expect(shape(tree)).toEqual([
        ['sect01', ['new001', 'head01', 'new002']],
        'new003',
        'new005',
    ]);
});

test('an element cannot be moved into itself', () => {
    const tree = [
        node('a00001', 'block', [node('b00001', 'block', [])]),
        node('c00001'),
    ];

    expect(move(tree, 'a00001', 'b00001', 'inside', nestable)).toBe(false);
    expect(move(tree, 'c00001', 'b00001', 'inside', nestable)).toBe(true);
    expect(move(tree, 'a00001', 'c00001', 'after', nestable)).toBe(false);
    expect(shape(tree)).toEqual([['a00001', [['b00001', ['c00001']]]]]);
});

test('a copy gets new ids everywhere and comes right after', () => {
    const tree = [
        node('a00001', 'block', [node('b00001', 'heading')]),
        node('c00001'),
    ];
    const copy = duplicate(tree, 'a00001');

    expect(tree[1]).toBe(copy);
    expect(copy?.id).not.toBe('a00001');
    expect(copy?.children?.[0].id).not.toBe('b00001');
    expect(ids(tree).size).toBe(5);
});

test('removing returns the element, finding knows the parent', () => {
    const tree = [node('a00001', 'block', [node('b00001', 'heading')])];

    expect(find(tree, 'b00001')?.parent?.id).toBe('a00001');
    expect(remove(tree, 'b00001')?.id).toBe('b00001');
    expect(find(tree, 'b00001')).toBeNull();
});

test('the band of an element is its ancestor on the top level', () => {
    const tree = [
        node('slider', 'slider', [node('slide', 'block', [node('deep')])]),
        node('other', 'section'),
    ];

    // A new section goes after this one, not into the slider.
    expect(rootOf(tree, 'deep')).toBe('slider');
    expect(rootOf(tree, 'slider')).toBe('slider');
    expect(rootOf(tree, 'other')).toBe('other');
    expect(rootOf(tree, 'nowhere')).toBeNull();
});

test('a new section comes with a container', () => {
    const section = create(
        elementsByType.section,
        new Set(),
        { heading: { text: 'Címsor' } },
        elementsByType.container,
    );

    expect(section.children?.map((child) => child.type)).toEqual(['container']);
    expect(
        create(elementsByType.heading, new Set(), {
            heading: { text: 'Címsor' },
        }).settings,
    ).toEqual({ text: 'Címsor' });
});

test('a new element starts with its sample content in the language of the page', () => {
    const counter = (locale: string) =>
        create(
            elementsByType.counter,
            new Set(),
            {},
            undefined,
            undefined,
            locale,
        ).settings;

    expect(counter('hu')).toEqual({
        number_text: '1 250',
        suffix: '+',
        note: 'elégedett ügyfél',
    });
    expect(counter('en').note).toBe('happy clients');
    // What the editor itself gives a new element wins.
    expect(
        create(elementsByType.counter, new Set(), {
            counter: { note: 'saját' },
        }).settings.note,
    ).toBe('saját');
    // A timeline starts with three items of its own.
    expect(
        create(
            elementsByType.timeline,
            new Set(),
            {},
            undefined,
            (type) => elementsByType[type],
            'hu',
        ).children?.map((item) => item.settings.heading),
    ).toEqual(['Az indulás', 'Az első nagy munka', 'Ma']);
});

test('stored trees with empty arrays become objects again', () => {
    expect(
        normalize([
            {
                id: 'a00001',
                type: 'block',
                settings: [],
                style: [],
                children: [
                    {
                        id: 'b00001',
                        type: 'heading',
                        settings: { text: 'x' },
                        style: [],
                    },
                ],
            },
        ]),
    ).toEqual([
        {
            id: 'a00001',
            type: 'block',
            settings: {},
            style: {},
            children: [
                {
                    id: 'b00001',
                    type: 'heading',
                    settings: { text: 'x' },
                    style: {},
                },
            ],
        },
    ]);
});

test('typing in quick succession is one step to undo', () => {
    const history = new History('0', 100, 600);

    history.push('1', 1000);
    history.push('12', 1200);
    history.push('123', 1400);
    history.push('X', 3000);

    expect(history.undo()).toBe('123');
    expect(history.undo()).toBe('0');
    expect(history.canUndo).toBe(false);
    expect(history.redo()).toBe('123');
    history.push('Y', 9000);
    expect(history.canRedo).toBe(false);
});

test('several elements are copied, wrapped and unwrapped together', () => {
    const tree = [
        node('sect01', 'section', [
            node('aaaa01'),
            node('bbbb01', 'block', [node('bbbb02')]),
            node('cccc01'),
        ]),
    ];

    // In document order, and what is inside a chosen one goes with it.
    expect(
        topmost(tree, ['cccc01', 'bbbb02', 'bbbb01']).map((item) => item.id),
    ).toEqual(['bbbb01', 'cccc01']);

    const copies = duplicateAll(tree, ['bbbb01', 'aaaa01']);
    expect(copies).toHaveLength(2);
    expect(tree[0].children?.map((item) => item.id)).toEqual([
        'aaaa01',
        'bbbb01',
        ...copies,
        'cccc01',
    ]);
    copies.forEach((id) => remove(tree, id));

    expect(wrap(tree, ['cccc01', 'aaaa01'], node('wrap01', 'block', []))).toBe(
        true,
    );
    expect(shape(tree)).toEqual([
        [
            'sect01',
            [
                ['wrap01', ['aaaa01', 'cccc01']],
                ['bbbb01', ['bbbb02']],
            ],
        ],
    ]);
    expect(unwrap(tree, 'wrap01')).toEqual(['aaaa01', 'cccc01']);
    expect(unwrap(tree, 'aaaa01')).toEqual([]);
    expect(wrap(tree, ['nope01'], node('wrap02', 'block', []))).toBe(false);
});
