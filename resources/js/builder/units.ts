/**
 * The units of a length field (style panel, design variables): a plain
 * "number + unit" value is shown as the number with the unit in a picker;
 * anything else (auto, var(), clamp()) stays as it was typed.
 */
export const UNITS = ['px', 'rem', 'em', '%', 'vw', 'vh', 'dvh', 'ch'];

const SIMPLE = /^(-?(?:\d+|\d*\.\d+))(px|rem|em|%|vw|vh|svh|dvh|ch|fr)?$/i;
const NUMBER = /^-?(?:\d+|\d*\.\d+)$/;

export type Length = { number: string; unit: string };

/** "1.5rem" → { 1.5, rem }; "12" → { 12, '' }; "auto", "var(--x)" → null. */
export function splitLength(value: string): Length | null {
    const match = SIMPLE.exec(value.trim());

    return match
        ? { number: match[1], unit: (match[2] ?? '').toLowerCase() }
        : null;
}

export function isNumber(value: string): boolean {
    return NUMBER.test(value.trim());
}

/** A number typed in gets the unit picked; anything else is kept as typed. */
export function joinLength(text: string, unit: string): string {
    const trimmed = text.trim();

    return isNumber(trimmed) ? trimmed + unit : trimmed;
}
