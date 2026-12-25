export const WEEK = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as const;

/** The open parts of each day; a missing day is closed. */
export type Hours = Partial<Record<(typeof WEEK)[number], [string, string][]>>;

export type Named = { id: string; name: string };

/** With one item put in or taken out, as a checkbox says. */
export function toggled(
    list: string[],
    item: string,
    on: boolean | 'indeterminate',
): string[] {
    return on === true
        ? [...list, item]
        : list.filter((other) => other !== item);
}
