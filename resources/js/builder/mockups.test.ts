import { expect, test } from 'vite-plus/test';
import { ANIMATION_OPTIONS, ANIMATION_TYPES } from './animation';
import { elements } from './definitions';
import { mockups } from './mockups';

test('every choice shown as a drawing has one, and no drawing is left without its choice', () => {
    const wanted = [
        ...elements.flatMap((element) =>
            element.settings
                .filter((setting) => setting.visual)
                .flatMap((setting) =>
                    (setting.options ?? []).map(
                        (option) => `${element.type}.${setting.key}.${option}`,
                    ),
                ),
        ),
        // The motions of an element are not settings of it, but are drawn the same way.
        ...ANIMATION_TYPES.map((type) => `animation.type.${type}`),
        ...(ANIMATION_OPTIONS.clip?.shape ?? []).map(
            (shape) => `animation.shape.${shape}`,
        ),
    ];

    expect(wanted.length).toBeGreaterThan(20);
    expect(wanted.filter((key) => mockups[key] === undefined)).toEqual([]);
    expect(Object.keys(mockups).filter((key) => !wanted.includes(key))).toEqual(
        [],
    );
});

test('a drawing stays inside its canvas and is never empty', () => {
    for (const [key, shapes] of Object.entries(mockups)) {
        expect(shapes.length, key).toBeGreaterThan(0);

        for (const shape of shapes) {
            expect(shape.o, key).toBeGreaterThan(0);
            expect(shape.o, key).toBeLessThanOrEqual(1);

            if (shape.kind === 'box') {
                expect(shape.w, key).toBeGreaterThan(0);
                expect(shape.h, key).toBeGreaterThan(0);
            }
        }
    }
});
