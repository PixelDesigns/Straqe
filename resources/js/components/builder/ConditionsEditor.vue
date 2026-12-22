<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Plus, X } from '@lucide/vue';
import { computed } from 'vue';
import { cleanConditions } from '@/builder/conditions';
import type { Condition } from '@/builder/conditions';
import type { BuilderNode } from '@/builder/types';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { useBuilder } from '@/composables/useBuilder';
import { t } from '@/lib/i18n';

/**
 * The display conditions of an element (M12.3): every one must hold, or the
 * element is left out of the page. The canvas still shows it, marked.
 */
const props = defineProps<{ node: BuilderNode }>();
const builder = useBuilder();
const locales = computed(
    () =>
        (usePage().props.siteLocales as
            | { code: string; name: string }[]
            | undefined) ?? [],
);
// The values a template or a list shows here: "is filled" makes sense for those.
const sources = computed(
    () =>
        builder.sourcesInside(props.node.id) ?? builder.template?.sources ?? [],
);
const conditions = computed(() => cleanConditions(props.node.conditions));

function save(next: Condition[]): void {
    if (next.length) {
        props.node.conditions = next;
    } else {
        delete props.node.conditions;
    }
}

function add(kind: Condition['kind']): void {
    const fresh: Condition =
        kind === 'language'
            ? {
                  kind,
                  locales: locales.value
                      .map((locale) => locale.code)
                      .slice(0, 1),
              }
            : kind === 'date'
              ? { kind, from: '', to: '' }
              : { kind, key: sources.value[0]?.key ?? 'title', op: 'filled' };
    // A condition without values is dropped by cleanConditions: keep it until filled in.
    props.node.conditions = [...(props.node.conditions ?? []), fresh];
}

function change(index: number, patch: Partial<Condition>): void {
    const list = [...(props.node.conditions ?? [])] as Condition[];
    list[index] = { ...list[index], ...patch } as Condition;
    props.node.conditions = list;
}

function remove(index: number): void {
    save(
        ((props.node.conditions ?? []) as Condition[]).filter(
            (_, at) => at !== index,
        ),
    );
}

const raw = computed(() => (props.node.conditions ?? []) as Condition[]);
</script>

<template>
    <fieldset class="space-y-3">
        <legend class="text-sm font-medium">
            {{ t('builder.conditions.title') }}
        </legend>
        <p class="text-xs text-muted-foreground">
            {{ t('builder.conditions.help') }}
        </p>

        <div
            v-for="(condition, index) in raw"
            :key="index"
            class="space-y-2 rounded-md border p-2.5 text-sm"
        >
            <div class="flex items-center justify-between gap-2">
                <span class="font-medium">{{
                    t(`builder.conditions.kinds.${condition.kind}`)
                }}</span>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :aria-label="t('builder.conditions.remove')"
                    @click="remove(index)"
                >
                    <X />
                </Button>
            </div>

            <div
                v-if="condition.kind === 'language'"
                class="flex flex-wrap gap-3"
            >
                <label
                    v-for="locale in locales"
                    :key="locale.code"
                    class="flex items-center gap-1.5"
                >
                    <Checkbox
                        :model-value="condition.locales.includes(locale.code)"
                        @update:model-value="
                            change(index, {
                                locales: $event
                                    ? [...condition.locales, locale.code]
                                    : condition.locales.filter(
                                          (code) => code !== locale.code,
                                      ),
                            })
                        "
                    />
                    {{ locale.name }}
                </label>
            </div>

            <div v-else-if="condition.kind === 'date'" class="grid gap-2">
                <label class="grid gap-1 text-xs text-muted-foreground">
                    {{ t('builder.conditions.from') }}
                    <Input
                        type="datetime-local"
                        :model-value="condition.from"
                        @update:model-value="
                            change(index, { from: String($event) })
                        "
                    />
                </label>
                <label class="grid gap-1 text-xs text-muted-foreground">
                    {{ t('builder.conditions.to') }}
                    <Input
                        type="datetime-local"
                        :model-value="condition.to"
                        @update:model-value="
                            change(index, { to: String($event) })
                        "
                    />
                </label>
            </div>

            <div v-else class="grid gap-2">
                <NativeSelect
                    :model-value="condition.key"
                    :aria-label="t('builder.conditions.field')"
                    :options="
                        sources.length
                            ? sources.map((source) => ({
                                  value: source.key,
                                  label: source.label,
                              }))
                            : [{ value: condition.key, label: condition.key }]
                    "
                    @update:model-value="change(index, { key: String($event) })"
                />
                <NativeSelect
                    :model-value="condition.op"
                    :aria-label="t('builder.conditions.op')"
                    :options="[
                        {
                            value: 'filled',
                            label: t('builder.conditions.filled'),
                        },
                        {
                            value: 'empty',
                            label: t('builder.conditions.empty'),
                        },
                    ]"
                    @update:model-value="
                        change(index, {
                            op: $event === 'empty' ? 'empty' : 'filled',
                        })
                    "
                />
            </div>
        </div>

        <div class="flex flex-wrap gap-1.5">
            <Button
                v-if="locales.length > 1"
                type="button"
                size="sm"
                variant="outline"
                @click="add('language')"
            >
                <Plus />{{ t('builder.conditions.kinds.language') }}
            </Button>
            <Button
                type="button"
                size="sm"
                variant="outline"
                @click="add('date')"
            >
                <Plus />{{ t('builder.conditions.kinds.date') }}
            </Button>
            <Button
                v-if="sources.length"
                type="button"
                size="sm"
                variant="outline"
                @click="add('field')"
            >
                <Plus />{{ t('builder.conditions.kinds.field') }}
            </Button>
        </div>
        <p
            v-if="conditions.length !== raw.length"
            class="text-xs text-muted-foreground"
        >
            {{ t('builder.conditions.incomplete') }}
        </p>
    </fieldset>
</template>
