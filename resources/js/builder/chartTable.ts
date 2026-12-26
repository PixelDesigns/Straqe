import samples from '../../builder/chart-samples.json';
import { chartPoint, cleanPoints, MAX_POINTS, readNumber } from './chartData';
import type { ChartPoint } from './chartData';

/* What the panel of a chart does with its rows: the samples, and tables pasted or read from a file. */

/** As it is stored: without the parts that are empty. */
export type StoredPoint = Partial<ChartPoint>;

/** Without the parts that are empty. The words as they are typed, spaces and all. */
export const storedPoint = (point: ChartPoint): StoredPoint =>
    Object.fromEntries(Object.entries(point).filter(([, part]) => part !== ''));

/** A row as the panel edits it. */
export function editedPoint(value: unknown): ChartPoint {
    const raw = (
        typeof value === 'object' && value !== null ? value : {}
    ) as Record<string, unknown>;

    return {
        ...chartPoint(value),
        label: typeof raw.label === 'string' ? raw.label : '',
        text: typeof raw.text === 'string' ? raw.text : '',
    };
}

/** The cells of a table copied from a spreadsheet, or of a CSV file. */
export function tableCells(text: string): string[][] {
    const plain = text.replace(/^\ufeff/, '').replace(/\r\n?/g, '\n');
    const first = plain.split('\n')[0] ?? '';
    const mark = first.includes('\t') ? '\t' : first.includes(';') ? ';' : ',';
    const rows: string[][] = [];
    let row: string[] = [];
    let cell = '';
    let quoted = false;

    for (let index = 0; index < plain.length; index++) {
        const sign = plain[index];

        if (quoted) {
            if (sign !== '"') {
                cell += sign;
            } else if (plain[index + 1] === '"') {
                cell += '"';
                index++;
            } else {
                quoted = false;
            }
        } else if (sign === '"' && cell === '') {
            quoted = true;
        } else if (sign === mark) {
            row.push(cell);
            cell = '';
        } else if (sign === '\n') {
            rows.push([...row, cell]);
            row = [];
            cell = '';
        } else {
            cell += sign;
        }
    }

    return [...rows, [...row, cell]]
        .map((cells) => cells.map((one) => one.trim()))
        .filter((cells) => cells.some((one) => one !== ''));
}

/** The rows of a chart in a table: name, value, second value, text; its heading is left out. */
export function tablePoints(text: string, locale: string): StoredPoint[] {
    const rows = tableCells(text);
    const isNumber = (cell: string | undefined): boolean =>
        readNumber(cell ?? '', locale) !== '';

    if (rows.length > 1 && !isNumber(rows[0][1]) && isNumber(rows[1][1])) {
        rows.shift();
    }

    return rows
        .slice(0, MAX_POINTS)
        .map(([label = '', value = '', to = '', shown = '']) =>
            storedPoint({
                ...chartPoint({ label, text: shown }),
                value: readNumber(value, locale),
                to: readNumber(to, locale),
            }),
        );
}

type Sample = { settings: Record<string, string>; points: StoredPoint[] };
const all = samples as Record<string, Record<string, Sample>>;

/** Whether the chart still shows what it was made with. */
function shownSample(settings: Record<string, unknown>): Sample | null {
    const now = JSON.stringify(cleanPoints(settings.points));

    return (
        Object.values(all)
            .flatMap((byLocale) => Object.values(byLocale))
            .find(
                (sample) => JSON.stringify(cleanPoints(sample.points)) === now,
            ) ?? null
    );
}

/**
 * Another kind of chart reads other numbers: while nobody has touched the
 * sample, the new kind brings its own. Rows somebody typed always stay.
 */
export function swapSample(
    settings: Record<string, unknown>,
    kind: string,
    locale: string,
): void {
    const old = shownSample(settings);
    const next = all[kind]?.[locale] ?? all[kind]?.en;

    if (!old || !next) {
        return;
    }

    for (const [key, value] of Object.entries(old.settings)) {
        if (settings[key] === value) {
            delete settings[key];
        }
    }

    for (const [key, value] of Object.entries(next.settings)) {
        settings[key] ??= value;
    }

    settings.points = structuredClone(next.points);
}
