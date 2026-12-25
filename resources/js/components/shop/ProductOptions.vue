<script setup lang="ts">
import { ChevronLeft, Plus, Trash2, X } from '@lucide/vue';
import { toast } from 'vue-sonner';
import ColorSwatch from '@/components/shop/ColorSwatch.vue';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import VariantImage from '@/components/shop/VariantImage.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { FormErrors } from '@/composables/useNestedForm';
import { t } from '@/lib/i18n';
import { moveItem } from '@/lib/lists';
import {
    countCombinations,
    LOOKS,
    MAX_VARIANTS,
    newValue,
    shortId,
    type ShopOption,
    type ShopValue,
} from '@/lib/variants';

/** Size, colour and their values; every change goes up as a whole list. */
defineProps<{ errors: FormErrors }>();
const options = defineModel<ShopOption[]>({ required: true });

const MAX_OPTIONS = 3;
const looks = LOOKS.map((look) => ({
    value: look,
    label: t(`shop.looks.${look}`),
}));

function change(index: number, changes: Partial<ShopOption>): void {
    const next = options.value.map((option, at) =>
        at === index ? { ...option, ...changes } : option,
    );

    if (countCombinations(next) > MAX_VARIANTS) {
        toast.error(t('shop.too_many_variants', { max: MAX_VARIANTS }));

        return;
    }

    options.value = next;
}

/** Also "S, M, L" at once. */
function addValues(index: number, event: Event): void {
    const input = event.target as HTMLInputElement;
    const { values } = options.value[index];
    const names = input.value
        .split(',')
        .map((name) => name.trim())
        .filter((name) => name && !values.some((value) => value.name === name));

    input.value = '';

    if (names.length) {
        change(index, {
            values: [...values, ...names.map(newValue)],
        });
    }
}

function changeValue(
    index: number,
    at: number,
    changes: Partial<ShopValue>,
): void {
    change(index, {
        values: options.value[index].values.map((value, place) =>
            place === at ? { ...value, ...changes } : value,
        ),
    });
}
</script>

<template>
    <div class="space-y-4">
        <div
            v-for="(option, index) in options"
            :key="option.id"
            class="space-y-3 rounded-md border p-3"
        >
            <div class="flex items-end gap-2">
                <FormField
                    :label="t('shop.option_name')"
                    :error="errors[`options.${index}.name`]"
                    class="flex-1"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        :model-value="option.name"
                        maxlength="60"
                        :placeholder="t('shop.option_placeholder')"
                        @update:model-value="
                            (name) => change(index, { name: String(name) })
                        "
                        @keydown.enter.prevent
                    />
                </FormField>
                <FormField
                    :label="t('shop.look')"
                    class="w-44"
                    v-slot="{ field }"
                >
                    <NativeSelect
                        v-bind="field"
                        :model-value="option.look"
                        :options="looks"
                        @update:model-value="
                            (look) =>
                                change(index, {
                                    look: look as ShopOption['look'],
                                })
                        "
                    />
                </FormField>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    :aria-label="`${t('common.remove')}: ${option.name}`"
                    @click="options = options.filter((item) => item !== option)"
                >
                    <Trash2 />
                </Button>
            </div>
            <FormField
                :label="t('shop.values')"
                :help="t('shop.values_help')"
                :error="errors[`options.${index}.values`]"
                v-slot="{ field }"
            >
                <div class="flex flex-wrap gap-2">
                    <span
                        v-for="(value, at) in option.values"
                        :key="value.id"
                        class="flex items-center rounded-md border bg-muted/40 pr-1"
                        :class="
                            errors[`options.${index}.values.${at}.name`] &&
                            'border-destructive'
                        "
                    >
                        <button
                            v-if="at > 0"
                            type="button"
                            class="px-1 text-muted-foreground hover:text-foreground"
                            :aria-label="`${t('common.move_up')}: ${value.name}`"
                            @click="
                                change(index, {
                                    values: moveItem(option.values, at, at - 1),
                                })
                            "
                        >
                            <ChevronLeft class="size-4" />
                        </button>
                        <template v-if="option.look === 'swatches'">
                            <ColorSwatch
                                v-if="!value.image"
                                :model-value="value.color"
                                :label="value.name"
                                class="ml-1.5"
                                @update:model-value="
                                    (color) => changeValue(index, at, { color })
                                "
                            />
                            <VariantImage
                                :model-value="value.image"
                                :label="value.name"
                                class="mx-1.5 my-1"
                                @update:model-value="
                                    (image) => changeValue(index, at, { image })
                                "
                            />
                        </template>
                        <input
                            :value="value.name"
                            maxlength="60"
                            :size="Math.max(3, value.name.length)"
                            :aria-label="t('shop.value')"
                            class="h-9 bg-transparent px-2 text-sm outline-none focus-visible:underline"
                            @input="
                                (event) =>
                                    changeValue(index, at, {
                                        name: (event.target as HTMLInputElement)
                                            .value,
                                    })
                            "
                            @keydown.enter.prevent
                        />
                        <button
                            type="button"
                            class="text-muted-foreground hover:text-foreground"
                            :aria-label="`${t('common.remove')}: ${value.name}`"
                            @click="
                                change(index, {
                                    values: option.values.filter(
                                        (item) => item !== value,
                                    ),
                                })
                            "
                        >
                            <X class="size-4" />
                        </button>
                    </span>
                    <Input
                        v-bind="field"
                        class="w-40"
                        :placeholder="t('shop.add_value')"
                        @keydown.enter.prevent="addValues(index, $event)"
                        @change="addValues(index, $event)"
                    />
                </div>
            </FormField>
        </div>
        <Button
            v-if="options.length < MAX_OPTIONS"
            type="button"
            variant="outline"
            size="sm"
            @click="
                options = [
                    ...options,
                    { id: shortId(), name: '', look: 'list', values: [] },
                ]
            "
        >
            <Plus />
            {{ t(options.length ? 'shop.add_option' : 'shop.add_variants') }}
        </Button>
    </div>
</template>
