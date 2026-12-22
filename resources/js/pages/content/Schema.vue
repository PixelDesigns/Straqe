<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('schema.title'), href: urls.schema }],
    },
});

type Field = { key: string; type: string; label: string; client: boolean };

defineProps<{
    problems: { file: string; message: string }[];
    types: {
        key: string;
        label: string;
        prefix: string | null;
        count: number;
        fields: Field[];
    }[];
    taxonomies: { key: string; label: string; fields: Field[] }[];
    orphans: { key: string; count: number }[];
}>();
</script>

<template>
    <div class="max-w-4xl space-y-10 px-4 py-6">
        <PageHeader
            :title="t('schema.title')"
            :description="t('schema.description')"
        />

        <section class="space-y-3">
            <h2 class="font-semibold">{{ t('schema.problems') }}</h2>
            <p
                v-if="problems.length === 0"
                class="text-sm text-muted-foreground"
            >
                {{ t('schema.no_problems') }}
            </p>
            <ul v-else class="divide-y rounded-lg border text-sm">
                <li
                    v-for="(problem, index) in problems"
                    :key="index"
                    class="space-y-1 px-4 py-3"
                >
                    <p class="font-mono text-xs text-muted-foreground">
                        {{ problem.file }}
                    </p>
                    <p>{{ problem.message }}</p>
                </li>
            </ul>
        </section>

        <section v-if="orphans.length" class="space-y-3">
            <h2 class="font-semibold">{{ t('schema.orphans') }}</h2>
            <p class="text-sm text-muted-foreground">
                {{ t('schema.orphans_text') }}
            </p>
            <ul class="text-sm">
                <li v-for="orphan in orphans" :key="orphan.key">
                    <code>{{ orphan.key }}</code> ({{ orphan.count }})
                </li>
            </ul>
        </section>

        <section
            v-for="group in [
                { title: t('schema.types'), items: types },
                {
                    title: t('schema.taxonomies'),
                    items: taxonomies.map((item) => ({
                        ...item,
                        prefix: null,
                        count: null,
                    })),
                },
            ]"
            :key="group.title"
            class="space-y-3"
        >
            <h2 class="font-semibold">{{ group.title }}</h2>
            <details
                v-for="item in group.items"
                :key="item.key"
                class="rounded-lg border px-4 py-3 text-sm"
            >
                <summary class="cursor-pointer">
                    <span class="font-medium">{{ item.label }}</span>
                    <code class="ml-2 text-muted-foreground">{{
                        item.key
                    }}</code>
                    <span
                        v-if="item.count !== null"
                        class="ml-2 text-muted-foreground"
                    >
                        {{ t('schema.entries') }}: {{ item.count }}
                        <template v-if="item.prefix">
                            · {{ item.prefix }}
                        </template>
                    </span>
                </summary>
                <ul class="mt-3 space-y-1">
                    <li v-for="field in item.fields" :key="field.key">
                        {{ field.label }}
                        <code class="text-muted-foreground">
                            {{ field.key }}: {{ field.type }}
                        </code>
                        <span
                            v-if="!field.client"
                            class="text-muted-foreground"
                        >
                            · {{ t('schema.developer_only') }}
                        </span>
                    </li>
                </ul>
            </details>
        </section>

        <section class="space-y-3 rounded-lg border p-4">
            <h2 class="font-semibold">{{ t('schema.reindex_title') }}</h2>
            <p class="text-sm text-muted-foreground">
                {{ t('schema.reindex_text') }}
            </p>
            <Button
                variant="outline"
                @click="
                    router.post(
                        urls.schemaReindex,
                        {},
                        { preserveScroll: true },
                    )
                "
            >
                {{ t('schema.reindex') }}
            </Button>
        </section>
    </div>
</template>
