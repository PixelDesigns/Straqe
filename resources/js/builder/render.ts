import { localized } from './localized';
import { a11yAttributes } from './accessibility';
import { animationAttributes } from './animation';
import { cleanConditions, passesConditions } from './conditions';
import { iconSvg } from './iconSet';
import { elementsByType } from './definitions';
import { gallerySetKey, rowsOf } from './sets';
import { slideId, slideRows, slideSettings } from './slideData';
import { drawChart } from './chart';
import { chartPoints } from './chartData';
import { renderTemplate } from './template';
import {
    escapeHtml,
    phpTrim,
    rawUrlEncode,
    isAttributeName,
    isCssId,
    isElementId,
    safeHref as safeHrefOf,
} from './html';
import { isValidStyleValue } from './styleValue';
import { pickLogo } from './logos';
import type {
    BuilderNode,
    ElementDefinition,
    RenderContext,
    StyleProperty,
} from './types';

/**
 * The element tree as HTML, step by step like
 * App\Builder\Rendering\BlockRenderer. The settings are escaped here, so the
 * templates get safe values.
 */

/** Global sections inside global sections, at most this deep (BlockRenderer::MAX_EMBEDDED). */
export const MAX_EMBEDDED = 5;

/** The entry's own tree, drawn by the template-content element. */
export const CONTENT = '@content';

/** A colour setting is checked like a colour of the Style panel. */
const COLOR: StyleProperty = { name: 'color', group: '', kind: 'color' };

/** Like BlockRenderer::dynamic(): a value bound to the entry, if the kinds fit. */
export function dynamic(
    value: unknown,
    type: string,
    context: RenderContext,
): unknown {
    if (
        typeof value !== 'object' ||
        value === null ||
        Array.isArray(value) ||
        typeof (value as { dynamic?: unknown }).dynamic !== 'string'
    ) {
        return value;
    }

    const data = context.data?.[(value as { dynamic: string }).dynamic];

    if (!data) {
        return null;
    }

    if (
        (type === 'text' || type === 'textarea') &&
        (data.kind === 'text' || data.kind === 'url')
    ) {
        return data.value;
    }

    if (type === 'richtext' && data.kind === 'html') {
        return data.value;
    }

    if (type === 'richtext' && data.kind === 'text') {
        return data.value === '' ? '' : `<p>${escapeHtml(data.value)}</p>`;
    }

    if (type === 'media' && data.kind === 'media') {
        return data.value;
    }

    // A field of several pictures: all of them for a gallery, the first for one picture.
    if (type === 'media' && data.kind === 'gallery') {
        return data.value.split(',')[0];
    }

    if (
        type === 'gallery' &&
        (data.kind === 'gallery' || data.kind === 'media')
    ) {
        return data.value.split(',').filter((id) => id !== '');
    }

    if (type === 'link' && data.kind === 'url') {
        return { url: data.value };
    }

    return null;
}

/** Data named inside a text; the same pattern as BlockRenderer::TOKEN. */
export const TOKEN =
    /\{((?:title|url|published_at|excerpt|author|description)|(?:fields|terms|shop|event|row)\.[a-z][a-z0-9_]{0,39})\}/g;

/** Like BlockRenderer::tokens(): {title}, {fields.price} inside a text. */
export function tokens(
    text: string,
    context: RenderContext,
    escaped = false,
): string {
    const data = context.data;

    if (!data || Object.keys(data).length === 0 || !text.includes('{')) {
        return text;
    }

    return text.replace(TOKEN, (whole, key: string) => {
        const found = data[key];

        if (!found || (found.kind !== 'text' && found.kind !== 'url')) {
            return whole;
        }

        return escaped ? escapeHtml(found.value) : found.value;
    });
}

export function renderTree(
    tree: BuilderNode[],
    context: RenderContext,
    within: string[] = [],
): string {
    return tree.map((node) => renderNode(node, context, within)).join('');
}

export function renderNode(
    node: BuilderNode,
    context: RenderContext,
    within: string[] = [],
): string {
    const definition = elementsByType[node.type];

    if (!definition || !isElementId(node.id)) {
        return '';
    }

    // Its display conditions (M12.3): a failed one leaves it out, with all inside it.
    if (!passesConditions(node, context)) {
        return '';
    }

    const settings = isRecord(node.settings) ? node.settings : {};
    const tag =
        typeof node.tag === 'string' && definition.tags.includes(node.tag)
            ? node.tag
            : definition.defaultTag;
    const children = Array.isArray(node.children) ? node.children : [];

    return renderTemplate(definition.template, {
        id: node.id,
        prefix: context.prefix ?? '',
        // Like BlockRenderer: on the canvas an empty element may draw a place to click.
        editor: context.editor === true,
        lang: (context.locale ?? '').slice(0, 2),
        languages: context.languages ?? '',
        social: context.social ?? '',
        crumbs: context.breadcrumbs ?? '',
        share_url: context.share?.url ?? '',
        share_title: context.share?.title ?? '',
        tag,
        attrs: attributes(node, definition, context),
        s: prepareSettings(definition, settings, context, node.id),
        // Of the content slides element a slide is in: what draws all of them alike.
        slide: context.slide ?? { level: 'h3', layout: '' },
        children: definition.slides
            ? slides(node.id, children, settings, context, within)
            : definition.loop
              ? loop(node.id, children, settings, context, within)
              : definition.rows
                ? rows(
                      settings[definition.rows],
                      children,
                      settings,
                      context,
                      within,
                  )
                : definition.embeds
                  ? embedded(
                        definition.embeds === CONTENT
                            ? CONTENT
                            : settings[definition.embeds],
                        context,
                        within,
                    )
                  : definition.nestable
                    ? renderTree(children, context, within)
                    : '',
    }) as string;
}

/** Like BlockRenderer::slides(): the slides typed by hand, or one for everything their source gives. */
function slides(
    id: string,
    children: BuilderNode[],
    settings: Record<string, unknown>,
    context: RenderContext,
    within: string[],
): string {
    const definition = elementsByType['content-slides'];
    const choice = (key: string): string => {
        const setting = definition.settings.find((one) => one.key === key);
        const value = settings[key];
        const fallback = setting?.default;

        return typeof value === 'string' && setting?.options?.includes(value)
            ? value
            : typeof fallback === 'string'
              ? fallback
              : '';
    };
    const inside = {
        ...context,
        slide: { level: choice('level'), layout: choice('layout') },
    };
    const found = slideRows(id, settings, context);

    if (found === null) {
        return renderTree(children, inside, within);
    }

    if (found.length === 0) {
        const empty = typeof settings.empty === 'string' ? settings.empty : '';

        return empty === ''
            ? ''
            : `<p class="b-query-empty">${escapeHtml(empty)}</p>`;
    }

    return found
        .map((data, index) =>
            renderNode(
                {
                    id: slideId(id, index),
                    type: 'content-slide',
                    settings: slideSettings(
                        settings,
                        data,
                        context.locale ?? '',
                    ),
                    style: {},
                },
                // Not selectable on its own: it is drawn from the data.
                { ...inside, editor: false, data },
                within,
            ),
        )
        .join('');
}

/** Like BlockRenderer::loop(): the children for every entry of the list. */
function loop(
    id: string,
    children: BuilderNode[],
    settings: Record<string, unknown>,
    context: RenderContext,
    within: string[],
): string {
    const query = context.queries?.[id];

    if (!query) {
        return '';
    }

    if (query.items.length === 0) {
        const empty = typeof settings.empty === 'string' ? settings.empty : '';

        return empty === ''
            ? ''
            : `<p class="b-query-empty">${escapeHtml(empty)}</p>`;
    }

    let html = '';

    for (const item of query.items) {
        html += renderTree(children, { ...context, data: item }, within);
    }

    if (query.links.length > 1) {
        const more = query.more ?? '';
        html += `<nav class="b-pagination" aria-label="${escapeHtml(query.label)}"${more === '' ? '' : ` data-cms-more="${escapeHtml(more)}"`}>`;

        for (const link of query.links) {
            html += link.current
                ? `<span aria-current="page">${escapeHtml(link.label)}</span>`
                : `<a href="${escapeHtml(link.url)}">${escapeHtml(link.label)}</a>`;
        }

        html += '</nav>';
    }

    return html;
}

/**
 * Like BlockRenderer::rows(): the children once for every row of the
 * repeater field the element is bound to, the row's data beside the entry's.
 */
function rows(
    bound: unknown,
    children: BuilderNode[],
    settings: Record<string, unknown>,
    context: RenderContext,
    within: string[],
): string {
    const key =
        isRecord(bound) && typeof bound.dynamic === 'string'
            ? bound.dynamic
            : '';
    const data = context.data?.[key];
    const found = data && data.kind === 'rows' ? rowsOf(data.value) : [];

    if (found.length === 0) {
        const empty = typeof settings.empty === 'string' ? settings.empty : '';

        return empty === ''
            ? ''
            : `<p class="b-query-empty">${escapeHtml(empty)}</p>`;
    }

    let html = '';

    for (const row of found) {
        html += renderTree(
            children,
            { ...context, data: { ...context.data, ...row } },
            within,
        );
    }

    return html;
}

function embedded(
    sectionId: unknown,
    context: RenderContext,
    within: string[],
): string {
    if (
        typeof sectionId !== 'string' ||
        within.includes(sectionId) ||
        within.length >= MAX_EMBEDDED
    ) {
        return '';
    }

    // Inside a global section nothing is selectable on its own.
    return renderTree(
        context.sections?.[sectionId] ?? [],
        { ...context, editor: false },
        [...within, sectionId],
    );
}

function prepareSettings(
    definition: ElementDefinition,
    settings: Record<string, unknown>,
    context: RenderContext,
    id: string,
): Record<string, unknown> {
    const prepared: Record<string, unknown> = {};

    for (const setting of definition.settings) {
        const raw = settings[setting.key];
        // Like BlockRenderer: a text typed here may name data in braces.
        const value =
            typeof raw === 'string'
                ? tokens(raw, context, setting.type === 'richtext')
                : dynamic(raw, setting.type, context);
        // A built-in text ("Menu", "Close") in the language of the page.
        const fallback =
            setting.type === 'text'
                ? localized(setting.default, context.locale ?? '')
                : setting.default;

        switch (setting.type) {
            case 'text':
                prepared[setting.key] = escapeHtml(
                    typeof value === 'string' && value !== ''
                        ? value
                        : typeof fallback === 'string'
                          ? fallback
                          : '',
                );
                break;
            case 'textarea':
                prepared[setting.key] = escapeHtml(
                    typeof value === 'string'
                        ? value.replaceAll('\r\n', '\n')
                        : '',
                ).replaceAll('\n', '<br>');
                break;
            case 'richtext':
            case 'code':
                prepared[setting.key] = typeof value === 'string' ? value : '';
                break;
            case 'list':
                prepared[setting.key] = (Array.isArray(value) ? value : [])
                    .filter((item): item is string => typeof item === 'string')
                    .map(escapeHtml);
                break;
            case 'select':
                prepared[setting.key] =
                    typeof value === 'string' &&
                    (setting.options ?? []).includes(value)
                        ? value
                        : typeof fallback === 'string'
                          ? fallback
                          : (setting.options?.[0] ?? '');
                break;
            case 'toggle':
                prepared[setting.key] =
                    typeof value === 'boolean' ? value : fallback === true;
                break;
            case 'color':
                prepared[setting.key] =
                    typeof value === 'string' && isValidStyleValue(COLOR, value)
                        ? value
                        : '';
                break;
            case 'number':
                prepared[setting.key] = Number.isInteger(value)
                    ? value
                    : Number.isInteger(fallback)
                      ? fallback
                      : 0;
                break;
            case 'icon':
                prepared[setting.key] = iconSvg(
                    typeof value === 'string' && value !== ''
                        ? value
                        : typeof fallback === 'string'
                          ? fallback
                          : '',
                );
                break;
            case 'media':
                prepared[setting.key] =
                    typeof value === 'string' ? media(value, context) : null;
                break;
            case 'gallery':
                prepared[setting.key] = (Array.isArray(value) ? value : [])
                    .map((id) =>
                        typeof id === 'string' ? media(id, context) : null,
                    )
                    .filter((item) => item !== null);
                break;
            case 'link':
                prepared[setting.key] = link(value);
                break;
            case 'entry':
                prepared[setting.key] =
                    typeof value === 'string' ? value : null;
                break;
            case 'embed': {
                // Drawn by its module (EmbedMarkup); nothing when it is off.
                const id = value ?? fallback;
                prepared[setting.key] =
                    typeof id === 'string'
                        ? moduleTexts(
                              context.embeds?.[
                                  `${setting.source ?? ''}:${id}`
                              ] ?? '',
                              settings,
                          )
                        : '';
                break;
            }
            case 'module': {
                // A module's own part of the entry or list drawn (TypeView).
                const found = context.data?.[setting.source ?? ''];
                prepared[setting.key] =
                    found?.kind === 'module' ? found.value : '';
                break;
            }
            case 'menu':
                // Drawn by the server (MenuMarkup), like the lists.
                prepared[setting.key] =
                    typeof value === 'string'
                        ? (context.menus?.[value] ?? '')
                        : '';
                break;
            default:
                prepared[setting.key] = null;
        }
    }

    // Like BlockRenderer: an icon also as a CSS mask ("…_mask").
    for (const setting of definition.settings) {
        if (setting.type === 'icon') {
            const drawn = prepared[setting.key];
            const svg = typeof drawn === 'string' ? drawn : '';
            prepared[`${setting.key}_mask`] =
                svg === ''
                    ? ''
                    : `url('data:image/svg+xml,${rawUrlEncode(svg)}')`;
        }
    }

    // Like BlockRenderer: a gallery of a folder shows what the server found in it.
    if (definition.type === 'gallery' && settings.source === 'folder') {
        const key = gallerySetKey(settings);
        prepared.images = (key === null ? [] : (context.sets?.[key] ?? []))
            .map((id) => media(id, context))
            .filter((found) => found !== null);
    }

    if (definition.type === 'logo') {
        Object.assign(prepared, logo(settings, prepared, context));
    }

    // Like BlockRenderer: its numbers and its words.
    if (definition.type === 'chart') {
        const texts: Record<string, string> = {};

        for (const setting of definition.settings) {
            if (setting.type === 'text') {
                const raw = settings[setting.key];
                const found =
                    typeof raw === 'string'
                        ? tokens(raw, context, false)
                        : dynamic(raw, 'text', context);
                texts[setting.key] = typeof found === 'string' ? found : '';
            }
        }

        prepared.chart = drawChart(
            prepared,
            texts,
            chartPoints(id, settings, context),
            context.locale ?? '',
            context.media,
        );
    }

    if (definition.type === 'reading-time') {
        // Like BlockRenderer: on the canvas a sample, where there is nothing to read.
        const words = context.page?.words ?? 0;
        const pace = Math.max(1, prepared.wpm as number);
        const minutes =
            words > 0
                ? Math.max(1, Math.floor((words + Math.floor(pace / 2)) / pace))
                : context.editor
                  ? 3
                  : 0;
        prepared.minutes = minutes;
        prepared.text = String(prepared.text).replaceAll(
            '{min}',
            String(minutes),
        );
    }

    // Like BlockRenderer: the film of a slide, in the player of its provider.
    if (definition.type === 'content-slide') {
        const url = typeof settings.film === 'string' ? settings.film : '';
        const found = embed('youtube', url) ?? embed('vimeo', url);
        prepared.embed = found === null ? null : escapeHtml(found);
    }

    if (definition.type === 'map') {
        prepared.query = rawUrlEncode(
            typeof settings.address === 'string'
                ? phpTrim(settings.address)
                : '',
        );
    }

    if (definition.type === 'video') {
        const source =
            typeof settings.source === 'string' ? settings.source : '';
        let found = embed(
            source,
            typeof settings.url === 'string' ? settings.url : '',
        );
        const start = Number.isInteger(settings.start_at)
            ? Math.max(0, settings.start_at as number)
            : 0;
        const mute = settings.mute === true;
        const loop = settings.loop === true;

        // Like BlockRenderer: where to start, muted, again and again.
        if (found !== null && source === 'youtube') {
            const parts = [
                start > 0 ? `start=${start}` : '',
                mute ? 'mute=1' : '',
                loop ? `loop=1&playlist=${found.slice(-11)}` : '',
            ].filter((part) => part !== '');
            found += parts.length === 0 ? '' : `?${parts.join('&')}`;
        } else if (found !== null && source === 'vimeo') {
            found += `${mute ? '&muted=1' : ''}${loop ? '&loop=1' : ''}${start > 0 ? `#t=${start}s` : ''}`;
        }

        prepared.embed = found === null ? null : escapeHtml(found);
    }

    return prepared;
}

/** Like BlockRenderer::logo(): the logo of the page shown, linked to the home page unless told otherwise. */
function logo(
    settings: Record<string, unknown>,
    prepared: Record<string, unknown>,
    context: RenderContext,
): Record<string, unknown> {
    const page = {
        ids: [],
        above: [],
        type: '',
        words: 0,
        site: '',
        ...context.page,
    };
    const rule = pickLogo(settings.logos, page);
    const alt = prepared.alt !== '' ? prepared.alt : escapeHtml(page.site);
    const image = rule ? media(rule.image, context) : null;
    const found = {
        alt,
        link: (rule && rule.url !== ''
            ? link({ url: rule.url })
            : prepared.link) ?? {
            href: escapeHtml(`${context.prefix ?? ''}/`),
            extra: '',
        },
    };

    if (!rule || !image) {
        return found;
    }

    return {
        ...found,
        image,
        image_scrolled:
            rule.scrolled === '' ? null : media(rule.scrolled, context),
        alt:
            rule.alt !== ''
                ? escapeHtml(rule.alt)
                : image.alt !== ''
                  ? image.alt
                  : alt,
    };
}

function media(
    id: string,
    context: RenderContext,
): Record<string, unknown> | null {
    const found = context.media[id];

    return found
        ? {
              url: escapeHtml(found.url),
              alt: escapeHtml(found.alt),
              width: found.width,
              height: found.height,
              srcset: escapeHtml(found.srcset),
          }
        : null;
}

function link(value: unknown): { href: string; extra: string } | null {
    if (!isRecord(value)) {
        return null;
    }

    const href = typeof value.url === 'string' ? safeHrefOf(value.url) : null;

    return href === null
        ? null
        : {
              href: escapeHtml(href),
              extra:
                  value.target === '_blank'
                      ? ' target="_blank" rel="noopener"'
                      : '',
          };
}

/** Privacy-friendly players, like BlockRenderer::embed(). */
export function embed(source: string, url: string): string | null {
    const youtube =
        /(?:youtu\.be\/|[?&]v=|embed\/|shorts\/)([A-Za-z0-9_-]{11})/.exec(url);

    if (source === 'youtube' && youtube) {
        return `https://www.youtube-nocookie.com/embed/${youtube[1]}`;
    }

    const vimeo = /vimeo\.com\/(?:video\/)?(\d+)/.exec(url);

    if (source === 'vimeo' && vimeo) {
        return `https://player.vimeo.com/video/${vimeo[1]}?dnt=1`;
    }

    const tiktok = /tiktok\.com\/.*\/video\/(\d{5,25})/.exec(url);

    if (source === 'tiktok' && tiktok) {
        return `https://www.tiktok.com/embed/v2/${tiktok[1]}`;
    }

    return null;
}

function attributes(
    node: BuilderNode,
    definition: ElementDefinition,
    context: RenderContext,
): string {
    let html = '';

    if (typeof node.cssId === 'string' && isCssId(node.cssId)) {
        html += ` id="${node.cssId}"`;
    }

    let classes = '';

    for (const id of Array.isArray(node.classes) ? node.classes : []) {
        const name = typeof id === 'string' ? context.classes?.[id] : undefined;
        classes +=
            name !== undefined && /^[a-z][a-z0-9-]{0,59}$/.test(name)
                ? ` c-${name}`
                : '';
    }

    html += ` class="b-${definition.type} e-${node.id}${classes}"`;

    for (const attribute of Array.isArray(node.attributes)
        ? node.attributes
        : []) {
        if (
            isRecord(attribute) &&
            typeof attribute.name === 'string' &&
            isAttributeName(attribute.name)
        ) {
            const value =
                typeof attribute.value === 'string' ? attribute.value : '';
            html += ` ${attribute.name}="${escapeHtml(value)}"`;
        }
    }

    // Its name, role and the like for assistive technology (D-138).
    html += a11yAttributes(
        node.a11y,
        definition.a11y ?? [],
        typeof node.tag === 'string' && definition.tags.includes(node.tag)
            ? node.tag
            : definition.defaultTag,
    );
    // How it comes in on scrolling (M12.4).
    html += animationAttributes(node.animation);

    return context.editor
        ? `${html} data-bid="${node.id}"${cleanConditions(node.conditions).length ? ' data-conditional' : ''}`
        : html;
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

/**
 * The texts of a module's page its element changes, like
 * BlockRenderer::texts: its settings of the same name.
 */
export function moduleTexts(
    html: string,
    settings: Record<string, unknown>,
): string {
    if (!html.includes('<!--cms-text:')) {
        return html;
    }

    return html.replace(
        /<!--cms-text:([a-z]+)-->([\s\S]*?)<!--\/cms-text-->/g,
        (whole: string, key: string, own: string) => {
            const text = settings[key];

            return typeof text === 'string' && phpTrim(text) !== ''
                ? escapeHtml(phpTrim(text))
                : own;
        },
    );
}
