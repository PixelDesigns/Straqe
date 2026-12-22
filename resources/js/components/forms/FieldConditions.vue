<script setup lang="ts">
import { Plus, X } from '@lucide/vue';
import { computed } from 'vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import {
    CHOICE_TYPES,
    type ConditionOperator,
    type EditedField,
    type FormFieldDefinition,
} from './types';

/** When a field of the form shows (M13.4): rules over the other fields. */
const props = defineProps<{
    field: EditedField;
    others: FormFieldDefinition[];
}>();

const operators: ConditionOperator[] = [
    'is',
    'not',
    'contains',
    'filled',
    'empty',
    'gt',
    'lt',
];
/** The fields a rule can read: those with an answer. */
const readable = computed(() =>
    props.others.filter(
        (other) =>
            !['content', 'step', 'calculation'].includes(other.type) &&
            other.key !== '',
    ),
);
const on = computed({
    get: () => props.field.conditions !== undefined,
    set: (value: boolean) => {
        if (value) {
            props.field.conditions = {
                match: 'all',
                rules: [
                    {
                        field: readable.value[0]?.key ?? '',
                        op: 'is',
                        value: '',
                    },
                ],
            };
        } else {
            delete props.field.conditions;
        }
    },
});

const fieldOf = (key: string): FormFieldDefinition | undefined =>
    readable.value.find((other) => other.key === key);

function add(): void {
    props.field.conditions?.rules.push({
        field: readable.value[0]?.key ?? '',
        op: 'is',
        value: '',
    });
}

function remove(index: number): void {
    props.field.conditions?.rules.splice(index, 1);

    if (props.field.conditions?.rules.length === 0) {
        delete props.field.conditions;
    }
}
</script>

<template>
    <fieldset class="grid gap-2 text-sm sm:col-span-2">
        <label class="flex items-center gap-2">
            <Checkbox
                :model-value="on"
                :disabled="!readable.length"
                @update:model-value="on = $event === true"
            />
            {{ t('forms.conditions.title') }}
        </label>
        <template v-if="field.conditions">
            <p class="text-xs text-muted-foreground">
                {{ t('forms.conditions.help') }}
            </p>
            <NativeSelect
                v-model="field.conditions.match"
                class="max-w-xs"
                :aria-label="t('forms.conditions.title')"
                :options="[
                    { value: 'all', label: t('forms.conditions.match_all') },
                    { value: 'any', label: t('forms.conditions.match_any') },
                ]"
            />
            <div
                v-for="(rule, index) in field.conditions.rules"
                :key="index"
                class="flex flex-wrap items-center gap-2"
            >
                <NativeSelect
                    v-model="rule.field"
                    class="min-w-40 flex-1"
                    :aria-label="t('forms.conditions.field')"
                    :options="
                        readable.map((other) => ({
                            value: other.key,
                            label: other.label || other.key,
                        }))
                    "
                />
                <NativeSelect
                    v-model="rule.op"
                    class="w-40"
                    :aria-label="t('forms.conditions.operator')"
                    :options="
                        operators.map((op) => ({
                            value: op,
                            label: t(`forms.conditions.operators.${op}`),
                        }))
                    "
                />
                <template v-if="rule.op !== 'filled' && rule.op !== 'empty'">
                    <NativeSelect
                        v-if="
                            CHOICE_TYPES.includes(
                                fieldOf(rule.field)?.type ?? '',
                            ) &&
                            (rule.op === 'is' || rule.op === 'not')
                        "
                        v-model="rule.value"
                        class="min-w-40 flex-1"
                        :aria-label="t('forms.conditions.value')"
                        :options="
                            (fieldOf(rule.field)?.options ?? []).map(
                                (option) => ({ value: option, label: option }),
                            )
                        "
                    />
                    <Input
                        v-else
                        v-model="rule.value"
                        class="min-w-40 flex-1"
                        maxlength="200"
                        :aria-label="t('forms.conditions.value')"
                    />
                </template>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    class="size-8"
                    :aria-label="t('forms.conditions.remove')"
                    @click="remove(index)"
                >
                    <X />
                </Button>
            </div>
            <div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="field.conditions.rules.length >= 10"
                    @click="add"
                >
                    <Plus />
                    {{ t('forms.conditions.add') }}
                </Button>
            </div>
        </template>
    </fieldset>
</template>
