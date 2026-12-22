import {
    breakpoints,
    elements,
    elementsByType,
    properties,
    states,
} from './definitions';
import { CONTENT, MAX_EMBEDDED } from './render';
import { isElementId, phpTrim } from './html';
import { isSafeCss, isValidStyleValue } from './styleValue';
import type { BuilderNode } from './types';

/**
 * The CSS of an element tree, byte for byte like
 * App\Builder\Styles\StyleCompiler (see its order there).
 */
export function compileStyles(
    tree: BuilderNode[],
    media: Record<string, { url: string }> = {},
    sections: Record<string, BuilderNode[]> = {},
): string {
    return [
        compileDefaults(tree, sections),
        compileElements(tree, media, sections),
    ]
        .filter((part) => part !== '')
        .join('\n');
}

/** Like StyleCompiler::compileDefaults(): first on a page, before the design system. */
export function compileDefaults(
    tree: BuilderNode[],
    sections: Record<string, BuilderNode[]> = {},
): string {
    const used = new Set(valid(tree, sections).map((node) => node.type));

    return elements
        .filter((element) => element.css !== '' && used.has(element.type))
        .map((element) => element.css)
        .join('\n');
}

/** Like StyleCompiler::compileElements(): last on a page. */
export function compileElements(
    tree: BuilderNode[],
    media: Record<string, { url: string }> = {},
    sections: Record<string, BuilderNode[]> = {},
): string {
    return compileTargets(
        valid(tree, sections).map((node) => ({
            selector: `.e-${node.id}`,
            style: node.style,
            css: node.css,
        })),
        media,
    ).join('\n');
}

/** Like StyleCompiler::valid(): the elements of global sections right after the element showing them. */
function valid(
    tree: BuilderNode[],
    sections: Record<string, BuilderNode[]>,
    within: string[] = [],
): BuilderNode[] {
    const nodes: BuilderNode[] = [];

    for (const node of tree) {
        if (!isElementId(node.id)) {
            continue;
        }

        nodes.push(node);
        const embeds = elementsByType[node.type]?.embeds;
        const settings = isRecord(node.settings) ? node.settings : {};
        const sectionId =
            embeds === undefined
                ? undefined
                : embeds === CONTENT
                  ? CONTENT
                  : settings[embeds];

        if (
            typeof sectionId === 'string' &&
            !within.includes(sectionId) &&
            within.length < MAX_EMBEDDED
        ) {
            nodes.push(
                ...valid(sections[sectionId] ?? [], sections, [
                    ...within,
                    sectionId,
                ]),
            );
        }

        nodes.push(
            ...valid(
                Array.isArray(node.children) ? node.children : [],
                sections,
                within,
            ),
        );
    }

    return nodes;
}

export type StyleTarget = { selector: string; style: unknown; css?: unknown };

/**
 * Rules for anything with a style map, like StyleCompiler::compileTargets():
 * plain first, then one media query per breakpoint, then the custom CSS.
 */
export function compileTargets(
    targets: StyleTarget[],
    media: Record<string, { url: string }> = {},
): string[] {
    const parts: string[] = [];

    for (const target of targets) {
        parts.push(...rules(target, '', media));
    }

    for (const breakpoint of breakpoints) {
        const inside = targets.flatMap((target) =>
            rules(target, `@${breakpoint.key}`, media),
        );

        if (inside.length) {
            parts.push(
                `@media (max-width:${breakpoint.max}px){${inside.join('')}}`,
            );
        }
    }

    for (const target of targets) {
        if (
            typeof target.css === 'string' &&
            phpTrim(target.css) !== '' &&
            isSafeCss(target.css)
        ) {
            parts.push(
                phpTrim(target.css.replaceAll('%root%', target.selector)),
            );
        }
    }

    return parts;
}

/** Like StyleCompiler::PARENT_HOVER: the mouse is over the parent or the card around. */
const PARENT_HOVER = ':parent-hover';
/** Like StyleCompiler::SCROLLED: the page has been scrolled (a class on <html>). */
const SCROLLED = ':scrolled';

function withState(selector: string, state: string): string {
    if (state === SCROLLED) {
        return `:where(.cms-scrolled) ${selector}`;
    }

    return state === PARENT_HOVER
        ? `:where(.b-link-box):hover ${selector},:hover>${selector}`
        : selector + state;
}

function rules(
    target: StyleTarget,
    breakpoint: string,
    media: Record<string, { url: string }>,
): string[] {
    const style = isRecord(target.style) ? target.style : {};
    const found: string[] = [];

    for (const state of ['', ...states]) {
        const key = breakpoint === '' ? state || 'base' : breakpoint + state;
        const values = style[key];
        const declarations = isRecord(values)
            ? declarationsOf(values, media)
            : '';

        if (declarations !== '') {
            found.push(`${withState(target.selector, state)}{${declarations}}`);
        }
    }

    return found;
}

function declarationsOf(
    values: Record<string, unknown>,
    media: Record<string, { url: string }>,
): string {
    const declarations: string[] = [];

    for (const property of properties) {
        const raw = values[property.name];

        if (typeof raw !== 'string') {
            continue;
        }

        let value = phpTrim(raw);

        if (!isValidStyleValue(property, value)) {
            continue;
        }

        if (value.startsWith('media:')) {
            const url = media[value.slice(6)]?.url;

            if (url === undefined) {
                continue;
            }

            value = `url("${url.replace(/["\\\n]/g, '')}")`;
        }

        // Safari knew it only with the prefix until version 18.
        if (property.name === 'backdrop-filter') {
            declarations.push(`-webkit-${property.name}:${value}`);
        }

        declarations.push(`${property.name}:${value}`);
    }

    return declarations.join(';');
}

/** Every element in document order. */
export function flatten(tree: BuilderNode[]): BuilderNode[] {
    return tree.flatMap((node) => [
        node,
        ...flatten(Array.isArray(node.children) ? node.children : []),
    ]);
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}
