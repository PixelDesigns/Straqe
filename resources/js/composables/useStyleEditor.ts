import { inject, provide } from 'vue';
import type { InjectionKey } from 'vue';
import type { StyleProperty } from '@/builder/types';
import type { VariableChoices } from '@/builder/variables';

/** What the fields of the style panel share: reading and writing one map. */
export type StyleEditor = {
    property: (name: string) => StyleProperty | undefined;
    /** The value set for the current breakpoint and state, or "". */
    current: (name: string) => string;
    /** What applies otherwise (a wider breakpoint, no state), or null. */
    inherited: (name: string) => string | null;
    set: (name: string, value: string) => void;
    /** The variables of the design that fit a property, for the picker. */
    variables: (property: StyleProperty) => VariableChoices;
    /** The background video, where the element can have one (an id of the media library, or null). */
    video?: { current: () => string | null; set: (id: string | null) => void };
    /** The fonts of the design to choose from: the value written and the name shown. */
    fonts: () => { value: string; label: string }[];
};

const key: InjectionKey<StyleEditor> = Symbol('style-editor');

export function provideStyleEditor(editor: StyleEditor): void {
    provide(key, editor);
}

export function useStyleEditor(): StyleEditor {
    const editor = inject(key);

    if (!editor) {
        throw new Error('The style editor is not provided.');
    }

    return editor;
}
