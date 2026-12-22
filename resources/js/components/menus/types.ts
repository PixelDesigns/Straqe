/** One item of the menu editor (MenuController::tree). */
export type MenuNode = {
    uid: string;
    kind: 'entry' | 'archive' | 'term' | 'url' | 'label';
    entry_id: string | null;
    term_id: string | null;
    type_key: string | null;
    url: string | null;
    label: string | null;
    new_tab: boolean;
    css_class: string | null;
    /** What the label falls back to (the entry's title …), for the editor only. */
    target: string | null;
    missing: boolean;
    children: MenuNode[];
};

export type DropPosition = 'before' | 'after' | 'inside';
