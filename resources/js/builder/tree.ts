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
        settings: { ...defaults[definition.type] },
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

/** Ids of library files somewhere in the nodes (ULIDs in the settings). */
export function mediaIds(nodes: BuilderNode[]): string[] {
    return [
        ...new Set(
            [
                ...JSON.stringify(nodes).matchAll(
                    /"([0-9a-hjkmnp-tv-z]{26})"/g,
                ),
            ].map((match) => match[1]),
        ),
    ];
}
