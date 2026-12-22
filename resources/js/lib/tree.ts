export type TreeRow = { id: string; parent_id: string | null; depth: number };

export type TreeMove = { parent_id: string | null; before_id: string | null };

/** Rows of the entry and everything below it. Rows are in display order. */
export function branchIds(rows: TreeRow[], id: string): string[] {
    const start = rows.findIndex((row) => row.id === id);

    if (start === -1) {
        return [];
    }

    const ids = [id];

    for (const row of rows.slice(start + 1)) {
        if (row.depth <= rows[start].depth) {
            break;
        }

        ids.push(row.id);
    }

    return ids;
}

/** Where a row lands when it is dropped on another one. */
export function dropMove(
    rows: TreeRow[],
    id: string,
    targetId: string,
    zone: 'before' | 'inside' | 'after',
): TreeMove | null {
    const target = rows.find((row) => row.id === targetId);

    if (!target || branchIds(rows, id).includes(targetId)) {
        return null;
    }

    if (zone === 'inside') {
        return { parent_id: target.id, before_id: null };
    }

    if (zone === 'before') {
        return { parent_id: target.parent_id, before_id: target.id };
    }

    const siblings = siblingsOf(rows, target).filter((row) => row.id !== id);
    const next = siblings[siblings.indexOf(target) + 1];

    return { parent_id: target.parent_id, before_id: next?.id ?? null };
}

/** The same without a mouse. Null when the step is not possible. */
export function stepMove(
    rows: TreeRow[],
    id: string,
    step: 'up' | 'down' | 'indent' | 'outdent',
): TreeMove | null {
    const row = rows.find((item) => item.id === id);

    if (!row) {
        return null;
    }

    const siblings = siblingsOf(rows, row);
    const index = siblings.indexOf(row);

    if (step === 'up') {
        const previous = siblings[index - 1];

        return previous
            ? { parent_id: row.parent_id, before_id: previous.id }
            : null;
    }

    if (step === 'down') {
        return siblings[index + 1]
            ? {
                  parent_id: row.parent_id,
                  before_id: siblings[index + 2]?.id ?? null,
              }
            : null;
    }

    if (step === 'indent') {
        const previous = siblings[index - 1];

        return previous ? { parent_id: previous.id, before_id: null } : null;
    }

    const parent = rows.find((item) => item.id === row.parent_id);

    return parent ? dropMove(rows, id, parent.id, 'after') : null;
}

function siblingsOf(rows: TreeRow[], row: TreeRow): TreeRow[] {
    return rows.filter((item) => item.parent_id === row.parent_id);
}
