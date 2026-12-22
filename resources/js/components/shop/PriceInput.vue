<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Input } from '@/components/ui/input';
import { grossOf, netOf, parseAmount, showAmount } from '@/lib/price';

/**
 * The model is always the net price. With "gross" the customer's price is
 * shown and typed, and the net one behind it is counted back.
 */
const props = defineProps<{
    gross?: boolean;
    rate: number;
    currency: string;
}>();
const model = defineModel<string | null>({ required: true });

const isFocused = ref(false);
const shown = computed(() => {
    const value =
        model.value !== null && props.gross
            ? grossOf(model.value, props.rate, props.currency)
            : model.value;

    // What is not a price stays as it was typed, for the server's answer.
    return value === null
        ? ''
        : parseAmount(value) === null
          ? value
          : showAmount(value);
});
const text = ref(shown.value);

watch(shown, (value) => {
    if (!isFocused.value) {
        text.value = value;
    }
});

function type(value: string | number): void {
    text.value = String(value);
    const amount = parseAmount(text.value);

    if (amount === null) {
        model.value = text.value.trim() || null;
    } else {
        model.value = props.gross ? netOf(amount, props.rate) : amount;
    }
}

function leave(): void {
    isFocused.value = false;
    text.value = shown.value;
}
</script>

<template>
    <Input
        :model-value="text"
        inputmode="decimal"
        autocomplete="off"
        class="tabular-nums"
        @update:model-value="type"
        @focus="isFocused = true"
        @blur="leave"
    />
</template>
