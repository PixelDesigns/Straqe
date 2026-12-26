/** One element of the tree, as stored in the "blocks" of an entry. */
export type BuilderNode = {
    id: string;
    type: string;
    tag?: string;
    label?: string;
    /** Locked for clients: they cannot change it or anything in it (ClientTree). */
    locked?: boolean;
    settings: Record<string, unknown>;
    /** "base", ":hover", "@tablet", "@tablet:hover" … → property → value */
    style: Record<string, Record<string, string>>;
    /** Ids of global classes, in order. */
    classes?: string[];
    cssId?: string;
    attributes?: { name: string; value: string }[];
    /** Its name, role and the like for assistive technology (builder/accessibility.ts). */
    a11y?: {
        label?: string;
        labelledby?: string;
        describedby?: string;
        role?: string;
        hidden?: boolean;
    };
    css?: string;
    /** Display conditions (M12.3), builder/conditions.ts. */
    conditions?: unknown[];
    /** How it comes in on scrolling (M12.4), builder/animation.ts. */
    animation?: unknown;
    children?: BuilderNode[];
};

export type BuilderMedia = {
    url: string;
    alt: string;
    width: number | null;
    height: number | null;
    srcset: string;
};

/** What the elements know of the page they are drawn on; the same as App\Builder\Rendering\ShownPage. */
export type ShownPage = {
    /** The entry and its translations. */
    ids: string[];
    /** The pages above it the same way, the nearest first. */
    above: string[][];
    type: string;
    /** Of the content, 0 where there is nothing to read. */
    words: number;
    /** The name of the site. */
    site: string;
};

export type RenderContext = {
    media: Record<string, BuilderMedia>;
    /** Marks every element with data-bid for the canvas. */
    editor?: boolean;
    /** Names of the global classes by id. */
    classes?: Record<string, string>;
    /** Trees of the global sections by entry id, the entry's own under "@content". */
    sections?: Record<string, BuilderNode[]>;
    /** What a template shows of the entry (DynamicData on the server). */
    data?: Record<string, DynamicValue>;
    /** The results of the list elements by element id (QueryRunner on the server). */
    queries?: Record<string, QueryResult>;
    /** The lists of the menus by menu id, drawn by the server (MenuMarkup). */
    menus?: Record<string, string>;
    /** What the modules draw, by "kind:id" (EmbedMarkup on the server). */
    embeds?: Record<string, string>;
    /** The language prefix of the public addresses ("/en"), '' for the default language. */
    prefix?: string;
    /** The language switcher's list, drawn by the server (LanguageMarkup). */
    languages?: string;
    /** The social icons' list, drawn by the server (SocialMarkup). */
    social?: string;
    /** The items of the breadcrumbs element after the home page (BreadcrumbMarkup). */
    breadcrumbs?: string;
    /** The pictures of the galleries that show a folder, by gallerySetKey() (BuilderMedia::sets on the server). */
    sets?: Record<string, string[]>;
    /** Set while the slides of a content slides element are drawn: what they share. */
    slide?: { level: string; layout: string };
    page?: Partial<ShownPage>;
    /** The page shared by the share element, both URL-encoded. */
    share?: { url: string; title: string };
    /** The language drawn, for the language conditions. */
    locale?: string;
    /** The site time "YYYY-MM-DDTHH:MM", for the date conditions. */
    now?: string;
};

/** What the server found for one list element. */
export type QueryResult = {
    items: Record<string, DynamicValue>[];
    empty: boolean;
    links: { label: string; url: string; current: boolean }[];
    label: string;
    /** The name of the "load more" button that stands for the page numbers, '' for none. */
    more?: string;
};

/** The settings of a list element: what to list, in which order, how many. */
export type QuerySettings = {
    /** A content type, or "current": the entries of the archive or search page. */
    source: string;
    order:
        | 'newest'
        | 'oldest'
        | 'title'
        | 'title_desc'
        | 'field'
        | 'field_desc'
        | 'picked';
    limit: number;
    paginate: boolean;
    terms?: string[];
    /** A "load more" button instead of the page numbers. */
    more?: boolean;
    /** Without the entry the page shows. */
    exclude_current?: boolean;
    /** Only those that share a term with the entry the page shows. */
    related?: boolean;
    /** Hand-picked entries. */
    pick?: string[];
    /** By indexed fields; the value of a date may be "today". */
    filters?: QueryFilter[];
    /** The indexed field of the "field" orders. */
    order_field?: string;
};

export type QueryFilter = {
    field: string;
    op: 'is' | 'not' | 'gt' | 'gte' | 'lt' | 'lte';
    value: string;
};

export type DynamicKind =
    | 'text'
    | 'html'
    | 'media'
    | 'gallery'
    | 'url'
    | 'module'
    /** The rows of a repeater field as JSON: a list of maps like an entry's values, with "row.*" keys. */
    | 'rows';
export type DynamicValue = { kind: DynamicKind; value: string };
/** One thing of an entry a template can show, for the picker. */
export type DynamicSource = {
    key: string;
    label: string;
    kind: DynamicKind;
    /** Of a repeater field: what one of its rows can show. */
    rows?: DynamicSource[];
};

export type SettingDefinition = {
    key: string;
    type:
        | 'text'
        | 'textarea'
        | 'richtext'
        | 'code'
        | 'list'
        | 'select'
        | 'toggle'
        | 'icon'
        | 'media'
        | 'gallery'
        | 'link'
        | 'entry'
        | 'query'
        | 'menu'
        | 'embed'
        | 'module'
        | 'rows'
        | 'number'
        | 'color'
        | 'folder'
        | 'slot'
        /** The logos of certain pages (LogoRules). */
        | 'logos'
        /** The rows of a chart (ChartPoints). */
        | 'points';
    options?: string[];
    /** For "select": the panel shows the choices as small drawings (builder/mockups.ts), not as a list. */
    visual?: boolean;
    /** For "number": the bounds of the whole number. */
    min?: number;
    max?: number;
    /** For "embed": what kind a module draws (a "form"); for "module": the key of its data. */
    source?: string;
    /** For "entry": the content types it may point to. */
    to?: string[];
    accept?: ('image' | 'video' | 'audio' | 'document')[];
    /** Name in the panel; the built-in ones come from the language file. */
    label?: string;
    /** "background": set in the background group of the style panel, not among the contents. */
    panel?: 'background';
    /** false: not for clients even if it holds content (image sizes). */
    client?: boolean;
    /**
     * Shown in the panel only while another setting is on (its key), has one
     * of these values, or (without "is") holds anything; "parent": a setting
     * of the element around it (a slide's by the layout of all of them).
     */
    when?: string | { key: string; is?: string[]; parent?: boolean };
    /** For "slot": the part of a slide the data named here fills in (SlideData). */
    fills?: string;
    /** Kept for content made earlier: the panel shows it only while it holds a value. */
    legacy?: boolean;
    default?: unknown;
};

/** A child made with a new element (ElementDefinition.starter). */
export type StarterNode = {
    type: string;
    settings?: Record<string, unknown>;
    children?: StarterNode[];
};

export type ElementDefinition = {
    type: string;
    group: string;
    icon: string;
    nestable: boolean;
    tags: string[];
    defaultTag: string;
    settings: SettingDefinition[];
    developerOnly?: boolean;
    /** Key of the setting whose entry gives the children (global section). */
    embeds?: string;
    /** One of the site's own elements, with its own name. */
    site?: boolean;
    /** Only inside its parent (an accordion's item, a tab): not in the element list. */
    hidden?: boolean;
    /** Offered only while editing an entry of these types (the language switcher: header, footer). */
    only?: string[];
    /** The type of its items (a list's rows, an accordion's panels): the panel offers to add one. */
    item?: string;
    /** Which groups its style panel offers and in what order: a key of styleProfiles (builder/styleLayout.ts). */
    styles?: string;
    /** What it can tell assistive technology beside its content: label, labelledby, describedby, role, hidden. */
    a11y?: string[];
    /** What a new one starts with (an accordion's first items). */
    starter?: StarterNode[];
    /** Settings a new one starts with: sample content, a text also by language. It can be cleared, unlike a default. */
    initial?: Record<string, unknown>;
    /** Repeats its children for every entry of its query (the list element). */
    loop?: boolean;
    /** Key of the setting bound to a repeater field: the children repeat for its rows. */
    rows?: string;
    /** Its children are slides, typed by hand or made from data (the content slides element). */
    slides?: boolean;
    /** What it shows may come from the entries of its query, without children (a chart). */
    feeds?: boolean;
    label?: string | null;
    template: string;
    css: string;
};

export type StyleProperty = {
    name: string;
    group: string;
    kind:
        | 'keyword'
        | 'length'
        | 'number'
        | 'color'
        | 'text'
        | 'image'
        | 'gradient';
    values?: string[];
};
