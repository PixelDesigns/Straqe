<script setup lang="ts">
import { computed, useId } from 'vue';
import { A11Y_ROLES } from '@/builder/accessibility';
import { elementsByType } from '@/builder/definitions';
import { isCssId } from '@/builder/html';
import type { BuilderNode } from '@/builder/types';
import NativeSelect from '@/components/NativeSelect.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';

/*
 * What the element tells assistive technology beside its content (D-138):
 * only the options its type offers (element.json "a11y"). Kept on the node,
 * drawn by builder/accessibility.ts and its PHP twin.
 */
const props = defineProps<{ node: BuilderNode }>();
const id = useId();

const offered = computed(() => elementsByType[props.node.type]?.a11y ?? []);
type Settings = NonNullable<BuilderNode['a11y']>;

const current = computed<Settings>(() => props.node.a11y ?? {});

function set(
    key: 'label' | 'labelledby' | 'describedby' | 'role',
    value: string,
): void {
    const next: Settings = { ...current.value };

    if (value === '') {
        delete next[key];
    } else {
        next[key] = value;
    }

    write(next);
}

function setHidden(hidden: boolean): void {
    const next: Settings = { ...current.value };

    if (hidden) {
        next.hidden = true;
    } else {
        delete next.hidden;
    }

    write(next);
}

function write(next: Settings): void {
    if (Object.keys(next).length === 0) {
        delete props.node.a11y;
    } else {
        props.node.a11y = next;
    }
}

/** An id that would not be kept: said at once, not only when saving. */
function badId(key: 'labelledby' | 'describedby'): boolean {
    const value = current.value[key] ?? '';

    return value !== '' && !isCssId(value);
}
</script>

<template>
    <fieldset v-if="offered.length > 0" class="grid gap-3 border-t pt-3">
        <legend class="text-xs font-medium text-muted-foreground">
            {{ t('builder.a11y.title') }}
        </legend>
        <div v-if="offered.includes('label')" class="grid gap-1.5">
            <label :for="`${id}-label`" class="text-sm font-medium">{{
                t('builder.a11y.label')
            }}</label>
            <Input
                :id="`${id}-label`"
                maxlength="200"
                :aria-describedby="`${id}-label-help`"
                :model-value="current.label ?? ''"
                @update:model-value="set('label', String($event))"
            />
            <p :id="`${id}-label-help`" class="text-xs text-muted-foreground">
                {{ t('builder.a11y.label_help') }}
            </p>
        </div>
        <div v-if="offered.includes('labelledby')" class="grid gap-1.5">
            <label :for="`${id}-labelledby`" class="text-sm font-medium">{{
                t('builder.a11y.labelledby')
            }}</label>
            <Input
                :id="`${id}-labelledby`"
                :aria-invalid="badId('labelledby')"
                :aria-describedby="`${id}-labelledby-help`"
                :model-value="current.labelledby ?? ''"
                @update:model-value="set('labelledby', String($event).trim())"
            />
            <p
                :id="`${id}-labelledby-help`"
                class="text-xs text-muted-foreground"
            >
                {{ t('builder.a11y.labelledby_help') }}
            </p>
        </div>
        <div v-if="offered.includes('describedby')" class="grid gap-1.5">
            <label :for="`${id}-describedby`" class="text-sm font-medium">{{
                t('builder.a11y.describedby')
            }}</label>
            <Input
                :id="`${id}-describedby`"
                :aria-invalid="badId('describedby')"
                :aria-describedby="`${id}-describedby-help`"
                :model-value="current.describedby ?? ''"
                @update:model-value="set('describedby', String($event).trim())"
            />
            <p
                :id="`${id}-describedby-help`"
                class="text-xs text-muted-foreground"
            >
                {{ t('builder.a11y.describedby_help') }}
            </p>
        </div>
        <div v-if="offered.includes('role')" class="grid gap-1.5">
            <label :for="`${id}-role`" class="text-sm font-medium">{{
                t('builder.a11y.role')
            }}</label>
            <NativeSelect
                :id="`${id}-role`"
                :aria-describedby="`${id}-role-help`"
                :model-value="current.role ?? ''"
                :options="[
                    { value: '', label: t('builder.a11y.role_auto') },
                    ...A11Y_ROLES.map((role) => ({
                        value: role,
                        label: t(`builder.a11y.roles.${role}`),
                    })),
                ]"
                @update:model-value="set('role', String($event))"
            />
            <p :id="`${id}-role-help`" class="text-xs text-muted-foreground">
                {{ t('builder.a11y.role_help') }}
            </p>
        </div>
        <div v-if="offered.includes('hidden')" class="grid gap-1.5">
            <label class="flex items-center gap-2 text-sm">
                <Checkbox
                    :model-value="current.hidden === true"
                    @update:model-value="setHidden($event === true)"
                />
                {{ t('builder.a11y.hidden') }}
            </label>
            <p class="text-xs text-muted-foreground">
                {{ t('builder.a11y.hidden_help') }}
            </p>
        </div>
    </fieldset>
</template>
