import { expect, test } from 'vite-plus/test';
import { branchIds, dropMove, stepMove } from './tree';
import type { TreeRow } from './tree';

const row = (id: string, parent_id: string | null, depth: number): TreeRow => ({
    id,
    parent_id,
    depth,
});

// a, a1, a11, a2, b, c
const rows = [
    row('a', null, 0),
    row('a1', 'a', 1),
    row('a11', 'a1', 2),
    row('a2', 'a', 1),
    row('b', null, 0),
    row('c', null, 0),
];

test('finds everything below an entry', () => {
    expect(branchIds(rows, 'a')).toEqual(['a', 'a1', 'a11', 'a2']);
    expect(branchIds(rows, 'c')).toEqual(['c']);
    expect(branchIds(rows, 'x')).toEqual([]);
});

test('drops before, inside and after another entry', () => {
    expect(dropMove(rows, 'c', 'a2', 'before')).toEqual({
        parent_id: 'a',
        before_id: 'a2',
    });
    expect(dropMove(rows, 'c', 'b', 'inside')).toEqual({
        parent_id: 'b',
        before_id: null,
    });
    expect(dropMove(rows, 'c', 'a', 'after')).toEqual({
        parent_id: null,
        before_id: 'b',
    });
    expect(dropMove(rows, 'a1', 'c', 'after')).toEqual({
        parent_id: null,
        before_id: null,
    });
});

test('dropping after the previous sibling skips the dragged row itself', () => {
    expect(dropMove(rows, 'b', 'a', 'after')).toEqual({
        parent_id: null,
        before_id: 'c',
    });
});

test('an entry cannot get below itself', () => {
    expect(dropMove(rows, 'a', 'a11', 'inside')).toBeNull();
    expect(dropMove(rows, 'a', 'a', 'before')).toBeNull();
});

test('moves with the keyboard', () => {
    expect(stepMove(rows, 'b', 'up')).toEqual({
        parent_id: null,
        before_id: 'a',
    });
    expect(stepMove(rows, 'a', 'down')).toEqual({
        parent_id: null,
        before_id: 'c',
    });
    expect(stepMove(rows, 'b', 'indent')).toEqual({
        parent_id: 'a',
        before_id: null,
    });
    expect(stepMove(rows, 'a2', 'outdent')).toEqual({
        parent_id: null,
        before_id: 'b',
    });
});

test('impossible steps do nothing', () => {
    expect(stepMove(rows, 'a', 'up')).toBeNull();
    expect(stepMove(rows, 'c', 'down')).toBeNull();
    expect(stepMove(rows, 'a1', 'indent')).toBeNull();
    expect(stepMove(rows, 'a', 'outdent')).toBeNull();
});
