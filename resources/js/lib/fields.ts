import type { FieldDefinition, FieldValue, FieldValues } from '@/types/content';

/** Starting values of a new repeater row. */
export function emptyValues(fields: FieldDefinition[]): FieldValues {
    return Object.fromEntries(
        fields.map((field): [string, FieldValue] => {
            switch (field.type) {
                case 'group':
                    return [field.key, emptyValues(field.fields)];
                case 'repeater':
                case 'relation':
                case 'terms':
                case 'media':
                    return [field.key, []];
                case 'select':
                    return [field.key, field.options.multiple ? [] : null];
                case 'toggle':
                    return [field.key, false];
                default:
                    return [field.key, null];
            }
        }),
    );
}
