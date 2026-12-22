export type MediaKind = 'image' | 'video' | 'audio' | 'document' | 'font';

export type MediaStatus = 'pending' | 'ready' | 'limited' | 'failed';

/** App\Media\Library\MediaPresenter::summary() */
export type MediaSummary = {
    id: string;
    name: string;
    kind: MediaKind;
    extension: string;
    url: string;
    thumb: string | null;
    width: number | null;
    height: number | null;
    alt: string;
    status: MediaStatus;
    /** In a protected folder (M11.4). */
    protected: boolean;
    size?: number;
    created_at?: string;
};

export type MediaUsage = {
    id: string;
    title: string;
    type: string;
    type_label: string;
    status: string;
    fields: string[];
    url: string;
};

export type MediaDetails = MediaSummary & {
    original_name: string;
    mime: string;
    size: number;
    folder_id: string | null;
    title: string;
    caption: string;
    focal: [number, number] | null;
    note: 'too_large' | 'unreadable' | null;
    variants: Record<
        string,
        { width: number; height: number; files: Record<string, string> }
    >;
    uploaded_by: string | null;
    created_at: string;
    usages: MediaUsage[];
};

export type MediaFolder = {
    id: string;
    name: string;
    parent_id: string | null;
    depth: number;
    count: number;
    /** Set on this folder; locked: its files are protected (by it or a folder above). */
    protected: boolean;
    locked: boolean;
};

export type MediaPage = {
    items: MediaSummary[];
    page: number;
    last_page: number;
    total: number;
};

export type UploadOptions = {
    allowed: string[];
    max_bytes: number;
    chunk_bytes: number;
    can: { upload: boolean; edit: boolean; delete: boolean };
};

/** "folder": null for all, "root" for files outside folders. */
export type MediaFilters = {
    folder: string | null;
    kind: MediaKind | null;
    q: string;
};
