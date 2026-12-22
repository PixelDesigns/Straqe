<script setup lang="ts">
import { Plus, Sparkles, X } from '@lucide/vue';
import { computed, reactive } from 'vue';
import type { DesignVariable, VariableGroup } from '@/builder/design';
import LengthField from '@/components/builder/LengthField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { DEFAULT_VIEWPORTS, fluidToken, STARTER } from '@/lib/fluidScale';
import { t } from '@/lib/i18n';

/**
 * The variables of one group (spacing, font sizes, the rest), with the
 * fluid sizes made from a desktop and a phone value.
 */
const props = defineProps<{ group: VariableGroup }>();
const variables = defineModel<DesignVariable[]>({ required: true });

const prefixes = computed(() =>
    props.group === 'spacing'
        ? ['space']
        : props.group === 'size'
          ? ['heading', 'text']
          : [],
);
const rows = computed(() =>
    variables.value
        .map((row, index) => ({ row, index }))
        .filter(({ row }) => (row.group ?? 'other') === props.group),
);
const maker = reactive({
    prefix: prefixes.value[0] ?? '',
    desktop: '' as string | number,
    phone: '' as string | number,
    min: DEFAULT_VIEWPORTS.min as string | number,
    max: DEFAULT_VIEWPORTS.max as string | number,
});
const px = (value: string | number): number | null => {
    const number = Math.round(Number(value));

    return String(value).trim() !== '' && number >= 0 && number <= 10000
        ? number
        : null;
};
const viewports = computed(() => {
    const min = px(maker.min) ?? DEFAULT_VIEWPORTS.min;
    const max = px(maker.max) ?? DEFAULT_VIEWPORTS.max;

    return max > min ? { min, max } : DEFAULT_VIEWPORTS;
});
const preview = computed(() => {
    const desktop = px(maker.desktop);
    const phone = px(maker.phone);

    return desktop === null || phone === null
        ? null
        : fluidToken(maker.prefix, desktop, phone, viewports.value);
});

/** A new one, or the same name with the new value. */
function put(key: string, value: string): void {
    const found = variables.value.find((row) => row.key === key);

    if (found) {
        found.value = value;
        found.group = props.group;
    } else {
        variables.value.push({ key, label: '', value, group: props.group });
    }
}

function make(): void {
    if (preview.value) {
        put(preview.value.key, preview.value.value);
        maker.desktop = '';
        maker.phone = '';
    }
}

function starter(): void {
    if (props.group === 'spacing' || props.group === 'size') {
        for (const [prefix, desktop, phone] of STARTER[props.group]) {
            const token = fluidToken(prefix, desktop, phone, viewports.value);

            if (!variables.value.some((row) => row.key === token.key)) {
                put(token.key, token.value);
            }
        }
    }
}

const field = 'h-8';
</script>

<template>
    <div class="space-y-3">
        <div
            v-for="{ row, index } in rows"
            :key="index"
            class="flex items-center gap-2"
        >
            <Input
                v-model="row.key"
                :class="[field, 'w-44 font-mono']"
                :aria-label="t('design.key')"
                :placeholder="t('design.key')"
                spellcheck="false"
            />
            <Input
                v-model="row.label"
                :class="[field, 'w-40']"
                :aria-label="t('design.label')"
                :placeholder="t('design.label')"
            />
            <div
                class="flex h-9 min-w-0 flex-1 items-center gap-1 rounded-md border border-input bg-transparent pr-1 pl-3 shadow-xs focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50"
            >
                <LengthField
                    v-model="row.value"
                    input-class="h-full min-w-0 flex-1 bg-transparent font-mono text-sm outline-none placeholder:text-muted-foreground"
                    :placeholder="t('design.value')"
                    :label="t('design.value')"
                    unitless
                />
            </div>
            <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                :aria-label="`${t('design.remove')}: ${row.key}`"
                @click="variables.splice(index, 1)"
            >
                <X />
            </Button>
        </div>
        <p
            v-if="rows.length === 0"
            class="rounded-lg border border-dashed p-4 text-sm text-muted-foreground"
        >
            {{ t('design.no_variables') }}
        </p>
        <Button
            type="button"
            variant="outline"
            size="sm"
            @click="variables.push({ key: '', label: '', value: '', group })"
        >
            <Plus />{{ t('design.add_variable') }}
        </Button>

        <div v-if="prefixes.length" class="space-y-3 rounded-lg border p-3">
            <div>
                <p class="text-sm font-medium">{{ t('design.fluid.title') }}</p>
                <p class="text-sm text-muted-foreground">
                    {{ t('design.fluid.help') }}
                </p>
            </div>
            <div class="flex flex-wrap items-end gap-2">
                <div v-if="prefixes.length > 1" class="grid gap-1">
                    <Label :for="`fluid-prefix-${group}`" class="text-xs">{{
                        t('design.fluid.prefix')
                    }}</Label>
                    <NativeSelect
                        :id="`fluid-prefix-${group}`"
                        v-model="maker.prefix"
                        :options="
                            prefixes.map((prefix) => ({
                                value: prefix,
                                label: prefix,
                            }))
                        "
                        class="w-32"
                    />
                </div>
                <div class="grid gap-1">
                    <Label :for="`fluid-desktop-${group}`" class="text-xs">{{
                        t('design.fluid.desktop')
                    }}</Label>
                    <Input
                        :id="`fluid-desktop-${group}`"
                        v-model="maker.desktop"
                        type="number"
                        min="0"
                        :class="[field, 'w-24']"
                        @keydown.enter.prevent="make"
                    />
                </div>
                <div class="grid gap-1">
                    <Label :for="`fluid-phone-${group}`" class="text-xs">{{
                        t('design.fluid.phone')
                    }}</Label>
                    <Input
                        :id="`fluid-phone-${group}`"
                        v-model="maker.phone"
                        type="number"
                        min="0"
                        :class="[field, 'w-24']"
                        @keydown.enter.prevent="make"
                    />
                </div>
                <Button
                    type="button"
                    size="sm"
                    :disabled="!preview"
                    @click="make"
                    ><Plus />{{ t('design.fluid.add') }}</Button
                >
                <Button type="button" variant="ghost" size="sm" @click="starter"
                    ><Sparkles />{{ t('design.fluid.starter') }}</Button
                >
            </div>
            <p
                v-if="preview"
                class="font-mono text-xs text-muted-foreground"
                role="status"
            >
                --{{ preview.key }}: {{ preview.value }}
            </p>
            <details class="text-sm">
                <summary class="cursor-pointer text-muted-foreground">
                    {{
                        t('design.fluid.screens', {
                            min: viewports.min,
                            max: viewports.max,
                        })
                    }}
                </summary>
                <div class="mt-2 flex flex-wrap gap-2">
                    <div class="grid gap-1">
                        <Label :for="`fluid-min-${group}`" class="text-xs">{{
                            t('design.fluid.min')
                        }}</Label>
                        <Input
                            :id="`fluid-min-${group}`"
                            v-model="maker.min"
                            type="number"
                            :class="[field, 'w-24']"
                        />
                    </div>
                    <div class="grid gap-1">
                        <Label :for="`fluid-max-${group}`" class="text-xs">{{
                            t('design.fluid.max')
                        }}</Label>
                        <Input
                            :id="`fluid-max-${group}`"
                            v-model="maker.max"
                            type="number"
                            :class="[field, 'w-24']"
                        />
                    </div>
                </div>
            </details>
        </div>
    </div>
</template>
