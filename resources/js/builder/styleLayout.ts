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
    /** Functions with sliders (blur, brightness …); "glass": with a frosted glass button. */
    | { kind: 'filter'; name: string; glass?: boolean }
    /** A shape to cut to, from a list or typed. */
    | { kind: 'clip'; name: string }
    /** Color, picture, video, gradient and the overlay together (BackgroundEditor). */
    | { kind: 'background'; names: string[] }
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

const field = (name: string, prefix?: Prefix, wide = false): StyleCell => ({
    kind: 'field',
    name,
    prefix,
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
                cells: [field('gap'), field('row-gap'), field('column-gap')],
            },
            field('justify-content', undefined, true),
            field('align-content', undefined, true),
        ],
    },
    {
        key: 'grid',
        open: true,
        displays: GRID,
        cells: [
            field('grid-template-columns', undefined, true),
            field('grid-template-rows', undefined, true),
            field('gap'),
            field('grid-auto-flow'),
            field('justify-items'),
            field('align-items'),
        ],
    },
    {
        key: 'child',
        cells: [
            field('align-self'),
            field('justify-self'),
            field('flex-grow'),
            field('flex-shrink'),
            field('flex-basis'),
            field('order'),
            field('grid-column'),
            field('grid-row'),
        ],
    },
    {
        key: 'size',
        open: true,
        cells: [
            field('width'),
            field('height'),
            field('min-width'),
            field('max-width'),
            field('min-height'),
            field('max-height'),
            field('aspect-ratio'),
            field('overflow'),
            field('object-fit'),
            field('object-position'),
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
            field('position', undefined, true),
            {
                kind: 'sides',
                text: 'inset',
                names: ['top', 'right', 'bottom', 'left'],
                icons: [ArrowUp, ArrowRight, ArrowDown, ArrowLeft],
            },
            field('inset'),
            field('z-index'),
        ],
    },
    {
        key: 'typography',
        open: true,
        cells: [
            field('font-family', undefined, true),
            field('font-size'),
            field('font-weight'),
            field('line-height'),
            field('letter-spacing'),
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
            field('white-space'),
            field('text-wrap'),
        ],
    },
    {
        key: 'background',
        open: true,
        cells: [
            {
                kind: 'background',
                names: [
                    'background-color',
                    'background-image',
                    'background-overlay',
                    'background-size',
                    'background-repeat',
                    'background-position',
                ],
            },
        ],
    },
    {
        key: 'border',
        cells: [
            field('border-width'),
            field('border-style'),
            field('border-color', undefined, true),
            field('border-radius'),
        ],
    },
    {
        key: 'effects',
        cells: [
            field('opacity'),
            { kind: 'filter', name: 'filter' },
            { kind: 'filter', name: 'backdrop-filter', glass: true },
            field('mix-blend-mode'),
            { kind: 'clip', name: 'clip-path' },
            field('cursor'),
            field('box-shadow', undefined, true),
            field('transform', undefined, true),
            field('transition', undefined, true),
        ],
    },
];

function names(cells: StyleCell[]): string[] {
    return cells.flatMap((cell) =>
        cell.kind === 'stack'
            ? names(cell.cells)
            : cell.kind === 'align'
              ? ['justify-content', 'align-items']
              : cell.kind === 'sides' || cell.kind === 'background'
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
 * Which groups an element's style panel offers, the most important first
 * (element.json "styles"). A heading starts with its typography, a container
 * with its layout and has no typography at all; what is not listed appears
 * only when it already holds a value, so nothing set earlier is out of reach.
 */
export type StyleProfile = {
    groups: string[];
    /** Properties that mean nothing for these elements. */
    without?: string[];
    /** The group whose first row chooses the HTML tag (a heading's level): there it matters as much as the font. */
    tag?: string;
};

const FIT = ['object-fit', 'object-position'];
const LAST = ['child', 'position'];

export const styleProfiles: Record<string, StyleProfile> = {
    box: {
        groups: [
            'layout',
            'flex',
            'grid',
            'size',
            'spacing',
            'background',
            'border',
            'effects',
            ...LAST,
        ],
        without: FIT,
    },
    text: {
        groups: [
            'typography',
            'spacing',
            'size',
            'background',
            'border',
            'effects',
            'layout',
            'flex',
            'grid',
            ...LAST,
        ],
        without: FIT,
    },
    heading: {
        groups: [
            'typography',
            'spacing',
            'size',
            'background',
            'border',
            'effects',
            'layout',
            'flex',
            'grid',
            ...LAST,
        ],
        without: FIT,
        tag: 'typography',
    },
    button: {
        groups: [
            'typography',
            'background',
            'border',
            'spacing',
            'size',
            'effects',
            'layout',
            'flex',
            'grid',
            ...LAST,
        ],
        without: FIT,
    },
    media: {
        groups: ['size', 'border', 'spacing', 'effects', 'layout', ...LAST],
    },
    icon: {
        groups: [
            'spacing',
            'background',
            'border',
            'effects',
            'layout',
            ...LAST,
        ],
        without: FIT,
    },
    line: {
        groups: ['border', 'spacing', 'size', 'effects', 'layout', ...LAST],
        without: FIT,
    },
    widget: {
        groups: [
            'typography',
            'spacing',
            'size',
            'background',
            'border',
            'effects',
            'layout',
            'flex',
            'grid',
            ...LAST,
        ],
        without: FIT,
    },
};

/** The profile of an element type; an element without one (a site's own) is a widget. */
export const styleProfile = (name: string | undefined): StyleProfile =>
    styleProfiles[name ?? ''] ?? styleProfiles.widget;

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
