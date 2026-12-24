import { localized } from './localized';
import type { BuilderNode, ElementDefinition, StarterNode } from './types';

export type Position = 'before' | 'after' | 'inside';

export type Found = {
    node: BuilderNode;
    /** The list the node is in: the tree itself or the children of its parent. */
    list: BuilderNode[];
    index: number;
    parent: BuilderNode | null;
};

const ALPHABET = 'abcdefghijklmnopqrstuvwxyz0123456789';

/** Six characters, unique in the tree (App\Builder\Blocks\BlockValidator checks it). */
export function newId(
    taken: Set<string>,
    random: () => number = Math.random,
): string {
    for (;;) {
        let id = '';

        for (let index = 0; index < 6; index++) {
            id += ALPHABET[Math.floor(random() * ALPHABET.length)];
        }

        if (!taken.has(id)) {
            taken.add(id);

            return id;
        }
    }
}

export function ids(tree: BuilderNode[]): Set<string> {
    const found = new Set<string>();
    walk(tree, (node) => found.add(node.id));

    return found;
}

export function walk(
    tree: BuilderNode[],
    visit: (node: BuilderNode) => void,
): void {
    for (const node of tree) {
        visit(node);
        walk(node.children ?? [], visit);
    }
}

/** The element of the top level that is, or holds, the given one. */
export function rootOf(tree: BuilderNode[], id: string): string | null {
    return (
        tree.find((node) => node.id === id || find(node.children ?? [], id))
            ?.id ?? null
    );
}

export function find(
    tree: BuilderNode[],
    id: string,
    parent: BuilderNode | null = null,
): Found | null {
    for (const [index, node] of tree.entries()) {
        if (node.id === id) {
            return { node, list: tree, index, parent };
        }

        const inside = find(node.children ?? [], id, node);

        if (inside) {
            return inside;
        }
    }

    return null;
}

/** The element before (-1) or after (1) it in the same parent. */
export function sibling(
    tree: BuilderNode[],
    id: string,
    by: -1 | 1,
): BuilderNode | null {
    const found = find(tree, id);

    return found ? (found.list[found.index + by] ?? null) : null;
}

export function contains(node: BuilderNode, id: string): boolean {
    return (node.children ?? []).some(
        (child) => child.id === id || contains(child, id),
    );
}

/**
 * Puts a node before, after or into another one; without a target at the end
 * of the tree. Returns false when it is not possible (into a heading, or into
 * itself).
 */
export function insert(
    tree: BuilderNode[],
    node: BuilderNode,
    targetId: string | null,
    position: Position,
    isNestable: (type: string) => boolean,
): boolean {
    if (targetId === null) {
        tree.push(node);

        return true;
    }

    const target = find(tree, targetId);

    if (!target || target.node.id === node.id || contains(node, targetId)) {
        return false;
    }

    if (position === 'inside') {
        if (!isNestable(target.node.type)) {
            return false;
        }

        target.node.children = [...(target.node.children ?? []), node];

        return true;
    }

    target.list.splice(
        position === 'before' ? target.index : target.index + 1,
        0,
        node,
    );

    return true;
}

export function remove(tree: BuilderNode[], id: string): BuilderNode | null {
    const found = find(tree, id);

    if (!found) {
        return null;
    }

    found.list.splice(found.index, 1);

    return found.node;
}

export function move(
    tree: BuilderNode[],
    id: string,
    targetId: string,
    position: Position,
    isNestable: (type: string) => boolean,
): boolean {
    const found = find(tree, id);

    if (
        !found ||
        id === targetId ||
        contains(found.node, targetId) ||
        (position === 'inside' &&
            !isNestable(find(tree, targetId)?.node.type ?? ''))
    ) {
        return false;
    }

    remove(tree, id);

    return insert(tree, found.node, targetId, position, isNestable);
}

/** The chosen elements in document order, without those inside another chosen one. */
export function topmost(
    tree: BuilderNode[],
    chosen: readonly string[],
): BuilderNode[] {
    return tree.flatMap((node) =>
        chosen.includes(node.id)
            ? [node]
            : topmost(node.children ?? [], chosen),
    );
}

/** Copies of several elements: those of one parent together, after the last of them. */
export function duplicateAll(
    tree: BuilderNode[],
    chosen: readonly string[],
): string[] {
    const taken = ids(tree);
    const byList = new Map<BuilderNode[], BuilderNode[]>();

    for (const node of topmost(tree, chosen)) {
        const list = find(tree, node.id)?.list ?? tree;
        byList.set(list, [...(byList.get(list) ?? []), node]);
    }

    return [...byList].flatMap(([list, nodes]) => {
        const copies = nodes.map((node) => renumber(toPlain(node), taken));
        list.splice(list.indexOf(nodes[nodes.length - 1]) + 1, 0, ...copies);

        return copies.map((copy) => copy.id);
    });
}

/** Puts the chosen elements into a new one, in the place of the first. */
export function wrap(
    tree: BuilderNode[],
    chosen: readonly string[],
    wrapper: BuilderNode,
): boolean {
    const nodes = topmost(tree, chosen);
    const first = nodes.length > 0 ? find(tree, nodes[0].id) : null;

    if (!first) {
        return false;
    }

    first.list.splice(first.index, 0, wrapper);
    nodes.forEach((node) => remove(tree, node.id));
    wrapper.children = nodes;

    return true;
}

/** The children take the place of the element. Returns their ids. */
export function unwrap(tree: BuilderNode[], id: string): string[] {
    const found = find(tree, id);
    const children = found?.node.children ?? [];

    if (!found || children.length === 0) {
        return [];
    }

    found.list.splice(found.index, 1, ...children);

    return children.map((child) => child.id);
}

/** A deep copy with new ids, right after the original. */
export function duplicate(tree: BuilderNode[], id: string): BuilderNode | null {
    const found = find(tree, id);

    if (!found) {
        return null;
    }

    const taken = ids(tree);
    const copy = renumber(structuredClone(toPlain(found.node)), taken);
    found.list.splice(found.index + 1, 0, copy);

    return copy;
}

export function renumber(node: BuilderNode, taken: Set<string>): BuilderNode {
    node.id = newId(taken);
    node.children?.forEach((child) => renumber(child, taken));

    return node;
}

/** Vue proxies cannot be cloned directly. */
export function toPlain<T>(value: T): T {
    return JSON.parse(JSON.stringify(value)) as T;
}

/** A new element with its defaults. A section comes with a container, like in Bricks. */
export function create(
    definition: ElementDefinition,
    taken: Set<string>,
    defaults: Record<string, Record<string, unknown>>,
    containerDefinition?: ElementDefinition,
    lookup?: (type: string) => ElementDefinition | undefined,
    /** Of the page: the starter texts are written in it. */
    locale = '',
): BuilderNode {
    const node: BuilderNode = {
        id: newId(taken),
        type: definition.type,
        // What it starts with (element.json "initial": sample content the editor may clear), then the editor's own.
        settings: {
            ...Object.fromEntries(
                Object.entries(definition.initial ?? {}).map(([key, value]) => [
                    key,
                    localized(value, locale),
                ]),
            ),
            ...defaults[definition.type],
        },
        style: {},
    };

    if (definition.nestable) {
        node.children =
            definition.type === 'section' && containerDefinition
                ? [create(containerDefinition, taken, defaults)]
                : (definition.starter ?? []).flatMap((starter) =>
                      fromStarter(starter, taken, defaults, lookup, locale),
                  );
    }

    return node;
}

/** The children an element starts with (an accordion's first items, with a text in each). */
function fromStarter(
    starter: StarterNode,
    taken: Set<string>,
    defaults: Record<string, Record<string, unknown>>,
    lookup: ((type: string) => ElementDefinition | undefined) | undefined,
    locale: string,
): BuilderNode[] {
    const definition = lookup?.(starter.type);

    if (!definition) {
        return [];
    }

    const node = create(definition, taken, defaults, undefined, lookup, locale);

    for (const [key, value] of Object.entries(starter.settings ?? {})) {
        node.settings[key] = localized(value, locale);
    }

    if (definition.nestable && starter.children) {
        node.children = starter.children.flatMap((child) =>
            fromStarter(child, taken, defaults, lookup, locale),
        );
    }

    return [node];
}

/** Stored trees may have [] instead of {} where PHP had empty objects. */
export function normalize(tree: unknown): BuilderNode[] {
    if (!Array.isArray(tree)) {
        return [];
    }

    return tree
        .filter(
            (node): node is BuilderNode =>
                typeof node === 'object' && node !== null && 'id' in node,
        )
        .map((node) => ({
            ...node,
            settings: isRecord(node.settings) ? node.settings : {},
            style: isRecord(node.style)
                ? (node.style as BuilderNode['style'])
                : {},
            ...(Array.isArray(node.children)
                ? { children: normalize(node.children) }
                : {}),
        }));
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

/** Ids of library files somewhere in the nodes (ULIDs in the settings, "media:…" in the styles). */
export function mediaIds(nodes: BuilderNode[]): string[] {
    return [
        ...new Set(
            [
                ...JSON.stringify(nodes).matchAll(
                    /"(?:media:)?([0-9a-hjkmnp-tv-z]{26})"/g,
                ),
            ].map((match) => match[1]),
        ),
    ];
}
