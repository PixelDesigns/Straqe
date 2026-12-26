import { computed, inject, provide, reactive, ref, watch } from 'vue';
import type { InjectionKey } from 'vue';
import { elementsByType } from '@/builder/definitions';
import type { CopiedStyle } from '@/builder/clipboard';
import { CLASS_NAME } from '@/builder/design';
import type { Design, StyleClass } from '@/builder/design';
import { History } from '@/builder/history';
import {
    contains,
    create,
    duplicate as duplicateNode,
    duplicateAll,
    find,
    ids,
    insert,
    mediaIds,
    move as moveNode,
    normalize,
    remove as removeNode,
    renumber,
    rootOf,
    topmost,
    toPlain,
    unwrap as unwrapNode,
    wrap as wrapNodes,
    sibling as siblingOf,
} from '@/builder/tree';
import type { Position } from '@/builder/tree';
import type {
    BuilderMedia,
    BuilderNode,
    DynamicSource,
    DynamicValue,
    QueryResult,
    ShownPage,
} from '@/builder/types';
import { ulid } from '@/builder/ulid';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

/** "desktop" or the key of a breakpoint of resources/builder/config.json. */
export type Breakpoint = string;

const nestable = (type: string): boolean =>
    elementsByType[type]?.nestable ?? false;

/** A global section or section template, as the builder lists them. */
export type SavedSection = { id: string; title: string };
export type SectionTemplate = SavedSection & {
    blocks: BuilderNode[];
    client: boolean;
};
/** Header or footer of the page: shown in the canvas, edited on its own. */
export type Frame = SavedSection & { blocks: BuilderNode[] };

/** A content type's template being edited: what it can show, and with which entry. */
export type TemplateData = {
    /** The template's own entry. */
    entryId: string;
    type: string;
    typeLabel: string;
    sources: DynamicSource[];
    samples: SavedSection[];
    sampleId: string | null;
    data: Record<string, DynamicValue>;
};

export type QueryType = {
    key: string;
    label: string;
    fields?: { key: string; label: string; type: string }[];
};

export type SectionData = {
    /** Trees of the global sections the page shows, by entry id. */
    sections: Record<string, BuilderNode[]>;
    frames: { header?: Frame; footer?: Frame };
    globalSections: SavedSection[];
    templates: SectionTemplate[];
    template?: TemplateData | null;
    /** The results of the lists, by element id (QueryRunner on the server). */
    queries?: Record<string, QueryResult>;
    /** The types a list element can list, with the fields it can filter and order by. */
    queryTypes?: QueryType[];
    /** The entry the canvas shows, for the lists of related entries. */
    shownEntry?: string | null;
    /** The content type of the entry edited (page, header, footer …). */
    entryType?: string;
    /** What an entry of each type can show: the bindings inside a list. */
    typeSources?: Record<string, DynamicSource[]>;
    /** Every menu of the site, with its list drawn by the server (MenuMarkup). */
    menus?: { id: string; name: string; html: string }[];
    /** What the modules let pages embed, by kind (a "form"), drawn by the server. */
    embeds?: Record<string, { id: string; name: string; html: string }[]>;
    /** The entry's language and its address prefix ("/en"). */
    locale?: string;
    prefix?: string;
    /** The language switcher's list for this page, drawn by the server. */
    languages?: string;
    /** Which page the canvas shows (ShownPage on the server). */
    page?: ShownPage;
    /** The items of the breadcrumbs element for the page the canvas shows. */
    breadcrumbs?: string;
    /** The pictures of the galleries that show a folder (BuilderMedia::sets). */
    sets?: Record<string, string[]>;
    /** The folders of the media library a gallery can show. */
    mediaFolders?: { id: string; name: string; depth: number; count: number }[];
    /** The social icons' list and the page the share element shares. */
    social?: string;
    share?: { url: string; title: string };
};

/** Everything the panels of the builder share. */
export function createBuilder(
    initial: unknown,
    initialMedia: Record<string, BuilderMedia>,
    designData: {
        design: Design;
        classes: StyleClass[];
        media: Record<string, { url: string }>;
    } = {
        design: { colors: [], variables: [], fonts: [], base: {} },
        classes: [],
        media: {},
    },
    sectionData: SectionData = {
        sections: {},
        frames: {},
        globalSections: [],
        templates: [],
    },
    /** false: client mode, content only (BUILDER.md 9.). */
    asDeveloper = true,
) {
    const tree = ref<BuilderNode[]>(normalize(initial));
    const sections = reactive<Record<string, BuilderNode[]>>({
        ...sectionData.sections,
    });
    const frames = sectionData.frames;
    const globalSections = ref<SavedSection[]>(sectionData.globalSections);
    const templates = ref<SectionTemplate[]>(sectionData.templates);
    const queries = reactive<Record<string, QueryResult>>({
        ...sectionData.queries,
    });
    const sets = reactive<Record<string, string[]>>({ ...sectionData.sets });
    const queryTypes = sectionData.queryTypes ?? [];
    const menus = sectionData.menus ?? [];
    const menuMarkup = Object.fromEntries(
        menus.map((menu) => [menu.id, menu.html]),
    );
    const embeds = sectionData.embeds ?? {};
    const embedMarkup = Object.fromEntries(
        Object.entries(embeds).flatMap(([kind, items]) =>
            items.map((item) => [`${kind}:${item.id}`, item.html]),
        ),
    );
    const typeSources = sectionData.typeSources ?? {};
    const template = sectionData.template
        ? reactive<TemplateData>({
              ...sectionData.template,
              data: Array.isArray(sectionData.template.data)
                  ? {}
                  : sectionData.template.data,
          })
        : null;
    const design = designData.design;
    const designMedia = designData.media;
    /** Global classes; the changed ones are saved with the page. */
    const classes = ref<StyleClass[]>(
        designData.classes.map((item) => ({
            ...item,
            style: Array.isArray(item.style) ? {} : item.style,
        })),
    );
    let savedClasses = new Map(
        classes.value.map((item) => [item.id, JSON.stringify(item)]),
    );
    /** null: the style tab edits the element, otherwise this class. */
    const styleTarget = ref<string | null>(null);
    const media = reactive<Record<string, BuilderMedia>>({ ...initialMedia });
    /** Every selected element, in the order they were picked. */
    const selectedIds = ref<string[]>([]);
    /** The one the panels show: the last picked. Setting it selects that one alone. */
    const selectedId = computed<string | null>({
        get: () => selectedIds.value.at(-1) ?? null,
        set: (id) => (selectedIds.value = id === null ? [] : [id]),
    });
    const hoveredId = ref<string | null>(null);
    const breakpoint = ref<Breakpoint>('desktop');
    /** "" for no state, or ":hover" … */
    const state = ref('');
    const history = new History(JSON.stringify(tree.value));
    const historyVersion = ref(0);

    watch(
        tree,
        (value) => {
            history.push(JSON.stringify(value));
            historyVersion.value++;
        },
        { deep: true },
    );

    const classNames = computed<Record<string, string>>(() =>
        Object.fromEntries(classes.value.map((item) => [item.id, item.name])),
    );

    /** Puts a class on the selected elements, making it when it does not exist yet. */
    function addClass(name: string): boolean {
        const node = selected.value;
        const clean = name.trim().replace(/^\.?c-/, '');

        if (!node || !CLASS_NAME.test(clean)) {
            return false;
        }

        let found = classes.value.find((item) => item.name === clean);

        if (!found) {
            found = { id: ulid(), name: clean, style: {}, css: null };
            classes.value.push(found);
        }

        for (const item of selectedNodes.value) {
            if (!(item.classes ?? []).includes(found.id)) {
                item.classes = [...(item.classes ?? []), found.id];
            }
        }

        styleTarget.value = found.id;

        return true;
    }

    function removeClass(id: string): void {
        for (const node of selectedNodes.value) {
            node.classes = (node.classes ?? []).filter((other) => other !== id);

            if (node.classes.length === 0) {
                delete node.classes;
            }
        }

        if (styleTarget.value === id) {
            styleTarget.value = null;
        }
    }

    function changedClasses(): StyleClass[] {
        return classes.value.filter(
            (item) => savedClasses.get(item.id) !== JSON.stringify(item),
        );
    }

    function markClassesSaved(): void {
        savedClasses = new Map(
            classes.value.map((item) => [item.id, JSON.stringify(item)]),
        );
    }

    const selected = computed(() =>
        selectedId.value
            ? (find(tree.value, selectedId.value)?.node ?? null)
            : null,
    );
    const selectedNodes = computed(() =>
        selectedIds.value
            .map((id) => find(tree.value, id)?.node)
            .filter((node) => node !== undefined),
    );
    /** What a command works on: in document order, without elements inside a selected one. */
    const selection = computed(() => topmost(tree.value, selectedIds.value));
    /** The key of node.style the style panel writes. */
    const variantKey = computed(() =>
        breakpoint.value === 'desktop'
            ? state.value || 'base'
            : `@${breakpoint.value}${state.value}`,
    );
    const canUndo = computed(
        () => historyVersion.value >= 0 && history.canUndo,
    );
    const canRedo = computed(
        () => historyVersion.value >= 0 && history.canRedo,
    );

    function defaults(): Record<string, Record<string, unknown>> {
        return {
            heading: { text: t('builder.defaults.heading') },
            text: { text: t('builder.defaults.text') },
            button: { text: t('builder.defaults.button') },
            list: { items: [t('builder.defaults.list_item')] },
        };
    }

    /** Into the selected element when it can hold others, otherwise after it. */
    function add(
        type: string,
        targetId = selectedId.value,
        position?: Position,
    ): void {
        const definition = elementsByType[type];

        if (!definition) {
            return;
        }

        const node = create(
            definition,
            ids(tree.value),
            defaults(),
            elementsByType.container,
            (child) => elementsByType[child],
            sectionData.locale,
        );
        // A section is a band of the page: from the list it goes after the
        // band of the selection, never into a slider or another section.
        const band =
            type === 'section' && position === undefined && targetId
                ? rootOf(tree.value, targetId)
                : null;
        const target = targetId ? find(tree.value, targetId) : null;
        const where =
            position ??
            (band
                ? 'after'
                : target && nestable(target.node.type)
                  ? 'inside'
                  : 'after');

        if (
            !insert(
                tree.value,
                node,
                band ?? (target ? targetId : null),
                where,
                nestable,
            )
        ) {
            insert(tree.value, node, null, 'after', nestable);
        }

        // A new section is selected at its container, where the content goes.
        selectedId.value = node.children?.[0]?.id ?? node.id;
    }

    function remove(id: string): void {
        const found = find(tree.value, id);
        removeNode(tree.value, id);

        if (
            selectedId.value === id ||
            (found && !find(tree.value, selectedId.value ?? ''))
        ) {
            selectedId.value = found?.parent?.id ?? null;
        }
    }

    function duplicate(id: string): void {
        selectedId.value =
            duplicateNode(tree.value, id)?.id ?? selectedId.value;
    }

    /** Adds an element to the selection or takes it out (Cmd+click). */
    function toggleSelected(id: string): void {
        if (!asDeveloper) {
            selectedId.value = id;

            return;
        }

        selectedIds.value = selectedIds.value.includes(id)
            ? selectedIds.value.filter((other) => other !== id)
            : [...selectedIds.value, id];
    }

    /** Everything between the last picked one and this, when they have the same parent (Shift+click). */
    function selectTo(id: string): void {
        const from = selectedId.value
            ? find(tree.value, selectedId.value)
            : null;
        const to = find(tree.value, id);

        if (
            !asDeveloper ||
            !from ||
            !to ||
            (from.parent?.id ?? null) !== (to.parent?.id ?? null)
        ) {
            toggleSelected(id);

            return;
        }

        const between = from.list
            .slice(
                Math.min(from.index, to.index),
                Math.max(from.index, to.index) + 1,
            )
            .map((node) => node.id)
            .filter((other) => other !== id);
        selectedIds.value = [
            ...new Set([
                ...selectedIds.value.filter((other) => other !== id),
                ...between,
                id,
            ]),
        ];
    }

    function removeSelected(): void {
        const nodes = selection.value;
        const parent = nodes[0]
            ? (find(tree.value, nodes[0].id)?.parent?.id ?? null)
            : null;
        nodes.forEach((node) => removeNode(tree.value, node.id));
        selectedId.value = parent;
    }

    function duplicateSelected(): void {
        selectedIds.value = duplicateAll(tree.value, selectedIds.value);
    }

    /** An accordion's items and the tabs stay where they belong. */
    const canWrap = computed(
        () =>
            asDeveloper &&
            selection.value.length > 0 &&
            selection.value.every(
                (node) => elementsByType[node.type]?.hidden !== true,
            ),
    );

    /** Puts the selected elements into a new container or block. */
    function wrapSelected(type: 'container' | 'block'): boolean {
        if (!canWrap.value) {
            return false;
        }

        const wrapper = create(elementsByType[type], ids(tree.value), {});

        if (!wrapNodes(tree.value, selectedIds.value, wrapper)) {
            return false;
        }

        selectedId.value = wrapper.id;

        return true;
    }

    /** Only a plain box: an accordion or a list means something to its children. */
    const canUnwrap = computed(
        () =>
            asDeveloper &&
            selection.value.length === 1 &&
            elementsByType[selection.value[0].type]?.group === 'layout' &&
            (selection.value[0].children?.length ?? 0) > 0,
    );

    /** The children stay, the box around them goes. */
    function unwrapSelected(): boolean {
        if (!canUnwrap.value) {
            return false;
        }

        selectedIds.value = unwrapNode(tree.value, selection.value[0].id);

        return true;
    }

    /** What moves with a dragged element: the whole selection when it is in it. */
    function moving(id: string): string[] {
        return selectedIds.value.includes(id)
            ? selection.value.map((node) => node.id)
            : [id];
    }

    /** Nothing goes into or next to itself. */
    function canDrop(id: string, targetId: string): boolean {
        return moving(id).every((moved) => {
            const found = find(tree.value, moved);

            return (
                found !== null &&
                moved !== targetId &&
                !contains(found.node, targetId)
            );
        });
    }

    function move(id: string, targetId: string, position: Position): boolean {
        const moved = moving(id);

        if (
            !canDrop(id, targetId) ||
            !moveNode(tree.value, moved[0], targetId, position, nestable)
        ) {
            return false;
        }

        // The others after it, in their order.
        for (let index = 1; index < moved.length; index++) {
            moveNode(
                tree.value,
                moved[index],
                moved[index - 1],
                'after',
                nestable,
            );
        }

        if (moved.length === 1) {
            selectedId.value = id;
        }

        return true;
    }

    /** One place up or down among its siblings: what dragging does, for the keyboard (WCAG 2.5.7). */
    function moveBy(id: string, by: -1 | 1): boolean {
        const other = siblingOf(tree.value, id, by);

        return (
            other !== null && move(id, other.id, by < 0 ? 'before' : 'after')
        );
    }

    function canMoveBy(id: string, by: -1 | 1): boolean {
        const other = siblingOf(tree.value, id, by);

        return other !== null && canDrop(id, other.id);
    }

    /**
     * Classes of another page or site: matched by name, missing ones are
     * created. Returns the ids here by the ids there.
     */
    function adoptClasses(copied: StyleClass[]): Map<string, string> {
        const known = new Map<string, string>();

        for (const item of copied) {
            const found = classes.value.find((own) => own.name === item.name);
            const own = found ?? { ...item, id: ulid() };

            if (!found) {
                classes.value.push(own);
            }

            known.set(item.id, own.id);
        }

        return known;
    }

    /** The style of another element in the place of the selected ones' own. */
    function applyStyle(copied: CopiedStyle): void {
        const known = adoptClasses(copied.classes);
        const wanted = copied.nodeClasses
            .map((id) => known.get(id))
            .filter((id) => id !== undefined);

        for (const node of selectedNodes.value) {
            node.style = toPlain(copied.style);
            delete node.css;
            delete node.classes;

            if (copied.css !== null) {
                node.css = copied.css;
            }

            if (wanted.length > 0) {
                node.classes = [...wanted];
            }
        }

        styleTarget.value = null;
        void loadMedia(mediaIds(selectedNodes.value));
    }

    /**
     * Copies of nodes from elsewhere (clipboard, section template) with ids
     * of their own: into the selected element when it can hold them,
     * otherwise after it, in their order. Returns the first.
     */
    function insertCopies(
        nodes: BuilderNode[],
        selectAll = false,
    ): string | null {
        const taken = ids(tree.value);
        const inside = nestable(selected.value?.type ?? '');
        const copies: string[] = [];

        for (const node of normalize(toPlain(nodes))) {
            const copy = renumber(node, taken);
            const target = inside
                ? selectedId.value
                : (copies.at(-1) ?? selectedId.value);
            const placed = target
                ? insert(
                      tree.value,
                      copy,
                      target,
                      inside ? 'inside' : 'after',
                      nestable,
                  )
                : false;

            if (!placed) {
                tree.value.push(copy);
            }

            copies.push(copy.id);
        }

        selectedIds.value = selectAll ? copies : copies.slice(0, 1);

        return copies[0] ?? null;
    }

    function insertTemplate(id: string): void {
        const template = templates.value.find((item) => item.id === id);

        if (!template) {
            return;
        }

        // A client adds whole sections: after the section the selection is in.
        if (!asDeveloper) {
            selectedId.value = topLevelOf(selectedId.value);
            const copies = normalize(toPlain(template.blocks)).map((node) =>
                renumber(node, ids(tree.value)),
            );
            const at = selectedId.value
                ? tree.value.findIndex((node) => node.id === selectedId.value) +
                  1
                : tree.value.length;
            tree.value.splice(at, 0, ...copies);
            selectedId.value = copies[0]?.id ?? null;
        } else {
            insertCopies(template.blocks);
        }

        void loadMedia(mediaIds(template.blocks));
    }

    /** The top-level section an element is in (itself when it is one). */
    function topLevelOf(id: string | null): string | null {
        if (!id) {
            return null;
        }

        return (
            tree.value.find(
                (node) => node.id === id || find([node], id) !== null,
            )?.id ?? null
        );
    }

    /** Locked for clients: the element or one around it. */
    function isLocked(id: string): boolean {
        let found = find(tree.value, id);

        while (found) {
            if (found.node.locked) {
                return true;
            }

            found = found.parent ? find(tree.value, found.parent.id) : null;
        }

        return false;
    }

    /** What a client may do to an element: move and delete top-level sections, nothing else. */
    function canRestructure(id: string): boolean {
        return (
            asDeveloper ||
            (tree.value.some((node) => node.id === id) && !isLocked(id))
        );
    }

    /** A global section element showing the given one, after the selection. */
    function insertGlobal(id: string): void {
        add('global-section');
        const node = selected.value;

        if (node?.type === 'global-section') {
            node.settings.section = id;
            void loadSection(id);
        }
    }

    /**
     * The selected element as a new global section (it is replaced by a
     * reference) or section template (it stays as it is).
     */
    async function saveSelectedAs(
        kind: 'global_section' | 'section_template',
        title: string,
    ): Promise<string | null> {
        const node = selected.value;

        if (!node) {
            return null;
        }

        const result = await requestJson<{
            id: string;
            title: string;
            blocks: BuilderNode[];
            sections: Record<string, BuilderNode[]>;
        }>('POST', urls.builderSections, { kind, title, node: toPlain(node) });

        if (!result.ok) {
            return result.message ?? t('builder.save_failed');
        }

        const saved = result.data;

        if (kind === 'section_template') {
            templates.value.push({
                id: saved.id,
                title: saved.title,
                blocks: saved.blocks,
                client: false,
            });

            return null;
        }

        Object.assign(sections, saved.sections, { [saved.id]: saved.blocks });
        globalSections.value.push({ id: saved.id, title: saved.title });
        const reference: BuilderNode = {
            id: node.id,
            type: 'global-section',
            settings: { section: saved.id },
            style: {},
        };
        const found = find(tree.value, node.id);
        const list = found?.parent?.children ?? tree.value;
        list.splice(list.indexOf(node), 1, reference);
        selectedId.value = reference.id;

        return null;
    }

    /** The global section becomes a copy of its own on this page. */
    function detach(id: string): void {
        const found = find(tree.value, id);
        const sectionId = found?.node.settings.section;
        const content =
            typeof sectionId === 'string' ? sections[sectionId] : undefined;

        if (!found || !content) {
            return;
        }

        const list = found.parent?.children ?? tree.value;
        const at = list.indexOf(found.node);
        list.splice(at, 1);
        const taken = ids(tree.value);
        const copies = normalize(toPlain(content)).map((node) =>
            renumber(node, taken),
        );
        list.splice(at, 0, ...copies);
        selectedId.value = copies[0]?.id ?? null;
    }

    /** Another entry of the type as the sample of the template. */
    async function loadSample(entryId: string): Promise<void> {
        if (!template) {
            return;
        }

        const result = await requestJson<{
            id: string | null;
            data: Record<string, DynamicValue>;
            sections: Record<string, BuilderNode[]>;
            media: Record<string, BuilderMedia>;
        }>(
            'GET',
            `${urls.builderSample(template.entryId)}?entry=${encodeURIComponent(entryId)}`,
        );

        if (result.ok) {
            template.sampleId = result.data.id;
            template.data = Array.isArray(result.data.data)
                ? {}
                : result.data.data;
            Object.assign(sections, result.data.sections);
            Object.assign(media, result.data.media);
            // The lists of related entries follow the sample.
            void refreshQueries();
        }
    }

    /** The lists' settings, to ask the server again when one changes. */
    const loopSettings = computed(() => {
        const found: BuilderNode[] = [];
        const visit = (nodes: BuilderNode[]): void => {
            for (const node of nodes) {
                // A gallery of a folder asks the server too, like a list.
                if (
                    elementsByType[node.type]?.loop ||
                    ((elementsByType[node.type]?.slides ||
                        elementsByType[node.type]?.feeds) &&
                        ['query', 'folder'].includes(
                            String(node.settings.source),
                        )) ||
                    (node.type === 'gallery' &&
                        node.settings.source === 'folder')
                ) {
                    found.push({ ...node, children: [] });
                }

                visit(node.children ?? []);
            }
        };
        visit(tree.value);

        return JSON.stringify(
            found.map((node) => {
                const { source, query, folder, order, limit } = node.settings;

                // Of slides and charts only what is asked, not how they look.
                return elementsByType[node.type]?.slides ||
                    elementsByType[node.type]?.feeds
                    ? [node.id, source, query, folder, order, limit]
                    : [node.id, node.settings];
            }),
        );
    });

    let queryTimer: ReturnType<typeof setTimeout> | undefined;

    watch(loopSettings, (now, before) => {
        if (!asDeveloper || now === before) {
            return;
        }

        clearTimeout(queryTimer);
        queryTimer = setTimeout(() => void refreshQueries(), 400);
    });

    /** The entries of the lists again, as the server finds them. */
    async function refreshQueries(): Promise<void> {
        const result = await requestJson<{
            queries: Record<string, QueryResult>;
            sets: Record<string, string[]>;
            media: Record<string, BuilderMedia>;
        }>('POST', urls.builderQueries, {
            blocks: toPlain(tree.value),
            template: template?.entryId ?? '',
            entry: template?.sampleId ?? sectionData.shownEntry ?? '',
            locale: sectionData.locale ?? '',
        });

        if (result.ok) {
            for (const key of Object.keys(queries)) {
                delete queries[key];
            }

            Object.assign(queries, result.data.queries);
            Object.assign(media, result.data.media);

            for (const key of Object.keys(sets)) {
                delete sets[key];
            }

            Object.assign(
                sets,
                Array.isArray(result.data.sets) ? {} : result.data.sets,
            );
        }
    }

    /** What a setting inside a list can show: the listed type's data. */
    function sourcesInside(id: string): DynamicSource[] | null {
        let found = find(tree.value, id);

        while (found?.parent) {
            const parent = found.parent;
            const rows = elementsByType[parent.type]?.rows;

            if (rows) {
                // Inside a repeater element: what one row can show, beside what is around it.
                const around =
                    sourcesInside(parent.id) ?? template?.sources ?? [];
                const bound = parent.settings[rows] as
                    | { dynamic?: string }
                    | undefined;

                return [
                    ...(around.find((source) => source.key === bound?.dynamic)
                        ?.rows ?? []),
                    ...around,
                ];
            }

            if (elementsByType[parent.type]?.loop) {
                const query = parent.settings.query as
                    | { source?: string }
                    | undefined;
                const source = query?.source ?? '';

                return source === 'current'
                    ? (typeSources[template?.type ?? ''] ?? [])
                    : (typeSources[source] ?? []);
            }

            found = find(tree.value, parent.id);
        }

        return null;
    }

    /** The data the slides of a content slides element can show, by its source. */
    function slideSources(node: BuilderNode): DynamicSource[] {
        const { source, query, rows } = node.settings as {
            source?: string;
            query?: { source?: string };
            rows?: { dynamic?: string };
        };

        if (source === 'query') {
            return (
                typeSources[
                    query?.source === 'current'
                        ? (template?.type ?? '')
                        : (query?.source ?? '')
                ] ?? []
            );
        }

        if (source === 'rows') {
            const around = sourcesInside(node.id) ?? template?.sources ?? [];

            return around.find((one) => one.key === rows?.dynamic)?.rows ?? [];
        }

        return [];
    }

    const parentOf = (id: string): BuilderNode | null =>
        find(tree.value, id)?.parent ?? null;

    /** Whether something on this page can fill in an element of a module (a product's price). */
    function knows(key = ''): boolean {
        return [template?.sources ?? [], ...Object.values(typeSources)].some(
            (sources) => sources.some((source) => source.key === key),
        );
    }

    /** The tree of a global section picked for an element. */
    async function loadSection(id: string): Promise<void> {
        if (sections[id]) {
            return;
        }

        const result = await requestJson<{
            sections: Record<string, BuilderNode[]>;
            media: Record<string, BuilderMedia>;
        }>('GET', `${urls.builderSections}?id=${encodeURIComponent(id)}`);

        if (result.ok) {
            Object.assign(sections, result.data.sections);
            Object.assign(media, result.data.media);
        }
    }

    function restore(snapshot: string | null): void {
        if (snapshot !== null) {
            tree.value = JSON.parse(snapshot) as BuilderNode[];

            selectedIds.value = selectedIds.value.filter((id) =>
                find(tree.value, id),
            );
        }
    }

    /** Address, sizes and alt text of newly picked files. */
    async function loadMedia(missing: string[]): Promise<void> {
        const wanted = missing.filter((id) => !media[id]);

        if (wanted.length === 0) {
            return;
        }

        const query = new URLSearchParams();
        wanted.forEach((id) => query.append('ids[]', id));
        const result = await requestJson<Record<string, BuilderMedia>>(
            'GET',
            `${urls.builderMedia}?${query.toString()}`,
        );

        if (result.ok) {
            Object.assign(media, result.data);
        }
    }

    // Another element has other classes.
    watch(selectedId, () => (styleTarget.value = null));

    return {
        tree,
        media,
        asDeveloper,
        isLocked,
        canRestructure,
        topLevelOf,
        sections,
        frames,
        globalSections,
        templates,
        template,
        loadSample,
        queries,
        menus,
        menuMarkup,
        embeds,
        embedMarkup,
        prefix: sectionData.prefix ?? '',
        /** The language of the page, not of the admin around it. */
        locale: sectionData.locale ?? '',
        languageMarkup: sectionData.languages ?? '',
        entryType: sectionData.entryType ?? '',
        breadcrumbMarkup: sectionData.breadcrumbs ?? '',
        page: sectionData.page,
        sets,
        mediaFolders: sectionData.mediaFolders ?? [],
        socialMarkup: sectionData.social ?? '',
        share: sectionData.share ?? { url: '', title: '' },
        queryTypes,
        sourcesInside,
        slideSources,
        parentOf,
        knows,
        insertCopies,
        insertTemplate,
        insertGlobal,
        saveSelectedAs,
        detach,
        loadSection,
        design,
        designMedia,
        classes,
        classNames,
        styleTarget,
        addClass,
        removeClass,
        changedClasses,
        markClassesSaved,
        selectedId,
        selectedIds,
        selectedNodes,
        selection,
        toggleSelected,
        selectTo,
        removeSelected,
        duplicateSelected,
        canWrap,
        wrapSelected,
        canUnwrap,
        unwrapSelected,
        canDrop,
        adoptClasses,
        applyStyle,
        hoveredId,
        selected,
        breakpoint,
        state,
        variantKey,
        canUndo,
        canRedo,
        add,
        remove,
        duplicate,
        move,
        moveBy,
        canMoveBy,
        loadMedia,
        nestable,
        undo: () => restore(history.undo()),
        redo: () => restore(history.redo()),
        replaceTree: (value: unknown) => (tree.value = normalize(value)),
    };
}

export type Builder = ReturnType<typeof createBuilder>;

const key: InjectionKey<Builder> = Symbol('builder');

export function provideBuilder(builder: Builder): void {
    provide(key, builder);
}

/** For components that also work outside the builder (the Design page). */
export function useOptionalBuilder(): Builder | null {
    return inject(key, null);
}

export function useBuilder(): Builder {
    const builder = inject(key);

    if (!builder) {
        throw new Error('The builder is not provided.');
    }

    return builder;
}
