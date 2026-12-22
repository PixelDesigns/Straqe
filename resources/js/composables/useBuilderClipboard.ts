import { toast } from 'vue-sonner';
import { parsePaste, parseStyle } from '@/builder/clipboard';
import { mediaIds, normalize, toPlain, walk } from '@/builder/tree';
import type { Builder } from '@/composables/useBuilder';
import { t } from '@/lib/i18n';

/**
 * Copy and paste of the builder, through the clipboard of the system: so it
 * works between two pages and between two sites as well. The classes travel
 * along, and are matched by name.
 */
export function useBuilderClipboard(builder: Builder) {
    const classesOf = (used: Set<string>) =>
        toPlain(builder.classes.value.filter((item) => used.has(item.id)));

    async function write(data: object, done: string): Promise<void> {
        try {
            await navigator.clipboard.writeText(JSON.stringify(data));
            toast.success(done);
        } catch {
            toast.error(t('common.copy_failed'));
        }
    }

    /** The text on the clipboard; null (with a message) when the browser does not give it. */
    async function read(): Promise<string | null> {
        try {
            return await navigator.clipboard.readText();
        } catch {
            toast.error(t('builder.paste_denied'));

            return null;
        }
    }

    async function copy(): Promise<void> {
        const nodes = builder.selection.value;
        const used = new Set<string>();
        walk(nodes, (item) => item.classes?.forEach((id) => used.add(id)));

        if (nodes.length > 0) {
            await write(
                {
                    cms: 'elements',
                    version: 1,
                    nodes: toPlain(nodes),
                    classes: classesOf(used),
                },
                t('builder.copied'),
            );
        }
    }

    async function paste(): Promise<void> {
        const text = await read();

        if (text === null) {
            return;
        }

        const pasted = parsePaste(text);

        if (!pasted) {
            toast.error(t('builder.paste_failed'));

            return;
        }

        const known = builder.adoptClasses(pasted.classes);
        const nodes = normalize(pasted.nodes);
        walk(nodes, (item) => {
            if (item.classes) {
                item.classes = item.classes
                    .map((id) => known.get(id))
                    .filter((id) => id !== undefined);
            }
        });
        builder.insertCopies(nodes, true);
        void builder.loadMedia(mediaIds(nodes));
        toast.success(t('builder.pasted'));
    }

    /** The own style, custom CSS and classes of the element the panel shows. */
    async function copyStyle(): Promise<void> {
        const node = builder.selected.value;

        if (node) {
            await write(
                {
                    cms: 'style',
                    version: 1,
                    style: toPlain(node.style),
                    css: node.css ?? null,
                    nodeClasses: toPlain(node.classes ?? []),
                    classes: classesOf(new Set(node.classes ?? [])),
                },
                t('builder.style_copied'),
            );
        }
    }

    async function pasteStyle(): Promise<void> {
        const text = await read();

        if (text === null) {
            return;
        }

        const copied = parseStyle(text);

        if (!copied) {
            toast.error(t('builder.paste_style_failed'));

            return;
        }

        builder.applyStyle(copied);
        toast.success(t('builder.style_pasted'));
    }

    return { copy, paste, copyStyle, pasteStyle };
}
