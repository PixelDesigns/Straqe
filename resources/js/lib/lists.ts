/** A copy of the list with one item moved; out of range leaves it as it is. */
export function moveItem<T>(list: T[], from: number, to: number): T[] {
    if (to < 0 || to >= list.length) {
        return list;
    }

    const copy = [...list];
    copy.splice(to, 0, ...copy.splice(from, 1));

    return copy;
}
