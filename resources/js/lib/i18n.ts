import type hu from '../../lang/hu/ui.json';

type LeafKeys<T, Prefix extends string = ''> = {
    [K in keyof T & string]: T[K] extends string
        ? `${Prefix}${K}`
        : LeafKeys<T[K], `${Prefix}${K}.`>;
}[keyof T & string];

/** Every key of ui.json, so a missing or mistyped key fails the type check. */
export type TranslationKey = LeafKeys<typeof hu>;

/*
 * One file for each language of the admin (App\Core\Language\AdminLanguage).
 * Only the one in use is downloaded, before the first page is drawn; another
 * language reloads the page (HandleInertiaRequests::version).
 */
const files = import.meta.glob<Record<string, unknown>>(
    '../../lang/*/ui.json',
    { import: 'default' },
);

let language = 'en';
let texts: Record<string, unknown> = {};

export async function loadLanguage(wanted: string): Promise<void> {
    const code = `../../lang/${wanted}/ui.json` in files ? wanted : 'en';
    texts = await files[`../../lang/${code}/ui.json`]();
    language = code;
}

/** For Intl: dates and numbers the way the reader of the admin writes them. */
export const intlLocale = (): string => (language === 'hu' ? 'hu-HU' : 'en-GB');

/** The text at a key known only at run time; null when there is none. */
export function findText(path: string): string | null {
    const found = path
        .split('.')
        .reduce<unknown>(
            (node, part) =>
                typeof node === 'object' && node !== null
                    ? (node as Record<string, unknown>)[part]
                    : undefined,
            texts,
        );

    return typeof found === 'string' ? found : null;
}

/** Returns an admin UI text, with {placeholders} filled in. */
export function t(
    key: TranslationKey,
    replacements: Record<string, string | number> = {},
): string {
    return (findText(key) ?? key).replace(
        /\{(\w+)\}/g,
        (placeholder, name: string) =>
            name in replacements ? String(replacements[name]) : placeholder,
    );
}
