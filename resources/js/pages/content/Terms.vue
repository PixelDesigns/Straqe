<script setup lang="ts">
import { Link, router, setLayoutProps } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import FieldList from '@/components/fields/FieldList.vue';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import TranslationLinks from '@/components/content/TranslationLinks.vue';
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
import { provideEditorContext } from '@/composables/useEditorContext';
import { useNestedForm } from '@/composables/useNestedForm';
import { t } from '@/lib/i18n';
import { branchIds } from '@/lib/tree';
import { urls } from '@/lib/urls';
import type { FieldDefinition, FieldValues } from '@/types/content';
import type { MediaSummary } from '@/types/media';

type TermRow = {
    id: string;
    name: string;
    slug: string;
    parent_id: string | null;
    description: string | null;
    fields: FieldValues;
    entries_count: number;
    depth: number;
    translations: Record<string, string>;
};

const props = defineProps<{
    taxonomy: {
        key: string;
        singular: string;
        plural: string;
        hierarchical: boolean;
        fields: FieldDefinition[];
    };
    defaults: FieldValues;
    terms: TermRow[];
    media: Record<string, MediaSummary>;
    locale: string;
    /** Empty on a one-language site. */
    languages: { code: string; name: string }[];
}>();

function inLanguage(code: string): string {
    return code === props.languages[0]?.code
        ? urls.terms(props.taxonomy.key)
        : `${urls.terms(props.taxonomy.key)}?locale=${code}`;
}

setLayoutProps({
    breadcrumbs: [
        { title: props.taxonomy.plural, href: urls.terms(props.taxonomy.key) },
    ],
});
provideEditorContext({ linked: {}, media: { ...props.media }, taxonomies: [] });

const open = ref(false);
const edited = ref<TermRow | null>(null);
type TermFormData = Pick<
    TermRow,
    'name' | 'slug' | 'parent_id' | 'description' | 'fields'
> & { locale: string };

const emptyForm = (): TermFormData => ({
    name: '',
    slug: '',
    parent_id: null,
    description: null,
    fields: props.defaults,
    locale: props.locale,
});
const {
    data: form,
    isSaving,
    errors,
    reset,
    submit,
} = useNestedForm<TermFormData>(emptyForm());

// A term cannot be moved below itself.
const parents = computed(() => {
    const excluded = edited.value
        ? branchIds(props.terms, edited.value.id)
        : [];

    return props.terms.filter((term) => !excluded.includes(term.id));
});

function edit(term: TermRow | null): void {
    edited.value = term;
    reset(
        term
            ? {
                  name: term.name,
                  slug: term.slug,
                  parent_id: term.parent_id,
                  description: term.description,
                  fields: term.fields,
                  locale: props.locale,
              }
            : emptyForm(),
    );
    open.value = true;
}

function save(): void {
    const term = edited.value;

    submit(
        term ? 'put' : 'post',
        term
            ? urls.term(props.taxonomy.key, term.id)
            : urls.terms(props.taxonomy.key),
        {
            onSuccess: () => {
                open.value = false;
            },
        },
    );
}

async function remove(term: TermRow): Promise<void> {
    if (
        await confirm({
            title: t('terms.delete_title', { name: term.name }),
            text: t('terms.delete_text', { count: term.entries_count }),
            button: t('common.delete'),
            destructive: true,
        })
    ) {
        router.delete(urls.term(props.taxonomy.key, term.id), {
            preserveScroll: true,
        });
    }
}
</script>

<template>
    <div class="space-y-6 px-4 py-6">
        <PageHeader :title="taxonomy.plural">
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
                        as-child
                        class="rounded-none font-mono uppercase first:rounded-l-md last:rounded-r-md"
                        :class="{ 'bg-accent': locale === language.code }"
                    >
                        <Link
                            :href="inLanguage(language.code)"
                            :title="language.name"
                            :aria-current="
                                locale === language.code ? 'page' : undefined
                            "
                            >{{ language.code }}</Link
                        >
                    </Button>
                </div>
                <Button @click="edit(null)">
                    <Plus />
                    {{ t('terms.create', { name: taxonomy.singular }) }}
                </Button>
            </div>
        </PageHeader>

        <div class="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ t('common.name') }}</TableHead>
                        <TableHead>{{ t('terms.slug') }}</TableHead>
                        <TableHead>{{ t('terms.count') }}</TableHead>
                        <TableHead class="w-24">
                            <span class="sr-only">
                                {{ t('common.actions') }}
                            </span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-if="terms.length === 0">
                        <TableCell
                            colspan="4"
                            class="py-10 text-center text-muted-foreground"
                        >
                            {{ t('terms.empty') }}
                        </TableCell>
                    </TableRow>
                    <TableRow v-for="term in terms" :key="term.id">
                        <TableCell
                            class="font-medium"
                            :style="{
                                paddingLeft: `${term.depth * 1.5 + 0.5}rem`,
                            }"
                        >
                            {{ term.name }}
                            <TranslationLinks
                                v-if="languages.length > 1"
                                :languages="languages"
                                :current="locale"
                                :translations="term.translations"
                                :edit-url="() => ''"
                                :translate-url="`${urls.term(taxonomy.key, term.id)}/translate`"
                                :open-url="inLanguage"
                            />
                        </TableCell>
                        <TableCell class="text-muted-foreground">
                            {{ term.slug }}
                        </TableCell>
                        <TableCell class="tabular-nums">
                            {{ term.entries_count }}
                        </TableCell>
                        <TableCell class="text-right whitespace-nowrap">
                            <Button
                                variant="ghost"
                                size="icon"
                                :aria-label="`${t('common.edit')}: ${term.name}`"
                                @click="edit(term)"
                            >
                                <Pencil />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                :aria-label="`${t('common.delete')}: ${term.name}`"
                                @click="remove(term)"
                            >
                                <Trash2 />
                            </Button>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
    </div>

    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90svh] overflow-y-auto sm:max-w-lg">
            <form class="space-y-6" @submit.prevent="save">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            t(edited ? 'terms.edit' : 'terms.create', {
                                name: edited?.name ?? taxonomy.singular,
                            })
                        }}
                    </DialogTitle>
                    <DialogDescription class="sr-only">
                        {{ taxonomy.plural }}
                    </DialogDescription>
                </DialogHeader>
                <FormField
                    :label="t('common.name')"
                    :error="errors.name"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="form.name"
                        required
                        maxlength="255"
                        autocomplete="off"
                    />
                </FormField>
                <FormField
                    :label="t('terms.slug')"
                    :help="t('editor.slug_help')"
                    :error="errors.slug"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="form.slug"
                        maxlength="200"
                        autocomplete="off"
                    />
                </FormField>
                <FormField
                    v-if="taxonomy.hierarchical"
                    :label="t('terms.parent')"
                    :error="errors.parent_id"
                    v-slot="{ field }"
                >
                    <NativeSelect
                        v-bind="field"
                        :model-value="form.parent_id ?? ''"
                        :options="[
                            { value: '', label: t('editor.no_parent') },
                            ...parents.map((term) => ({
                                value: term.id,
                                label: '– '.repeat(term.depth) + term.name,
                            })),
                        ]"
                        @update:model-value="
                            (id) => (form.parent_id = String(id) || null)
                        "
                    />
                </FormField>
                <FormField
                    :label="t('terms.description')"
                    :error="errors.description"
                    v-slot="{ field }"
                >
                    <textarea
                        v-bind="field"
                        v-model="form.description"
                        rows="3"
                        class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    />
                </FormField>
                <FieldList
                    v-if="taxonomy.fields.length"
                    v-model="form.fields"
                    :fields="taxonomy.fields"
                    path="fields"
                    :errors="errors"
                />
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                    >
                        {{ t('common.cancel') }}
                    </Button>
                    <Button type="submit" :disabled="isSaving">
                        {{ t('common.save') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
