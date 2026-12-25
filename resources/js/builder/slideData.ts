import { elementsByType } from './definitions';
import { localized } from './localized';
import { gallerySetKey, rowsOf } from './sets';
import type { DynamicValue, RenderContext } from './types';

/*
 * Where the slides of the content slides element come from when nobody typed
 * them, step by step like App\Builder\Rendering\SlideData.
 */

type Row = Record<string, DynamicValue>;
export type Slot = 'image' | 'kicker' | 'heading' | 'text' | 'link';

export const SLOTS: Record<Slot, DynamicValue['kind'][]> = {
    image: ['media', 'gallery'],
    kicker: ['text'],
    heading: ['text'],
    text: ['text', 'html'],
    link: ['url'],
};

export const NONE = 'none';

/** The data of every slide, or null when the slides are typed by hand. */
export function slideRows(
    id: string,
    settings: Record<string, unknown>,
    context: RenderContext,
): Row[] | null {
    if (settings.source === 'query') {
        return context.queries?.[id]?.items ?? [];
    }

    if (settings.source === 'rows') {
        const bound = settings.rows as { dynamic?: unknown } | null | undefined;
        const data =
            typeof bound?.dynamic === 'string'
                ? context.data?.[bound.dynamic]
                : undefined;

        return data?.kind === 'rows' ? rowsOf(data.value) : [];
    }

    if (settings.source === 'folder') {
        return (context.sets?.[gallerySetKey(settings) ?? ''] ?? []).map(
            (file) => ({
                title: { kind: 'text', value: context.media[file]?.alt ?? '' },
                image: { kind: 'media', value: file },
            }),
        );
    }

    return null;
}

/** The settings of one slide, each part bound to its data. */
export function slideSettings(
    settings: Record<string, unknown>,
    data: Row,
    locale: string,
): Record<string, unknown> {
    const slide: Record<string, unknown> = {};

    for (const slot of Object.keys(SLOTS) as Slot[]) {
        const chosen = settings[`${slot}_from`];
        const key =
            typeof chosen === 'string' && chosen !== ''
                ? chosen
                : fitting(slot, data);

        if (key !== null && key !== NONE) {
            slide[slot] = { dynamic: key };
        }
    }

    if (settings.show_more !== false) {
        const fallback = localized(
            elementsByType['content-slides']?.settings.find(
                (setting) => setting.key === 'more',
            )?.default,
            locale,
        );
        slide.button =
            typeof settings.more === 'string' && settings.more !== ''
                ? settings.more
                : typeof fallback === 'string'
                  ? fallback
                  : '';
    }

    return slide;
}

function fitting(slot: Slot, data: Row): string | null {
    const isRow = data.title === undefined;

    if (slot === 'heading' && !isRow) {
        return 'title';
    }

    if (slot === 'text' && !isRow) {
        return data.excerpt === undefined ? null : 'excerpt';
    }

    if (slot === 'link' && data.url !== undefined) {
        return 'url';
    }

    if (slot === 'kicker') {
        return null;
    }

    const heading = slot === 'text' ? fitting('heading', data) : null;

    return (
        Object.keys(data).find(
            (key) =>
                SLOTS[slot].includes(data[key].kind) &&
                key !== heading &&
                (slot !== 'image' || data[key].value !== ''),
        ) ?? null
    );
}

export const slideId = (parent: string, index: number): string =>
    `${parent.slice(0, 8)}x${index}`;
