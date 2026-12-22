<script setup lang="ts">
import { Link, router, setLayoutProps } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    Columns3,
    Ellipsis,
    EyeOff,
    LockKeyhole,
    Plus,
    SearchX,
    Send,
} from '@lucide/vue';
import { useDebounceFn, useLocalStorage } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import EntryTree from '@/components/content/EntryTree.vue';
import StatusBadge from '@/components/content/StatusBadge.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import TranslationLinks from '@/components/content/TranslationLinks.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { confirm } from '@/composables/useConfirm';
import { useFormats } from '@/composables/useFormats';
import { intlLocale, t } from '@/lib/i18n';
import type { TreeRow } from '@/lib/tree';
import { urls } from '@/lib/urls';
import type { EntryStatus, TaxonomyOptions } from '@/types/content';
import type { Paginated } from '@/types/ui';

type Row = {
    id: string;
    title: string;
    path: string | null;
    status: EntryStatus;
    can_edit: boolean;
};

type ListRow = Row & {
    author: string | null;
    editor: string | null;
    noindex: boolean;
    published_at: string | null;
    updated_at: string;
    locked_by: string | null;
    has_password: boolean;
    values: Record<string, string | number>;
    translations: Record<string, { id: string; status: string }>;
};

type Filters = {
    search: string;
    status: string;
    term: string;
    author: number;
    from: string;
    to: string;
    sort: string;
    direction: string;
    locale: string;
    show: string;
};

const props = defineProps<{
    type: {
        key: string;
        singular: string;
        plural: string;
        hierarchical: boolean;
        public: boolean;
    };
    filters: Filters;
    counts: Partial<Record<EntryStatus, number>>;
    columns: { key: string; label: string }[];
    /** Of modules, e.g. the price of a product; shown unless hidden. */
    moduleColumns: { key: string; label: string }[];
    taxonomies: TaxonomyOptions[];
    authors: { id: number; name: string }[];
    /** Empty on a one-language site. */
    languages: { code: string; name: string }[];
    entries: Paginated<ListRow> | null;
    tree: (Row & TreeRow)[] | null;
    can: {
        create: boolean;
        publish: boolean;
        delete: boolean;
        arrange: boolean;
    };
}>();

setLayoutProps({
    breadcrumbs: [
        { title: props.type.plural, href: urls.content(props.type.key) },
    ],
});

const format = useFormats();

/** The list or the tree, staying in the language picked. */
function urlWith(view: string): string {
    const query = new URLSearchParams();

    if (view) {
        query.set('view', view);
    }

    if (
        props.languages.length > 1 &&
        props.filters.locale !== props.languages[0]?.code
    ) {
        query.set('locale', props.filters.locale);
    }

    const text = query.toString();

    return text
        ? `${urls.content(props.type.key)}?${text}`
        : urls.content(props.type.key);
}
const base = computed(() => urls.content(props.type.key));

// --- Filters -----------------------------------------------------------------

const filters = ref<Filters>({ ...props.filters });
const defaults: Filters = {
    search: '',
    status: '',
    term: '',
    author: 0,
    from: '',
    to: '',
    sort: 'updated_at',
    direction: 'desc',
    show: '',
    // The site's own language needs no address of its own.
    locale: props.languages[0]?.code ?? props.filters.locale,
};

function apply(changes: Partial<Filters> = {}): void {
    filters.value = { ...filters.value, ...changes };
    const changed = Object.entries(filters.value).filter(
        ([key, value]) => value !== defaults[key as keyof Filters],
    );
    router.get(base.value, Object.fromEntries(changed), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

const search = ref(props.filters.search);
watch(
    search,
    useDebounceFn((value: string) => apply({ search: value }), 300),
);

const isFiltered = computed(() =>
    (['search', 'term', 'author', 'from', 'to', 'show'] as const).some(
        (key) => filters.value[key] !== defaults[key],
    ),
);

function clearFilters(): void {
    search.value = '';
    apply({ search: '', term: '', author: 0, from: '', to: '', show: '' });
}

function sortBy(key: string): void {
    const isSame = filters.value.sort === key;
    apply({
        sort: key,
        direction: isSame && filters.value.direction === 'asc' ? 'desc' : 'asc',
    });
}

const tabs = computed(() =>
    (['', 'published', 'draft', 'scheduled', 'private', 'trash'] as const).map(
        (status) => ({
            status,
            label: t(
                status === ''
                    ? 'content.status_all'
                    : `content.status_${status}`,
            ),
            count:
                status === ''
                    ? Object.entries(props.counts).reduce(
                          (sum, [key, count]) =>
                              key === 'trash' ? sum : sum + (count ?? 0),
                          0,
                      )
                    : (props.counts[status] ?? 0),
        }),
    ),
);

// --- Columns -----------------------------------------------------------------

const allColumns = computed(() => [
    ...(props.authors.length
        ? [{ key: 'author', label: t('content.author'), sortable: false }]
        : []),
    ...props.moduleColumns.map((column) => ({ ...column, sortable: false })),
    { key: 'published_at', label: t('content.published_at'), sortable: true },
    { key: 'updated_at', label: t('content.updated_at'), sortable: true },
    { key: 'editor', label: t('content.editor'), sortable: false },
    ...props.columns.map((column) => ({ ...column, sortable: true })),
]);
const hidden = useLocalStorage<string[]>(
    `cms.columns.${props.type.key}`,
    props.columns.map((column) => column.key),
);
const visibleColumns = computed(() =>
    allColumns.value.filter((column) => !hidden.value.includes(column.key)),
);

function toggleColumn(key: string): void {
    hidden.value = hidden.value.includes(key)
        ? hidden.value.filter((item) => item !== key)
        : [...hidden.value, key];
}

function cell(row: ListRow, key: string): string {
    if (key === 'author') {
        return row.author ?? '';
    }

    if (key === 'editor') {
        return row.editor ?? '';
    }

    if (key === 'published_at' || key === 'updated_at') {
        const date = row[key];

        return date ? format.dateTime(date) : '';
    }

    const value = row.values[key];

    return typeof value === 'number'
        ? value.toLocaleString(intlLocale())
        : (value ?? '');
}

// --- Bulk actions ------------------------------------------------------------

const selected = ref<string[]>([]);
const rows = computed(() => props.entries?.data ?? []);
watch(rows, () => (selected.value = []));

const allSelected = computed(() =>
    selected.value.length === 0
        ? false
        : selected.value.length === rows.value.length || 'indeterminate',
);

function select(id: string, checked: boolean): void {
    selected.value = checked
        ? [...selected.value, id]
        : selected.value.filter((item) => item !== id);
}

type Action =
    | 'publish'
    | 'draft'
    | 'trash'
    | 'restore'
    | 'delete'
    | 'noindex'
    | 'index';

/** "3 nap múlva": when a scheduled entry goes out. */
function countdown(iso: string | null): string {
    if (!iso) {
        return '';
    }

    const minutes = Math.max(
        1,
        Math.round((new Date(iso).getTime() - Date.now()) / 60000),
    );
    if (minutes >= 1440) {
        return t('content.scheduled_in.days', {
            count: String(Math.round(minutes / 1440)),
        });
    }

    return minutes >= 60
        ? t('content.scheduled_in.hours', {
              count: String(Math.round(minutes / 60)),
          })
        : t('content.scheduled_in.minutes', { count: String(minutes) });
}

async function run(action: Action, ids: string[]): Promise<void> {
    if (
        (action === 'trash' &&
            !(await confirm({
                title: t('content.trash_title'),
                text: t('content.trash_text', { count: ids.length }),
                button: t('content.trash'),
            }))) ||
        (action === 'delete' &&
            !(await confirm({
                title: t('content.delete_title'),
                text: t('content.delete_text', { count: ids.length }),
                button: t('content.delete_forever'),
                destructive: true,
            })))
    ) {
        return;
    }

    router.post(
        urls.content(props.type.key, 'bulk'),
        { action, ids },
        {
            preserveScroll: true,
            onError: (errors) => toast.error(Object.values(errors)[0] ?? ''),
        },
    );
}

const actions = computed<{ action: Action; label: string }[]>(() =>
    filters.value.status === 'trash'
        ? props.can.delete
            ? [
                  { action: 'restore', label: t('content.restore') },
                  { action: 'delete', label: t('content.delete_forever') },
              ]
            : []
        : [
              ...(props.can.publish
                  ? [
                        {
                            action: 'publish' as const,
                            label: t('content.publish'),
                        },
                        {
                            action: 'draft' as const,
                            label: t('content.to_draft'),
                        },
                        ...(props.type.public
                            ? [
                                  {
                                      action: 'noindex' as const,
                                      label: t('content.noindex_action'),
                                  },
                                  {
                                      action: 'index' as const,
                                      label: t('content.index_action'),
                                  },
                              ]
                            : []),
                    ]
                  : []),
              ...(props.can.delete
                  ? [{ action: 'trash' as const, label: t('content.trash') }]
                  : []),
          ],
);

// --- New entry ---------------------------------------------------------------

const isCreating = ref(false);

/** Straight into the editor; until its first save the entry is in no list. */
function create(): void {
    router.post(
        base.value,
        { locale: props.filters.locale },
        {
            onStart: () => (isCreating.value = true),
            onFinish: () => (isCreating.value = false),
        },
    );
}
</script>

<template>
    <div class="space-y-6 px-4 py-6">
        <PageHeader :title="type.plural">
            <div class="flex gap-2">
                <div
                    v-if="languages.length > 1"
                    class="flex rounded-md border"
                    role="group"
                    :aria-label="t('translations.language')"
                >
                    <Button
                        v-for="language in languages"
                        :key="language.code"
                        variant="ghost"
                        class="rounded-none font-mono uppercase first:rounded-l-md last:rounded-r-md"
                        :class="{
                            'bg-accent': filters.locale === language.code,
                        }"
                        :title="language.name"
                        :aria-pressed="filters.locale === language.code"
                        @click="apply({ locale: language.code })"
                    >
                        {{ language.code }}
                    </Button>
                </div>
                <div v-if="type.hierarchical" class="flex rounded-md border">
                    <Button
                        v-for="[view, label] in [
                            ['', t('content.view_list')],
                            ['tree', t('content.view_tree')],
                        ]"
                        :key="view"
                        variant="ghost"
                        as-child
                        class="first:rounded-r-none last:rounded-l-none"
                        :class="{
                            'bg-accent': (view === 'tree') === (tree !== null),
                        }"
                    >
                        <Link
                            :href="urlWith(view)"
                            :aria-current="
                                (view === 'tree') === (tree !== null)
                                    ? 'page'
                                    : undefined
                            "
                        >
                            {{ label }}
                        </Link>
                    </Button>
                </div>
                <Button
                    v-if="can.create"
                    :disabled="isCreating"
                    @click="create"
                >
                    <Plus />
                    {{ t('content.create', { name: type.singular }) }}
                </Button>
            </div>
        </PageHeader>

        <EntryTree
            v-if="tree && tree.length"
            :type="type.key"
            :rows="tree"
            :can-arrange="can.arrange"
        />
        <p v-else-if="tree" class="py-10 text-center text-muted-foreground">
            {{ t('content.empty') }}
        </p>

        <template v-else-if="entries">
            <nav
                class="flex gap-1 overflow-x-auto border-b"
                :aria-label="t('common.status')"
            >
                <button
                    v-for="tab in tabs"
                    :key="tab.status"
                    type="button"
                    class="-mb-px cursor-pointer border-b-2 border-transparent px-3 py-2 text-sm whitespace-nowrap text-muted-foreground hover:text-foreground aria-[current=page]:border-foreground aria-[current=page]:text-foreground"
                    :aria-current="
                        filters.status === tab.status ? 'page' : undefined
                    "
                    @click="apply({ status: tab.status })"
                >
                    {{ tab.label }}
                    <span class="tabular-nums opacity-70">{{ tab.count }}</span>
                </button>
            </nav>

            <div class="flex flex-wrap items-center gap-3">
                <Input
                    v-model="search"
                    type="search"
                    class="w-full sm:w-72"
                    :placeholder="t('content.search')"
                    :aria-label="t('content.search')"
                />
                <NativeSelect
                    v-for="taxonomy in taxonomies.filter(
                        (item) => item.in_sidebar && item.terms.length,
                    )"
                    :key="taxonomy.key"
                    :model-value="
                        taxonomy.terms.some((term) => term.id === filters.term)
                            ? filters.term
                            : ''
                    "
                    :aria-label="taxonomy.plural"
                    :options="[
                        {
                            value: '',
                            label: t('content.all_terms', {
                                name: taxonomy.plural,
                            }),
                        },
                        ...taxonomy.terms.map((term) => ({
                            value: term.id,
                            label: '– '.repeat(term.depth) + term.name,
                        })),
                    ]"
                    @update:model-value="
                        (term) => apply({ term: String(term) })
                    "
                />
                <NativeSelect
                    v-if="authors.length > 1"
                    :model-value="filters.author"
                    :aria-label="t('content.author')"
                    :options="[
                        { value: 0, label: t('content.all_authors') },
                        ...authors.map(({ id, name }) => ({
                            value: id,
                            label: name,
                        })),
                    ]"
                    @update:model-value="
                        (author) => apply({ author: Number(author) })
                    "
                />
                <label
                    v-for="key in ['from', 'to'] as const"
                    :key="key"
                    class="flex items-center gap-2 text-sm text-muted-foreground"
                >
                    {{ t(`content.${key}`) }}
                    <Input
                        type="date"
                        class="w-auto"
                        :model-value="filters[key]"
                        @change="
                            apply({
                                [key]: ($event.target as HTMLInputElement)
                                    .value,
                            })
                        "
                    />
                </label>
                <NativeSelect
                    :model-value="filters.show"
                    :aria-label="t('content.show')"
                    :options="[
                        { value: '', label: t('content.show_all') },
                        {
                            value: 'not_in_menu',
                            label: t('content.show_not_in_menu'),
                        },
                        ...(type.public
                            ? [
                                  {
                                      value: 'noindex',
                                      label: t('content.show_noindex'),
                                  },
                              ]
                            : []),
                    ]"
                    @update:model-value="
                        (show) => apply({ show: String(show) })
                    "
                />
                <Button
                    v-if="isFiltered"
                    variant="ghost"
                    size="sm"
                    @click="clearFilters"
                >
                    {{ t('content.clear_filters') }}
                </Button>
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button variant="outline" size="sm" class="ml-auto">
                            <Columns3 />
                            {{ t('content.columns') }}
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuCheckboxItem
                            v-for="column in allColumns"
                            :key="column.key"
                            :model-value="!hidden.includes(column.key)"
                            @select.prevent="toggleColumn(column.key)"
                        >
                            {{ column.label }}
                        </DropdownMenuCheckboxItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>

            <div
                v-if="selected.length"
                class="flex flex-wrap items-center gap-2 rounded-lg border bg-muted/40 px-3 py-2 text-sm"
                aria-live="polite"
            >
                <span class="mr-2">
                    {{ t('common.selected', { count: selected.length }) }}
                </span>
                <Button
                    v-for="{ action, label } in actions"
                    :key="action"
                    variant="outline"
                    size="sm"
                    @click="run(action, selected)"
                >
                    {{ label }}
                </Button>
            </div>

            <div class="rounded-lg border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead v-if="actions.length" class="w-10 pl-3">
                                <Checkbox
                                    :model-value="allSelected"
                                    :aria-label="t('common.select_all')"
                                    @update:model-value="
                                        (checked) =>
                                            (selected =
                                                checked === true
                                                    ? rows.map((row) => row.id)
                                                    : [])
                                    "
                                />
                            </TableHead>
                            <TableHead
                                v-for="column in [
                                    {
                                        key: 'title',
                                        label: t('content.title'),
                                        sortable: true,
                                    },
                                    {
                                        key: 'status',
                                        label: t('common.status'),
                                        sortable: true,
                                    },
                                    ...visibleColumns,
                                ]"
                                :key="column.key"
                                :aria-sort="
                                    filters.sort !== column.key
                                        ? undefined
                                        : filters.direction === 'asc'
                                          ? 'ascending'
                                          : 'descending'
                                "
                            >
                                <button
                                    v-if="column.sortable"
                                    type="button"
                                    class="inline-flex cursor-pointer items-center gap-1 hover:underline"
                                    @click="sortBy(column.key)"
                                >
                                    {{ column.label }}
                                    <component
                                        :is="
                                            filters.direction === 'asc'
                                                ? ArrowUp
                                                : ArrowDown
                                        "
                                        v-if="filters.sort === column.key"
                                        class="size-3.5"
                                    />
                                </button>
                                <template v-else>{{ column.label }}</template>
                            </TableHead>
                            <TableHead class="w-12">
                                <span class="sr-only">
                                    {{ t('common.actions') }}
                                </span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="rows.length === 0">
                            <TableCell
                                colspan="99"
                                class="py-10 text-center text-muted-foreground"
                            >
                                {{
                                    t(
                                        isFiltered
                                            ? 'content.empty_filtered'
                                            : 'content.empty',
                                    )
                                }}
                            </TableCell>
                        </TableRow>
                        <TableRow v-for="row in rows" :key="row.id">
                            <TableCell v-if="actions.length" class="pl-3">
                                <Checkbox
                                    :model-value="selected.includes(row.id)"
                                    :aria-label="
                                        t('common.select_item', {
                                            name: row.title,
                                        })
                                    "
                                    @update:model-value="
                                        (checked) =>
                                            select(row.id, checked === true)
                                    "
                                />
                            </TableCell>
                            <TableCell
                                class="max-w-md min-w-56 whitespace-normal"
                            >
                                <Link
                                    v-if="row.can_edit"
                                    :href="urls.entry(type.key, row.id)"
                                    class="font-medium underline-offset-4 hover:underline"
                                >
                                    {{ row.title }}
                                </Link>
                                <span v-else class="font-medium">
                                    {{ row.title }}
                                </span>
                                <div class="text-muted-foreground">
                                    {{ row.path }}
                                </div>
                                <TranslationLinks
                                    v-if="languages.length > 1"
                                    :languages="languages"
                                    :current="filters.locale"
                                    :translations="row.translations"
                                    :edit-url="(id) => urls.entry(type.key, id)"
                                    :translate-url="
                                        urls.content(
                                            type.key,
                                            `${row.id}/translate`,
                                        )
                                    "
                                />
                                <div
                                    v-if="row.locked_by || row.has_password"
                                    class="mt-0.5 flex flex-wrap gap-x-3 text-muted-foreground"
                                >
                                    <span v-if="row.locked_by">
                                        {{
                                            t('content.locked', {
                                                name: row.locked_by,
                                            })
                                        }}
                                    </span>
                                    <span
                                        v-if="row.has_password"
                                        class="inline-flex items-center gap-1"
                                    >
                                        <LockKeyhole class="size-3" />
                                        {{ t('content.has_password') }}
                                    </span>
                                </div>
                            </TableCell>
                            <TableCell>
                                <div class="flex items-center gap-1">
                                    <StatusBadge :status="row.status" />
                                    <Button
                                        v-if="
                                            can.publish &&
                                            row.can_edit &&
                                            row.status !== 'trash'
                                        "
                                        variant="ghost"
                                        size="icon-sm"
                                        class="text-muted-foreground"
                                        :title="
                                            row.status === 'published'
                                                ? t('content.to_draft')
                                                : t('content.publish')
                                        "
                                        :aria-label="`${row.status === 'published' ? t('content.to_draft') : t('content.publish')}: ${row.title}`"
                                        @click="
                                            run(
                                                row.status === 'published'
                                                    ? 'draft'
                                                    : 'publish',
                                                [row.id],
                                            )
                                        "
                                    >
                                        <component
                                            :is="
                                                row.status === 'published'
                                                    ? EyeOff
                                                    : Send
                                            "
                                        />
                                    </Button>
                                </div>
                                <div
                                    v-if="row.status === 'scheduled'"
                                    class="mt-0.5 text-xs text-muted-foreground"
                                >
                                    {{ countdown(row.published_at) }}
                                </div>
                                <div
                                    v-if="row.noindex"
                                    class="mt-0.5 inline-flex items-center gap-1 text-xs text-muted-foreground"
                                >
                                    <SearchX class="size-3" />
                                    {{ t('content.noindex_badge') }}
                                </div>
                            </TableCell>
                            <TableCell
                                v-for="column in visibleColumns"
                                :key="column.key"
                                class="tabular-nums"
                            >
                                {{ cell(row, column.key) }}
                            </TableCell>
                            <TableCell>
                                <DropdownMenu
                                    v-if="actions.length || can.create"
                                >
                                    <DropdownMenuTrigger as-child>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            :aria-label="`${t('common.actions')}: ${row.title}`"
                                        >
                                            <Ellipsis />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem
                                            v-if="row.can_edit"
                                            as-child
                                        >
                                            <Link
                                                :href="
                                                    urls.entry(type.key, row.id)
                                                "
                                            >
                                                {{ t('content.edit') }}
                                            </Link>
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            v-if="can.create"
                                            @select="
                                                router.post(
                                                    urls.content(
                                                        type.key,
                                                        `${row.id}/duplicate`,
                                                    ),
                                                )
                                            "
                                        >
                                            {{ t('editor.duplicate') }}
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            v-for="{ action, label } in actions"
                                            :key="action"
                                            :variant="
                                                action === 'delete'
                                                    ? 'destructive'
                                                    : 'default'
                                            "
                                            @select="run(action, [row.id])"
                                        >
                                            {{ label }}
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <Pagination :page="entries" />
        </template>
    </div>
</template>
