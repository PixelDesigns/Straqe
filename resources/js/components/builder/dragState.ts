import { ref } from 'vue';

/** The element being dragged in the structure tree, for the drop targets. */
export const dragging = ref<string | null>(null);
