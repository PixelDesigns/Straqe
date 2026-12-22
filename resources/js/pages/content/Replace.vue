<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Replace, Search } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import StatusBadge from '@/components/content/StatusBadge.vue';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { confirm } from '@/composables/useConfirm';
import { elementLabel, settingLabel } from '@/builder/labels';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { EntryStatus } from '@/types/content';

const props = defineProps<{
    types: { key: string; label: string }[];
    languages: { code: string; name: string }[];
    parts: string[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('replace.title'), href: urls.contentReplace }],
    },
});

type Where = {
    part: string;
    label?: string;
    element?: string;
    setting?: string;
};
type Found = {
    id: string;
    type: string;
    title: string;
    locale: string;
    status: Exclude<EntryStatus, 'trash'>;
    count: number;
    places: {
        where: Where;
        snippets: { before: string; match: string; after: string }[];
    }[];
};
type Result = { entries: Found[]; total: number; more: boolean };

const form = reactive({
    search: '',
    replace: '',
    case_sensitive: false,
    types: props.types.map((type) => type.key),
    locale: '',
    parts: [...props.parts],
});
const errors = ref<Record<string, string>>({});
const searching = ref(false);
const result = ref<Result | null>(null);
const picked = ref<string[]>([]);
/** The search the preview belongs to: a different one needs a new look. */
const searched = ref('');
const query = computed(() =>
    JSON.stringify([
        form.search,
        form.case_sensitive,
        form.types,
        form.locale,
        form.parts,
    ]),
);
const stale = computed(
    () => result.value !== null && searched.value !== query.value,
);
const typeLabel = computed(
    () =>
        new Map(props.types.map((type) => [type.key, type.label])) as Map<
            string,
            string
        >,
);
const languageOptions = computed(() => [
    { value: '', label: t('replace.all_languages') },
    ...props.languages.map((language) => ({
        value: language.code,
        label: language.name,
    })),
]);

watch(stale, (isStale) => {
    if (isStale) {
        picked.value = [];
    }
});

function toggle(list: string[], value: string, on: boolean): void {
    const index = list.indexOf(value);

    if (on && index === -1) {
        list.push(value);
    } else if (!on && index !== -1) {
        list.splice(index, 1);
    }
}

function body(): Record<string, unknown> {
    return { ...form, locale: form.locale || null };
}

async function find(): Promise<void> {
    searching.value = true;
    errors.value = {};
    const response = await requestJson<Result>(
        'POST',
        `${urls.contentReplace}/search`,
        body(),
    );
    searching.value = false;

    if (!response.ok) {
        errors.value = Object.fromEntries(
            Object.entries(response.errors).map(([key, list]) => [
                key,
                list[0] ?? '',
            ]),
        );

        return;
    }

    result.value = response.data;
    searched.value = query.value;
    picked.value = response.data.entries.map((entry) => entry.id);
}

async function run(): Promise<void> {
    const count = picked.value.length;

    if (
        !(await confirm({
            title: t('replace.confirm_title'),
            text: t(
                form.replace === ''
                    ? 'replace.confirm_text_empty'
                    : 'replace.confirm_text',
                { count, search: form.search, replace: form.replace },
            ),
            button: t('replace.confirm'),
        }))
    ) {
        return;
    }

    router.post(
        urls.contentReplace,
        { ...body(), ids: picked.value },
        { preserveScroll: true, onSuccess: () => void find() },
    );
}

const partLabels: Record<string, string> = {
    title: t('replace.parts.title'),
    fields: t('replace.parts.fields'),
    blocks: t('replace.parts.blocks'),
    seo: t('replace.parts.seo'),
};
const seoLabels: Record<string, string> = {
    title: t('replace.seo.title'),
    description: t('replace.seo.description'),
};

function where(place: Where): string {
    switch (place.part) {
        case 'fields':
            return place.label ?? t('replace.parts.fields');
        case 'seo':
            return seoLabels[place.setting ?? 'title'] ?? place.part;
        case 'blocks':
            return [
                elementLabel(place.element ?? ''),
                settingLabel(place.setting ?? ''),
            ].join(' – ');
        default:
            return partLabels[place.part] ?? place.part;
    }
}
</script>

<template>
    <div class="max-w-5xl space-y-8 px-4 py-6">
        <PageHeader
            :title="t('replace.title')"
            :description="t('replace.description')"
        />

        <form class="space-y-5 rounded-lg border p-5" @submit.prevent="find">
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    :label="t('replace.search')"
                    :error="errors.search"
                    v-slot="{ field }"
                >
                    <Input v-bind="field" v-model="form.search" required />
                </FormField>
                <FormField
                    :label="t('replace.replace')"
                    :help="t('replace.replace_help')"
                    :error="errors.replace"
                    v-slot="{ field }"
                >
                    <Input v-bind="field" v-model="form.replace" />
                </FormField>
            </div>
            <Label class="flex items-center gap-2 font-normal">
                <Checkbox v-model="form.case_sensitive" />
                {{ t('replace.case_sensitive') }}
            </Label>

            <fieldset class="space-y-2">
                <legend class="text-sm font-medium">
                    {{ t('replace.where') }}
                </legend>
                <div class="flex flex-wrap gap-x-5 gap-y-2">
                    <Label
                        v-for="part in parts"
                        :key="part"
                        class="flex items-center gap-2 font-normal"
                    >
                        <Checkbox
                            :model-value="form.parts.includes(part)"
                            @update:model-value="
                                (on) => toggle(form.parts, part, on === true)
                            "
                        />
                        {{ partLabels[part] ?? part }}
                    </Label>
                </div>
                <p v-if="errors.parts" class="text-sm text-destructive">
                    {{ errors.parts }}
                </p>
            </fieldset>

            <fieldset class="space-y-2">
                <legend class="text-sm font-medium">
                    {{ t('replace.types') }}
                </legend>
                <div class="flex flex-wrap gap-x-5 gap-y-2">
                    <Label class="flex items-center gap-2 font-medium">
                        <Checkbox
                            :model-value="form.types.length === types.length"
                            @update:model-value="
                                (on) =>
                                    (form.types =
                                        on === true
                                            ? types.map((type) => type.key)
                                            : [])
                            "
                        />
                        {{ t('replace.all_types') }}
                    </Label>
                    <Label
                        v-for="type in types"
                        :key="type.key"
                        class="flex items-center gap-2 font-normal"
                    >
                        <Checkbox
                            :model-value="form.types.includes(type.key)"
                            @update:model-value="
                                (on) =>
                                    toggle(form.types, type.key, on === true)
                            "
                        />
                        {{ type.label }}
                    </Label>
                </div>
                <p v-if="errors.types" class="text-sm text-destructive">
                    {{ errors.types }}
                </p>
            </fieldset>

            <FormField
                v-if="languages.length"
                :label="t('replace.language')"
                class="max-w-xs"
                v-slot="{ field }"
            >
                <NativeSelect
                    v-bind="field"
                    v-model="form.locale"
                    :options="languageOptions"
                />
            </FormField>

            <Button type="submit" :disabled="searching">
                <Spinner v-if="searching" />
                <Search v-else />
                {{ t('replace.find') }}
            </Button>
        </form>

        <section v-if="result" class="space-y-4" aria-live="polite">
            <p v-if="!result.entries.length" class="text-sm">
                {{ t('replace.nothing') }}
            </p>
            <template v-else>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-sm font-medium">
                            {{
                                t('replace.found', {
                                    count: result.total,
                                    entries: result.entries.length,
                                })
                            }}
                        </p>
                        <p
                            v-if="result.more"
                            class="text-sm text-muted-foreground"
                        >
                            {{ t('replace.more') }}
                        </p>
                        <p
                            v-if="stale"
                            role="alert"
                            class="text-sm text-destructive"
                        >
                            {{ t('replace.changed') }}
                        </p>
                    </div>
                    <div class="flex items-center gap-4">
                        <Label class="flex items-center gap-2 font-normal">
                            <Checkbox
                                :model-value="
                                    picked.length === result.entries.length
                                "
                                @update:model-value="
                                    (on) =>
                                        (picked =
                                            on === true && result
                                                ? result.entries.map(
                                                      (entry) => entry.id,
                                                  )
                                                : [])
                                "
                            />
                            {{ t('replace.select_all') }}
                        </Label>
                        <Button
                            type="button"
                            :disabled="!picked.length || stale"
                            @click="run"
                        >
                            <Replace />
                            {{ t('replace.run', { count: picked.length }) }}
                        </Button>
                    </div>
                </div>

                <ul class="divide-y rounded-lg border">
                    <li
                        v-for="entry in result.entries"
                        :key="entry.id"
                        class="flex gap-3 px-4 py-3"
                    >
                        <Checkbox
                            class="mt-1"
                            :aria-label="entry.title"
                            :model-value="picked.includes(entry.id)"
                            @update:model-value="
                                (on) => toggle(picked, entry.id, on === true)
                            "
                        />
                        <div class="min-w-0 flex-1 space-y-2">
                            <div
                                class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm"
                            >
                                <Link
                                    :href="urls.entry(entry.type, entry.id)"
                                    class="font-medium hover:underline"
                                >
                                    {{ entry.title }}
                                </Link>
                                <span class="text-muted-foreground">
                                    {{
                                        typeLabel.get(entry.type) ?? entry.type
                                    }}
                                </span>
                                <span
                                    v-if="languages.length"
                                    class="text-xs text-muted-foreground uppercase"
                                >
                                    {{ entry.locale }}
                                </span>
                                <StatusBadge :status="entry.status" />
                                <span class="text-muted-foreground">
                                    {{
                                        t('replace.matches', {
                                            count: entry.count,
                                        })
                                    }}
                                </span>
                            </div>
                            <dl class="space-y-1.5 text-sm">
                                <div
                                    v-for="(place, index) in entry.places"
                                    :key="index"
                                    class="grid gap-x-3 sm:grid-cols-[12rem_1fr]"
                                >
                                    <dt class="text-muted-foreground">
                                        {{ where(place.where) }}
                                    </dt>
                                    <dd class="min-w-0 space-y-0.5">
                                        <p
                                            v-for="(
                                                snippet, n
                                            ) in place.snippets"
                                            :key="n"
                                            class="break-words"
                                        >
                                            {{ snippet.before
                                            }}<del
                                                class="rounded-sm bg-destructive/15 px-0.5 text-destructive"
                                                >{{ snippet.match }}</del
                                            ><ins
                                                v-if="form.replace"
                                                class="rounded-sm bg-emerald-500/15 px-0.5 text-emerald-700 no-underline dark:text-emerald-400"
                                                >{{ form.replace }}</ins
                                            >{{ snippet.after }}
                                        </p>
                                    </dd>
                                </div>
                            </dl>
                        </div>
                    </li>
                </ul>
            </template>
        </section>
    </div>
</template>
