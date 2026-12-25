import type { Design, VariableGroup } from './design';
import { isValidStyleValue } from './styleValue';
import type { StyleProperty } from './types';

/** One variable of the design as the picker shows it. */
export type VariableChoice = {
    /** What is written into the field: var(--space-m). */
    value: string;
    /** Its name without the dashes, as the Design page lists it. */
    name: string;
    label: string;
    /** What it stands for now. */
    shown: string;
};
export type VariableChoices = {
    group: VariableGroup | 'color';
    items: VariableChoice[];
}[];

const GAPS = ['gap', 'row-gap', 'column-gap'];
const KINDS: StyleProperty['kind'][] = ['length', 'number', 'text', 'color'];

/** The group that belongs to a property: it stands first in the list. */
function groupOf(property: StyleProperty): VariableGroup {
    return property.name === 'font-size'
        ? 'size'
        : property.group === 'spacing' || GAPS.includes(property.name)
          ? 'spacing'
          : 'other';
}

/**
 * The variables a property can take, the fitting group first. A variable
 * whose value would not be right there (a color as a margin) is left out.
 */
export function variableChoices(
    design: Design | undefined,
    property: StyleProperty,
): VariableChoices {
    if (!design || !KINDS.includes(property.kind)) {
        return [];
    }

    const fits = (value: string): boolean =>
        isValidStyleValue(property, value.trim());
    const first = groupOf(property);
    const groups: VariableGroup[] = [
        first,
        ...(['spacing', 'size', 'other'] as const).filter(
            (group) => group !== first,
        ),
    ];
    const list: VariableChoices = groups.map((group) => ({
        group,
        items: design.variables
            .filter(
                (item) =>
                    item.key &&
                    (item.group ?? 'other') === group &&
                    fits(item.value),
            )
            .map((item) => ({
                value: `var(--${item.key})`,
                name: item.key,
                label: item.label,
                shown: item.value,
            })),
    }));

    if (property.kind === 'color') {
        list.unshift({
            group: 'color',
            items: design.colors
                .filter((item) => item.key)
                .map((item) => ({
                    value: `var(--color-${item.key})`,
                    name: `color-${item.key}`,
                    label: item.label,
                    shown: item.value,
                })),
        });
    }

    return list.filter((group) => group.items.length > 0);
}

/** The name behind a value that is one variable and nothing else, or null. */
export function variableName(value: string): string | null {
    return /^var\(--([a-z][a-z0-9-]*)\)$/.exec(value.trim())?.[1] ?? null;
}

/** Every word typed must be in the name, the label or the value. */
export function searchVariables(
    choices: VariableChoices,
    query: string,
): VariableChoices {
    const words = query.toLowerCase().split(/\s+/).filter(Boolean);

    return choices
        .map((group) => ({
            ...group,
            items: group.items.filter((item) => {
                const text =
                    `${item.name} ${item.label} ${item.shown}`.toLowerCase();

                return words.every((word) => text.includes(word));
            }),
        }))
        .filter((group) => group.items.length > 0);
}

/** A fluid size by its two ends: "1.125rem – 1.5rem" says more in a narrow list than the start of a clamp(). */
export function shortValue(value: string): string {
    const ends = /^clamp\(\s*([^,()]+),.*,\s*([^,()]+)\)$/.exec(value.trim());

    return ends
        ? ends[1].trim() === ends[2].trim()
            ? ends[1].trim()
            : `${ends[1].trim()} – ${ends[2].trim()}`
        : value;
}
