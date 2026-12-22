import { computed, inject, provide, reactive, ref, watch } from 'vue';
import type { InjectionKey } from 'vue';
import { elementsByType } from '@/builder/definitions';
import { CLASS_NAME } from '@/builder/design';
import type { Design, StyleClass } from '@/builder/design';
import { History } from '@/builder/history';
import {
    create,
    duplicate as duplicateNode,
    find,
    ids,
    insert,
    mediaIds,
    move as moveNode,
    normalize,
    remove as removeNode,
    renumber,
    toPlain,
} from '@/builder/tree';
import type { Position } from '@/builder/tree';
import type {
    BuilderMedia,
    BuilderNode,
    DynamicSource,
    DynamicValue,
    QueryResult,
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

export type SectionData = {
    /** Trees of the global sections the page shows, by entry id. */
    sections: Record<string, BuilderNode[]>;
    frames: { header?: Frame; footer?: Frame };
    globalSections: SavedSection[];
    templates: SectionTemplate[];
    template?: TemplateData | null;
    /** The results of the lists, by element id (QueryRunner on the server). */
    queries?: Record<string, QueryResult>;
    /** The types a list element can list. */
    queryTypes?: { key: string; label: string }[];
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
    const selectedId = ref<string | null>(null);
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

    /** Puts a class on the selected element, making it when it does not exist yet. */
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

        if (!(node.classes ?? []).includes(found.id)) {
            node.classes = [...(node.classes ?? []), found.id];
        }

        styleTarget.value = found.id;

        return true;
    }

    function removeClass(id: string): void {
        const node = selected.value;

        if (node) {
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
        const target = targetId ? find(tree.value, targetId) : null;
        const where =
            position ??
            (target && nestable(target.node.type) ? 'inside' : 'after');

        if (
            !insert(tree.value, node, target ? targetId : null, where, nestable)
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

    function move(id: string, targetId: string, position: Position): boolean {
        return moveNode(tree.value, id, targetId, position, nestable);
    }

    /**
     * Copies of nodes from elsewhere (clipboard, section template) with ids
     * of their own: into the selected element when it can hold them,
     * otherwise after it. Returns the first.
     */
    function insertCopies(nodes: BuilderNode[]): string | null {
        const taken = ids(tree.value);
        let first: string | null = null;

        for (const node of normalize(toPlain(nodes))) {
            const copy = renumber(node, taken);
            const target = selectedId.value;
            const placed = target
                ? insert(
                      tree.value,
                      copy,
                      target,
                      nestable(selected.value?.type ?? '') ? 'inside' : 'after',
                      nestable,
                  )
                : false;

            if (!placed) {
                tree.value.push(copy);
            }

            first ??= copy.id;
        }

        selectedId.value = first;

        return first;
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
        }
    }

    /** The lists' settings, to ask the server again when one changes. */
    const loopSettings = computed(() => {
        const found: BuilderNode[] = [];
        const visit = (nodes: BuilderNode[]): void => {
            for (const node of nodes) {
                if (elementsByType[node.type]?.loop) {
                    found.push({ ...node, children: [] });
                }

                visit(node.children ?? []);
            }
        };
        visit(tree.value);

        return JSON.stringify(found.map((node) => [node.id, node.settings]));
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
            media: Record<string, BuilderMedia>;
        }>('POST', urls.builderQueries, {
            blocks: toPlain(tree.value),
            template: template?.entryId ?? '',
            locale: sectionData.locale ?? '',
        });

        if (result.ok) {
            for (const key of Object.keys(queries)) {
                delete queries[key];
            }

            Object.assign(queries, result.data.queries);
            Object.assign(media, result.data.media);
        }
    }

    /** What a setting inside a list can show: the listed type's data. */
    function sourcesInside(id: string): DynamicSource[] | null {
        let found = find(tree.value, id);

        while (found?.parent) {
            const parent = found.parent;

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

            if (selectedId.value && !find(tree.value, selectedId.value)) {
                selectedId.value = null;
            }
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
        socialMarkup: sectionData.social ?? '',
        share: sectionData.share ?? { url: '', title: '' },
        queryTypes,
        sourcesInside,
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
