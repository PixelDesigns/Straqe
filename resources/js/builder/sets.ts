import type { DynamicValue } from './types';

/* What the server found for an element, looked up by the renderer: folders of pictures, rows of a field. */

const SET_ORDERS = ['az', 'za', 'newest', 'oldest'];

/** Like BuilderMedia::setKey(): what names the pictures of a gallery that shows a folder. */
export function gallerySetKey(
    settings: Record<string, unknown>,
): string | null {
    const folder = settings.folder;

    if (
        settings.source !== 'folder' ||
        typeof folder !== 'string' ||
        !/^[0-9a-hjkmnp-tv-z]{26}$/.test(folder)
    ) {
        return null;
    }

    const order =
        typeof settings.order === 'string' &&
        SET_ORDERS.includes(settings.order)
            ? settings.order
            : 'az';
    const limit = Number.isInteger(settings.limit)
        ? Math.max(0, Math.min(200, settings.limit as number))
        : 0;

    return `${folder}:${order}:${limit}`;
}

/** Like DynamicData::rows(): the rows of a "rows" value, each like the values of an entry. */
export function rowsOf(json: string): Record<string, DynamicValue>[] {
    let parsed: unknown = [];

    try {
        parsed = json === '' ? [] : JSON.parse(json);
    } catch {
        return [];
    }

    return (Array.isArray(parsed) ? parsed : []).map((row: unknown) => {
        const values: Record<string, DynamicValue> = {};

        for (const [key, value] of Object.entries(isRecord(row) ? row : {})) {
            if (
                isRecord(value) &&
                typeof value.kind === 'string' &&
                typeof value.value === 'string'
            ) {
                values[key] = {
                    kind: value.kind as DynamicValue['kind'],
                    value: value.value,
                };
            }
        }

        return values;
    });
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}
