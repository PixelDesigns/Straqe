<script setup lang="ts">
import { X } from '@lucide/vue';
import { computed, ref, useId } from 'vue';
import { propertyLabel } from '@/builder/labels';
import type { Prefix } from '@/builder/styleLayout';
import { isValidStyleValue } from '@/builder/styleValue';
import { variableName } from '@/builder/variables';
import MediaPicker from '@/components/media/MediaPicker.vue';
import { useOptionalBuilder } from '@/composables/useBuilder';
import { useStyleEditor } from '@/composables/useStyleEditor';
import LengthField from './LengthField.vue';
import VariablePicker from './VariablePicker.vue';
import { t } from '@/lib/i18n';
import type { MediaSummary } from '@/types/media';

/**
 * One property as a field. Its row shows the full name; inside the box only
 * an icon may stand (the sides of a box), the name is its tooltip and label.
 */
const props = defineProps<{ name: string; prefix?: Prefix }>();
const editor = useStyleEditor();
const builder = useOptionalBuilder();
const id = useId();
const picking = ref(false);

const property = computed(() => editor.property(props.name));
const label = computed(() => propertyLabel(props.name));
const value = computed({
    get: () => editor.current(props.name),
    set: (next: string) => editor.set(props.name, next),
});
const inherited = computed(() => editor.inherited(props.name));
const variables = computed(() =>
    property.value ? editor.variables(property.value) : [],
);
/** A chosen variable stands in the field by its name; its cross gives the field back for typing. */
const chosen = computed(() => {
    const name = variableName(value.value);

    return name === null
        ? null
        : (variables.value
              .flatMap((group) => group.items)
              .find((item) => item.name === name) ?? {
              name,
              label: '',
              shown: value.value,
          });
});
const offersVariables = computed(
    () =>
        property.value !== undefined &&
        ['length', 'number', 'text', 'color'].includes(property.value.kind) &&
        props.name !== 'font-family',
);
const invalid = computed(
    () =>
        property.value !== undefined &&
        value.value.trim() !== '' &&
        !isValidStyleValue(property.value, value.value.trim()),
);
const swatch = computed(() => {
    const shown = value.value.trim() || inherited.value || '';

    return /^#[0-9a-f]{3,8}$|^rgba?\(|^hsla?\(|^var\(--color-|^[a-z]{3,20}$/i.test(
        shown,
    )
        ? shown
        : null;
});
const mediaId = computed(() =>
    value.value.startsWith('media:') ? value.value.slice(6) : null,
);
// The font family is chosen from the fonts of the design by name; typing one stays possible.
const CUSTOM = '@custom';
const typing = ref(false);
const fonts = computed(() => editor.fonts());
const known = computed(() =>
    fonts.value.some((font) => font.value === value.value),
);
const inheritedFont = computed(() => {
    const found = inherited.value;

    return found
        ? (fonts.value.find((font) => font.value === found)?.label ?? found)
        : null;
});

function chooseFont(chosen: string): void {
    if (chosen === CUSTOM) {
        typing.value = true;
    } else {
        value.value = chosen;
    }
}

const box =
    'flex h-8 min-w-0 items-center gap-2 rounded-md border border-input bg-muted/70 px-2.5 text-[13px] hover:border-input focus-within:border-ring focus-within:bg-background focus-within:ring-2 focus-within:ring-ring has-aria-invalid:border-destructive';
const input =
    'h-full min-w-0 flex-1 bg-transparent outline-none placeholder:text-muted-foreground';

function picked([item]: MediaSummary[]): void {
    if (item) {
        value.value = `media:${item.id}`;
        void builder?.loadMedia([item.id]);
    }
}
</script>

<template>
    <div v-if="property" :class="box" :title="`${label} (${name})`">
        <label
            :for="id"
            class="flex shrink-0 items-center text-muted-foreground select-none"
            :class="{ 'text-primary': value !== '', 'sr-only': !prefix }"
        >
            <component
                :is="prefix"
                v-if="prefix"
                class="size-4"
                aria-hidden="true"
            />
            <span class="sr-only">{{ label }}</span>
        </label>

        <select
            v-if="property.kind === 'keyword'"
            :id="id"
            v-model="value"
            :class="[
                input,
                'cursor-pointer',
                value === '' && 'text-muted-foreground/70',
            ]"
        >
            <option value="">
                {{ inherited ?? t('builder.unset') }}
            </option>
            <option
                v-for="option in property.values"
                :key="option"
                :value="option"
            >
                {{ option }}
            </option>
        </select>

        <template v-else-if="name === 'font-family' && !typing">
            <select
                :id="id"
                :value="value"
                :class="[input, 'cursor-pointer']"
                :aria-invalid="invalid || undefined"
                @change="chooseFont(($event.target as HTMLSelectElement).value)"
            >
                <option value="">
                    {{
                        inheritedFont
                            ? t('builder.font_inherited', {
                                  name: inheritedFont,
                              })
                            : t('builder.font_default')
                    }}
                </option>
                <option
                    v-for="font in fonts"
                    :key="font.value"
                    :value="font.value"
                >
                    {{ font.label }}
                </option>
                <!-- A value typed earlier stays choosable. -->
                <option v-if="value !== '' && !known" :value="value">
                    {{ value }}
                </option>
                <option :value="CUSTOM">
                    {{ t('builder.font_custom') }}
                </option>
            </select>
        </template>

        <template v-else-if="property.kind === 'image'">
            <input
                :id="id"
                v-model.lazy="value"
                :class="input"
                :placeholder="inherited ?? t('builder.background_gradient')"
                :aria-invalid="invalid || undefined"
                spellcheck="false"
            />
            <button
                type="button"
                class="shrink-0 rounded px-1.5 text-xs text-muted-foreground hover:bg-background hover:text-foreground"
                @click="picking = true"
            >
                {{
                    t(mediaId ? 'builder.change_media' : 'builder.choose_media')
                }}
            </button>
            <MediaPicker
                v-model:open="picking"
                :accept="['image']"
                @pick="picked"
            />
        </template>

        <template v-else-if="offersVariables && chosen">
            <span
                v-if="property.kind === 'color'"
                class="size-4 shrink-0 rounded-sm border border-black/10"
                :style="{ background: chosen.shown }"
            />
            <span
                class="min-w-0 flex-1 truncate font-medium text-primary"
                :title="`${chosen.name}: ${chosen.shown}`"
                >{{ chosen.label || chosen.name }}</span
            >
            <button
                :id="id"
                type="button"
                class="flex size-5 shrink-0 items-center justify-center rounded text-muted-foreground outline-none hover:bg-background hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
                :title="t('builder.variables.remove')"
                :aria-label="
                    t('builder.variables.remove_from', { name: label })
                "
                @click="value = ''"
            >
                <X class="size-3.5" />
            </button>
        </template>

        <template v-else-if="property.kind === 'length'">
            <LengthField
                :id="id"
                v-model="value"
                :input-class="input"
                :placeholder="inherited ?? undefined"
                :label="label"
                :unitless="name === 'line-height'"
                :invalid="invalid"
            />
        </template>

        <template v-else>
            <span
                v-if="property.kind === 'color'"
                class="relative size-4 shrink-0 cursor-pointer overflow-hidden rounded-sm border border-black/10 bg-[repeating-conic-gradient(#ccc_0_25%,#fff_0_50%)] bg-size-[8px_8px]"
                :title="t('builder.pick_color')"
            >
                <span
                    class="absolute inset-0"
                    :style="{ background: swatch ?? 'transparent' }"
                />
                <input
                    type="color"
                    class="absolute inset-0 cursor-pointer opacity-0"
                    :value="/^#[0-9a-f]{6}$/i.test(value) ? value : '#000000'"
                    :aria-label="t('builder.pick_color')"
                    @input="value = ($event.target as HTMLInputElement).value"
                />
            </span>
            <input
                :id="id"
                v-model="value"
                :class="input"
                :placeholder="inherited ?? undefined"
                :aria-invalid="invalid || undefined"
                :title="invalid ? t('builder.invalid_value') : undefined"
                spellcheck="false"
                autocomplete="off"
            />
        </template>

        <VariablePicker
            v-if="offersVariables"
            :choices="variables"
            :current="value"
            :label="label"
            @pick="value = $event"
        />
    </div>
</template>
