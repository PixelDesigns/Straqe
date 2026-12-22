import { ref } from 'vue';

export type ConfirmOptions = {
    title: string;
    text: string;
    button: string;
    destructive?: boolean;
};

const options = ref<ConfirmOptions | null>(null);
let resolvePending: ((confirmed: boolean) => void) | null = null;

/** Opens the confirmation dialog of the layout and waits for the answer. */
export function confirm(question: ConfirmOptions): Promise<boolean> {
    resolvePending?.(false);
    options.value = question;

    return new Promise((resolve) => {
        resolvePending = resolve;
    });
}

export function useConfirmDialog() {
    function answer(confirmed: boolean): void {
        options.value = null;
        resolvePending?.(confirmed);
        resolvePending = null;
    }

    return { options, answer };
}
