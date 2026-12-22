<script setup lang="ts">
import { ChevronLeft, Plus, Trash2, X } from '@lucide/vue';
import { toast } from 'vue-sonner';
import FormField from '@/components/FormField.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { FormErrors } from '@/composables/useNestedForm';
import { t } from '@/lib/i18n';
import { moveItem } from '@/lib/lists';
import {
    countCombinations,
    MAX_VARIANTS,
    shortId,
    type ShopOption,
} from '@/lib/variants';

/** Size, colour and their values; every change goes up as a whole list. */
defineProps<{ errors: FormErrors }>();
const options = defineModel<ShopOption[]>({ required: true });

const MAX_OPTIONS = 3;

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
            values: [
                ...values,
                ...names.map((name) => ({ id: shortId(), name })),
            ],
        });
    }
}

function rename(index: number, at: number, name: string): void {
    change(index, {
        values: options.value[index].values.map((value, place) =>
            place === at ? { ...value, name } : value,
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
                        <input
                            :value="value.name"
                            maxlength="60"
                            :size="Math.max(3, value.name.length)"
                            :aria-label="t('shop.value')"
                            class="h-9 bg-transparent px-2 text-sm outline-none focus-visible:underline"
                            @input="
                                (event) =>
                                    rename(
                                        index,
                                        at,
                                        (event.target as HTMLInputElement)
                                            .value,
                                    )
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
                options = [...options, { id: shortId(), name: '', values: [] }]
            "
        >
            <Plus />
            {{ t(options.length ? 'shop.add_option' : 'shop.add_variants') }}
        </Button>
    </div>
</template>
