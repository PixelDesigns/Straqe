import { expect, test } from 'vite-plus/test';
import { createBuilder } from './useBuilder';

const block = (id: string, children: unknown[] = []) => ({
    id,
    type: 'block',
    settings: {},
    style: {},
    children,
});
const start = (asDeveloper = true) =>
    createBuilder(
        [block('aaaa01'), block('bbbb01', [block('bbbb02')]), block('cccc01')],
        {},
        undefined,
        undefined,
        asDeveloper,
    );
const order = (builder: ReturnType<typeof start>) =>
    builder.tree.value.map((node) => node.id);

test('Cmd+click adds to the selection, a plain one starts again', () => {
    const builder = start();
    builder.selectedId.value = 'aaaa01';
    builder.toggleSelected('cccc01');

    expect(builder.selectedIds.value).toEqual(['aaaa01', 'cccc01']);
    expect(builder.selectedId.value).toBe('cccc01');

    builder.toggleSelected('cccc01');
    builder.selectTo('cccc01');
    expect(builder.selection.value.map((node) => node.id)).toEqual([
        'aaaa01',
        'bbbb01',
        'cccc01',
    ]);

    builder.selectedId.value = 'cccc01';
    expect(builder.selectedIds.value).toEqual(['cccc01']);
});

test('the selection moves together, but never into itself', () => {
    const builder = start();
    builder.selectedIds.value = ['bbbb01', 'aaaa01'];

    expect(builder.canDrop('aaaa01', 'bbbb02')).toBe(false);
    expect(builder.move('aaaa01', 'bbbb02', 'after')).toBe(false);
    expect(builder.move('bbbb01', 'cccc01', 'after')).toBe(true);
    expect(order(builder)).toEqual(['cccc01', 'aaaa01', 'bbbb01']);
    expect(builder.selectedIds.value).toEqual(['bbbb01', 'aaaa01']);
    // One outside the selection moves alone.
    expect(builder.move('cccc01', 'bbbb01', 'after')).toBe(true);
    expect(order(builder)).toEqual(['aaaa01', 'bbbb01', 'cccc01']);
});

test('several pasted elements keep their order', () => {
    const builder = start();
    builder.selectedId.value = 'bbbb02';
    const heading = (text: string) => ({
        id: text,
        type: 'heading',
        settings: { text },
        style: {},
    });
    builder.insertCopies([heading('one'), heading('two')], true);
    builder.insertCopies([heading('three'), heading('four')], true);
    const inside = builder.tree.value[1].children?.[0].children ?? [];

    expect(inside.map((node) => node.settings.text)).toEqual([
        'one',
        'two',
        'three',
        'four',
    ]);
    expect(builder.selectedIds.value).toHaveLength(2);
});

test('a style goes to every selected element, its classes by name', () => {
    const builder = start();
    builder.classes.value = [{ id: 'own', name: 'card', style: {}, css: null }];
    builder.selectedIds.value = ['aaaa01', 'cccc01'];
    builder.tree.value[0].css = '%root%{color:red}';
    builder.applyStyle({
        style: { base: { color: '#000' } },
        css: null,
        nodeClasses: ['there', 'new'],
        classes: [
            { id: 'there', name: 'card', style: {}, css: null },
            { id: 'new', name: 'big', style: {}, css: null },
        ],
    });
    const [first, middle, last] = builder.tree.value;

    expect(first.style).toEqual({ base: { color: '#000' } });
    expect(first.css).toBeUndefined();
    expect(first.classes?.[0]).toBe('own');
    expect(first.classes).toHaveLength(2);
    expect(last.style).not.toBe(first.style);
    expect(middle.style).toEqual({});
    expect(builder.classes.value.map((item) => item.name)).toEqual([
        'card',
        'big',
    ]);
});

test('a client selects one element at a time and wraps nothing', () => {
    const builder = start(false);
    builder.toggleSelected('aaaa01');
    builder.toggleSelected('cccc01');

    expect(builder.selectedIds.value).toEqual(['cccc01']);
    expect(builder.wrapSelected('container')).toBe(false);
    expect(builder.unwrapSelected()).toBe(false);
});

test('wrapping leaves the parts of an accordion alone', () => {
    const builder = start();
    builder.selectedIds.value = ['aaaa01', 'cccc01'];
    expect(builder.wrapSelected('container')).toBe(true);
    expect(builder.tree.value[0].type).toBe('container');
    expect(builder.unwrapSelected()).toBe(true);
    expect(order(builder)).toEqual(['aaaa01', 'cccc01', 'bbbb01']);

    builder.add('accordion', null);
    expect(builder.selected.value?.type).toBe('accordion-item');
    expect(builder.canWrap.value).toBe(false);
});
