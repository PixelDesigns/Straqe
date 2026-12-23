/** One field of a form (FormDefinition::fields on the server). */
export type FormFieldDefinition = {
    key: string;
    type: string;
    label: string;
    required: boolean;
    width: 'full' | 'half' | 'third';
    placeholder?: string;
    /** What it holds of the sender, for the browser to fill in (an HTML autocomplete token). */
    autocomplete?: string;
    help?: string;
    default?: string;
    options?: string[];
    text?: string;
    link?: { url: string; text: string };
    min?: number;
    max?: number;
    /** For "file": the extensions it takes and its largest size. */
    accept?: string[];
    max_mb?: number;
    /** For "name": family and given name in two boxes. */
    split?: boolean;
    /** What a choice or a ticked box counts in a calculation (M13.4). */
    values?: Record<string, number>;
    value?: number;
    /** For "calculation": "{terulet} * 12000", and how the result is written. */
    formula?: string;
    decimals?: number;
    prefix?: string;
    suffix?: string;
    /** When the field shows (M13.4). */
    conditions?: FieldConditions;
};

export type ConditionOperator =
    | 'is'
    | 'not'
    | 'contains'
    | 'filled'
    | 'empty'
    | 'gt'
    | 'lt';

export type FieldConditions = {
    match: 'all' | 'any';
    rules: { field: string; op: ConditionOperator; value: string }[];
};

/** For the editor only: a stable id while the fields move around. */
export type EditedField = FormFieldDefinition & { uid: string };

export const CHOICE_TYPES = ['select', 'radio', 'checkboxes'];

/** "Telefonszám (mobil)" → "telefonszam_mobil": the key a new field gets. */
export function keyFrom(label: string, taken: string[]): string {
    const base =
        label
            .normalize('NFD')
            .replace(/[̀-ͯ]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '_')
            .replace(/^_+|_+$/g, '')
            .replace(/^[^a-z]+/, '')
            .slice(0, 36) || 'mezo';
    let key = base;
    let counter = 2;

    while (taken.includes(key)) {
        key = `${base}_${counter++}`;
    }

    return key;
}
