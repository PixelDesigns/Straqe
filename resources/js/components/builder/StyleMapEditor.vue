<script setup lang="ts">
import { useLocalStorage } from '@vueuse/core';
import { ChevronRight, RotateCcw } from '@lucide/vue';
import { computed } from 'vue';
import { breakpoints, propertiesByName } from '@/builder/definitions';
import type { Design, VariableGroup } from '@/builder/design';
import { propertyLabel, styleGroupLabel } from '@/builder/labels';
import {
    otherSection,
    sectionProperties,
    styleSections,
} from '@/builder/styleLayout';
import type {
    StyleCell,
    StyleProfile,
    StyleSection,
} from '@/builder/styleLayout';
import type { StyleProperty } from '@/builder/types';
import { provideStyleEditor } from '@/composables/useStyleEditor';
import { t } from '@/lib/i18n';
import StyleAlignGrid from './StyleAlignGrid.vue';
import StyleClip from './StyleClip.vue';
import StyleFilter from './StyleFilter.vue';
import StyleInput from './StyleInput.vue';
import StyleSegmented from './StyleSegmented.vue';

/**
 * Edits one style map (an element, a global class, a base style) for the
 * given breakpoint ("desktop" or a key) and state ("" or ":hover" …), laid
 * out like Framer's properties panel: a row for each property, its full name
 * on the left (builder/styleLayout.ts). On a wide page two rows sit side by
 * side.
 */
const props = defineProps<{
    /** Not "style": Vue treats that name as the style attribute and copies it. */
    styleMap: Record<string, Record<string, string>>;
    /** The maps of the other selected elements: every change goes into them too. */
    others?: Record<string, Record<string, string>>[];
    breakpoint: string;
    state: string;
    design?: Design;
    /** Kinds of values that make no sense here, e.g. images for base styles. */
    without?: StyleProperty['kind'][];
    /** What the element type sets by itself (its style.css), by property. */
    defaults?: Record<string, string>;
    /** The groups to offer, in this order, and the properties to leave out: an element's profile. Without it everything. */
    profile?: StyleProfile;
}>();

const variantKey = computed(() =>
    props.breakpoint === 'desktop'
        ? props.state || 'base'
        : `@${props.breakpoint}${props.state}`,
);

/** From the current one to the widest, like the cascade. */
const fallbackKeys = computed(() => {
    const index = breakpoints.findIndex(
        (item) => item.key === props.breakpoint,
    );
    const larger =
        index < 0
            ? []
            : breakpoints
                  .slice(0, index)
                  .reverse()
                  .map((item) => `@${item.key}`);
    const keys = [
        ...larger.map((key) => key + props.state),
        props.state || 'base',
    ];

    if (props.state) {
        keys.push(
            ...(index < 0 ? [] : [`@${props.breakpoint}`]),
            ...larger,
            'base',
        );
    }

    return keys.filter((key) => key !== variantKey.value);
});

function current(name: string): string {
    return props.styleMap[variantKey.value]?.[name] ?? '';
}

function inherited(name: string): string | null {
    for (const key of fallbackKeys.value) {
        const found = props.styleMap[key]?.[name];

        if (found) {
            return found;
        }
    }

    return props.defaults?.[name] ?? null;
}

const maps = computed(() => [props.styleMap, ...(props.others ?? [])]);

function set(name: string, value: string): void {
    const key = variantKey.value;

    for (const map of maps.value) {
        const values = { ...map[key] };

        if (value.trim() === '') {
            delete values[name];
        } else {
            values[name] = value;
        }

        if (Object.keys(values).length) {
            map[key] = values;
        } else {
            delete map[key];
        }
    }
}

const colorSuggestions = computed(() =>
    (props.design?.colors ?? []).map((color) => `var(--color-${color.key})`),
);
/** Each group where it fits: spacing for margins and gaps, sizes for the font size. */
const variablesOf = (group: VariableGroup): string[] =>
    (props.design?.variables ?? [])
        .filter((variable) => (variable.group ?? 'other') === group)
        .map((variable) => `var(--${variable.key})`);
const spacingSuggestions = computed(() => variablesOf('spacing'));
const sizeSuggestions = computed(() => variablesOf('size'));
const otherSuggestions = computed(() => variablesOf('other'));
const gaps = ['gap', 'row-gap', 'column-gap'];
/** The fonts of the design, by the name the designer gave them (and the family behind it). */
const fontChoices = computed(() =>
    (props.design?.fonts ?? [])
        .filter((font) => font.key && font.family)
        .map((font) => ({
            value: `var(--font-${font.key})`,
            label:
                font.label && font.label !== font.family
                    ? `${font.label} (${font.family})`
                    : font.family,
        })),
);
const fontSuggestions = computed(() =>
    fontChoices.value.map((font) => font.value),
);

provideStyleEditor({
    property: (name) => {
        const found = propertiesByName[name];

        return found && !props.without?.includes(found.kind)
            ? found
            : undefined;
    },
    current,
    inherited,
    set,
    fonts: () => fontChoices.value,
    suggestions: (property) =>
        property.name === 'font-family'
            ? fontSuggestions.value
            : property.kind === 'color'
              ? colorSuggestions.value
              : property.name === 'font-size'
                ? sizeSuggestions.value
                : property.group === 'spacing' || gaps.includes(property.name)
                  ? spacingSuggestions.value
                  : ['length', 'number', 'text'].includes(property.kind)
                    ? otherSuggestions.value
                    : [],
});

// A name in more than one section (gap, align-items) does not open them all.
const shared = new Set(
    styleSections
        .flatMap(sectionProperties)
        .filter((name, index, all) => all.indexOf(name) !== index),
);

const display = computed(
    () => current('display') || inherited('display') || '',
);

/** A value in any breakpoint or state: such a group stays in reach even outside the profile. */
function usedAnywhere(section: StyleSection): boolean {
    const names = sectionProperties(section).filter(
        (name) => !shared.has(name),
    );

    return Object.values(props.styleMap).some((variant) =>
        names.some((name) => (variant[name] ?? '') !== ''),
    );
}

/** The profile's groups in its order, then what else holds a value, then the unplaced properties. */
const offered = computed(() => {
    const groups = props.profile?.groups;

    if (!groups) {
        return [...styleSections, otherSection];
    }

    const wanted = groups
        .map((key) => styleSections.find((section) => section.key === key))
        .filter((section) => section !== undefined);
    const extra = styleSections.filter(
        (section) => !groups.includes(section.key) && usedAnywhere(section),
    );

    return [...wanted, ...extra, otherSection];
});

const left = (name: string): boolean =>
    (props.profile?.without?.includes(name) ?? false) && current(name) === '';

const sections = computed(() =>
    offered.value.filter((section) => {
        const names = sectionProperties(section).filter(
            (name) =>
                propertiesByName[name] &&
                !left(name) &&
                !props.without?.includes(propertiesByName[name].kind),
        );

        if (names.length === 0) {
            return false;
        }

        return (
            !section.displays ||
            section.displays.includes(display.value) ||
            names.some((name) => !shared.has(name) && current(name) !== '')
        );
    }),
);

const opened = useLocalStorage<string[]>(
    'cms.builder.style-sections',
    styleSections.filter((section) => section.open).map((item) => item.key),
);
/** The first group of a profile is open by itself, until somebody closes it. */
const closed = useLocalStorage<string[]>('cms.builder.style-closed', []);

function isOpen(key: string): boolean {
    return (
        opened.value.includes(key) ||
        (props.profile !== undefined &&
            sections.value[0]?.key === key &&
            !closed.value.includes(key))
    );
}

function toggle(key: string): void {
    if (isOpen(key)) {
        opened.value = opened.value.filter((item) => item !== key);
        closed.value = [...new Set([...closed.value, key])];
    } else {
        opened.value = [...opened.value, key];
        closed.value = closed.value.filter((item) => item !== key);
    }
}

/** Everything set for the current breakpoint and state. */
const setHere = computed(
    () => Object.keys(props.styleMap[variantKey.value] ?? {}).length,
);

/** Clears a group for the current breakpoint and state; wider ones stay. */
function clear(section: StyleSection): void {
    for (const name of sectionProperties(section)) {
        set(name, '');
    }
}

function clearAll(): void {
    maps.value.forEach((map) => delete map[variantKey.value]);
}

/** The rows of a section: a stack is a row for each of its fields. */
function rows(section: StyleSection): StyleCell[] {
    return section.cells.flatMap((cell) =>
        cell.kind === 'stack' ? cell.cells : [cell],
    );
}

function rowLabel(cell: StyleCell): string {
    return cell.kind === 'sides'
        ? t(`builder.style_captions.${cell.text}`)
        : cell.kind === 'align'
          ? t('builder.alignment')
          : cell.kind === 'stack'
            ? ''
            : propertyLabel(cell.name);
}

function rowSet(cell: StyleCell): boolean {
    const names =
        cell.kind === 'sides'
            ? cell.names
            : cell.kind === 'align'
              ? ['justify-content', 'align-items']
              : cell.kind === 'stack'
                ? []
                : [cell.name];

    return names.some((name) => current(name) !== '');
}

function rowShown(cell: StyleCell): boolean {
    return cell.kind === 'field' || cell.kind === 'segmented'
        ? propertiesByName[cell.name] !== undefined &&
              !left(cell.name) &&
              !props.without?.includes(propertiesByName[cell.name].kind)
        : true;
}

function countSet(section: StyleSection): number {
    return sectionProperties(section).filter((name) => current(name) !== '')
        .length;
}
</script>

<template>
    <div
        v-if="setHere > 0"
        class="mb-3 flex items-center gap-2 rounded-md bg-muted/60 px-3 py-2 text-xs text-muted-foreground"
    >
        {{ t('builder.style_reset.count', { count: setHere }) }}
        <button
            type="button"
            class="ml-auto inline-flex items-center gap-1 rounded px-1.5 py-0.5 font-medium text-foreground hover:bg-background"
            @click="clearAll"
        >
            <RotateCcw class="size-3.5" />
            {{ t('builder.style_reset.all') }}
        </button>
    </div>
    <div class="@container divide-y">
        <section
            v-for="section in sections"
            :key="section.key"
            class="py-2 first:pt-0"
        >
            <div class="flex items-center gap-1">
                <button
                    type="button"
                    class="flex min-w-0 flex-1 items-center gap-1.5 py-2 text-[13px] font-semibold"
                    :aria-expanded="isOpen(section.key)"
                    @click="toggle(section.key)"
                >
                    <ChevronRight
                        class="size-4 text-muted-foreground transition-transform"
                        :class="{ 'rotate-90': isOpen(section.key) }"
                    />
                    {{ styleGroupLabel(section.key) }}
                    <span
                        v-if="countSet(section)"
                        class="ml-auto rounded-full bg-primary px-1.5 text-[11px] leading-[18px] font-medium text-primary-foreground"
                        >{{ countSet(section) }}</span
                    >
                </button>
                <button
                    v-if="countSet(section)"
                    type="button"
                    class="flex size-7 shrink-0 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                    :title="
                        t('builder.style_reset.section', {
                            name: styleGroupLabel(section.key),
                        })
                    "
                    :aria-label="
                        t('builder.style_reset.section', {
                            name: styleGroupLabel(section.key),
                        })
                    "
                    @click="clear(section)"
                >
                    <RotateCcw class="size-4" />
                </button>
            </div>
            <div
                v-if="isOpen(section.key)"
                class="grid items-start gap-x-8 gap-y-2 pt-1 pb-2 @2xl:grid-cols-2"
            >
                <slot :name="`before-${section.key}`" />
                <template
                    v-for="(cell, index) in rows(section)"
                    :key="`${section.key}-${index}-${variantKey}`"
                >
                    <div
                        v-if="rowShown(cell)"
                        class="grid min-h-8 grid-cols-[minmax(5.5rem,36%)_minmax(0,1fr)] items-center gap-3"
                        :class="{
                            'items-start':
                                cell.kind === 'sides' ||
                                cell.kind === 'align' ||
                                cell.kind === 'filter',
                        }"
                    >
                        <span
                            class="text-[13px] leading-tight"
                            :class="[
                                rowSet(cell)
                                    ? 'font-medium text-primary'
                                    : 'text-muted-foreground',
                                {
                                    'pt-2':
                                        cell.kind === 'sides' ||
                                        cell.kind === 'align' ||
                                        cell.kind === 'filter',
                                },
                            ]"
                            aria-hidden="true"
                            >{{ rowLabel(cell) }}</span
                        >
                        <div
                            v-if="cell.kind === 'sides'"
                            role="group"
                            :aria-label="rowLabel(cell)"
                            class="grid grid-cols-2 gap-1.5"
                        >
                            <StyleInput
                                v-for="(side, at) in cell.names"
                                :key="side"
                                :name="side"
                                :prefix="cell.icons[at]"
                            />
                        </div>
                        <StyleAlignGrid
                            v-else-if="cell.kind === 'align'"
                            class="w-28"
                        />
                        <StyleFilter
                            v-else-if="cell.kind === 'filter'"
                            :name="cell.name"
                            :glass="cell.glass"
                        />
                        <StyleClip
                            v-else-if="cell.kind === 'clip'"
                            :name="cell.name"
                            :presets="cell.presets"
                        />
                        <StyleSegmented
                            v-else-if="cell.kind === 'segmented'"
                            :name="cell.name"
                            :options="cell.options"
                        />
                        <StyleInput
                            v-else-if="cell.kind === 'field'"
                            :name="cell.name"
                            :prefix="cell.prefix"
                        />
                    </div>
                </template>
            </div>
        </section>
    </div>
</template>
