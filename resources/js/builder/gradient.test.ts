import { expect, test } from 'vite-plus/test';
import { overlays } from './filters';
import {
    joinColor,
    parseGradient,
    splitColor,
    writeGradient,
} from './gradient';

test('a gradient is read and written with its direction and colors', () => {
    const value =
        'linear-gradient(135deg, #112233 0%, var(--color-brand) 60%, rgba(0,0,0,0.5))';
    const gradient = parseGradient(value);

    expect(gradient).toMatchObject({ kind: 'linear', angle: 135 });
    expect(gradient?.stops).toEqual([
        { color: '#112233', at: 0 },
        { color: 'var(--color-brand)', at: 60 },
        { color: 'rgba(0,0,0,0.5)', at: null },
    ]);
    expect(gradient && writeGradient(gradient)).toBe(value);
    expect(
        parseGradient('radial-gradient(circle at top left, red, blue)')?.shape,
    ).toBe('circle at top left');
});

test('the ready overlays can be edited, a conic one is only typed', () => {
    for (const value of Object.values(overlays)) {
        expect(parseGradient(value)).not.toBeNull();
    }

    expect(parseGradient('linear-gradient(to top, red, blue)')?.angle).toBe(0);
    expect(parseGradient('conic-gradient(red, blue)')).toBeNull();
    expect(parseGradient('linear-gradient(red 10px, blue)')).toBeNull();
});

test('a color and how solid it is', () => {
    expect(splitColor('#abc')).toEqual({ hex: '#aabbcc', alpha: 100 });
    expect(splitColor('rgba(0, 0, 0, 0.45)')).toEqual({
        hex: '#000000',
        alpha: 45,
    });
    expect(splitColor(joinColor('#102030', 40))).toEqual({
        hex: '#102030',
        alpha: 40,
    });
    expect(splitColor('var(--color-brand)')).toBeNull();
});
