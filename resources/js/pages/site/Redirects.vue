<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { FileUp, Pencil, Plus, Trash2 } from '@lucide/vue';
import { onBeforeUnmount, ref } from 'vue';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('redirects.title'), href: urls.redirects }],
    },
});

type Rule = {
    id: string;
    source: string;
    target: string;
    status: number;
    hits: number;
    last_hit_at: string | null;
};
type Missing = {
    path: string;
    hits: number;
    referer: string | null;
    first_seen_at: string;
    last_seen_at: string;
};

defineProps<{ rules: Rule[]; notFound: Missing[] }>();

const formats = useFormats();
const editing = ref<Rule | null>(null);
const open = ref(false);
const form = useForm({ source: '', target: '', status: 301 });

function openForm(rule: Rule | null, source = ''): void {
    editing.value = rule;
    form.clearErrors();
    form.source = rule?.source ?? source;
    form.target = rule?.target ?? '';
    form.status = rule?.status ?? 301;
    open.value = true;
}

function save(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    };

    if (editing.value) {
        form.put(urls.redirect(editing.value.id), options);
    } else {
        form.post(urls.redirects, options);
    }
}

async function remove(rule: Rule): Promise<void> {
    if (
        await confirm({
            title: t('redirects.delete_title'),
            text: t('redirects.delete_text', { source: rule.source }),
            button: t('common.delete'),
            destructive: true,
        })
    ) {
        router.delete(urls.redirect(rule.id), { preserveScroll: true });
    }
}

// CSV import (M13.1): the rows left out come back once, as flash data.
const fileInput = ref<HTMLInputElement | null>(null);
const importing = ref(false);
const problems = ref<string[]>([]);
const importError = ref<string | null>(null);
const stop = router.on('flash', (event) => {
    const lines = (event as CustomEvent).detail?.flash?.redirectImport;

    if (Array.isArray(lines)) {
        problems.value = lines.filter(
            (line): line is string => typeof line === 'string',
        );
    }
});
onBeforeUnmount(stop);

function upload(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (!file) {
        return;
    }

    importing.value = true;
    importError.value = null;
    problems.value = [];
    router.post(
        urls.redirectsImport,
        { file },
        {
            forceFormData: true,
            preserveScroll: true,
            onError: (errors) => (importError.value = errors.file ?? null),
            onFinish: () => {
                importing.value = false;
                input.value = '';
            },
        },
    );
}

function forget(path = ''): void {
    router.delete(urls.notFound, { data: { path }, preserveScroll: true });
}

const date = (iso: string | null): string =>
    iso ? formats.dateTime(iso) : '—';
</script>

<template>
    <div class="max-w-5xl space-y-8 px-4 py-6">
        <PageHeader
            :title="t('redirects.title')"
            :description="t('redirects.description')"
        >
            <div class="flex flex-wrap gap-2">
                <Button
                    variant="outline"
                    :disabled="importing"
                    :title="t('redirects.import_help')"
                    @click="fileInput?.click()"
                >
                    <FileUp />
                    {{ t('redirects.import') }}
                </Button>
                <input
                    ref="fileInput"
                    type="file"
                    accept=".csv,text/csv,text/plain"
                    class="hidden"
                    @change="upload"
                />
                <Button @click="openForm(null)">
                    <Plus />
                    {{ t('redirects.new') }}
                </Button>
            </div>
        </PageHeader>

        <p v-if="importError" role="alert" class="text-sm text-destructive">
            {{ importError }}
        </p>
        <div
            v-if="problems.length"
            role="status"
            class="rounded-lg border px-4 py-3 text-sm"
        >
            <p class="font-medium">{{ t('redirects.import_problems') }}</p>
            <ul class="mt-1 list-disc pl-5 text-muted-foreground">
                <li v-for="line in problems" :key="line">{{ line }}</li>
            </ul>
        </div>

        <section class="space-y-3">
            <h2 class="text-sm font-semibold">{{ t('redirects.rules') }}</h2>
            <div class="rounded-lg border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{{ t('redirects.source') }}</TableHead>
                            <TableHead>{{ t('redirects.target') }}</TableHead>
                            <TableHead class="w-20">{{
                                t('redirects.status')
                            }}</TableHead>
                            <TableHead class="w-24 text-right">{{
                                t('redirects.hits')
                            }}</TableHead>
                            <TableHead class="w-44">{{
                                t('redirects.last_hit')
                            }}</TableHead>
                            <TableHead class="w-20" />
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="rule in rules" :key="rule.id">
                            <TableCell
                                class="max-w-64 truncate font-mono text-xs"
                                >{{ rule.source }}</TableCell
                            >
                            <TableCell
                                class="max-w-64 truncate font-mono text-xs"
                                >{{ rule.target }}</TableCell
                            >
                            <TableCell>{{ rule.status }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{
                                rule.hits
                            }}</TableCell>
                            <TableCell class="text-muted-foreground">{{
                                date(rule.last_hit_at)
                            }}</TableCell>
                            <TableCell class="text-right">
                                <Button
                                    variant="ghost"
                                    size="icon-sm"
                                    :aria-label="t('redirects.edit')"
                                    @click="openForm(rule)"
                                >
                                    <Pencil />
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon-sm"
                                    :aria-label="t('common.delete')"
                                    @click="remove(rule)"
                                >
                                    <Trash2 />
                                </Button>
                            </TableCell>
                        </TableRow>
                        <TableRow v-if="rules.length === 0">
                            <TableCell
                                colspan="6"
                                class="py-6 text-center text-muted-foreground"
                            >
                                {{ t('redirects.no_rules') }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
            <p class="text-xs text-muted-foreground">
                {{ t('redirects.automatic') }}
            </p>
        </section>

        <section class="space-y-3">
            <div class="flex items-center gap-3">
                <h2 class="text-sm font-semibold">
                    {{ t('redirects.not_found') }}
                </h2>
                <Button
                    v-if="notFound.length"
                    variant="ghost"
                    size="sm"
                    class="ml-auto"
                    @click="forget()"
                >
                    {{ t('redirects.clear_log') }}
                </Button>
            </div>
            <p class="text-xs text-muted-foreground">
                {{ t('redirects.not_found_help') }}
            </p>
            <div class="rounded-lg border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{{ t('redirects.address') }}</TableHead>
                            <TableHead class="w-24 text-right">{{
                                t('redirects.count')
                            }}</TableHead>
                            <TableHead class="w-44">{{
                                t('redirects.last_seen')
                            }}</TableHead>
                            <TableHead>{{ t('redirects.referer') }}</TableHead>
                            <TableHead class="w-40" />
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="row in notFound" :key="row.path">
                            <TableCell
                                class="max-w-72 truncate font-mono text-xs"
                                >{{ row.path }}</TableCell
                            >
                            <TableCell class="text-right tabular-nums">{{
                                row.hits
                            }}</TableCell>
                            <TableCell class="text-muted-foreground">{{
                                date(row.last_seen_at)
                            }}</TableCell>
                            <TableCell
                                class="max-w-48 truncate text-xs text-muted-foreground"
                                >{{ row.referer ?? '—' }}</TableCell
                            >
                            <TableCell class="text-right">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    @click="openForm(null, row.path)"
                                >
                                    {{ t('redirects.make') }}
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon-sm"
                                    :aria-label="t('common.delete')"
                                    @click="forget(row.path)"
                                >
                                    <Trash2 />
                                </Button>
                            </TableCell>
                        </TableRow>
                        <TableRow v-if="notFound.length === 0">
                            <TableCell
                                colspan="5"
                                class="py-6 text-center text-muted-foreground"
                            >
                                {{ t('redirects.no_not_found') }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
        </section>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-lg">
                <form class="grid gap-4" @submit.prevent="save">
                    <DialogHeader>
                        <DialogTitle>{{
                            t(editing ? 'redirects.edit' : 'redirects.new')
                        }}</DialogTitle>
                        <DialogDescription>{{
                            t('redirects.form_help')
                        }}</DialogDescription>
                    </DialogHeader>
                    <FormField
                        :label="t('redirects.source')"
                        :help="t('redirects.source_help')"
                        :error="form.errors.source"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="form.source"
                            placeholder="/regi-oldal"
                            spellcheck="false"
                            required
                        />
                    </FormField>
                    <FormField
                        :label="t('redirects.target')"
                        :help="t('redirects.target_help')"
                        :error="form.errors.target"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="form.target"
                            placeholder="/uj-oldal"
                            spellcheck="false"
                            required
                        />
                    </FormField>
                    <FormField
                        :label="t('redirects.status')"
                        :error="form.errors.status"
                        v-slot="{ field }"
                    >
                        <NativeSelect
                            v-bind="field"
                            v-model="form.status"
                            :options="[
                                { value: 301, label: t('redirects.permanent') },
                                { value: 302, label: t('redirects.temporary') },
                            ]"
                        />
                    </FormField>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="open = false"
                            >{{ t('common.cancel') }}</Button
                        >
                        <Button type="submit" :disabled="form.processing">{{
                            t('common.save')
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
