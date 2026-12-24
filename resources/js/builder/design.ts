import config from '../../builder/config.json';
import builtinFonts from '../../builder/fonts.json';
import { phpTrim } from './html';
import { compileTargets } from './styles';
import type { StyleTarget } from './styles';
import { isValidStyleValue } from './styleValue';
import type { StyleProperty } from './types';

/** The design system, as App\Builder\Design\DesignSystem stores it. */
export type DesignColor = { key: string; label: string; value: string };
export type DesignFont = {
    key: string;
    label: string;
    family: string;
    fallback: string;
    files: { media: string; weight: string; style: 'normal' | 'italic' }[];
    /** One of the system's own fonts (a key of resources/builder/fonts.json): no files to upload. */
    builtin?: string;
};

export type BuiltinFont = {
    family: string;
    fallback: string;
    weight: string;
    faces: { style: string; file: string; range: string }[];
};
/** The fonts that come with the system, by key (public/fonts). */
export const systemFonts: Record<string, BuiltinFont> = builtinFonts;
/** Spacing, font sizes and the rest: the builder offers each where it fits. */
export type VariableGroup = 'spacing' | 'size' | 'other';
export type DesignVariable = DesignColor & { group?: VariableGroup };
export type Design = {
    colors: DesignColor[];
    variables: DesignVariable[];
    fonts: DesignFont[];
    base: Record<string, Record<string, Record<string, string>>>;
    /** By element type (button, section …): what each of them starts with. */
    elements?: Record<string, Record<string, Record<string, string>>>;
};
export type StyleClass = {
    id: string;
    name: string;
    style: Record<string, Record<string, string>>;
    css: string | null;
};

export const KEY = /^[a-z][a-z0-9-]{0,39}$/;
export const CLASS_NAME = /^[a-z][a-z0-9-]{0,59}$/;
const FAMILY = /^[A-Za-z0-9 -]{1,60}$/;
export const baseSelectors: string[] = config.baseSelectors;

const kind = (name: StyleProperty['kind']): StyleProperty => ({
    name: 'variable',
    group: '',
    kind: name,
});

export function isVariableValue(value: string): boolean {
    return (['length', 'color', 'number', 'text'] as const).some((name) =>
        isValidStyleValue(kind(name), value),
    );
}

/** The shared CSS of every page, byte for byte like App\Builder\Design\DesignCompiler. */
export function compileDesign(
    design: Partial<Design>,
    classes: StyleClass[],
    media: Record<string, { url: string }> = {},
): string {
    const parts = fontFaces(design, media);
    const root = rootVariables(design);

    if (root !== '') {
        parts.push(`:root{${root}}`);
    }

    const base = isRecord(design.base) ? design.base : {};
    const targets: StyleTarget[] = [];

    for (const selector of baseSelectors) {
        if (selector in base) {
            targets.push({ selector, style: base[selector] });
        }
    }

    // Of every element of a kind: above its built-in style, below a class and the element's own.
    const elements = isRecord(design.elements) ? design.elements : {};

    for (const name of Object.keys(elements).sort()) {
        const style: unknown = elements[name];

        if (KEY.test(name) && isRecord(style)) {
            targets.push({ selector: `.b-${name}`, style });
        }
    }

    for (const item of classes) {
        if (CLASS_NAME.test(item.name)) {
            targets.push({
                selector: `.c-${item.name}`,
                style: item.style,
                css: item.css,
            });
        }
    }

    parts.push(...compileTargets(targets, media));

    return parts.join('\n');
}

function fontFaces(
    design: Partial<Design>,
    media: Record<string, { url: string }>,
): string[] {
    const faces: string[] = [];

    for (const font of rows(design.fonts)) {
        if (typeof font.family !== 'string' || !FAMILY.test(font.family)) {
            continue;
        }

        // One of the system's own: its parts by script, a page loads what its text needs.
        const builtin =
            typeof font.builtin === 'string' &&
            Object.hasOwn(systemFonts, font.builtin)
                ? systemFonts[font.builtin]
                : undefined;

        if (builtin) {
            for (const face of builtin.faces) {
                faces.push(
                    `@font-face{font-family:"${font.family}";src:url("/fonts/${face.file}") format("woff2");font-weight:${builtin.weight};font-style:${face.style};font-display:swap;unicode-range:${face.range}}`,
                );
            }

            continue;
        }

        for (const file of rows(font.files)) {
            const url =
                typeof file.media === 'string'
                    ? media[file.media]?.url
                    : undefined;
            const weight = file.weight ?? '400';
            const style = file.style ?? 'normal';

            if (
                url === undefined ||
                typeof weight !== 'string' ||
                !/^[1-9]00$/.test(weight) ||
                typeof style !== 'string' ||
                !['normal', 'italic'].includes(style)
            ) {
                continue;
            }

            const clean = url.replace(/["\\\n]/g, '');
            faces.push(
                `@font-face{font-family:"${font.family}";src:url("${clean}") format("woff2");font-weight:${weight};font-style:${style};font-display:swap}`,
            );
        }
    }

    return faces;
}

function rootVariables(design: Partial<Design>): string {
    const declarations: string[] = [];

    for (const color of rows(design.colors)) {
        const value =
            typeof color.value === 'string' ? phpTrim(color.value) : '';

        if (
            typeof color.key === 'string' &&
            KEY.test(color.key) &&
            isValidStyleValue(kind('color'), value)
        ) {
            declarations.push(`--color-${color.key}:${value}`);
        }
    }

    for (const variable of rows(design.variables)) {
        const value =
            typeof variable.value === 'string' ? phpTrim(variable.value) : '';

        if (
            typeof variable.key === 'string' &&
            KEY.test(variable.key) &&
            isVariableValue(value)
        ) {
            declarations.push(`--${variable.key}:${value}`);
        }
    }

    for (const font of rows(design.fonts)) {
        const fallback =
            typeof font.fallback === 'string' ? phpTrim(font.fallback) : '';

        if (
            typeof font.key === 'string' &&
            KEY.test(font.key) &&
            typeof font.family === 'string' &&
            FAMILY.test(font.family) &&
            (fallback === '' || isValidStyleValue(kind('text'), fallback))
        ) {
            declarations.push(
                `--font-${font.key}:"${font.family}"${fallback === '' ? '' : `, ${fallback}`}`,
            );
        }
    }

    return declarations.join(';');
}

function rows(value: unknown): Record<string, unknown>[] {
    return Array.isArray(value) ? value.filter(isRecord) : [];
}

function isRecord(value: unknown): value is Record<string, never> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}
