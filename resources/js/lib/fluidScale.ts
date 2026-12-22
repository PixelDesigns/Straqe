/**
 * Fluid sizes as the PixelDesigns system makes them: "space-80-40" is 80 px
 * on a wide screen and 40 px on a phone, growing with the screen between.
 */
export type FluidToken = { key: string; value: string };

export const DEFAULT_VIEWPORTS = { min: 375, max: 1280 } as const;

/** The starting set: spacing, headings and body text (desktop px, phone px). */
export const STARTER: Record<'spacing' | 'size', [string, number, number][]> = {
    spacing: [
        ['space', 8, 8],
        ['space', 16, 8],
        ['space', 16, 16],
        ['space', 24, 16],
        ['space', 24, 24],
        ['space', 32, 24],
        ['space', 32, 32],
        ['space', 40, 24],
        ['space', 40, 32],
        ['space', 40, 40],
        ['space', 80, 40],
        ['space', 120, 80],
        ['space', 200, 80],
    ],
    size: [
        ['text', 12, 12],
        ['text', 14, 14],
        ['text', 16, 16],
        ['text', 18, 18],
        ['text', 20, 20],
        ['text', 24, 18],
        ['text', 24, 20],
        ['text', 24, 24],
        ['heading', 28, 18],
        ['heading', 32, 20],
        ['heading', 36, 24],
        ['heading', 40, 28],
        ['heading', 48, 32],
        ['heading', 56, 36],
        ['heading', 64, 40],
        ['heading', 72, 48],
        ['heading', 72, 64],
        ['heading', 80, 56],
        ['heading', 80, 64],
    ],
};

/** At most 4 decimals, no trailing zeros: 2.5, 1.4641, 0. */
function number(value: number): string {
    const rounded = Math.round(value * 10000) / 10000;

    return String(Object.is(rounded, -0) ? 0 : rounded);
}

/**
 * clamp(min, intercept + slope·vw, max): "space-80-40" →
 * clamp(2.5rem, 1.4641rem + 4.4199vw, 5rem).
 */
export function fluidToken(
    prefix: string,
    desktop: number,
    phone: number,
    viewports: { min: number; max: number } = DEFAULT_VIEWPORTS,
): FluidToken {
    const slope = (desktop - phone) / (viewports.max - viewports.min);
    const intercept = (phone - slope * viewports.min) / 16;
    const low = Math.min(desktop, phone) / 16;
    const high = Math.max(desktop, phone) / 16;

    return {
        key: `${prefix}-${desktop}-${phone}`,
        value: `clamp(${number(low)}rem, ${number(intercept)}rem + ${number(slope * 100)}vw, ${number(high)}rem)`,
    };
}
