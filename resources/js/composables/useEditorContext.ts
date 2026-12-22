import { inject, provide, reactive } from 'vue';
import type { InjectionKey } from 'vue';
import type { EntryOption, TaxonomyOptions } from '@/types/content';
import type { MediaSummary } from '@/types/media';

type EditorContext = {
    /** Titles of the entries that fields point to, by id. */
    linked: Record<string, EntryOption>;
    /** What media fields show about their files, by id. */
    media: Record<string, MediaSummary>;
    taxonomies: TaxonomyOptions[];
};

const key: InjectionKey<EditorContext> = Symbol('editor');

/** Shared with the fields, however deep they are in groups and repeaters. */
export function provideEditorContext(context: EditorContext): EditorContext {
    const shared = reactive(context);
    provide(key, shared);

    return shared;
}

export function useEditorContext(): EditorContext {
    return inject(key, () => ({ linked: {}, media: {}, taxonomies: [] }), true);
}
