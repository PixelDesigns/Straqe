<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Download, FileUp } from '@lucide/vue';
import { onBeforeUnmount, ref, watch } from 'vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useFormats } from '@/composables/useFormats';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('shop.import.title'), href: urls.shopImport }],
    },
});

type Run = {
    id: string;
    name: string;
    status: 'waiting' | 'running' | 'done' | 'failed';
    total: number;
    done: number;
    created: number;
    updated: number;
    images: number;
    problems: string[];
    created_at: string;
};

const props = defineProps<{ imports: Run[] }>();

const formats = useFormats();
const runs = ref<Run[]>([...props.imports]);
const form = useForm<{ file: File | null; gross: string }>({
    file: null,
    gross: '1',
});
const input = ref<HTMLInputElement | null>(null);

watch(
    () => props.imports,
    (imports) => (runs.value = [...imports]),
);

function send(): void {
    form.transform((data) => ({ ...data, gross: data.gross === '1' })).post(
        urls.shopImport,
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset('file');

                if (input.value) {
                    input.value.value = '';
                }
            },
        },
    );
}

// While one runs in the queue, its numbers are asked for again and again.
const timer = window.setInterval(async () => {
    for (const run of runs.value.filter((item) =>
        ['waiting', 'running'].includes(item.status),
    )) {
        const result = await requestJson<Run>(
            'GET',
            urls.shopImportStatus(run.id),
        );

        if (result.ok) {
            runs.value = runs.value.map((item) =>
                item.id === run.id ? result.data : item,
            );
        }
    }
}, 3000);
onBeforeUnmount(() => window.clearInterval(timer));

const statusVariant = (status: Run['status']) =>
    status === 'failed'
        ? 'destructive'
        : status === 'done'
          ? 'secondary'
          : 'default';
</script>

<template>
    <div class="max-w-4xl space-y-8 px-4 py-6">
        <PageHeader
            :title="t('shop.import.title')"
            :description="t('shop.import.description')"
        >
            <Button as="a" variant="outline" :href="urls.shopProductsExport">
                <Download />
                {{ t('shop.import.export') }}
            </Button>
        </PageHeader>

        <form class="space-y-4 rounded-lg border p-4" @submit.prevent="send">
            <h2 class="font-medium">{{ t('shop.import.new') }}</h2>
            <p class="text-sm text-muted-foreground">
                {{ t('shop.import.help') }}
            </p>
            <FormField
                :label="t('shop.import.file')"
                :error="form.errors.file"
                v-slot="{ field }"
            >
                <input
                    v-bind="field"
                    ref="input"
                    type="file"
                    accept=".csv,text/csv"
                    required
                    class="block text-sm file:mr-3 file:rounded-md file:border file:bg-background file:px-3 file:py-1.5 file:text-sm"
                    @change="
                        (event) =>
                            (form.file =
                                (event.target as HTMLInputElement).files?.[0] ??
                                null)
                    "
                />
            </FormField>
            <fieldset class="space-y-2">
                <legend class="text-sm font-medium">
                    {{ t('shop.import.prices') }}
                </legend>
                <div class="flex flex-wrap gap-4">
                    <Label class="flex items-center gap-2 font-normal">
                        <input v-model="form.gross" type="radio" value="1" />
                        {{ t('shop.import.gross') }}
                    </Label>
                    <Label class="flex items-center gap-2 font-normal">
                        <input v-model="form.gross" type="radio" value="0" />
                        {{ t('shop.import.net') }}
                    </Label>
                </div>
            </fieldset>
            <Button type="submit" :disabled="form.processing || !form.file">
                <FileUp />
                {{ t('shop.import.start') }}
            </Button>
        </form>

        <section v-if="runs.length" class="space-y-3">
            <h2 class="text-sm font-semibold">{{ t('shop.import.recent') }}</h2>
            <article
                v-for="run in runs"
                :key="run.id"
                class="space-y-2 rounded-lg border p-4"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-medium">{{ run.name }}</span>
                    <Badge :variant="statusVariant(run.status)">{{
                        t(`shop.import.status.${run.status}`)
                    }}</Badge>
                    <span class="ml-auto text-sm text-muted-foreground">{{
                        formats.dateTime(run.created_at)
                    }}</span>
                </div>
                <p class="text-sm" role="status">
                    {{
                        t('shop.import.progress', {
                            done: run.done,
                            total: run.total,
                            created: run.created,
                            updated: run.updated,
                            images: run.images,
                        })
                    }}
                </p>
                <details v-if="run.problems.length" class="text-sm">
                    <summary class="cursor-pointer">
                        {{
                            t('shop.import.problems', {
                                count: run.problems.length,
                            })
                        }}
                    </summary>
                    <ul
                        class="mt-2 list-disc space-y-1 pl-5 text-muted-foreground"
                    >
                        <li
                            v-for="(problem, index) in run.problems"
                            :key="index"
                        >
                            {{ problem }}
                        </li>
                    </ul>
                </details>
            </article>
        </section>

        <p class="text-xs text-muted-foreground">
            {{ t('shop.import.after') }}
        </p>
    </div>
</template>
