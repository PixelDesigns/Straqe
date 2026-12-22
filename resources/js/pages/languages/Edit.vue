<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Plus, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

type Language = { code: string; name: string; entries: number };

const props = defineProps<{
    default: { code: string; name: string };
    selected: string[];
    available: Language[];
    /** The lists and their own address parts in the further languages (M13.3). */
    lists: { key: string; label: string; prefix: string }[];
    prefixes: Record<string, Record<string, string>>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('languages.title'), href: urls.languages }],
    },
});

const others = ref<string[]>([...props.selected]);
const adding = ref<string | number>('');
const saving = ref(false);
const byCode = computed(
    () => new Map(props.available.map((language) => [language.code, language])),
);
const addable = computed(() =>
    props.available.filter((language) => !others.value.includes(language.code)),
);
const dirty = computed(
    () => JSON.stringify(others.value) !== JSON.stringify(props.selected),
);

function add(): void {
    if (adding.value) {
        others.value.push(String(adding.value));
        adding.value = '';
    }
}

function move(index: number, step: number): void {
    others.value.splice(index + step, 0, ...others.value.splice(index, 1));
}

// Only the languages saved count: a new one has no pages yet.
const prefixForm = useForm({
    prefixes: Object.fromEntries(
        props.lists.map((list) => [
            list.key,
            Object.fromEntries(
                props.selected.map((code) => [
                    code,
                    props.prefixes[list.key]?.[code] ?? '',
                ]),
            ),
        ]),
    ) as Record<string, Record<string, string>>,
});
const prefixError = (key: string, code: string): string | undefined =>
    (prefixForm.errors as Record<string, string | undefined>)[
        `prefixes.${key}.${code}`
    ];

const bare = (prefix: string): string => prefix.replace(/^\//, '');

function setPrefix(key: string, code: string, value: string): void {
    prefixForm.prefixes[key] = { ...prefixForm.prefixes[key], [code]: value };
}

function savePrefixes(): void {
    prefixForm.put(urls.languagePrefixes, { preserveScroll: true });
}

function save(): void {
    saving.value = true;
    router.put(
        urls.languages,
        { others: others.value },
        { preserveScroll: true, onFinish: () => (saving.value = false) },
    );
}
</script>

<template>
    <div class="max-w-2xl space-y-6 px-4 py-6">
        <PageHeader
            :title="t('languages.title')"
            :description="t('languages.description')"
        />

        <section class="space-y-3 rounded-xl border bg-card p-5">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="font-medium">{{ props.default.name }}</p>
                    <p class="text-sm text-muted-foreground">
                        {{ t('languages.default_help') }}
                    </p>
                </div>
                <span
                    class="rounded-full bg-primary px-2 py-0.5 text-xs font-medium text-primary-foreground"
                    >{{ t('languages.default') }}</span
                >
            </div>
        </section>

        <section class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="text-sm font-semibold">{{ t('languages.others') }}</h2>
            <p v-if="others.length === 0" class="text-sm text-muted-foreground">
                {{ t('languages.none') }}
            </p>
            <ol v-else class="divide-y rounded-md border">
                <li
                    v-for="(code, index) in others"
                    :key="code"
                    class="flex items-center gap-2 px-3 py-2"
                >
                    <span
                        class="w-8 font-mono text-xs text-muted-foreground uppercase"
                        >{{ code }}</span
                    >
                    <span class="flex-1 text-sm">{{
                        byCode.get(code)?.name ?? code
                    }}</span>
                    <span
                        v-if="byCode.get(code)?.entries"
                        class="text-xs text-muted-foreground"
                        >{{
                            t('languages.entries', {
                                count: String(byCode.get(code)?.entries ?? 0),
                            })
                        }}</span
                    >
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-7"
                        :aria-label="t('menus.moves.up')"
                        :disabled="index === 0"
                        @click="move(index, -1)"
                        ><ArrowUp class="size-4"
                    /></Button>
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-7"
                        :aria-label="t('menus.moves.down')"
                        :disabled="index === others.length - 1"
                        @click="move(index, 1)"
                        ><ArrowDown class="size-4"
                    /></Button>
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-7 hover:text-destructive"
                        :aria-label="t('languages.remove')"
                        @click="others.splice(index, 1)"
                        ><X class="size-4"
                    /></Button>
                </li>
            </ol>
            <form class="flex gap-2" @submit.prevent="add">
                <NativeSelect
                    v-model="adding"
                    class="flex-1"
                    :aria-label="t('languages.add')"
                    :options="[
                        { value: '', label: t('languages.choose') },
                        ...addable.map((language) => ({
                            value: language.code,
                            label: language.name,
                        })),
                    ]"
                />
                <Button type="submit" variant="outline" :disabled="!adding"
                    ><Plus />{{ t('languages.add') }}</Button
                >
            </form>
            <p class="text-xs text-muted-foreground">
                {{ t('languages.remove_help') }}
            </p>
        </section>

        <div class="flex justify-end">
            <Button :disabled="saving || !dirty" @click="save">{{
                t('common.save')
            }}</Button>
        </div>

        <section
            v-if="selected.length && lists.length"
            class="space-y-3 rounded-xl border bg-card p-5"
        >
            <div>
                <h2 class="text-sm font-semibold">
                    {{ t('languages.lists') }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{ t('languages.lists_help') }}
                </p>
            </div>
            <form class="space-y-4" @submit.prevent="savePrefixes">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-muted-foreground">
                                <th class="py-2 pr-3 font-medium">
                                    {{ t('languages.list') }}
                                </th>
                                <th class="py-2 pr-3 font-medium uppercase">
                                    {{ props.default.code }}
                                </th>
                                <th
                                    v-for="code in selected"
                                    :key="code"
                                    class="py-2 pr-3 font-medium uppercase"
                                >
                                    {{ code }}
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="list in lists"
                                :key="list.key"
                                class="align-top"
                            >
                                <td class="py-2 pr-3 font-medium">
                                    {{ list.label }}
                                </td>
                                <td
                                    class="py-2 pr-3 font-mono text-xs leading-9 text-muted-foreground"
                                >
                                    {{ list.prefix }}
                                </td>
                                <td
                                    v-for="code in selected"
                                    :key="code"
                                    class="min-w-36 py-2 pr-3"
                                >
                                    <div class="flex items-center gap-1">
                                        <span
                                            class="font-mono text-xs text-muted-foreground"
                                            >/{{ code }}/</span
                                        >
                                        <Input
                                            :model-value="
                                                prefixForm.prefixes[list.key]?.[
                                                    code
                                                ] ?? ''
                                            "
                                            class="h-8 font-mono text-xs"
                                            :placeholder="bare(list.prefix)"
                                            @update:model-value="
                                                (value) =>
                                                    setPrefix(
                                                        list.key,
                                                        code,
                                                        String(value),
                                                    )
                                            "
                                            :aria-label="`${list.label} – ${code}`"
                                            :aria-invalid="
                                                !!prefixError(list.key, code)
                                            "
                                        />
                                    </div>
                                    <p
                                        v-if="prefixError(list.key, code)"
                                        class="mt-1 text-xs text-destructive"
                                    >
                                        {{ prefixError(list.key, code) }}
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="flex justify-end">
                    <Button
                        type="submit"
                        :disabled="prefixForm.processing || !prefixForm.isDirty"
                        >{{ t('languages.lists_save') }}</Button
                    >
                </div>
            </form>
        </section>
    </div>
</template>
