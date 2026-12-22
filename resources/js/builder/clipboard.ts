import type { StyleClass } from './design';
import type { BuilderNode } from './types';

type StyleMap = BuilderNode['style'];

/** What Cmd+C of the builder puts on the clipboard; anything else is refused. */
export function parsePaste(
    text: string,
): { nodes: BuilderNode[]; classes: StyleClass[] } | null {
    try {
        const data = JSON.parse(text) as Record<string, unknown>;

        if (data.cms !== 'elements' || !Array.isArray(data.nodes)) {
            return null;
        }

        return {
            nodes: data.nodes.filter(
                (node): node is BuilderNode =>
                    typeof node === 'object' &&
                    node !== null &&
                    typeof (node as BuilderNode).type === 'string',
            ),
            classes: classesOf(data.classes),
        };
    } catch {
        return null;
    }
}

export type CopiedStyle = {
    style: StyleMap;
    css: string | null;
    /** The classes of the element, by id, and what they are. */
    nodeClasses: string[];
    classes: StyleClass[];
};

/** What "copy style" puts on the clipboard; only the texts are taken, the server checks the values. */
export function parseStyle(text: string): CopiedStyle | null {
    try {
        const data = JSON.parse(text) as Record<string, unknown>;

        if (data.cms !== 'style' || !isRecord(data.style)) {
            return null;
        }

        const style: StyleMap = {};

        for (const [variant, values] of Object.entries(data.style)) {
            if (isRecord(values)) {
                style[variant] = Object.fromEntries(
                    Object.entries(values).filter(
                        (entry): entry is [string, string] =>
                            typeof entry[1] === 'string',
                    ),
                );
            }
        }

        return {
            style,
            css: typeof data.css === 'string' ? data.css : null,
            nodeClasses: (Array.isArray(data.nodeClasses)
                ? data.nodeClasses
                : []
            ).filter((id): id is string => typeof id === 'string'),
            classes: classesOf(data.classes),
        };
    } catch {
        return null;
    }
}

function classesOf(value: unknown): StyleClass[] {
    return (Array.isArray(value) ? value : []).filter(
        (item): item is StyleClass =>
            isRecord(item) &&
            typeof item.name === 'string' &&
            typeof item.id === 'string',
    );
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}
