/** A gradient as the panel edits it: its kind, its direction and two or more colors. */
export type GradientStop = {
    color: string;
    /** In percent; null where CSS spreads them evenly. */
    at: number | null;
};
export type Gradient = {
    kind: 'linear' | 'radial';
    /** Of a linear one, in degrees: 180 runs downwards. */
    angle: number;
    /** Of a radial one, e.g. "circle at top left". */
    shape: string;
    stops: GradientStop[];
};

export const DIRECTIONS = [0, 45, 90, 135, 180, 225, 270, 315];
export const SHAPES = [
    'circle',
    'circle at top left',
    'circle at top right',
    'circle at bottom left',
    'circle at bottom right',
];
export const MAX_STOPS = 5;

const WORDS: Record<string, number> = {
    'to top': 0,
    'to top right': 45,
    'to right top': 45,
    'to right': 90,
    'to bottom right': 135,
    'to right bottom': 135,
    'to bottom': 180,
    'to bottom left': 225,
    'to left bottom': 225,
    'to left': 270,
    'to top left': 315,
    'to left top': 315,
};

/** The parts between the outermost commas. */
function split(text: string): string[] {
    const parts = [''];
    let depth = 0;

    for (const character of text) {
        depth += character === '(' ? 1 : character === ')' ? -1 : 0;

        if (character === ',' && depth === 0) {
            parts.push('');
        } else {
            parts[parts.length - 1] += character;
        }
    }

    return parts.map((part) => part.trim());
}

/** Null for one the panel cannot show (conic, stops in pixels): that is typed as it is. */
export function parseGradient(value: string): Gradient | null {
    const match = /^(linear|radial)-gradient\((.+)\)$/i.exec(value.trim());

    if (!match) {
        return null;
    }

    const parts = split(match[2]);
    const gradient: Gradient = {
        kind: match[1].toLowerCase() as Gradient['kind'],
        angle: 180,
        shape: SHAPES[0],
        stops: [],
    };
    const first = parts[0].toLowerCase();

    if (gradient.kind === 'linear') {
        const degrees = /^(-?\d+(?:\.\d+)?)deg$/.exec(first);

        if (degrees) {
            gradient.angle = Number(degrees[1]);
            parts.shift();
        } else if (first in WORDS) {
            gradient.angle = WORDS[first];
            parts.shift();
        }
    } else if (/^(?:circle|ellipse)\b|^at\b/.test(first)) {
        gradient.shape = first;
        parts.shift();
    }

    for (const part of parts) {
        const stop = /^(\S+|\w+\(.*\))(?:\s+(-?\d+(?:\.\d+)?)%)?$/.exec(part);

        if (!stop || stop[1] === '') {
            return null;
        }

        gradient.stops.push({
            color: stop[1],
            at: stop[2] === undefined ? null : Number(stop[2]),
        });
    }

    return gradient.stops.length >= 2 ? gradient : null;
}

export function writeGradient(gradient: Gradient): string {
    const stops = gradient.stops.map((stop) =>
        stop.at === null ? stop.color : `${stop.color} ${stop.at}%`,
    );

    return gradient.kind === 'linear'
        ? `linear-gradient(${gradient.angle}deg, ${stops.join(', ')})`
        : `radial-gradient(${gradient.shape}, ${stops.join(', ')})`;
}

const hex = (value: number): string =>
    Math.max(0, Math.min(255, Math.round(value)))
        .toString(16)
        .padStart(2, '0');

/** A color as #rrggbb and how solid it is (0–100), or null for one that is not a plain color. */
export function splitColor(
    color: string,
): { hex: string; alpha: number } | null {
    const value = color.trim().toLowerCase();
    const short = /^#([0-9a-f])([0-9a-f])([0-9a-f])([0-9a-f])?$/.exec(value);
    const full = short
        ? `#${short
              .slice(1)
              .filter(Boolean)
              .map((digit) => digit + digit)
              .join('')}`
        : value;

    if (/^#[0-9a-f]{6}(?:[0-9a-f]{2})?$/.test(full)) {
        return {
            hex: full.slice(0, 7),
            alpha:
                full.length === 9
                    ? Math.round((parseInt(full.slice(7), 16) / 255) * 100)
                    : 100,
        };
    }

    const rgb =
        /^rgba?\(\s*(\d+(?:\.\d+)?)[\s,]+(\d+(?:\.\d+)?)[\s,]+(\d+(?:\.\d+)?)(?:[\s,/]+(\d*\.?\d+)(%)?)?\s*\)$/.exec(
            value,
        );

    return rgb
        ? {
              hex: `#${hex(Number(rgb[1]))}${hex(Number(rgb[2]))}${hex(Number(rgb[3]))}`,
              alpha:
                  rgb[4] === undefined
                      ? 100
                      : Math.round(Number(rgb[4]) * (rgb[5] ? 1 : 100)),
          }
        : null;
}

export function joinColor(color: string, alpha: number): string {
    return alpha >= 100 ? color : color + hex((Math.max(0, alpha) / 100) * 255);
}
