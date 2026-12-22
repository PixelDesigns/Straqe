/** Lower case without accents, so "beallitas" finds "Beállítás". */
function simplify(text: string): string {
    return text
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase();
}

/** Whether every word of the query occurs in the text. */
export function matches(text: string, query: string): boolean {
    const haystack = simplify(text);

    return simplify(query)
        .split(/\s+/)
        .every((word) => haystack.includes(word));
}
