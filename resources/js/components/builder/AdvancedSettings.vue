<script setup lang="ts">
import { Plus, X } from '@lucide/vue';
import { computed } from 'vue';
import { elementsByType } from '@/builder/definitions';
import { styleProfile } from '@/builder/styleLayout';
import { isAttributeName, isCssId } from '@/builder/html';
import { isSafeCss } from '@/builder/styleValue';
import type { BuilderNode } from '@/builder/types';
import FormField from '@/components/FormField.vue';
import AnimationEditor from './AnimationEditor.vue';
import ConditionsEditor from './ConditionsEditor.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';

const props = defineProps<{ node: BuilderNode }>();

const definition = computed(() => elementsByType[props.node.type]);
const cssIdError = computed(() =>
    props.node.cssId && !isCssId(props.node.cssId)
        ? t('builder.invalid_value')
        : undefined,
);
const cssError = computed(() =>
    props.node.css && !isSafeCss(props.node.css)
        ? t('builder.invalid_value')
        : undefined,
);

function setOptional(
    key: 'label' | 'cssId' | 'css' | 'tag',
    value: string,
): void {
    if (
        value.trim() === '' ||
        (key === 'tag' && value === definition.value?.defaultTag)
    ) {
        delete props.node[key];
    } else {
        props.node[key] = value;
    }
}

function attributes(): { name: string; value: string }[] {
    return props.node.attributes ?? [];
}
</script>

<template>
    <div class="space-y-4 p-3">
        <label class="flex items-start gap-2 text-sm">
            <Checkbox
                class="mt-0.5"
                :model-value="node.locked === true"
                @update:model-value="
                    $event === true ? (node.locked = true) : delete node.locked
                "
            />
            <span>
                {{ t('builder.client.lock') }}
                <span class="block text-xs text-muted-foreground">{{
                    t('builder.client.lock_help')
                }}</span>
            </span>
        </label>
        <FormField :label="t('builder.label')" v-slot="{ field }">
            <Input
                v-bind="field"
                :model-value="node.label ?? ''"
                maxlength="60"
                @update:model-value="setOptional('label', String($event))"
            />
        </FormField>
        <FormField
            v-if="
                (definition?.tags.length ?? 0) > 1 &&
                !styleProfile(definition?.styles).tag
            "
            :label="t('builder.tag')"
            v-slot="{ field }"
        >
            <NativeSelect
                v-bind="field"
                :model-value="node.tag ?? definition?.defaultTag"
                :options="
                    (definition?.tags ?? []).map((tag) => ({
                        value: tag,
                        label: tag,
                    }))
                "
                @update:model-value="setOptional('tag', String($event))"
            />
        </FormField>
        <FormField
            :label="t('builder.css_id')"
            :error="cssIdError"
            v-slot="{ field }"
        >
            <Input
                v-bind="field"
                :model-value="node.cssId ?? ''"
                spellcheck="false"
                @update:model-value="setOptional('cssId', String($event))"
            />
        </FormField>
        <fieldset class="space-y-2">
            <legend class="mb-1.5 text-sm font-medium">
                {{ t('builder.attributes') }}
            </legend>
            <div
                v-for="(attribute, index) in attributes()"
                :key="index"
                class="flex items-center gap-1.5"
            >
                <Input
                    v-model="attribute.name"
                    :placeholder="t('builder.attribute_name')"
                    :aria-label="t('builder.attribute_name')"
                    :aria-invalid="
                        (attribute.name !== '' &&
                            !isAttributeName(attribute.name)) ||
                        undefined
                    "
                    class="h-8"
                />
                <Input
                    v-model="attribute.value"
                    :placeholder="t('builder.attribute_value')"
                    :aria-label="t('builder.attribute_value')"
                    class="h-8"
                />
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :aria-label="t('common.remove')"
                    @click="
                        node.attributes = attributes().filter(
                            (_, other) => other !== index,
                        )
                    "
                >
                    <X />
                </Button>
            </div>
            <Button
                type="button"
                variant="outline"
                size="sm"
                @click="
                    node.attributes = [...attributes(), { name: '', value: '' }]
                "
            >
                <Plus />
                {{ t('builder.add_attribute') }}
            </Button>
        </fieldset>
        <ConditionsEditor :node="node" />
        <AnimationEditor :node="node" />
        <FormField
            :label="t('builder.custom_css')"
            :help="t('builder.custom_css_help')"
            :error="cssError"
            v-slot="{ field }"
        >
            <textarea
                v-bind="field"
                :value="node.css ?? ''"
                rows="8"
                spellcheck="false"
                placeholder="%root% { }"
                class="w-full rounded-md border border-input bg-transparent px-3 py-2 font-mono text-xs shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring"
                @input="
                    setOptional(
                        'css',
                        ($event.target as HTMLTextAreaElement).value,
                    )
                "
            />
        </FormField>
    </div>
</template>
