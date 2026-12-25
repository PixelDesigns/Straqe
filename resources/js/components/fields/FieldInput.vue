<script setup lang="ts">
import { defineAsyncComponent, computed, useId } from 'vue';
import type { Component } from 'vue';
import ColorField from '@/components/fields/ColorField.vue';
import GroupField from '@/components/fields/GroupField.vue';
import LinkField from '@/components/fields/LinkField.vue';
import MediaField from '@/components/fields/MediaField.vue';
import RelationField from '@/components/fields/RelationField.vue';
import RepeaterField from '@/components/fields/RepeaterField.vue';
import SelectField from '@/components/fields/SelectField.vue';
import SimpleField from '@/components/fields/SimpleField.vue';
import TermsField from '@/components/fields/TermsField.vue';
import TextareaField from '@/components/fields/TextareaField.vue';
import ToggleField from '@/components/fields/ToggleField.vue';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import type { FieldDefinition, FieldValue } from '@/types/content';

// The editor is a big library: only where there is a rich text.
const RichtextField = defineAsyncComponent(
    () => import('@/components/fields/RichtextField.vue'),
);

const props = defineProps<{
    field: FieldDefinition;
    path: string;
    errors: Record<string, string | undefined>;
}>();

const value = defineModel<FieldValue>();

/** The other half of App\Content\Fields\FieldTypes. */
const components: Record<string, Component> = {
    text: SimpleField,
    email: SimpleField,
    url: SimpleField,
    number: SimpleField,
    date: SimpleField,
    time: SimpleField,
    datetime: SimpleField,
    textarea: TextareaField,
    richtext: RichtextField,
    toggle: ToggleField,
    select: SelectField,
    content_types: SelectField,
    link: LinkField,
    color: ColorField,
    media: MediaField,
    relation: RelationField,
    terms: TermsField,
    group: GroupField,
    repeater: RepeaterField,
};

const id = useId();
/** These hold several inputs, so a label for a single one would be wrong. */
const isCompound = computed(() =>
    [
        'link',
        'media',
        'relation',
        'terms',
        'group',
        'repeater',
        'content_types',
    ].includes(props.field.type),
);
const error = computed(() => {
    const own = props.errors[props.path];

    if (own || ['group', 'repeater'].includes(props.field.type)) {
        return own;
    }

    // "fields.link.url" and "fields.tags.0" belong to this input as well.
    const nested = Object.keys(props.errors).find((key) =>
        key.startsWith(`${props.path}.`),
    );

    return nested ? props.errors[nested] : undefined;
});
const describedBy = computed(
    () =>
        [props.field.help && `${id}-help`, error.value && `${id}-error`]
            .filter(Boolean)
            .join(' ') || undefined,
);
</script>

<template>
    <div
        class="grid content-start gap-2"
        :role="isCompound ? 'group' : undefined"
        :aria-labelledby="isCompound ? `${id}-label` : undefined"
        :data-invalid="error ? '' : undefined"
    >
        <component
            :is="isCompound ? 'div' : Label"
            :id="`${id}-label`"
            :for="isCompound ? undefined : id"
            class="text-sm leading-none font-medium"
        >
            {{ field.label }}
            <span v-if="field.required" aria-hidden="true">*</span>
        </component>
        <component
            :is="components[field.type]"
            :id="id"
            :aria-required="field.required || undefined"
            v-model="value"
            :field="field"
            :path="path"
            :errors="errors"
            :aria-describedby="describedBy"
            :aria-invalid="error ? true : undefined"
            :aria-labelledby="`${id}-label`"
        />
        <p
            v-if="field.help"
            :id="`${id}-help`"
            class="text-sm text-muted-foreground"
        >
            {{ field.help }}
        </p>
        <InputError v-if="error" :id="`${id}-error`" :message="error" />
    </div>
</template>
