<script setup lang="ts">
import { computed } from 'vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import FieldConditions from './FieldConditions.vue';
import {
    CHOICE_TYPES,
    type EditedField,
    type FormFieldDefinition,
} from './types';

/** The same list as FormDefinition::AUTOCOMPLETE. */
const autocompleteTokens = [
    'organization',
    'street-address',
    'postal-code',
    'address-level2',
    'country-name',
    'given-name',
    'family-name',
    'bday',
    'url',
] as const;

/** The settings of one field of the form editor, by its type. */
const props = defineProps<{
    field: EditedField;
    fileTypes: string[];
    uploadLimit: number;
    /** The other fields: what a condition can read (M13.4). */
    others: FormFieldDefinition[];
    /** The fields above it: what a formula can read. */
    above: FormFieldDefinition[];
}>();

const has = (...types: string[]): boolean => types.includes(props.field.type);
const id = computed(() => `field-${props.field.uid}`);
/* One option a line; "Prémium | 5000" also gives what it counts (M13.4). */
const options = computed({
    get: () =>
        (props.field.options ?? [])
            .map((option) =>
                props.field.values?.[option] === undefined
                    ? option
                    : `${option} | ${props.field.values[option]}`,
            )
            .join('\n'),
    set: (value: string) => {
        const values: Record<string, number> = {};
        props.field.options = value.split('\n').map((line) => {
            const [label = '', amount] = line
                .split('|')
                .map((part) => part.trim());

            if (
                amount !== undefined &&
                amount !== '' &&
                !Number.isNaN(Number(amount))
            ) {
                values[label] = Number(amount);
            }

            return label;
        });

        if (Object.keys(values).length) {
            props.field.values = values;
        } else {
            delete props.field.values;
        }
    },
});
/* "{terulet}, {csomag}": what the formula can read. */
const readable = computed(
    () =>
        props.above
            .filter((other) =>
                [
                    'number',
                    'select',
                    'radio',
                    'checkboxes',
                    'checkbox',
                    'calculation',
                    'text',
                    'hidden',
                ].includes(other.type),
            )
            .map((other) => `{${other.key}}`)
            .join(', ') || t('forms.field.formula_none'),
);

function amount(key: 'value' | 'decimals', value: string | number): void {
    const next = String(value).trim();

    if (next === '' || Number.isNaN(Number(next))) {
        delete props.field[key];
    } else {
        props.field[key] = Number(next);
    }
}

function words(
    key: 'formula' | 'prefix' | 'suffix',
    value: string | number,
): void {
    props.field[key] = String(value);
}

function text(
    key: 'placeholder' | 'help' | 'default' | 'text',
    value: string | number,
): void {
    const next = String(value);

    if (next === '') {
        delete props.field[key];
    } else {
        props.field[key] = next;
    }
}

function bound(key: 'min' | 'max', value: string | number): void {
    const next = String(value).trim();

    if (next === '' || Number.isNaN(Number(next))) {
        delete props.field[key];
    } else {
        props.field[key] = Number(next);
    }
}

function accepts(extension: string, on: boolean): void {
    const current = props.field.accept ?? [];
    props.field.accept = on
        ? [...current, extension]
        : current.filter((item) => item !== extension);
}

function maxMb(value: string | number): void {
    const next = Number(value);
    props.field.max_mb =
        Number.isFinite(next) && next > 0 ? Math.round(next) : 10;
}

function link(part: 'url' | 'text', value: string | number): void {
    const current = props.field.link ?? { url: '', text: '' };
    props.field.link = { ...current, [part]: String(value) };
}
</script>

<template>
    <div class="grid gap-3 sm:grid-cols-2">
        <label class="grid gap-1 text-sm">
            {{
                has('hidden')
                    ? t('forms.field.label_hidden')
                    : has('step')
                      ? t('forms.field.step_label')
                      : t('forms.field.label')
            }}
            <Input v-model="field.label" maxlength="200" />
        </label>
        <label class="grid gap-1 text-sm">
            {{ t('forms.field.key') }}
            <Input
                v-model="field.key"
                maxlength="40"
                pattern="[a-z][a-z0-9_]*"
                class="font-mono"
                :aria-describedby="`${id}-key`"
            />
            <span :id="`${id}-key`" class="text-xs text-muted-foreground">{{
                t('forms.field.key_help')
            }}</span>
        </label>

        <label
            v-if="
                has('text', 'email', 'tel', 'textarea', 'number', 'select') ||
                (has('name') && field.split === false)
            "
            class="grid gap-1 text-sm"
        >
            {{ t('forms.field.placeholder') }}
            <Input
                :model-value="field.placeholder ?? ''"
                maxlength="200"
                @update:model-value="text('placeholder', $event)"
            />
        </label>
        <label v-if="has('text', 'date')" class="grid gap-1 text-sm">
            {{ t('forms.field.autocomplete') }}
            <NativeSelect
                :model-value="field.autocomplete ?? ''"
                :options="[
                    { value: '', label: t('common.none') },
                    ...autocompleteTokens.map((token) => ({
                        value: token,
                        label: t(`forms.autocomplete.${token}`),
                    })),
                ]"
                @update:model-value="
                    $event
                        ? (field.autocomplete = String($event))
                        : delete field.autocomplete
                "
            />
        </label>
        <label
            v-if="has('text', 'hidden', 'number', 'email', 'tel')"
            class="grid gap-1 text-sm"
        >
            {{ t('forms.field.default') }}
            <Input
                :model-value="field.default ?? ''"
                maxlength="500"
                @update:model-value="text('default', $event)"
            />
        </label>

        <p
            v-if="has('step')"
            class="text-xs text-muted-foreground sm:col-span-2"
        >
            {{ t('forms.field.step_help') }}
        </p>

        <template v-if="has('calculation')">
            <label class="grid gap-1 text-sm sm:col-span-2">
                {{ t('forms.field.formula') }}
                <Input
                    :model-value="field.formula ?? ''"
                    maxlength="500"
                    class="font-mono"
                    placeholder="{terulet} * 12000"
                    :aria-describedby="`${id}-formula`"
                    @update:model-value="words('formula', $event)"
                />
                <span
                    :id="`${id}-formula`"
                    class="text-xs text-muted-foreground"
                    >{{
                        t('forms.field.formula_help', { fields: readable })
                    }}</span
                >
            </label>
            <label class="grid gap-1 text-sm">
                {{ t('forms.field.prefix') }}
                <Input
                    :model-value="field.prefix ?? ''"
                    maxlength="20"
                    @update:model-value="words('prefix', $event)"
                />
            </label>
            <label class="grid gap-1 text-sm">
                {{ t('forms.field.suffix') }}
                <Input
                    :model-value="field.suffix ?? ''"
                    maxlength="20"
                    @update:model-value="words('suffix', $event)"
                />
            </label>
            <label class="grid gap-1 text-sm">
                {{ t('forms.field.decimals') }}
                <NativeSelect
                    :model-value="field.decimals ?? 0"
                    :options="
                        [0, 1, 2, 3, 4].map((n) => ({
                            value: n,
                            label: String(n),
                        }))
                    "
                    @update:model-value="amount('decimals', $event ?? 0)"
                />
            </label>
        </template>

        <label v-if="has('checkbox')" class="grid gap-1 text-sm">
            {{ t('forms.field.value') }}
            <Input
                :model-value="field.value ?? ''"
                inputmode="decimal"
                @update:model-value="amount('value', $event)"
            />
        </label>

        <label
            v-if="!has('hidden', 'step')"
            class="grid gap-1 text-sm sm:col-span-2"
        >
            {{ t('forms.field.help') }}
            <Input
                :model-value="field.help ?? ''"
                maxlength="500"
                @update:model-value="text('help', $event)"
            />
        </label>

        <label
            v-if="CHOICE_TYPES.includes(field.type)"
            class="grid gap-1 text-sm sm:col-span-2"
        >
            {{ t('forms.field.options') }}
            <textarea
                v-model="options"
                rows="4"
                class="rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring"
            />
            <span class="text-xs text-muted-foreground">{{
                t('forms.field.options_help')
            }}</span>
        </label>

        <label v-if="has('content')" class="grid gap-1 text-sm sm:col-span-2">
            {{ t('forms.field.text') }}
            <textarea
                :value="field.text ?? ''"
                rows="4"
                maxlength="5000"
                class="rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring"
                @input="
                    text('text', ($event.target as HTMLTextAreaElement).value)
                "
            />
        </label>

        <template v-if="has('checkbox')">
            <label class="grid gap-1 text-sm">
                {{ t('forms.field.link_text') }}
                <Input
                    :model-value="field.link?.text ?? ''"
                    maxlength="200"
                    :placeholder="t('forms.field.link_text_placeholder')"
                    @update:model-value="link('text', $event)"
                />
            </label>
            <label class="grid gap-1 text-sm">
                {{ t('forms.field.link_url') }}
                <Input
                    :model-value="field.link?.url ?? ''"
                    maxlength="1000"
                    placeholder="/adatkezeles"
                    @update:model-value="link('url', $event)"
                />
            </label>
        </template>

        <template v-if="has('file')">
            <fieldset class="grid gap-2 text-sm sm:col-span-2">
                <legend class="mb-1">{{ t('forms.field.file_types') }}</legend>
                <div class="flex flex-wrap gap-x-4 gap-y-2">
                    <label
                        v-for="extension in fileTypes"
                        :key="extension"
                        class="flex items-center gap-1.5 uppercase"
                    >
                        <Checkbox
                            :model-value="
                                (field.accept ?? []).includes(extension)
                            "
                            @update:model-value="
                                accepts(extension, $event === true)
                            "
                        />
                        {{ extension }}
                    </label>
                </div>
            </fieldset>
            <label class="grid gap-1 text-sm">
                {{ t('forms.field.max_mb') }}
                <Input
                    :model-value="field.max_mb ?? 10"
                    type="number"
                    min="1"
                    max="50"
                    @update:model-value="maxMb($event)"
                />
                <span class="text-xs text-muted-foreground">{{
                    t('forms.field.max_mb_help', { limit: String(uploadLimit) })
                }}</span>
            </label>
        </template>

        <template v-if="has('text', 'textarea', 'number')">
            <label class="grid gap-1 text-sm">
                {{
                    has('number')
                        ? t('forms.field.min')
                        : t('forms.field.min_length')
                }}
                <Input
                    :model-value="field.min ?? ''"
                    inputmode="decimal"
                    @update:model-value="bound('min', $event)"
                />
            </label>
            <label class="grid gap-1 text-sm">
                {{
                    has('number')
                        ? t('forms.field.max')
                        : t('forms.field.max_length')
                }}
                <Input
                    :model-value="field.max ?? ''"
                    inputmode="decimal"
                    @update:model-value="bound('max', $event)"
                />
            </label>
        </template>

        <label
            v-if="has('name')"
            class="flex items-center gap-2 text-sm sm:col-span-2"
        >
            <Checkbox
                :model-value="field.split !== false"
                @update:model-value="field.split = $event === true"
            />
            {{ t('forms.field.split') }}
        </label>

        <label v-if="!has('hidden', 'step')" class="grid gap-1 text-sm">
            {{ t('forms.field.width') }}
            <NativeSelect
                v-model="field.width"
                :options="[
                    { value: 'full', label: t('forms.widths.full') },
                    { value: 'half', label: t('forms.widths.half') },
                    { value: 'third', label: t('forms.widths.third') },
                ]"
            />
        </label>
        <label
            v-if="
                !has('hidden', 'content', 'newsletter', 'step', 'calculation')
            "
            class="flex items-center gap-2 self-end pb-2 text-sm"
        >
            <Checkbox
                :model-value="field.required"
                @update:model-value="field.required = $event === true"
            />
            {{ t('forms.field.required') }}
        </label>

        <FieldConditions
            v-if="!has('hidden', 'step')"
            :field="field"
            :others="others"
        />
    </div>
</template>
