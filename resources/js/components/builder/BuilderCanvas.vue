<script setup lang="ts">
import {
    computed,
    onBeforeUnmount,
    onMounted,
    ref,
    useTemplateRef,
    watch,
} from 'vue';
import { breakpoints, elements, elementsByType } from '@/builder/definitions';
import baseCss from '../../../builder/base.css?raw';
import { compileDesign } from '@/builder/design';
import { renderTree, TOKEN } from '@/builder/render';
import { compileDefaults, compileElements } from '@/builder/styles';
import { dropIndicator, dropPosition } from '@/builder/canvasDrop';
import { find } from '@/builder/tree';
import type { Position } from '@/builder/tree';
import type { SettingDefinition } from '@/builder/types';
import { useBuilder } from '@/composables/useBuilder';
import { t } from '@/lib/i18n';
import { dragging } from './dragState';

/*
 * The page in an iframe without scripts (sandbox): its CSS cannot touch the
 * admin and the other way round. The parent reads clicks through the DOM,
 * which the sandbox allows with "allow-same-origin".
 */
const builder = useBuilder();
const emit = defineEmits<{ frame: [kind: 'header' | 'footer'] }>();
const frame = useTemplateRef('frame');
const ready = ref(false);

/** Below the breakpoint, so its media query applies. */
const width = computed(() => {
    const found = breakpoints.find(
        (item) => item.key === builder.breakpoint.value,
    );

    return found
        ? `${Math.min(found.max, found.key === 'mobile' ? 390 : found.max)}px`
        : '100%';
});

const nestableSelector = elements
    .filter((element) => element.nestable)
    .map((element) => `.b-${element.type}:empty`)
    .join(',');

// Only in the editor: room to click into empty boxes.
const EDITOR_CSS = `[contenteditable]{outline:2px solid #116dff !important;outline-offset:2px;cursor:text}${nestableSelector}{min-height:4rem;outline:1px dashed rgba(127,127,127,.5);outline-offset:-1px}[data-frame] *{cursor:default}.b-global-section:empty,.b-template-content:empty,.b-query-loop:empty,[class^=b-product-]:empty{display:block;min-height:4rem;outline:1px dashed rgba(127,127,127,.5);outline-offset:-1px}`;
// The same reset as the public pages (resources/builder/base.css).
const BASE_CSS = baseCss.trim();

const frameHtml = `<!doctype html><html lang="${builder.locale}"><head><meta charset="utf-8"><style>${BASE_CSS}</style><style id="defaults"></style><style id="design"></style><style id="page"></style><style>${EDITOR_CSS}</style><style id="marks"></style></head><body></body></html>`;

function frameDocument(): Document | null {
    return frame.value?.contentDocument ?? null;
}

let scheduled = 0;

function paint(): void {
    cancelAnimationFrame(scheduled);
    scheduled = requestAnimationFrame(() => {
        const doc = frameDocument();

        // Drawing again would throw away the text being typed and the caret.
        if (!doc?.body || editing !== null) {
            return;
        }

        // Defaults, then the design system, then the elements (StyleCompiler).
        const defaults = doc.getElementById('defaults');
        const design = doc.getElementById('design');
        const page = doc.getElementById('page');

        // The header and the footer are drawn as they are on the site, not selectable.
        const header = builder.frames.header?.blocks ?? [];
        const footer = builder.frames.footer?.blocks ?? [];
        const everything = [...header, ...builder.tree.value, ...footer];

        if (defaults) {
            defaults.textContent = compileDefaults(
                everything,
                builder.sections,
            );
        }

        if (design) {
            design.textContent = compileDesign(
                builder.design,
                builder.classes.value,
                builder.designMedia,
            );
        }

        if (page) {
            page.textContent = compileElements(
                everything,
                builder.media,
                builder.sections,
            );
        }

        const context = {
            media: builder.media,
            classes: builder.classNames.value,
            sections: builder.sections,
            data: builder.template?.data,
            queries: builder.queries,
            menus: builder.menuMarkup,
            embeds: builder.embedMarkup,
            prefix: builder.prefix,
            languages: builder.languageMarkup,
            breadcrumbs: builder.breadcrumbMarkup,
            sets: builder.sets,
            social: builder.socialMarkup,
            share: builder.share,
            locale: builder.locale,
            page: builder.page,
        };
        const framed = (blocks: typeof header, kind: string): string =>
            blocks.length > 0
                ? `<div data-frame="${kind}" style="display:contents">${renderTree(blocks, { ...context, editor: false })}</div>`
                : '';

        doc.body.innerHTML =
            framed(header, 'header') +
            renderTree(builder.tree.value, { ...context, editor: true }) +
            framed(footer, 'footer');
        mark();
    });
}

/** Outlines for the selected and the hovered element. */
function mark(): void {
    const marks = frameDocument()?.getElementById('marks');

    if (!marks) {
        return;
    }

    // Elements with display conditions (M12.3): shown here, marked.
    const rules: string[] = [
        '[data-conditional]{outline:1px dashed #f59e0b;outline-offset:-1px}',
    ];

    if (
        builder.hoveredId.value &&
        !builder.selectedIds.value.includes(builder.hoveredId.value)
    ) {
        rules.push(
            `[data-bid="${builder.hoveredId.value}"]{outline:1px solid #3b82f6 !important;outline-offset:-1px}`,
        );
    }

    for (const id of builder.selectedIds.value) {
        rules.push(
            `[data-bid="${id}"]{outline:2px solid #3b82f6 !important;outline-offset:-2px}`,
        );
    }

    marks.textContent = rules.join('');

    // The selected elements can be dragged to another place (M12.5).
    const doc = frameDocument();
    doc?.querySelectorAll('[data-bid][draggable]').forEach((element) =>
        element.removeAttribute('draggable'),
    );

    if (builder.asDeveloper) {
        for (const id of builder.selectedIds.value) {
            doc?.querySelector(`[data-bid="${id}"]`)?.setAttribute(
                'draggable',
                'true',
            );
        }
    }
}

function elementId(target: EventTarget | null): string | null {
    // Not "instanceof Element": the nodes belong to the iframe's window, so
    // that test always failed and the click went to the parent element.
    const node = target as Node | null;
    const element =
        node?.nodeType === Node.ELEMENT_NODE
            ? (node as Element)
            : node?.parentElement;

    return element?.closest('[data-bid]')?.getAttribute('data-bid') ?? null;
}

function listen(): void {
    const doc = frameDocument();

    if (!doc) {
        return;
    }

    ready.value = true;
    doc.addEventListener('click', (event) => {
        // Links and buttons of the page do nothing in the editor.
        event.preventDefault();
        // Not "instanceof Element": the nodes belong to the iframe's window.
        const target = event.target as Element | null;
        const kind = target
            ?.closest?.('[data-frame]')
            ?.getAttribute('data-frame');

        if (kind === 'header' || kind === 'footer') {
            // Edited on its own page; here it is only for the look.
            emit('frame', kind);

            return;
        }

        const id = elementId(event.target);

        // Cmd, Ctrl or Shift picks several.
        if (id && (event.metaKey || event.ctrlKey || event.shiftKey)) {
            builder.toggleSelected(id);
        } else {
            builder.selectedId.value = id;
        }
    });
    doc.addEventListener('mouseover', (event) => {
        builder.hoveredId.value = elementId(event.target);
    });
    doc.addEventListener('mouseleave', () => {
        builder.hoveredId.value = null;
    });
    doc.addEventListener('keydown', (event) => {
        if (editing !== null) {
            if (event.key === 'Escape') {
                finishEditing(false);
            } else if (
                event.key === 'Enter' &&
                !(editing.multiline && event.shiftKey)
            ) {
                event.preventDefault();
                finishEditing(true);
            }

            return;
        }

        // The shortcuts of the builder work while the canvas has the focus.
        if (!window.dispatchEvent(new KeyboardEvent('keydown', event))) {
            event.preventDefault();
        }
    });
    doc.addEventListener('dblclick', (event) => startEditing(event.target));
    listenForDrops(doc);
    paint();
}

/*
 * Dragging on the canvas (M12.5): a new element from the element list, or
 * the selected element to another place. A line (or a box for "inside")
 * shows where it goes; the structure tree takes the same drags.
 */
const NEW = 'application/x-builder-new';
const MOVED = 'application/x-builder-node';
let target: { id: string | null; position: Position } | null = null;

function indicator(doc: Document): HTMLElement {
    let line = doc.getElementById('cms-drop');

    if (!line) {
        line = doc.createElement('div');
        line.id = 'cms-drop';
        line.style.cssText =
            'position:fixed;z-index:2147483647;pointer-events:none;background:#3b82f6;border-radius:2px;display:none';
        doc.documentElement.appendChild(line);
    }

    return line;
}

function hideIndicator(doc: Document): void {
    target = null;
    indicator(doc).style.display = 'none';
}

function listenForDrops(doc: Document): void {
    const ours = (event: DragEvent): boolean =>
        builder.asDeveloper &&
        [...(event.dataTransfer?.types ?? [])].some(
            (type) => type === NEW || type === MOVED,
        );

    doc.addEventListener('dragstart', (event) => {
        const id = elementId(event.target);

        if (
            !builder.asDeveloper ||
            !id ||
            !builder.selectedIds.value.includes(id) ||
            editing !== null
        ) {
            event.preventDefault();

            return;
        }

        dragging.value = id;
        event.dataTransfer?.setData(MOVED, id);

        if (event.dataTransfer) {
            event.dataTransfer.effectAllowed = 'move';
        }
    });
    doc.addEventListener('dragover', (event) => {
        if (!ours(event)) {
            return;
        }

        const id = elementId(event.target);
        const element = id
            ? doc.querySelector<HTMLElement>(`[data-bid="${id}"]`)
            : null;
        const line = indicator(doc);

        // Not into itself or below itself.
        if (
            id !== null &&
            dragging.value !== null &&
            !builder.canDrop(dragging.value, id)
        ) {
            hideIndicator(doc);

            return;
        }

        event.preventDefault();

        if (!element || !id) {
            // Over the empty page: at the end.
            target = { id: null, position: 'after' };
            line.style.display = 'none';

            return;
        }

        const node = find(builder.tree.value, id)?.node;
        const parentStyle = element.parentElement
            ? doc.defaultView?.getComputedStyle(element.parentElement)
            : null;
        const horizontal =
            !!parentStyle &&
            ((parentStyle.display.includes('flex') &&
                parentStyle.flexDirection.startsWith('row')) ||
                parentStyle.display.includes('grid'));
        const rect = element.getBoundingClientRect();
        const position = dropPosition(
            rect,
            event.clientX,
            event.clientY,
            !!node && (elementsByType[node.type]?.nestable ?? false),
            horizontal,
        );
        const place = dropIndicator(rect, position, horizontal);

        target = { id, position };
        Object.assign(line.style, {
            display: 'block',
            left: `${place.left}px`,
            top: `${place.top}px`,
            width: `${place.width}px`,
            height: `${place.height}px`,
            background:
                position === 'inside' ? 'rgba(59,130,246,.12)' : '#3b82f6',
            outline: position === 'inside' ? '2px solid #3b82f6' : 'none',
        });
    });
    doc.addEventListener('dragleave', (event) => {
        if (event.relatedTarget === null) {
            hideIndicator(doc);
        }
    });
    doc.addEventListener('drop', (event) => {
        if (!ours(event) || !target) {
            return;
        }

        event.preventDefault();
        const { id, position } = target;
        const added = event.dataTransfer?.getData(NEW);
        const moved = event.dataTransfer?.getData(MOVED);
        hideIndicator(doc);

        if (added) {
            builder.add(added, id, position);
        } else if (moved && id) {
            builder.move(moved, id, position);
        }

        dragging.value = null;
    });
    doc.addEventListener('dragend', () => {
        hideIndicator(doc);
        dragging.value = null;
    });
}

/*
 * Editing a text in place (BUILDER.md 8.): a double click on a heading, a
 * text or a button makes its words editable; Enter or a click elsewhere
 * keeps them, Escape drops them. Shift+Enter starts a new line in a text.
 */
let editing: {
    element: HTMLElement;
    id: string;
    key: string;
    multiline: boolean;
} | null = null;

function inlineSetting(type: string): SettingDefinition | undefined {
    return elementsByType[type]?.settings.find(
        (setting) =>
            setting.key === 'text' &&
            (setting.type === 'text' || setting.type === 'textarea'),
    );
}

function startEditing(target: EventTarget | null): void {
    const id = elementId(target);
    const node = id ? find(builder.tree.value, id)?.node : undefined;
    const setting = node ? inlineSetting(node.type) : undefined;
    const element = frameDocument()?.querySelector<HTMLElement>(
        `[data-bid="${id}"]`,
    );

    // A value bound to the entry, or locked for a client, is not typed over.
    if (
        !id ||
        !node ||
        !setting ||
        !element ||
        (node.settings[setting.key] !== undefined &&
            typeof node.settings[setting.key] !== 'string') ||
        // The canvas shows the data in place of {title}: typing over it would lose the name.
        new RegExp(TOKEN.source).test(
            String(node.settings[setting.key] ?? ''),
        ) ||
        (!builder.asDeveloper && builder.isLocked(id))
    ) {
        return;
    }

    editing = {
        element,
        id,
        key: setting.key,
        multiline: setting.type === 'textarea',
    };
    element.setAttribute('contenteditable', 'plaintext-only');
    element.focus();
    frameDocument()?.getSelection()?.selectAllChildren(element);
    element.addEventListener('blur', () => finishEditing(true), {
        once: true,
    });
}

function finishEditing(keep: boolean): void {
    const current = editing;

    if (!current) {
        return;
    }

    editing = null;
    current.element.removeAttribute('contenteditable');
    const node = find(builder.tree.value, current.id)?.node;

    if (keep && node) {
        const text = current.element.innerText.replace(/\n$/, '');
        node.settings[current.key] = current.multiline
            ? text
            : text.replace(/\s*\n\s*/g, ' ');
    }

    paint();
}

watch(
    [
        builder.tree,
        builder.classes,
        () => builder.media,
        () => builder.sections,
        () => builder.template?.data,
        () => builder.queries,
    ],
    paint,
    { deep: true },
);
watch([builder.selectedIds, builder.hoveredId], mark);

// Scrolls the selected element into view when it was picked in the tree.
watch(builder.selectedId, (id) => {
    const element = id
        ? frameDocument()?.querySelector(`[data-bid="${id}"]`)
        : null;
    element?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
});

onMounted(() => {
    if (frameDocument()?.readyState === 'complete' && frameDocument()?.body) {
        listen();
    }
});
onBeforeUnmount(() => cancelAnimationFrame(scheduled));
</script>

<template>
    <div
        class="flex min-h-0 flex-1 justify-center overflow-hidden bg-muted p-3"
    >
        <div
            class="h-full max-w-full overflow-hidden rounded-md bg-white shadow-sm ring-1 ring-border transition-[width]"
            :style="{ width }"
        >
            <iframe
                ref="frame"
                :srcdoc="frameHtml"
                sandbox="allow-same-origin"
                :title="t('builder.canvas_title')"
                class="size-full"
                @load="listen"
            />
        </div>
    </div>
</template>
