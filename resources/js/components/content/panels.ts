import { defineAsyncComponent, type Component } from 'vue';

/** What the editor needs from a panel of a module. */
export type EditorPanel = {
    isDirty: boolean;
    /** Shows its own errors; false stops the saving of the entry. */
    save: () => Promise<boolean>;
};

/** The editor panels of the modules, by the key in EntryExtensions::addEditorPanel(). */
export const editorPanels: Record<string, Component> = {
    product: defineAsyncComponent(
        () => import('@/components/shop/ProductPanel.vue'),
    ),
    event: defineAsyncComponent(
        () => import('@/components/events/ProgramPanel.vue'),
    ),
    template: defineAsyncComponent(
        () => import('@/components/builder/TemplatePanel.vue'),
    ),
};

/** Small ones go to the side, next to the status. */
export const sidePanels = ['template', 'event'];
