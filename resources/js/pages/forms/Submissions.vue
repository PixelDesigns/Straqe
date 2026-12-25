<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Download, Paperclip, Pencil, Search, Star } from '@lucide/vue';
import { computed, ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import { t, type TranslationKey } from '@/lib/i18n';
import { urls } from '@/lib/urls';

type Row = {
    id: string;
    created_at: string;
    read: boolean;
    starred: boolean;
    files: number;
    locale: string | null;
    payment: { status: string; amount: string } | null;
    values: Record<string, string>;
};

const props = defineProps<{
    form: {
        id: string;
        name: string;
        columns: { key: string; label: string }[];
    };
    submissions: {
        data: Row[];
        links: { prev: string | null; next: string | null };
        total: number;
        from: number | null;
        to: number | null;
    };
    filters: { filter: 'all' | 'unread' | 'starred'; q: string };
    unread: number;
    canManage: boolean;
    /** The form has translations: their sends are listed here too. */
    multilingual: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('forms.title'), href: urls.forms }],
    },
});

const formats = useFormats();
const query = ref(props.filters.q);
const selected = ref<string[]>([]);
// The first three fields tell most sends apart: name, e-mail, subject.
const shown = computed(() => props.form.columns.slice(0, 3));
const allSelected = computed(
    () =>
        props.submissions.data.length > 0 &&
        selected.value.length === props.submissions.data.length,
);

function load(changes: Partial<{ filter: string; q: string }>): void {
    router.get(
        urls.formSubmissions(props.form.id),
        { filter: props.filters.filter, q: query.value, ...changes },
        { preserveState: true, replace: true },
    );
}

function toggle(id: string, on: boolean): void {
    selected.value = on
        ? [...selected.value, id]
        : selected.value.filter((item) => item !== id);
}

function star(row: Row): void {
    router.put(
        urls.submission(row.id),
        { starred: !row.starred },
        { preserveScroll: true, preserveState: true },
    );
}

async function remove(): Promise<void> {
    if (
        await confirm({
            title: t('forms.delete_submissions_title'),
            text: t('forms.delete_submissions_text', {
                count: String(selected.value.length),
            }),
            button: t('common.delete'),
            destructive: true,
        })
    ) {
        router.delete(urls.formSubmissions(props.form.id), {
            data: { ids: selected.value },
            onSuccess: () => (selected.value = []),
        });
    }
}
</script>

<template>
    <div class="max-w-6xl space-y-5 px-4 py-6">
        <PageHeader
            :title="form.name"
            :description="t('forms.submissions_description')"
        >
            <div class="flex gap-2">
                <Button v-if="canManage" variant="outline" as-child>
                    <Link :href="urls.formEdit(form.id)"
                        ><Pencil />{{ t('forms.edit_form') }}</Link
                    >
                </Button>
                <Button variant="outline" as-child>
                    <a :href="urls.formExport(form.id)"
                        ><Download />{{ t('forms.export.button') }}</a
                    >
                </Button>
            </div>
        </PageHeader>

        <div class="flex flex-wrap items-center gap-3">
            <div
                class="flex gap-1 rounded-lg bg-muted p-1"
                role="tablist"
                :aria-label="t('forms.filter')"
            >
                <button
                    v-for="item in ['all', 'unread', 'starred'] as const"
                    :key="item"
                    type="button"
                    role="tab"
                    :aria-selected="filters.filter === item"
                    class="rounded-md px-3 py-1 text-sm text-muted-foreground hover:text-foreground"
                    :class="{
                        'bg-background text-foreground shadow-sm':
                            filters.filter === item,
                    }"
                    @click="load({ filter: item })"
                >
                    {{ t(`forms.filters.${item}`) }}
                    <span
                        v-if="item === 'unread' && unread"
                        class="ml-1 tabular-nums"
                        >({{ unread }})</span
                    >
                </button>
            </div>
            <form
                class="relative max-w-xs flex-1"
                role="search"
                @submit.prevent="load({ q: query })"
            >
                <Search
                    class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="query"
                    type="search"
                    class="pl-8"
                    :placeholder="t('forms.search')"
                    :aria-label="t('forms.search')"
                />
            </form>
            <Button
                v-if="selected.length"
                variant="destructive"
                class="ml-auto"
                @click="remove"
            >
                {{
                    t('forms.delete_selected', {
                        count: String(selected.length),
                    })
                }}
            </Button>
        </div>

        <p
            v-if="submissions.data.length === 0"
            class="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            {{
                filters.q || filters.filter !== 'all'
                    ? t('forms.no_match')
                    : t('forms.no_submissions')
            }}
        </p>
        <Table v-else>
            <TableHeader>
                <TableRow>
                    <TableHead class="w-10">
                        <Checkbox
                            :model-value="allSelected"
                            :aria-label="t('forms.select_all')"
                            @update:model-value="
                                selected =
                                    $event === true
                                        ? submissions.data.map((row) => row.id)
                                        : []
                            "
                        />
                    </TableHead>
                    <TableHead class="w-10"
                        ><span class="sr-only">{{
                            t('forms.star')
                        }}</span></TableHead
                    >
                    <TableHead>{{ t('forms.export.date') }}</TableHead>
                    <TableHead v-if="multilingual">{{
                        t('translations.language')
                    }}</TableHead>
                    <TableHead v-for="column in shown" :key="column.key">{{
                        column.label
                    }}</TableHead>
                    <TableHead class="w-10"
                        ><span class="sr-only">{{
                            t('forms.mail_files')
                        }}</span></TableHead
                    >
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow
                    v-for="row in submissions.data"
                    :key="row.id"
                    :class="{ 'font-semibold': !row.read }"
                >
                    <TableCell>
                        <Checkbox
                            :model-value="selected.includes(row.id)"
                            :aria-label="t('forms.select')"
                            @update:model-value="
                                toggle(row.id, $event === true)
                            "
                        />
                    </TableCell>
                    <TableCell>
                        <button
                            type="button"
                            class="flex size-7 items-center justify-center rounded text-muted-foreground hover:text-foreground"
                            :aria-label="t('forms.star')"
                            :aria-pressed="row.starred"
                            @click="star(row)"
                        >
                            <Star
                                class="size-4"
                                :class="{
                                    'fill-amber-400 text-amber-500':
                                        row.starred,
                                }"
                            />
                        </button>
                    </TableCell>
                    <TableCell class="whitespace-nowrap">
                        <Link
                            :href="urls.submission(row.id)"
                            class="hover:underline"
                            >{{ formats.dateTime(row.created_at) }}</Link
                        >
                        <Badge
                            v-if="row.payment"
                            class="ml-2"
                            :variant="
                                row.payment.status === 'paid'
                                    ? 'default'
                                    : 'secondary'
                            "
                            >{{ row.payment.amount }} ·
                            {{
                                t(
                                    `payments.statuses.${row.payment.status}` as TranslationKey,
                                )
                            }}</Badge
                        >
                    </TableCell>
                    <TableCell
                        v-if="multilingual"
                        class="font-mono text-xs text-muted-foreground uppercase"
                        >{{ row.locale ?? '' }}</TableCell
                    >
                    <TableCell
                        v-for="column in shown"
                        :key="column.key"
                        class="max-w-56 truncate"
                        >{{ row.values[column.key] ?? '' }}</TableCell
                    >
                    <TableCell>
                        <Paperclip
                            v-if="row.files"
                            class="size-4 text-muted-foreground"
                            :aria-label="t('forms.mail_files')"
                        />
                    </TableCell>
                </TableRow>
            </TableBody>
        </Table>

        <div
            v-if="submissions.total > 0"
            class="flex items-center justify-between text-sm text-muted-foreground"
        >
            <span>{{
                t('forms.showing', {
                    from: String(submissions.from ?? 0),
                    to: String(submissions.to ?? 0),
                    total: String(submissions.total),
                })
            }}</span>
            <div class="flex gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="!submissions.links.prev"
                    @click="
                        submissions.links.prev &&
                        router.get(submissions.links.prev)
                    "
                    >{{ t('forms.previous') }}</Button
                >
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="!submissions.links.next"
                    @click="
                        submissions.links.next &&
                        router.get(submissions.links.next)
                    "
                    >{{ t('forms.next') }}</Button
                >
            </div>
        </div>
    </div>
</template>
