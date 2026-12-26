import words from '../../builder/chart-words.json';
import { decimal as stored, readNumber } from './chartData';
import type { ChartPoint } from './chartData';
import { escapeHtml, phpTrim } from './html';
import { localized } from './localized';
import type { BuilderMedia } from './types';

/*
 * Draws a chart as plain HTML and a little SVG, step by step and byte for
 * byte like App\Builder\Rendering\ChartMarkup.
 */

type Scale = { min: number; max: number; step: number };
type Table = { head: string[]; rows: string[][]; note: string };
type Look = Record<string, string>;

/** Kinds drawn as rows on one axis. */
const ROWS = ['bars', 'compare', 'timeline', 'bullet'];
/** Colours of the parts of a whole; the rest are gray, never the first ones again. */
const COLORS = 8;
const MAX_TICKS = 24;
const MAX_BANDS = 4;
const MAX_STARS = 10;
const MAX_MOTION = 5000;
const STAR =
    'M12 2.5l2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 17.3l-5.9 3.3 1.3-6.6-4.9-4.6 6.6-.8z';

/** Like App\Core\Money\Price::separators(). */
const SEPARATORS: Record<string, [string, string]> = {
    en: [',', '.'],
    de: ['.', ','],
    it: ['.', ','],
    es: ['.', ','],
    ro: ['.', ','],
    hr: ['.', ','],
    sr: ['.', ','],
    sl: ['.', ','],
};

const split = (number: number): [number, string] => {
    const scaled = Math.floor(number * 1000 + 0.5);
    const whole = Math.floor(scaled / 1000);

    return [
        whole,
        String(scaled - whole * 1000)
            .padStart(3, '0')
            .replace(/0+$/, ''),
    ];
};

/** A number for CSS and SVG: "33.333". */
const plain = (number: number): string => {
    const [whole, rest] = split(number);

    return `${whole}${rest === '' ? '' : `.${rest}`}`;
};
const share = (percent: number): string => `${plain(percent)}%`;
const tenth = (number: number): number => Math.floor(number * 10 + 0.5) / 10;
/** How much of the whole, in percent, between 0 and 100. */
const part = (value: number, whole: number): number =>
    whole > 0 ? Math.min(100, Math.max(0, (value / whole) * 100)) : 0;
const percent = (scale: Scale, value: number): number =>
    part(value - scale.min, scale.max - scale.min);
const slot = (index: number): string =>
    index < COLORS ? `var(--ch-${index + 1})` : 'var(--ch-rest)';
const segment = (name: string, start: number, size: number): string =>
    `<span class="b-ch-seg" data-part="${name}" style="--s:${share(start)};--w:${share(size)}"></span>`;

function decimal(text: string): number | null {
    const found = stored(phpTrim(text).replaceAll(',', '.'));

    return found === '' ? null : Number(found);
}

function style(look: Look): string {
    const set = Object.entries(look).filter(([, value]) => value !== '');

    return set.length === 0
        ? ''
        : ` style="${escapeHtml(set.map(([name, value]) => `${name}:${value}`).join(';'))}"`;
}

/** A step people count in: three to six of them on the axis. */
function nice(span: number): number {
    let unit = 1;

    while (span / unit > 10) {
        unit *= 10;
    }

    while (span / unit <= 1 && unit > 0.001) {
        unit /= 10;
    }

    const size = span / unit;

    return unit * (size <= 2.5 ? 0.5 : size <= 5 ? 1 : 2);
}

function ticks(scale: Scale): number[] {
    if ((scale.max - scale.min) / scale.step > MAX_TICKS) {
        return [scale.min, scale.max];
    }

    const found: number[] = [];

    for (
        let index = 0;
        scale.min + index * scale.step <= scale.max + scale.step / 1000;
        index++
    ) {
        found.push(scale.min + index * scale.step);
    }

    return found;
}

/** The attributes of the figure and what is inside it. */
export function drawChart(
    s: Record<string, unknown>,
    t: Record<string, string>,
    points: ChartPoint[],
    locale: string,
    media: Record<string, BuilderMedia>,
): { root: string; body: string } {
    const chart = new Chart(s, t, points, locale, media);

    return {
        root: chart.root(),
        body: points.length === 0 ? '' : chart.body(),
    };
}

class Chart {
    private readonly s: Record<string, unknown>;
    private readonly t: Record<string, string>;
    private readonly points: ChartPoint[];
    private readonly locale: string;
    private readonly media: Record<string, BuilderMedia>;
    private readonly kind: string;
    private readonly tips: boolean;

    constructor(
        s: Record<string, unknown>,
        t: Record<string, string>,
        points: ChartPoint[],
        locale: string,
        media: Record<string, BuilderMedia>,
    ) {
        this.s = s;
        this.t = t;
        this.points = points;
        this.locale = locale;
        this.media = media;
        this.kind = this.choice('kind');
        this.tips = this.on('tips');
    }

    root(): string {
        let html = ` data-cms-chart="${this.kind}"`;

        if (ROWS.includes(this.kind)) {
            html += ` data-rows data-way="${this.kind === 'bars' ? this.choice('way') : 'horizontal'}" data-labels="${this.labels()}"`;
        }

        html +=
            (this.on('dim') ? ' data-dim' : '') +
            (this.on('patterns') ? ' data-patterns' : '') +
            (this.tips ? ' data-tips' : '');

        const moves = this.on('animate');

        if (moves) {
            html +=
                ` data-motion="${this.choice('effect')}" data-ease="${this.choice('easing')}"` +
                (this.on('replay') ? ' data-replay' : '') +
                (this.on('count_up') ? ' data-count' : '');
        }

        const duration = this.whole('duration');
        const thickness = this.whole('thickness');
        const height = this.whole('height');
        const radius = this.whole('radius');
        html += style({
            '--ch-1': this.choice('color_a'),
            '--ch-2': this.choice('color_b'),
            '--ch-track': this.choice('color_track'),
            '--bar': thickness > 0 ? `${thickness}px` : '',
            '--tall': height > 0 ? `${height}px` : '',
            '--round': radius === 4 ? '' : `${radius}px`,
            '--dur': moves && duration !== 1100 ? `${duration}ms` : '',
            '--lag': moves ? this.lag(duration) : '',
        });

        // Shown above the drawing it needs no other name.
        return (
            html +
            (this.t.title !== '' && !this.on('caption')
                ? ` aria-label="${escapeHtml(this.t.title)}"`
                : '')
        );
    }

    /** The wait between two rows, shorter where many of them would take too long. */
    private lag(duration: number): string {
        const gaps = this.points.length - 1;
        let lag = this.whole('stagger');

        if (gaps > 0) {
            lag = Math.max(
                0,
                Math.min(
                    lag,
                    Math.floor((MAX_MOTION * 5 - duration * 7) / 5 / gaps),
                ),
            );
        }

        return lag === 140 ? '' : `${lag}ms`;
    }

    body(): string {
        const table = this.table();
        const tips = this.sentences(table);
        let html = '';

        if (this.on('caption') && (this.t.title !== '' || this.t.note !== '')) {
            html +=
                '<figcaption class="b-ch-caption">' +
                (this.t.title === ''
                    ? ''
                    : `<span class="b-ch-title">${escapeHtml(this.t.title)}</span>`) +
                (this.t.note === ''
                    ? ''
                    : `<span class="b-ch-note">${escapeHtml(this.t.note)}</span>`) +
                '</figcaption>';
        }

        switch (this.kind) {
            case 'mirror':
                html += this.mirror(tips);
                break;
            case 'ring':
                html += this.rings(tips);
                break;
            case 'radial':
                html += this.radial(tips);
                break;
            case 'meter':
                html += this.meters(tips);
                break;
            case 'stacked':
                html += this.stacked(tips);
                break;
            case 'rating':
                html += this.rating(tips);
                break;
            default:
                html += this.rows(tips);
        }

        if (this.on('save')) {
            // Only with scripts: they draw the file (chart.js).
            html += `<div class="b-ch-save" hidden>${['png', 'svg']
                .map(
                    (format) =>
                        `<button type="button" data-chart-save="${format}" aria-label="${escapeHtml(this.word(format))}">${format.toUpperCase()}</button>`,
                )
                .join('')}</div>`;
        }

        return html + this.tableMarkup(table);
    }

    // The kinds ----------------------------------------------------------

    private rows(tips: string[]): string {
        const scale = this.scale();
        const axis = this.on('axis');
        let html = '';

        // Columns name the unit above the axis, not at its last number.
        if (
            axis &&
            this.t.unit !== '' &&
            this.kind === 'bars' &&
            this.choice('way') !== 'horizontal'
        ) {
            html += `<div class="b-ch-unit" aria-hidden="true">${escapeHtml(this.t.unit)}</div>`;
        }

        if (this.kind === 'compare') {
            html += this.legend('');
        }

        // Columns have to know how many they are, and how long the numbers beside them.
        const columns =
            this.kind === 'bars' && this.choice('way') !== 'horizontal';
        const look = columns
            ? style({
                  '--cols': String(this.points.length),
                  '--an': axis
                      ? String(
                            Math.max(
                                ...ticks(scale).map(
                                    (tick) =>
                                        Array.from(this.number(tick)).length,
                                ),
                            ),
                        )
                      : '',
              })
            : '';
        html += `<div class="b-ch-grid"${look}${this.list()}>`;

        this.points.forEach((point, index) => {
            const from = percent(scale, Number(point.value));
            html +=
                this.open('b-ch-row', {
                    '--i': String(index),
                    '--c': point.color,
                    '--d': point.color2,
                    '--k': point.ink,
                    '--e': columns
                        ? share(
                              Math.max(
                                  from,
                                  point.to === ''
                                      ? 0
                                      : percent(scale, Number(point.to)),
                              ),
                          )
                        : '',
                    // Written into a bar of a timeline: it starts where the bar does.
                    '--in':
                        this.kind === 'timeline' && this.labels() === 'inside'
                            ? share(from)
                            : '',
                }) +
                this.label(point) +
                `<span class="b-ch-track" aria-hidden="true">${this.marks(scale, point, from)}</span>` +
                (this.on('values') ? this.rowValue(point) : '') +
                this.close(tips[index]);
        });

        return `${html}${axis ? this.axis(scale) : ''}</div>`;
    }

    private marks(scale: Scale, point: ChartPoint, from: number): string {
        const to = point.to === '' ? null : percent(scale, Number(point.to));

        if (this.kind === 'compare') {
            return (
                segment('a', 0, from) + (to === null ? '' : segment('b', 0, to))
            );
        }

        if (this.kind === 'timeline') {
            return to === null || to < from
                ? `<span class="b-ch-seg b-ch-stone" style="--p:${share(from)}"></span>`
                : segment('a', from, to - from);
        }

        if (this.kind === 'bullet') {
            const bands = this.bands();
            let html = '';
            let start = 0;

            bands.forEach((band, index) => {
                const end = percent(scale, band);
                html += `<span class="b-ch-band" style="--s:${share(start)};--w:${share(Math.max(0, end - start))};--n:${bands.length - index}"></span>`;
                start = end;
            });

            return (
                html +
                segment('a', 0, from) +
                (to === null
                    ? ''
                    : `<span class="b-ch-target" style="--p:${share(to)}"></span>`)
            );
        }

        return (
            segment('a', 0, from) +
            (to === null || to <= from ? '' : segment('b', from, to - from))
        );
    }

    private rowValue(point: ChartPoint): string {
        if (this.kind === 'compare' && point.text === '') {
            const number = (value: string): string =>
                `<span class="b-ch-n">${escapeHtml(this.amount(Number(value)))}</span>`;

            return `<span class="b-ch-value b-ch-pair"${this.hidden()}>${number(point.value)}${point.to === '' ? '' : number(point.to)}</span>`;
        }

        return this.value(point);
    }

    private axis(scale: Scale): string {
        const found = ticks(scale);
        const where = this.choice('unit_at');
        // A long last label (its number and unit) needs the place of the one before it, on an axis of about 300 px.
        const last =
            found.length === 0
                ? ''
                : this.number(found[found.length - 1]!) +
                  (where === 'none' || this.t.unit === ''
                      ? ''
                      : ` ${this.t.unit}`);
        const near =
            found.length > 2 &&
            Array.from(last).length * 7 * (found.length - 1) > 260
                ? found.length - 2
                : -1;
        const html = found
            .map((tick, index) => {
                const at = percent(scale, tick);
                const named =
                    this.t.unit !== '' &&
                    (where === 'all' ||
                        (where === 'last' && index === found.length - 1));

                return `<span class="b-ch-tick"${at <= 0 ? ' data-edge="start"' : at >= 100 ? ' data-edge="end"' : ''}${index === near ? ' data-near' : ''} style="--p:${share(at)}">${escapeHtml(this.number(tick))}${named ? `<span class="b-ch-tick-unit"> ${escapeHtml(this.t.unit)}</span>` : ''}</span>`;
            })
            .join('');

        return `<div class="b-ch-axis-row" aria-hidden="true"><span class="b-ch-gap"></span><div class="b-ch-axis">${html}</div><span class="b-ch-gap"></span></div>`;
    }

    private mirror(tips: string[]): string {
        let most = decimal(this.t.scale_max) ?? 0;

        if (most <= 0) {
            for (const point of this.points) {
                most = Math.max(most, Number(point.value), Number(point.to));
            }
        }

        const values = this.on('values');
        const room = { a: 0, b: 0 };
        let rows = '';

        this.points.forEach((point, index) => {
            const sides = [
                {
                    side: 'a' as const,
                    value: point.value,
                    text:
                        point.text !== ''
                            ? point.text
                            : this.amount(Number(point.value)),
                },
                {
                    side: 'b' as const,
                    value: point.to,
                    text: point.to === '' ? '' : this.amount(Number(point.to)),
                },
            ];
            rows +=
                this.open('b-ch-row', {
                    '--i': String(index),
                    '--c': point.color,
                    '--d': point.color2,
                }) + this.label(point);

            for (const { side, value, text } of sides) {
                room[side] = Math.max(room[side], Array.from(text).length);
                rows +=
                    `<span class="b-ch-half" data-side="${side}" aria-hidden="true"><span class="b-ch-half-area" style="--w:${share(part(Number(value), most))}"><span class="b-ch-seg" data-part="${side}"></span>` +
                    (values && text !== ''
                        ? `<span class="b-ch-value b-ch-n">${escapeHtml(text)}</span>`
                        : '') +
                    '</span></span>';
            }

            rows += this.close(tips[index]);
        });

        // Room for the longest value past the end of the bars, in characters.
        const look = values
            ? ` style="--room-a:${room.a + 1}ch;--room-b:${room.b + 1}ch"`
            : '';

        return `<div class="b-ch-mirror"${look}>${this.legend(' b-ch-legend-mirror')}<div class="b-ch-mirror-rows"${this.list()}>${rows}</div></div>`;
    }

    private rings(tips: string[]): string {
        const html = this.points
            .map((point, index) => {
                const size = part(Number(point.value), this.goal(point));

                return (
                    this.open('b-ch-ring', {
                        '--i': String(index),
                        '--p': plain(size),
                        '--c': point.color,
                    }) +
                    `<span class="b-ch-ring-figure"${this.hidden()}><svg viewBox="0 0 36 36" aria-hidden="true" focusable="false"><circle class="b-ch-ring-track" cx="18" cy="18" r="15.5"></circle>` +
                    (size > 0
                        ? '<circle class="b-ch-ring-bar" cx="18" cy="18" r="15.5" pathLength="100"></circle>'
                        : '') +
                    '</svg>' +
                    (this.on('values')
                        ? `<span class="b-ch-value b-ch-n">${escapeHtml(this.text(point))}</span>`
                        : '') +
                    '</span>' +
                    this.label(point) +
                    this.close(tips[index])
                );
            })
            .join('');

        return `<div class="b-ch-rings"${this.list()}>${html}</div>`;
    }

    private radial(tips: string[]): string {
        const count = this.points.length;
        const band = Math.min(11, 33 / count);
        let rings = '';
        let legend = '';

        this.points.forEach((point, index) => {
            const goal = this.goal(point);
            const size = part(Number(point.value), goal);
            const color = point.color !== '' ? point.color : slot(index);
            // The first one innermost, so the last is the longest ring.
            const circle = `cx="50" cy="50" r="${plain(47 - band * (count - 1 - index) - band / 2)}"`;
            const width = plain(band * 0.62);
            rings +=
                `<circle class="b-ch-ring-track" ${circle}${style({ '--t': width })}></circle>` +
                (size > 0
                    ? `<circle class="b-ch-ring-bar" ${circle} pathLength="100"${style({ '--i': String(index), '--p': plain(size), '--c': color, '--t': width })}></circle>`
                    : '');
            legend +=
                this.open('b-ch-radial-item', {
                    '--i': String(index),
                    '--c': color,
                }) +
                (this.on('values')
                    ? `<span class="b-ch-value"${this.hidden()}><span class="b-ch-n">${escapeHtml(this.text(point))}</span><span class="b-ch-goal">/${escapeHtml(this.amount(goal))}</span></span>`
                    : '') +
                `<span class="b-ch-name"${this.hidden()}><span class="b-ch-swatch"></span><span class="b-ch-label">${escapeHtml(point.label)}</span></span>` +
                this.close(tips[index]);
        });

        return `<div class="b-ch-radial"><div class="b-ch-radial-legend"${this.list()}>${legend}</div><div class="b-ch-radial-figure" aria-hidden="true"><svg viewBox="0 0 100 100" aria-hidden="true" focusable="false">${rings}</svg></div></div>`;
    }

    private meters(tips: string[]): string {
        const cells = this.whole('cells');
        const html = this.points
            .map((point, index) => {
                const filled = Math.floor(
                    (part(Number(point.value), this.goal(point)) * cells) /
                        100 +
                        0.5,
                );
                const image = this.media[point.image];

                return (
                    this.open('b-ch-meter', {
                        '--i': String(index),
                        '--n': String(cells),
                        '--c': point.color,
                    }) +
                    (image
                        ? `<img class="b-ch-picture" src="${escapeHtml(image.url)}" alt="" loading="lazy">`
                        : '') +
                    this.label(point) +
                    (this.on('values') ? this.value(point) : '') +
                    '<span class="b-ch-cells" aria-hidden="true">' +
                    Array.from({ length: cells }, (_, cell) =>
                        cell < filled
                            ? `<span data-on style="--j:${cell}"></span>`
                            : '<span></span>',
                    ).join('') +
                    '</span>' +
                    this.close(tips[index])
                );
            })
            .join('');

        return `<div class="b-ch-meters"${this.list()}>${html}</div>`;
    }

    private stacked(tips: string[]): string {
        const total = this.total();
        let bar = '';
        let legend = '';

        this.points.forEach((point, index) => {
            const amount = Math.max(0, Number(point.value));
            const size = part(amount, total);
            const look = {
                '--i': String(index),
                '--c': point.color !== '' ? point.color : slot(index),
            };
            const pattern = ` data-p="${index % 6}"`;
            // As flexible as large: the gaps between them take from all of them alike.
            bar +=
                size > 0
                    ? `<span class="b-ch-seg"${pattern}${style({ ...look, '--w': plain(size) })}></span>`
                    : '';
            legend +=
                this.open('b-ch-legend-item', look) +
                `<span class="b-ch-swatch"${pattern} aria-hidden="true"></span>` +
                this.label(point);

            if (this.on('values')) {
                const text = this.text(point);
                const rate = this.rate(amount, total);
                // What already is a percentage needs no second one.
                legend += `<span class="b-ch-value"${this.hidden()}><span class="b-ch-n">${escapeHtml(text)}</span>${rate === text ? '' : ` <span class="b-ch-rate b-ch-n">${escapeHtml(rate)}</span>`}</span>`;
            }

            legend += this.close(tips[index]);
        });

        return `<div class="b-ch-stack" aria-hidden="true">${bar}</div><div class="b-ch-legend b-ch-legend-stack"${this.list()}>${legend}</div>`;
    }

    private rating(tips: string[]): string {
        const { average, total, stars } = this.ratings();
        const drawn =
            `<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="${STAR}"></path></svg>`.repeat(
                stars,
            );
        const rows = this.points
            .map((point, index) => {
                const amount = Math.max(0, Number(point.value));

                return (
                    this.open('b-ch-row', {
                        '--i': String(index),
                        '--c': point.color,
                    }) +
                    this.label(point) +
                    `<span class="b-ch-track" aria-hidden="true">${segment('a', 0, part(amount, total))}</span>` +
                    (this.on('values')
                        ? `<span class="b-ch-value b-ch-n"${this.hidden()}>${escapeHtml(point.text !== '' ? point.text : this.rate(amount, total))}</span>`
                        : '') +
                    this.close(tips[index])
                );
            })
            .join('');

        return (
            `<div class="b-ch-rating"><div class="b-ch-summary"${this.tips ? '' : ' aria-hidden="true"'}>` +
            `<span class="b-ch-average b-ch-n"${this.hidden()}>${escapeHtml(this.number(tenth(average)))}</span>` +
            `<span class="b-ch-stars" aria-hidden="true" style="--w:${share(part(average, stars))}"><span>${drawn}</span><span class="b-ch-stars-on">${drawn}</span></span>` +
            `<span class="b-ch-total"${this.hidden()}>${escapeHtml(this.withUnit(this.number(total)))}</span>` +
            (this.tips
                ? `<span class="b-ch-sr">${escapeHtml(this.averageNote())}</span>`
                : '') +
            `</div><div class="b-ch-grid"${this.list()}>${rows}</div></div>`
        );
    }

    // The table ------------------------------------------------------------

    private table(): Table {
        const word = (key: string): string => this.word(key);

        if (['ring', 'radial', 'meter'].includes(this.kind)) {
            return {
                head: ['item', 'value', 'goal', 'progress'].map(word),
                rows: this.points.map((point) => {
                    const goal = this.goal(point);

                    return [
                        point.label,
                        this.said(point),
                        this.withUnit(this.amount(goal)),
                        this.rate(Number(point.value), goal),
                    ];
                }),
                note: '',
            };
        }

        if (this.kind === 'stacked' || this.kind === 'rating') {
            const total = this.total();
            const stacked = this.kind === 'stacked';

            return {
                head: (stacked
                    ? ['item', 'value', 'share']
                    : ['rating', 'count', 'share']
                ).map(word),
                rows: this.points.map((point) => {
                    const amount = Math.max(0, Number(point.value));

                    return [
                        point.label,
                        stacked ? this.said(point) : this.number(amount),
                        this.rate(amount, total),
                    ];
                }),
                note: stacked ? '' : this.averageNote(),
            };
        }

        if (this.kind === 'bars') {
            return {
                head: ['item', 'value'].map(word),
                rows: this.points.map((point) => [
                    point.label,
                    this.said(point),
                ]),
                note: '',
            };
        }

        return {
            head: [
                word('item'),
                ...(this.kind === 'timeline'
                    ? ['start', 'finish'].map(word)
                    : this.kind === 'bullet'
                      ? ['value', 'target'].map(word)
                      : [this.series('a'), this.series('b')]),
            ],
            rows: this.points.map((point) => [
                point.label,
                this.kind !== 'timeline' && point.text !== ''
                    ? point.text
                    : this.withUnit(this.amount(Number(point.value))),
                point.to === ''
                    ? '–'
                    : this.withUnit(this.amount(Number(point.to))),
            ]),
            note: '',
        };
    }

    private tableMarkup(table: Table): string {
        const title =
            (this.t.title !== '' ? this.t.title : this.word('data')) +
            (table.note === '' ? '' : ` – ${table.note}`);
        const html =
            `<table><caption>${escapeHtml(title)}</caption><thead><tr>` +
            table.head
                .map((name) => `<th scope="col">${escapeHtml(name)}</th>`)
                .join('') +
            '</tr></thead><tbody>' +
            table.rows
                .map(
                    (row) =>
                        row
                            .map((cell, index) =>
                                index === 0
                                    ? `<tr><th scope="row">${escapeHtml(cell)}</th>`
                                    : `<td>${escapeHtml(cell)}</td>`,
                            )
                            .join('') + '</tr>',
                )
                .join('') +
            '</tbody></table>';

        return this.on('table')
            ? `<details class="b-ch-data"><summary>${escapeHtml(this.word('show'))}</summary>${html}</details>`
            : // Hidden with its box: a hidden table alone can still widen the page.
              `<div class="b-ch-sr">${html}</div>`;
    }

    /** Each row as a sentence, for the tips: "Workshop: 210". */
    private sentences(table: Table): string[] {
        const names = table.head.slice(1);

        return table.rows.map(
            (row) =>
                `${row[0]} – ${row
                    .slice(1)
                    .map((cell, index) =>
                        names.length > 1 ? `${names[index]}: ${cell}` : cell,
                    )
                    .join(', ')}`,
        );
    }

    // The parts --------------------------------------------------------------

    private list(): string {
        return this.tips ? ' role="list"' : ' aria-hidden="true"';
    }

    private hidden(): string {
        return this.tips ? ' aria-hidden="true"' : '';
    }

    private open(name: string, look: Look): string {
        return `<div class="b-ch-mark ${name}"${style(look)}${this.tips ? ' role="listitem" tabindex="0"' : ''}>`;
    }

    private close(tip: string): string {
        return `${this.tips ? `<span class="b-ch-sr">${escapeHtml(tip)}</span><span class="b-ch-tip" aria-hidden="true">${escapeHtml(tip)}</span>` : ''}</div>`;
    }

    private label(point: ChartPoint): string {
        return `<span class="b-ch-label"${this.hidden()}>${escapeHtml(point.label)}</span>`;
    }

    private value(point: ChartPoint): string {
        return `<span class="b-ch-value b-ch-n"${this.hidden()}>${escapeHtml(this.text(point))}</span>`;
    }

    private legend(name: string): string {
        const item = (side: 'a' | 'b'): string =>
            `<span class="b-ch-legend-item"><span class="b-ch-swatch" data-part="${side}"></span>${escapeHtml(this.series(side))}</span>`;

        return `<div class="b-ch-legend${name}" aria-hidden="true">${item('a')}${item('b')}</div>`;
    }

    private series(side: 'a' | 'b'): string {
        const name = this.t[`series_${side}`];

        return name !== ''
            ? name
            : this.word('series').replaceAll('{n}', side === 'a' ? '1' : '2');
    }

    // The numbers --------------------------------------------------------------

    /** What the chart says of a point: its own text, or the number (with the end of the range). */
    private text(point: ChartPoint): string {
        if (point.text !== '') {
            return point.text;
        }

        let text = this.number(Number(point.value));

        if (
            point.to !== '' &&
            ['bars', 'timeline'].includes(this.kind) &&
            Number(point.to) > Number(point.value)
        ) {
            text += `–${this.number(Number(point.to))}`;
        }

        return `${this.t.prefix}${text}${this.t.suffix}`;
    }

    private amount(number: number): string {
        return `${this.t.prefix}${this.number(number)}${this.t.suffix}`;
    }

    private withUnit(text: string): string {
        return this.t.unit === '' ? text : `${text} ${this.t.unit}`;
    }

    /** For the table: its own words say it all, a number has its unit. */
    private said(point: ChartPoint): string {
        return point.text !== '' ? point.text : this.withUnit(this.text(point));
    }

    private rate(of: number, total: number): string {
        return `${this.number(total > 0 ? tenth((of / total) * 100) : 0)}%`;
    }

    /** In the way of the page's language, at most three decimals. */
    private number(number: number): string {
        const [thousands, point] = SEPARATORS[this.locale] ?? ['\u00a0', ','];
        const [whole, rest] = split(Math.abs(number));
        // The years of a timeline stand in one.
        const text =
            this.kind === 'timeline' && whole < 10000
                ? String(whole)
                : String(whole).replace(/\B(?=(?:\d{3})+$)/g, thousands);

        return `${number < 0 && (whole > 0 || rest !== '') ? '-' : ''}${text}${rest === '' ? '' : point + rest}`;
    }

    private goal(point: ChartPoint): number {
        return point.to !== ''
            ? Number(point.to)
            : (decimal(this.t.scale_max) ?? 100);
    }

    private total(): number {
        return this.points.reduce(
            (total, point) => total + Math.max(0, Number(point.value)),
            0,
        );
    }

    /** Where the bands of a bullet chart end. */
    private bands(): number[] {
        const bands: number[] = [];

        for (const text of this.kind === 'bullet'
            ? phpTrim(this.t.bands).split(/[ ;|]+/)
            : []) {
            const band = decimal(text.replace(/,+$/, ''));

            if (band !== null && !bands.includes(band)) {
                bands.push(band);
            }
        }

        return bands.sort((a, b) => a - b).slice(0, MAX_BANDS);
    }

    private scale(): Scale {
        const min = decimal(this.t.scale_min) ?? 0;
        const chosen = decimal(this.t.scale_max);
        const wanted = decimal(this.t.step) ?? 0;

        if (chosen !== null && chosen > min) {
            return {
                min,
                max: chosen,
                step: wanted > 0 ? wanted : nice(chosen - min),
            };
        }

        const top = Math.max(
            min,
            ...this.points.flatMap((point) => [
                Number(point.value),
                point.to === '' ? min : Number(point.to),
            ]),
            ...this.bands(),
        );
        const max = top > min ? top : min + 1;
        const step = wanted > 0 ? wanted : nice(max - min);

        return {
            min,
            max: min + Math.ceil((max - min) / step - 0.000000001) * step,
            step,
        };
    }

    private ratings(): { average: number; total: number; stars: number } {
        let total = 0;
        let sum = 0;
        let best = 1;

        this.points.forEach((point, index) => {
            // "5", "4 ★"; anything else counts down to one.
            const read = readNumber(point.label, this.locale);
            const level =
                read === '' ? this.points.length - index : Number(read);
            const amount = Math.max(0, Number(point.value));
            total += amount;
            sum += level * amount;
            best = Math.max(best, level);
        });

        return {
            average: total > 0 ? sum / total : 0,
            total,
            stars: Math.min(MAX_STARS, Math.ceil(best)),
        };
    }

    private averageNote(): string {
        const { average, stars } = this.ratings();

        return this.word('average')
            .replaceAll('{a}', this.number(tenth(average)))
            .replaceAll('{b}', String(stars));
    }

    // The settings ---------------------------------------------------------------

    /** Two bars or the bands of a target leave no room for a name inside. */
    private labels(): string {
        const labels = this.choice('labels');

        return labels === 'inside' && ['compare', 'bullet'].includes(this.kind)
            ? 'stacked'
            : labels;
    }

    private choice(key: string): string {
        const value = this.s[key];

        return typeof value === 'string' ? value : '';
    }

    private on(key: string): boolean {
        return this.s[key] === true;
    }

    private whole(key: string): number {
        const value = this.s[key];

        return Number.isInteger(value) ? (value as number) : 0;
    }

    private word(key: string): string {
        const found = localized(
            (words as Record<string, Record<string, string>>)[key],
            this.locale,
        );

        return typeof found === 'string' ? found : '';
    }
}
