/*
 * filter and backdrop-filter as sliders, clip-path as a list of shapes. The
 * value stays plain CSS: what is not known here (drop-shadow) is kept.
 */

export type FilterFunction = {
    name: string;
    unit: 'px' | '%';
    max: number;
    /** Without effect: the function is left out. */
    neutral: number;
};

export const filterFunctions: FilterFunction[] = [
    { name: 'blur', unit: 'px', max: 40, neutral: 0 },
    { name: 'brightness', unit: '%', max: 200, neutral: 100 },
    { name: 'contrast', unit: '%', max: 200, neutral: 100 },
    { name: 'saturate', unit: '%', max: 200, neutral: 100 },
    { name: 'grayscale', unit: '%', max: 100, neutral: 0 },
];

export const GLASS = {
    'backdrop-filter': 'blur(12px) saturate(150%)',
    'background-color': 'rgba(255,255,255,0.6)',
};

/** A plain color with 60% opacity; a variable or a transparent one stays as it is. */
export const glassColor = (color: string): string =>
    color === ''
        ? GLASS['background-color']
        : /^#[0-9a-f]{6}$/i.test(color)
          ? `${color}99`
          : color;

const FUNCTION = /([a-z-]+)\(((?:[^()]|\([^()]*\))*)\)/gi;

const parts = (value: string): { name: string; argument: string }[] =>
    [...value.matchAll(FUNCTION)].map((match) => ({
        name: match[1].toLowerCase(),
        argument: match[2].trim(),
    }));

/** The number a slider stands at; null when the value is not a plain one (a variable). */
export function filterAmount(value: string, name: string): number | null {
    const definition = filterFunctions.find((item) => item.name === name);
    const found = parts(value).find((part) => part.name === name);

    if (!definition) {
        return null;
    }

    if (!found) {
        return definition.neutral;
    }

    const match = /^(\d+|\d*\.\d+)(px|%)?$/.exec(found.argument);

    if (!match) {
        return null;
    }

    // brightness(1.2) is the same as brightness(120%).
    return definition.unit === '%' && match[2] === undefined
        ? Math.round(Number(match[1]) * 100)
        : Number(match[1]);
}

/** The value with one function changed, the others where they were. */
export function withFilter(
    value: string,
    name: string,
    amount: number,
): string {
    const definition = filterFunctions.find((item) => item.name === name);

    if (!definition) {
        return value;
    }

    const list = parts(value);
    const at = list.findIndex((part) => part.name === name);
    const changed = { name, argument: `${amount}${definition.unit}` };

    if (amount === definition.neutral) {
        if (at >= 0) {
            list.splice(at, 1);
        }
    } else if (at >= 0) {
        list[at] = changed;
    } else {
        list.push(changed);
    }

    return list.map((part) => `${part.name}(${part.argument})`).join(' ');
}

export const clipShapes: Record<string, string> = {
    circle: 'circle(50%)',
    ellipse: 'ellipse(50% 40%)',
    rounded: 'inset(0 round 1.5rem)',
    'slant-bottom': 'polygon(0 0, 100% 0, 100% 88%, 0 100%)',
    'slant-top': 'polygon(0 12%, 100% 0, 100% 100%, 0 100%)',
    'slant-both': 'polygon(0 10%, 100% 0, 100% 90%, 0 100%)',
    triangle: 'polygon(50% 0, 100% 100%, 0 100%)',
    diamond: 'polygon(50% 0, 100% 50%, 50% 100%, 0 50%)',
    hexagon: 'polygon(25% 0, 75% 0, 100% 50%, 75% 100%, 25% 100%, 0 50%)',
    arrow: 'polygon(0 0, 75% 0, 100% 50%, 75% 100%, 0 100%)',
};

/** Gradients to lay over a background picture, so the text on it stays readable. */
export const overlays: Record<string, string> = {
    dark: 'linear-gradient(rgba(0,0,0,0.45), rgba(0,0,0,0.45))',
    darker: 'linear-gradient(rgba(0,0,0,0.7), rgba(0,0,0,0.7))',
    light: 'linear-gradient(rgba(255,255,255,0.6), rgba(255,255,255,0.6))',
    'fade-bottom':
        'linear-gradient(to bottom, rgba(0,0,0,0), rgba(0,0,0,0.75))',
    'fade-top': 'linear-gradient(to top, rgba(0,0,0,0), rgba(0,0,0,0.75))',
};
