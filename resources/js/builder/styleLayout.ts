import {
    ArrowDown,
    ArrowDownToLine,
    ArrowLeft,
    ArrowLeftToLine,
    ArrowRight,
    ArrowRightToLine,
    ArrowUp,
    ArrowUpToLine,
    Ban,
    CaseLower,
    CaseSensitive,
    CaseUpper,
    Columns3,
    EyeOff,
    Italic,
    LayoutGrid,
    Square,
    Strikethrough,
    TextAlignCenter,
    TextAlignEnd,
    TextAlignJustify,
    TextAlignStart,
    Underline,
    WrapText,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { properties } from './definitions';

/*
 * How the style panel lays out the properties of resources/builder/config.json,
 * in the manner of Framer: one row for each property, its full name on the
 * left and the control on the right; icon buttons for the common keywords,
 * an alignment grid for flexbox, the four sides of a box in one row. A
 * property missing here still shows up, in the "other" section at the end.
 */

/** An icon before the value inside the field (the sides of a box). */
export type Prefix = LucideIcon;

export type SegmentOption = {
    value: string;
    icon?: LucideIcon;
    text?: string;
};

export type StyleCell =
    | { kind: 'field'; name: string; prefix?: Prefix; wide?: boolean }
    | {
          kind: 'segmented';
          name: string;
          options: SegmentOption[];
          wide?: boolean;
      }
    /** The 3×3 grid of justify-content and align-items. */
    | { kind: 'align' }
    /** Cells under each other in one column. */
    | { kind: 'stack'; cells: StyleCell[] }
    /**
     * The four sides of a box in one row (top, right, bottom, left), under
     * one name: a key of builder.style_captions.
     */
    | {
          kind: 'sides';
          text: 'padding' | 'margin' | 'inset';
          names: [string, string, string, string];
          icons: [LucideIcon, LucideIcon, LucideIcon, LucideIcon];
      };

export type StyleSection = {
    key: string;
    cells: StyleCell[];
    /** Open when the panel opens. */
    open?: boolean;
    /** Shown only for these values of display (or when something is set). */
    displays?: string[];
};

const FLEX = ['flex', 'inline-flex'];
const GRID = ['grid', 'inline-grid'];

const field = (
    name: string,
    prefix?: Prefix | string,
    wide = false,
): StyleCell => ({
    kind: 'field',
    name,
    // The short texts were for the old two-to-a-row fields; the row has the full name now.
    prefix: typeof prefix === 'string' ? undefined : prefix,
    wide,
});

export const styleSections: StyleSection[] = [
    {
        key: 'layout',
        open: true,
        cells: [
            {
                kind: 'segmented',
                name: 'display',
                wide: true,
                options: [
                    { value: 'block', icon: Square },
                    { value: 'flex', icon: Columns3 },
                    { value: 'grid', icon: LayoutGrid },
                    { value: 'none', icon: EyeOff },
                ],
            },
        ],
    },
    {
        key: 'flex',
        open: true,
        displays: FLEX,
        cells: [
            {
                kind: 'segmented',
                name: 'flex-direction',
                options: [
                    { value: 'row', icon: ArrowRight },
                    { value: 'column', icon: ArrowDown },
                    { value: 'row-reverse', icon: ArrowLeft },
                    { value: 'column-reverse', icon: ArrowUp },
                ],
            },
            {
                kind: 'segmented',
                name: 'flex-wrap',
                options: [
                    { value: 'nowrap', icon: ArrowRight },
                    { value: 'wrap', icon: WrapText },
                ],
            },
            { kind: 'align' },
            {
                kind: 'stack',
                cells: [
                    field('gap', 'Rés'),
                    field('row-gap', 'Sor'),
                    field('column-gap', 'Oszl.'),
                ],
            },
            field('justify-content', 'Fő', true),
            field('align-content', 'Sorok', true),
        ],
    },
    {
        key: 'grid',
        open: true,
        displays: GRID,
        cells: [
            field('grid-template-columns', 'Oszl.', true),
            field('grid-template-rows', 'Sorok', true),
            field('gap', 'Rés'),
            field('grid-auto-flow', 'Irány'),
            field('justify-items', 'Vízsz.'),
            field('align-items', 'Függ.'),
        ],
    },
    {
        key: 'child',
        cells: [
            field('align-self', 'Saját'),
            field('justify-self', 'Vízsz.'),
            field('flex-grow', 'Nő'),
            field('flex-shrink', 'Zsug.'),
            field('flex-basis', 'Alap'),
            field('order', 'Sorr.'),
            field('grid-column', 'Oszl.'),
            field('grid-row', 'Sor'),
        ],
    },
    {
        key: 'size',
        open: true,
        cells: [
            field('width'),
            field('height'),
            field('min-width', 'Min. szél.'),
            field('max-width', 'Max. szél.'),
            field('min-height', 'Min. mag.'),
            field('max-height', 'Max. mag.'),
            field('aspect-ratio', 'Arány'),
            field('overflow', 'Túl'),
            field('object-fit', 'Kitölt'),
            field('object-position', 'Hely'),
        ],
    },
    {
        key: 'spacing',
        open: true,
        cells: [
            {
                kind: 'sides',
                text: 'padding',
                names: [
                    'padding-top',
                    'padding-right',
                    'padding-bottom',
                    'padding-left',
                ],
                icons: [
                    ArrowUpToLine,
                    ArrowRightToLine,
                    ArrowDownToLine,
                    ArrowLeftToLine,
                ],
            },
            {
                kind: 'sides',
                text: 'margin',
                names: [
                    'margin-top',
                    'margin-right',
                    'margin-bottom',
                    'margin-left',
                ],
                icons: [ArrowUp, ArrowRight, ArrowDown, ArrowLeft],
            },
        ],
    },
    {
        key: 'position',
        cells: [
            field('position', 'Mód', true),
            {
                kind: 'sides',
                text: 'inset',
                names: ['top', 'right', 'bottom', 'left'],
                icons: [ArrowUp, ArrowRight, ArrowDown, ArrowLeft],
            },
            field('inset', 'Mind'),
            field('z-index', 'Z'),
        ],
    },
    {
        key: 'typography',
        open: true,
        cells: [
            field('font-family', undefined, true),
            field('font-size', 'Méret'),
            field('font-weight', 'Vast.'),
            field('line-height', 'Sor'),
            field('letter-spacing', 'Betű'),
            field('color', undefined, true),
            {
                kind: 'segmented',
                name: 'text-align',
                wide: true,
                options: [
                    { value: 'left', icon: TextAlignStart },
                    { value: 'center', icon: TextAlignCenter },
                    { value: 'right', icon: TextAlignEnd },
                    { value: 'justify', icon: TextAlignJustify },
                ],
            },
            {
                kind: 'segmented',
                name: 'text-transform',
                options: [
                    { value: 'none', icon: Ban },
                    { value: 'uppercase', icon: CaseUpper },
                    { value: 'lowercase', icon: CaseLower },
                    { value: 'capitalize', icon: CaseSensitive },
                ],
            },
            {
                kind: 'segmented',
                name: 'text-decoration',
                options: [
                    { value: 'none', icon: Ban },
                    { value: 'underline', icon: Underline },
                    { value: 'line-through', icon: Strikethrough },
                ],
            },
            {
                kind: 'segmented',
                name: 'font-style',
                options: [
                    { value: 'normal', text: 'Aa' },
                    { value: 'italic', icon: Italic },
                ],
            },
            field('white-space', 'Szóköz'),
            field('text-wrap', 'Tördel'),
        ],
    },
    {
        key: 'background',
        open: true,
        cells: [
            field('background-color', undefined, true),
            field('background-image', undefined, true),
            field('background-size', 'Méret'),
            field('background-repeat', 'Ism.'),
            field('background-position', 'Hely', true),
        ],
    },
    {
        key: 'border',
        cells: [
            field('border-width', 'Vast.'),
            field('border-style', 'Stílus'),
            field('border-color', undefined, true),
            field('border-radius'),
        ],
    },
    {
        key: 'effects',
        cells: [
            field('opacity'),
            field('cursor', 'Kurzor'),
            field('box-shadow', 'Árnyék', true),
            field('transform', 'Transzf.', true),
            field('transition', 'Átmenet', true),
        ],
    },
];

function names(cells: StyleCell[]): string[] {
    return cells.flatMap((cell) =>
        cell.kind === 'stack'
            ? names(cell.cells)
            : cell.kind === 'align'
              ? ['justify-content', 'align-items']
              : cell.kind === 'sides'
                ? [...cell.names]
                : [cell.name],
    );
}

/** Every property the sections hold, and those they forgot, as "other". */
export const placedProperties = new Set(
    styleSections.flatMap((section) => names(section.cells)),
);

export const otherSection: StyleSection = {
    key: 'other',
    cells: properties
        .filter((property) => !placedProperties.has(property.name))
        .map((property) => field(property.name, undefined, true)),
};

export const sectionProperties = (section: StyleSection): string[] =>
    names(section.cells);

/**
 * The declarations of an element type's own rule (.b-type{…} in its
 * style.css), so the panel can show what applies without a value. The
 * padding and margin shorthands are split into their sides.
 */
export function elementDefaults(css: string): Record<string, string> {
    const body = /^\.b-[\w-]+\{([^}]*)\}/.exec(css.trim())?.[1] ?? '';
    const found: Record<string, string> = {};

    for (const declaration of body.split(';')) {
        const at = declaration.indexOf(':');

        if (at < 1) {
            continue;
        }

        const name = declaration.slice(0, at).trim();
        const value = declaration.slice(at + 1).trim();

        if (name === 'padding' || name === 'margin') {
            const parts = value.split(/\s+/);
            const [top, right = top, bottom = top, left = right] = parts;
            Object.assign(found, {
                [`${name}-top`]: top,
                [`${name}-right`]: right,
                [`${name}-bottom`]: bottom,
                [`${name}-left`]: left,
            });
        } else {
            found[name] = value;
        }
    }

    return found;
}
