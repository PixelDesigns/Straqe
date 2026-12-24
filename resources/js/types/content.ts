export type EntryStatus =
    | 'draft'
    | 'scheduled'
    | 'published'
    | 'private'
    | 'trash';

export type FieldDefinition = {
    key: string;
    type: string;
    label: string;
    help: string | null;
    required: boolean;
    width: 'full' | 'half' | 'third';
    options: {
        multiple?: boolean;
        min?: number;
        max?: number;
        step?: number;
        min_items?: number;
        max_items?: number;
        options?: Record<string, string>;
        to?: string[];
        taxonomy?: string;
        accept?: ('image' | 'video' | 'audio' | 'document')[];
    };
    fields: FieldDefinition[];
};

/** What a value looks like depends on the field type. */
export type FieldValue =
    | string
    | number
    | boolean
    | null
    | FieldValue[]
    | { [key: string]: FieldValue };

/** Values by field key. */
export type FieldValues = Record<string, FieldValue>;

export type LinkValue = {
    url: string | null;
    label: string | null;
    target: '_self' | '_blank';
};

export type TermOption = { id: string; name: string; depth: number };

export type TaxonomyOptions = {
    key: string;
    singular: string;
    plural: string;
    hierarchical: boolean;
    in_sidebar: boolean;
    can_create: boolean;
    terms: TermOption[];
};

export type EntryOption = {
    id: string;
    title: string;
    type: string;
    url?: string;
    /** Its public address, for a link to it. */
    public?: string | null;
};

export type EntryValues = {
    title: string;
    slug: string;
    parent_id: string | null;
    fields: FieldValues;
    terms: Record<string, string[]>;
    /** The SEO panel (D-071). */
    seo: {
        title: string;
        description: string;
        image: string;
        noindex: boolean;
        canonical: string;
    };
};
