<script setup lang="ts">
import { Plus, X } from '@lucide/vue';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import type { QueryFilter, QuerySettings } from '@/builder/types';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { EntryOption } from '@/types/content';

/*
 * What a list can do beyond "which type, in which order, how many"
 * (QueryRunner on the server): pages, a "load more" button, the related
 * entries, hand-picked ones, filters and an order by an indexed field.
 */
const EntryPicker = defineAsyncComponent(
    () => import('@/components/content/EntryPicker.vue'),
);

type QueryField = { key: string; label: string; type: string };

const props = defineProps<{
    query: QuerySettings;
    /** The fields of the listed type a list can filter and order by. */
    fields: QueryField[];
    baseId: string;
    /** Whether the list can go on to further pages (slides show all of it at once). */
    pages?: boolean;
}>();
const emit = defineEmits<{ change: [change: Partial<QuerySettings>] }>();

const OPERATORS: QueryFilter['op'][] = ['is', 'not', 'gt', 'gte', 'lt', 'lte'];
const MAX_FILTERS = 5;
const MAX_PICKED = 50;

const ownType = computed(
    () => props.query.source !== '' && props.query.source !== 'current',
);
const filters = computed(() => props.query.filters ?? []);
const picked = computed(() => props.query.pick ?? []);
const byField = computed(
    () => props.query.order === 'field' || props.query.order === 'field_desc',
);

function fieldOf(key: string): QueryField | undefined {
    return props.fields.find((field) => field.key === key);
}

/** Text fields can only be the same or not; numbers and dates can be compared. */
function operatorsOf(key: string): QueryFilter['op'][] {
    const type = fieldOf(key)?.type;

    return type === 'number' || type === 'date' || type === 'datetime'
        ? OPERATORS
        : ['is', 'not'];
}

function isDate(key: string): boolean {
    const type = fieldOf(key)?.type;

    return type === 'date' || type === 'datetime';
}

function setFilters(next: QueryFilter[]): void {
    emit('change', { filters: next.length > 0 ? next : undefined });
}

function addFilter(): void {
    const first = props.fields[0];

    if (first) {
        setFilters([
            ...filters.value,
            { field: first.key, op: 'is', value: '' },
        ]);
    }
}

function changeFilter(index: number, change: Partial<QueryFilter>): void {
    setFilters(
        filters.value.map((filter, at) => {
            if (at !== index) {
                return filter;
            }

            const next = { ...filter, ...change };

            // Another field may not know the comparison chosen before.
            return operatorsOf(next.field).includes(next.op)
                ? next
                : { ...next, op: 'is' };
        }),
    );
}

// The titles of the picked entries: the tree only keeps their ids.
const titles = ref<Record<string, string>>({});
const picking = ref(false);

watch(
    picked,
    async (ids) => {
        const unknown = ids.filter((id) => !(id in titles.value));

        if (unknown.length === 0) {
            return;
        }

        const parameters = new URLSearchParams();
        unknown.forEach((id) => parameters.append('ids[]', id));
        const result = await requestJson<{ entries: EntryOption[] }>(
            'GET',
            `${urls.contentLookup}?${parameters.toString()}`,
        );

        if (result.ok) {
            const found = { ...titles.value };
            result.data.entries.forEach((entry) => {
                found[entry.id] = entry.title;
            });
            titles.value = found;
        }
    },
    { immediate: true },
);

function setPicked(ids: string[]): void {
    emit('change', {
        pick: ids.length > 0 ? ids : undefined,
        // Without picked entries there is no picked order.
        ...(ids.length === 0 && props.query.order === 'picked'
            ? { order: 'newest' as const }
            : {}),
    });
}

function pick(entry: EntryOption): void {
    titles.value = { ...titles.value, [entry.id]: entry.title };

    if (!picked.value.includes(entry.id) && picked.value.length < MAX_PICKED) {
        setPicked([...picked.value, entry.id]);
    }
}

function move(index: number, by: number): void {
    const next = [...picked.value];
    const [id] = next.splice(index, 1);
    next.splice(index + by, 0, id);
    setPicked(next);
}
</script>

<template>
    <div class="grid gap-2">
        <NativeSelect
            v-if="byField"
            :aria-label="t('builder.query.order_field')"
            :model-value="query.order_field ?? ''"
            :options="[
                { value: '', label: t('builder.query.choose_field') },
                ...fields.map((field) => ({
                    value: field.key,
                    label: field.label,
                })),
            ]"
            @update:model-value="
                emit('change', { order_field: String($event) || undefined })
            "
        />
        <label v-if="pages" class="flex items-center gap-2 text-sm">
            <Checkbox
                :model-value="query.paginate"
                @update:model-value="
                    emit('change', {
                        paginate: $event === true,
                        ...($event === true ? {} : { more: undefined }),
                    })
                "
            />
            {{ t('builder.query.paginate') }}
        </label>
        <label
            v-if="pages && query.paginate"
            class="flex items-center gap-2 text-sm"
        >
            <Checkbox
                :model-value="query.more === true"
                @update:model-value="
                    emit('change', { more: $event === true || undefined })
                "
            />
            {{ t('builder.query.more') }}
        </label>
        <template v-if="ownType">
            <label class="flex items-center gap-2 text-sm">
                <Checkbox
                    :model-value="query.exclude_current === true"
                    @update:model-value="
                        emit('change', {
                            exclude_current: $event === true || undefined,
                        })
                    "
                />
                {{ t('builder.query.exclude_current') }}
            </label>
            <label class="flex items-center gap-2 text-sm">
                <Checkbox
                    :model-value="query.related === true"
                    @update:model-value="
                        emit('change', {
                            related: $event === true || undefined,
                        })
                    "
                />
                {{ t('builder.query.related') }}
            </label>

            <fieldset v-if="fields.length > 0" class="grid gap-2">
                <legend class="mb-1 text-xs font-medium text-muted-foreground">
                    {{ t('builder.query.filters') }}
                </legend>
                <div
                    v-for="(filter, index) in filters"
                    :key="index"
                    class="grid gap-1 rounded-md border p-2"
                >
                    <div class="flex items-center gap-1">
                        <NativeSelect
                            class="min-w-0 flex-1"
                            :aria-label="t('builder.query.filter_field')"
                            :model-value="filter.field"
                            :options="
                                fields.map((field) => ({
                                    value: field.key,
                                    label: field.label,
                                }))
                            "
                            @update:model-value="
                                changeFilter(index, { field: String($event) })
                            "
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="size-8 shrink-0"
                            :aria-label="t('builder.query.remove_filter')"
                            @click="
                                setFilters(
                                    filters.filter((_, at) => at !== index),
                                )
                            "
                        >
                            <X class="size-4" aria-hidden="true" />
                        </Button>
                    </div>
                    <div class="grid grid-cols-2 gap-1">
                        <NativeSelect
                            :aria-label="t('builder.query.filter_op')"
                            :model-value="filter.op"
                            :options="
                                operatorsOf(filter.field).map((op) => ({
                                    value: op,
                                    label: t(`builder.query.ops.${op}`),
                                }))
                            "
                            @update:model-value="
                                changeFilter(index, {
                                    op: String($event) as QueryFilter['op'],
                                })
                            "
                        />
                        <Input
                            :aria-label="t('builder.query.filter_value')"
                            :placeholder="
                                isDate(filter.field)
                                    ? t('builder.query.date_placeholder')
                                    : t('builder.query.filter_value')
                            "
                            :model-value="filter.value"
                            @update:model-value="
                                changeFilter(index, { value: String($event) })
                            "
                        />
                    </div>
                    <p
                        v-if="isDate(filter.field)"
                        class="text-xs text-muted-foreground"
                    >
                        {{ t('builder.query.date_help') }}
                    </p>
                </div>
                <Button
                    v-if="filters.length < MAX_FILTERS"
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="addFilter"
                >
                    <Plus class="size-4" aria-hidden="true" />
                    {{ t('builder.query.add_filter') }}
                </Button>
            </fieldset>

            <fieldset class="grid gap-2">
                <legend class="mb-1 text-xs font-medium text-muted-foreground">
                    {{ t('builder.query.picked') }}
                </legend>
                <ol v-if="picked.length > 0" class="grid gap-1">
                    <li
                        v-for="(id, index) in picked"
                        :key="id"
                        class="flex items-center gap-1 rounded-md border px-2 py-1 text-sm"
                    >
                        <span class="min-w-0 flex-1 truncate">{{
                            titles[id] ?? t('builder.query.picked_unknown')
                        }}</span>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7 px-1.5"
                            :disabled="index === 0"
                            :aria-label="
                                t('builder.query.move_up', {
                                    title: titles[id] ?? '',
                                })
                            "
                            @click="move(index, -1)"
                            >↑</Button
                        >
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7 px-1.5"
                            :disabled="index === picked.length - 1"
                            :aria-label="
                                t('builder.query.move_down', {
                                    title: titles[id] ?? '',
                                })
                            "
                            @click="move(index, 1)"
                            >↓</Button
                        >
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="size-7 shrink-0"
                            :aria-label="
                                t('builder.query.remove_picked', {
                                    title: titles[id] ?? '',
                                })
                            "
                            @click="
                                setPicked(picked.filter((one) => one !== id))
                            "
                        >
                            <X class="size-4" aria-hidden="true" />
                        </Button>
                    </li>
                </ol>
                <Button
                    v-if="picked.length < MAX_PICKED"
                    :id="`${baseId}-pick`"
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="picking = true"
                >
                    <Plus class="size-4" aria-hidden="true" />
                    {{ t('builder.query.pick') }}
                </Button>
                <p class="text-xs text-muted-foreground">
                    {{ t('builder.query.picked_help') }}
                </p>
                <EntryPicker
                    v-if="picking"
                    v-model:open="picking"
                    :types="[query.source]"
                    :exclude="picked"
                    @pick="pick"
                />
            </fieldset>
        </template>
    </div>
</template>
