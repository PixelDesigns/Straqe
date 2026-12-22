/**
 * A text of an element's definition: one for everybody, or one by language
 * ({ hu: 'Menü', en: 'Menu' }). A language it is not in gets the English one,
 * then the first: the same as App\Core\Language\LocalizedText.
 */
export function localized(text: unknown, locale: string): unknown {
    if (typeof text !== 'object' || text === null || Array.isArray(text)) {
        return text;
    }

    const byLocale = text as Record<string, unknown>;

    return byLocale[locale] ?? byLocale.en ?? Object.values(byLocale)[0];
}
