import { phpTrim } from './html';
import { slideRows } from './slideData';
import { isValidStyleValue } from './styleValue';
import type { DynamicValue, RenderContext, StyleProperty } from './types';

/*
 * The points of a chart, typed by hand or read from data, step by step like
 * App\Builder\Rendering\ChartData.
 */

export type ChartPoint = {
    label: string;
    value: string;
    /** The end of a range, the other series, a goal or a target. */
    to: string;
    /** Shown instead of the number. */
    text: string;
    color: string;
    color2: string;
    ink: string;
    image: string;
};

export const MAX_POINTS = 100;

/** What fills in the parts of a point made of data. */
export const CHART_SLOTS: Record<string, DynamicValue['kind'][]> = {
    label: ['text'],
    value: ['text'],
    to: ['text'],
    image: ['media', 'gallery'],
};

const COLOR: StyleProperty = { name: 'color', group: '', kind: 'color' };
const OWN = /^(?:fields|row|shop|event)\./;

const text = (value: unknown, limit: number): string =>
    typeof value === 'string'
        ? Array.from(phpTrim(value)).slice(0, limit).join('')
        : '';
const color = (value: unknown): string =>
    typeof value === 'string' && isValidStyleValue(COLOR, phpTrim(value))
        ? phpTrim(value)
        : '';

/** A number as it is stored: "12.5", at most three decimals; "" for anything else. */
export const decimal = (value: unknown): string =>
    typeof value === 'string' && /^-?[0-9]{1,12}(?:\.[0-9]{1,3})?$/.test(value)
        ? value
        : '';

/** One point as the panel edits it: it may still wait for its name and value. */
export function chartPoint(value: unknown): ChartPoint {
    const point = (
        typeof value === 'object' && value !== null ? value : {}
    ) as Record<string, unknown>;

    return {
        label: text(point.label, 200),
        value: decimal(point.value),
        to: decimal(point.to),
        text: text(point.text, 80),
        color: color(point.color),
        color2: color(point.color2),
        ink: color(point.ink),
        image:
            typeof point.image === 'string' &&
            /^[0-9a-hjkmnp-tv-z]{26}$/.test(point.image)
                ? point.image
                : '',
    };
}

/** Only well-formed points; one without a name and a value is none. */
export const cleanPoints = (points: unknown): ChartPoint[] =>
    (Array.isArray(points) ? points : [])
        .map(chartPoint)
        .filter((point) => point.label !== '' || point.value !== '')
        .slice(0, MAX_POINTS);

/** The points to draw, from wherever the element takes them. */
export function chartPoints(
    id: string,
    settings: Record<string, unknown>,
    context: RenderContext,
): ChartPoint[] {
    const rows = ['query', 'rows'].includes(String(settings.source))
        ? slideRows(id, settings, context)
        : null;

    return cleanPoints(
        rows === null
            ? settings.points
            : rows.map((row) => fromData(settings, row, context.locale ?? '')),
    );
}

function fromData(
    settings: Record<string, unknown>,
    row: Record<string, DynamicValue>,
    locale: string,
): Record<string, string> {
    const chosen = (slot: string): string | null => {
        const key = settings[`${slot}_from`];

        return typeof key === 'string' && key !== ''
            ? (row[key]?.value ?? '')
            : null;
    };
    const keys = Object.keys(row);
    const name = keys.find(
        (key) =>
            row[key].kind === 'text' &&
            (key === 'title' || row.title === undefined),
    );
    // The value is another field than the name.
    const named = chosen('label') === null ? name : settings.label_from;
    const own = keys.find(
        (key) =>
            key !== named &&
            row[key].kind === 'text' &&
            OWN.test(key) &&
            readNumber(row[key].value, locale) !== '',
    );

    return {
        label: chosen('label') ?? (name === undefined ? '' : row[name].value),
        value: readNumber(
            chosen('value') ?? (own === undefined ? '' : row[own].value),
            locale,
        ),
        to: readNumber(chosen('to') ?? '', locale),
        image: (chosen('image') ?? '').split(',')[0],
    };
}

/**
 * A number as people write it ("1 250 Ft", "12,5%", "1.250,50"), in the
 * stored form; "" when it is not one number (a date, "10–15").
 */
export function readNumber(written: string, locale: string): string {
    const match = /^[^0-9]*?(-?)([0-9][0-9.,]*)[^0-9]*$/.exec(
        written
            .replace(/[ \t\r\n\u00a0\u202f\u2009]+/g, '')
            .replaceAll('\u2212', '-'),
    );

    if (match === null) {
        return '';
    }

    const number = match[2].replace(/[.,]+$/, '');
    let point: string;

    // The mark of the decimals: the later of the two, or the only one that stands alone.
    if (number.includes('.') && number.includes(',')) {
        point = number.lastIndexOf('.') > number.lastIndexOf(',') ? '.' : ',';
    } else {
        const mark = number.includes(',') ? ',' : '.';
        const parts = number.split(mark);
        // "1.250" is a thousand, but in English "1,250" is.
        const thousand =
            parts.length === 2 &&
            parts[1].length === 3 &&
            parts[0] !== '0' &&
            parts[0].length <= 3 &&
            mark === (locale === 'en' ? ',' : '.');
        point = parts.length === 2 && !thousand ? mark : '';
    }

    const at = point === '' ? -1 : number.indexOf(point);
    const halves =
        at < 0 ? [number, ''] : [number.slice(0, at), number.slice(at + 1)];

    // What is left of the marks has to stand before groups of three.
    if (
        !/^[0-9]+$|^[0-9]{1,3}(?:([.,])[0-9]{3})(?:\1[0-9]{3})*$/.test(
            halves[0],
        ) ||
        !/^[0-9]*$/.test(halves[1])
    ) {
        return '';
    }

    const whole = halves[0].replace(/[.,]/g, '').replace(/^0+/, '');
    const rest = halves[1].slice(0, 3).replace(/0+$/, '');
    const found = `${whole === '' ? '0' : whole}${rest === '' ? '' : `.${rest}`}`;

    return whole.length > 12 ? '' : `${found === '0' ? '' : match[1]}${found}`;
}
