<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

type TemplateData = {
    type: string;
    id: string;
    /** "": the template of the type. */
    value: string;
    automatic: string | null;
    options: { value: string; label: string; draft: boolean }[];
};

/** Which layout the entry has; the editor saves it before the texts, through save(). */
const props = defineProps<{ data: TemplateData }>();

const chosen = ref(props.data.value);
const saved = ref(props.data.value);
const error = ref('');
const isDirty = computed(() => chosen.value !== saved.value);

// Restored from a revision, or taken over from somebody who saved meanwhile.
watch(
    () => props.data.value,
    (value) => {
        if (!isDirty.value) {
            chosen.value = value;
        }

        saved.value = value;
    },
);

const options = computed(() => [
    {
        value: '',
        label: props.data.automatic
            ? t('builder.entry_template.automatic', {
                  name: props.data.automatic,
              })
            : t('builder.entry_template.automatic_none'),
    },
    ...props.data.options.map((item) => ({
        value: item.value,
        label: item.draft
            ? `${item.label} (${t('builder.entry_template.draft')})`
            : item.label,
    })),
]);
const isDraft = computed(
    () =>
        props.data.options.find((item) => item.value === chosen.value)?.draft ??
        false,
);

async function save(): Promise<boolean> {
    if (!isDirty.value) {
        return true;
    }

    error.value = '';
    const wanted = chosen.value;
    const result = await requestJson<{ template: string }>(
        'PUT',
        urls.entryTemplate(props.data.type, props.data.id),
        { template: wanted },
    );

    if (result.ok) {
        saved.value = wanted;

        return true;
    }

    error.value =
        result.errors.template?.[0] ??
        result.message ??
        t('builder.entry_template.failed');
    toast.error(error.value);

    return false;
}

defineExpose({ isDirty, save });
</script>

<template>
    <section class="rounded-lg border p-4">
        <FormField
            :label="t('builder.entry_template.title')"
            :help="
                t(
                    isDraft
                        ? 'builder.entry_template.draft_help'
                        : 'builder.entry_template.help',
                )
            "
            :error="error || undefined"
            v-slot="{ field }"
        >
            <NativeSelect v-bind="field" v-model="chosen" :options="options" />
        </FormField>
    </section>
</template>
