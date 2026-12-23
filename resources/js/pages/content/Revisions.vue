<script setup lang="ts">
import { Head, router, setLayoutProps } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { confirm } from '@/composables/useConfirm';
import { useFormats } from '@/composables/useFormats';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

type Revision = {
    id: string;
    kind: 'autosave' | 'manual' | 'publish' | 'restore';
    user: string | null;
    created_at: string;
};

const props = defineProps<{
    type: { key: string; plural: string };
    entry: { id: string; title: string };
    revisions: Revision[];
    selected: string | null;
    against: string | null;
    changes: { key: string; label: string; old: string; new: string }[];
}>();

const base = urls.entry(props.type.key, props.entry.id, 'revisions');

setLayoutProps({
    breadcrumbs: [
        { title: props.type.plural, href: urls.content(props.type.key) },
        {
            title: props.entry.title,
            href: urls.entry(props.type.key, props.entry.id),
        },
        { title: t('revisions.title'), href: base },
    ],
});

const format = useFormats();
const label = (revision: Revision): string =>
    `${format.dateTime(revision.created_at)} · ${t(`revisions.kind_${revision.kind}`)} · ${revision.user ?? t('revisions.unknown_user')}`;

function show(revision: string | null, against: string | null): void {
    router.get(
        base,
        {
            ...(revision ? { revision } : {}),
            ...(against ? { against } : {}),
        },
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

async function restore(): Promise<void> {
    if (
        props.selected &&
        (await confirm({
            title: t('revisions.restore_title'),
            text: t('revisions.restore_text'),
            button: t('revisions.restore'),
        }))
    ) {
        router.post(
            `${base}/${props.selected}/restore`,
            {},
            {
                onError: (errors) =>
                    toast.error(Object.values(errors)[0] ?? ''),
            },
        );
    }
}
</script>

<template>
    <Head :title="t('revisions.title')" />
    <div class="space-y-6 px-4 py-6">
        <PageHeader :title="entry.title" :description="t('revisions.title')">
            <Button v-if="selected" @click="restore">
                {{ t('revisions.restore') }}
            </Button>
        </PageHeader>

        <p
            v-if="revisions.length === 0"
            class="py-10 text-center text-muted-foreground"
        >
            {{ t('revisions.empty') }}
        </p>

        <div v-else class="grid gap-8 lg:grid-cols-[18rem_minmax(0,1fr)]">
            <ul class="space-y-1" :aria-label="t('revisions.title')">
                <li v-for="revision in revisions" :key="revision.id">
                    <button
                        type="button"
                        class="w-full cursor-pointer rounded-md px-3 py-2 text-left text-sm hover:bg-accent aria-[current=true]:bg-accent aria-[current=true]:shadow-[inset_3px_0_0_var(--ring)]"
                        :aria-current="selected === revision.id"
                        @click="show(revision.id, against)"
                    >
                        <span class="block font-medium">
                            {{ format.dateTime(revision.created_at) }}
                        </span>
                        <span class="text-muted-foreground">
                            {{ t(`revisions.kind_${revision.kind}`) }} ·
                            {{ revision.user ?? t('revisions.unknown_user') }}
                        </span>
                    </button>
                </li>
            </ul>

            <div class="min-w-0 space-y-6">
                <label class="flex max-w-xl flex-col gap-2 text-sm font-medium">
                    {{ t('revisions.compare_with') }}
                    <NativeSelect
                        :model-value="against ?? ''"
                        :options="[
                            { value: '', label: t('revisions.current') },
                            ...revisions
                                .filter(({ id }) => id !== selected)
                                .map((revision) => ({
                                    value: revision.id,
                                    label: label(revision),
                                })),
                        ]"
                        @update:model-value="
                            (id) => show(selected, String(id) || null)
                        "
                    />
                </label>

                <p
                    v-if="changes.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    {{ t('revisions.no_changes') }}
                </p>
                <section
                    v-for="change in changes"
                    :key="change.key"
                    class="space-y-2"
                >
                    <h2 class="text-sm font-semibold">{{ change.label }}</h2>
                    <p
                        v-if="change.old === change.new"
                        class="text-sm text-muted-foreground"
                    >
                        {{ t('revisions.format_only') }}
                    </p>
                    <div v-else class="grid gap-3 text-sm md:grid-cols-2">
                        <div
                            v-for="[title, text] in [
                                [t('revisions.older'), change.old],
                                [t('revisions.newer'), change.new],
                            ]"
                            :key="title"
                            class="rounded-md border p-3"
                        >
                            <h3 class="mb-1 text-muted-foreground">
                                {{ title }}
                            </h3>
                            <p
                                class="break-words whitespace-pre-line"
                                :class="{ 'text-muted-foreground': !text }"
                            >
                                {{ text || t('revisions.empty_value') }}
                            </p>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>
</template>
