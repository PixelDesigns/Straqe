import { expect, test } from 'vite-plus/test';
import { moveItem } from './lists';

test('moves an item and leaves the original alone', () => {
    const list = ['a', 'b', 'c'];

    expect(moveItem(list, 0, 2)).toEqual(['b', 'c', 'a']);
    expect(moveItem(list, 2, 1)).toEqual(['a', 'c', 'b']);
    expect(moveItem(list, 0, -1)).toBe(list);
    expect(moveItem(list, 2, 3)).toBe(list);
    expect(list).toEqual(['a', 'b', 'c']);
});
