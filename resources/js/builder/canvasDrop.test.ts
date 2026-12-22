import { expect, test } from 'vite-plus/test';
import { dropIndicator, dropPosition } from './canvasDrop';

const box = { left: 0, top: 100, width: 400, height: 200 };

test('a drop above, below or into an element', () => {
    expect(dropPosition(box, 10, 110, true, false)).toBe('before');
    expect(dropPosition(box, 10, 200, true, false)).toBe('inside');
    expect(dropPosition(box, 10, 290, true, false)).toBe('after');
    // Something that holds nothing: only next to it.
    expect(dropPosition(box, 10, 190, false, false)).toBe('before');
    expect(dropPosition(box, 10, 210, false, false)).toBe('after');
    // In a row, left and right count.
    expect(dropPosition(box, 20, 290, false, true)).toBe('before');
    expect(dropPosition(box, 380, 110, true, true)).toBe('after');
});

test('the line shows where it goes', () => {
    expect(dropIndicator(box, 'after', false)).toEqual({
        left: 0,
        top: 298,
        width: 400,
        height: 4,
    });
    expect(dropIndicator(box, 'before', true)).toEqual({
        left: -2,
        top: 100,
        width: 4,
        height: 200,
    });
    expect(dropIndicator(box, 'inside', false)).toEqual(box);
});
