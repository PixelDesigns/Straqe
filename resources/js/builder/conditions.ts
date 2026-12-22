import type { BuilderNode, RenderContext } from './types';

/**
 * The display conditions of an element (M12.3): the same rules as
 * App\Builder\Rendering\Conditions. On the canvas every element shows.
 */
export type Condition =
    | { kind: 'language'; locales: string[] }
    | { kind: 'date'; from: string; to: string }
    | { kind: 'field'; key: string; op: 'filled' | 'empty' };

const DATE = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/;

export function cleanConditions(conditions: unknown): Condition[] {
    const clean: Condition[] = [];

    for (const condition of (Array.isArray(conditions) ? conditions : []).slice(
        0,
        10,
    )) {
        if (typeof condition !== 'object' || condition === null) {
            continue;
        }

        const item = condition as Record<string, unknown>;

        if (item.kind === 'language') {
            const locales = [
                ...new Set(
                    (Array.isArray(item.locales) ? item.locales : []).filter(
                        (locale): locale is string =>
                            typeof locale === 'string' &&
                            /^[a-z]{2}$/.test(locale),
                    ),
                ),
            ];

            if (locales.length) {
                clean.push({ kind: 'language', locales });
            }
        } else if (item.kind === 'date') {
            const from =
                typeof item.from === 'string' && DATE.test(item.from)
                    ? item.from
                    : '';
            const to =
                typeof item.to === 'string' && DATE.test(item.to)
                    ? item.to
                    : '';

            if (from !== '' || to !== '') {
                clean.push({ kind: 'date', from, to });
            }
        } else if (item.kind === 'field') {
            if (
                typeof item.key === 'string' &&
                /^[a-z][a-z0-9_.]{0,80}$/.test(item.key)
            ) {
                clean.push({
                    kind: 'field',
                    key: item.key,
                    op: item.op === 'empty' ? 'empty' : 'filled',
                });
            }
        }
    }

    return clean;
}

export function passesConditions(
    node: BuilderNode,
    context: RenderContext,
): boolean {
    if (context.editor) {
        return true;
    }

    const locale = context.locale ?? '';
    const now = context.now ?? '';

    return cleanConditions(node.conditions).every((condition) => {
        switch (condition.kind) {
            case 'language':
                return locale === '' || condition.locales.includes(locale);
            case 'date':
                return (
                    now === '' ||
                    ((condition.from === '' || now >= condition.from) &&
                        (condition.to === '' || now < condition.to))
                );
            case 'field':
                return (
                    ((context.data?.[condition.key]?.value ?? '').trim() !==
                        '') ===
                    (condition.op === 'filled')
                );
        }
    });
}
