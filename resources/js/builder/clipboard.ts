import type { StyleClass } from './design';
import type { BuilderNode } from './types';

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
            classes: (Array.isArray(data.classes) ? data.classes : []).filter(
                (item): item is StyleClass =>
                    typeof item === 'object' &&
                    item !== null &&
                    typeof (item as StyleClass).name === 'string' &&
                    typeof (item as StyleClass).id === 'string',
            ),
        };
    } catch {
        return null;
    }
}
