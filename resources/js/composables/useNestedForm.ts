import { router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

export type FormErrors = Record<string, string | undefined>;

/** Inertia's props are shared, so a form changes its own copy of them. */
export function copyOf<T>(value: T): T {
    return JSON.parse(JSON.stringify(value)) as T;
}

/**
 * A form with fields in fields in fields, which the types of Inertia's useForm
 * cannot describe. Errors come by path, such as "fields.rows.0.name".
 */
export function useNestedForm<T extends object>(initial: T) {
    const data = reactive(copyOf(initial)) as T;
    const saved = ref(JSON.stringify(data));
    const isDirty = computed(() => JSON.stringify(data) !== saved.value);
    const isSaving = ref(false);
    const errors = ref<FormErrors>({});

    /** Starts over with these values. */
    function reset(values: T): void {
        Object.assign(data, copyOf(values));
        saved.value = JSON.stringify(data);
        errors.value = {};
    }

    function submit(
        method: 'post' | 'put',
        url: string,
        options: {
            changes?: Partial<T>;
            onSuccess: () => void;
            onError?: (messages: FormErrors) => void;
        },
    ): void {
        if (isSaving.value) {
            return;
        }

        isSaving.value = true;
        router[method](
            url,
            copyOf({ ...data, ...options.changes }) as object as Record<
                string,
                string
            >,
            {
                preserveScroll: true,
                onFinish: () => {
                    isSaving.value = false;
                },
                onSuccess: options.onSuccess,
                onError: (messages) => {
                    errors.value = messages;
                    options.onError?.(messages);
                },
            },
        );
    }

    return { data, isDirty, isSaving, errors, reset, submit };
}
