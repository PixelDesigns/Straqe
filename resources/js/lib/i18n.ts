import hu from '../../lang/hu/ui.json';

type LeafKeys<T, Prefix extends string = ''> = {
    [K in keyof T & string]: T[K] extends string
        ? `${Prefix}${K}`
        : LeafKeys<T[K], `${Prefix}${K}.`>;
}[keyof T & string];

/** Every key of ui.json, so a missing or mistyped key fails the type check. */
export type TranslationKey = LeafKeys<typeof hu>;

/** Returns an admin UI text, with {placeholders} filled in. */
export function t(
    key: TranslationKey,
    replacements: Record<string, string | number> = {},
): string {
    const text = key
        .split('.')
        .reduce<unknown>(
            (node, part) => (node as Record<string, unknown>)[part],
            hu,
        ) as string;

    return text.replace(/\{(\w+)\}/g, (placeholder, name: string) =>
        name in replacements ? String(replacements[name]) : placeholder,
    );
}
