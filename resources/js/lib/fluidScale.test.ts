import { describe, expect, it } from 'vitest';
import { fluidToken, STARTER } from './fluidScale';

describe('fluidToken', () => {
    it('gives the values of the PixelDesigns tokens', () => {
        expect(fluidToken('space', 80, 40)).toEqual({
            key: 'space-80-40',
            value: 'clamp(2.5rem, 1.4641rem + 4.4199vw, 5rem)',
        });
        expect(fluidToken('space', 16, 8).value).toBe(
            'clamp(0.5rem, 0.2928rem + 0.884vw, 1rem)',
        );
        expect(fluidToken('heading', 48, 32).value).toBe(
            'clamp(2rem, 1.5856rem + 1.768vw, 3rem)',
        );
        expect(fluidToken('text', 16, 16).value).toBe(
            'clamp(1rem, 1rem + 0vw, 1rem)',
        );
    });

    it('keeps the smaller one first when the phone gets more', () => {
        expect(fluidToken('space', 16, 24).value).toMatch(
            /^clamp\(1rem, .+vw, 1\.5rem\)$/,
        );
    });

    it('takes other screen widths', () => {
        expect(fluidToken('space', 64, 32, { min: 320, max: 1440 }).value).toBe(
            'clamp(2rem, 1.4286rem + 2.8571vw, 4rem)',
        );
    });

    it('has a starting set with unique names', () => {
        const keys = [...STARTER.spacing, ...STARTER.size].map(
            ([prefix, desktop, phone]) => `${prefix}-${desktop}-${phone}`,
        );

        expect(new Set(keys).size).toBe(keys.length);
    });
});
