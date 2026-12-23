<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { joinLength, splitLength, UNITS } from '@/builder/units';
import { t } from '@/lib/i18n';

/**
 * A length with its unit picked beside it, like in Framer: "16" and "px".
 * A value that is not a plain number and unit (auto, var(), clamp()) is
 * typed as it is; the picker then stands empty.
 */
const model = defineModel<string>({ required: true });
const props = defineProps<{
    id?: string;
    inputClass?: string;
    placeholder?: string;
    /** The field's name for screen readers. */
    label: string;
    /** A plain number is also right (line-height). */
    unitless?: boolean;
    invalid?: boolean;
    list?: string;
}>();

const focused = ref(false);
const shown = (value: string): string => splitLength(value)?.number ?? value;
const text = ref(shown(model.value));
const unit = ref(
    splitLength(model.value)?.unit ??
        splitLength(props.placeholder ?? '')?.unit ??
        (props.unitless ? '' : 'px'),
);

watch(model, (value) => {
    const parts = splitLength(value);

    if (parts !== null && (parts.unit !== '' || props.unitless)) {
        unit.value = parts.unit;
    }

    if (!focused.value) {
        text.value = shown(value);
    }
});

const custom = computed(
    () => model.value.trim() !== '' && splitLength(model.value) === null,
);
const units = computed(() => (props.unitless ? ['', ...UNITS] : UNITS));

function typed(next: string): void {
    text.value = next;
    model.value = joinLength(next, unit.value);
}

function picked(next: string): void {
    unit.value = next;

    if (!custom.value && text.value.trim() !== '') {
        model.value = joinLength(text.value, next);
    }
}

function blurred(): void {
    focused.value = false;
    text.value = shown(model.value);
}
</script>

<template>
    <input
        :id="id"
        :aria-label="id ? undefined : label"
        :value="text"
        :class="inputClass"
        :placeholder="placeholder"
        :aria-invalid="invalid || undefined"
        :title="invalid ? t('builder.invalid_value') : undefined"
        :list="list"
        spellcheck="false"
        autocomplete="off"
        @focus="focused = true"
        @blur="blurred"
        @input="typed(($event.target as HTMLInputElement).value)"
    />
    <select
        :value="custom ? '*' : unit"
        :disabled="custom"
        :aria-label="t('builder.unit', { name: label })"
        :title="t('builder.unit', { name: label })"
        class="h-6 shrink-0 cursor-pointer appearance-none rounded bg-transparent px-1 text-right text-xs text-muted-foreground outline-none hover:bg-background hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-default disabled:opacity-60 disabled:hover:bg-transparent"
        @change="picked(($event.target as HTMLSelectElement).value)"
    >
        <option v-if="custom" value="*">—</option>
        <option v-for="item in units" :key="item" :value="item">
            {{ item === '' ? t('builder.unitless') : item }}
        </option>
    </select>
</template>
