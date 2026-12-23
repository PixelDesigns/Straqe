<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Download, Search, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { confirm } from '@/composables/useConfirm';
import { requestJson, xsrfToken } from '@/lib/http';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

type Item = {
    id: string;
    title: string;
    date: string;
    fields: Record<string, string>;
    files: string[];
};
type Found = { key: string; label: string; items: Item[] }[];

type Disclosure = {
    name: string;
    purpose: string;
    kept: string;
    basis: string;
};

const props = defineProps<{
    sources: { key: string; label: string; retention: number }[];
    months: number[];
    disclosures: Record<'storage' | 'services', Disclosure[]>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('privacy.title'), href: urls.privacy }],
    },
});

const email = ref('');
const searched = ref('');
const found = ref<Found | null>(null);
const error = ref('');
const busy = ref(false);
const total = computed(
    () =>
        found.value?.reduce((sum, source) => sum + source.items.length, 0) ?? 0,
);

const retention = useForm({
    retention: Object.fromEntries(
        props.sources.map((source) => [source.key, source.retention]),
    ) as Record<string, number>,
});
const monthOptions = props.months.map((months) => ({
    value: months,
    label:
        months === 0
            ? t('privacy.forever')
            : t('privacy.months', { count: String(months) }),
}));

async function find(): Promise<void> {
    busy.value = true;
    error.value = '';
    const result = await requestJson<{ sources: Found }>(
        'POST',
        urls.privacyFind,
        { email: email.value },
    );
    busy.value = false;

    if (!result.ok) {
        found.value = null;
        error.value =
            result.errors.email?.[0] ??
            result.message ??
            t('integrations.failed');

        return;
    }

    found.value = result.data.sources;
    searched.value = email.value;
}

// The address goes in the body of a POST, never in a link.
async function download(): Promise<void> {
    busy.value = true;
    const response = await fetch(urls.privacyExport, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify({ email: searched.value }),
    });
    busy.value = false;

    if (!response.ok) {
        error.value = t('integrations.failed');

        return;
    }

    const link = document.createElement('a');
    link.href = URL.createObjectURL(await response.blob());
    link.download = 'szemelyes-adatok.zip';
    link.click();
    URL.revokeObjectURL(link.href);
}

async function erase(): Promise<void> {
    const confirmed = await confirm({
        title: t('privacy.erase_title'),
        text: t('privacy.erase_text', { count: String(total.value) }),
        button: t('privacy.erase_confirm'),
        destructive: true,
    });

    if (!confirmed) {
        return;
    }

    router.post(
        urls.privacyErase,
        { email: searched.value, confirm: true },
        {
            preserveScroll: true,
            onSuccess: () => {
                found.value = null;
                email.value = '';
            },
        },
    );
}

function saveRetention(): void {
    retention.put(urls.privacy, { preserveScroll: true });
}
</script>

<template>
    <div class="max-w-3xl space-y-6 px-4 py-6">
        <PageHeader
            :title="t('privacy.title')"
            :description="t('privacy.description')"
        />

        <section class="space-y-4 rounded-xl border bg-card p-5">
            <h2 class="font-medium">{{ t('privacy.request') }}</h2>
            <form class="flex flex-wrap gap-2" @submit.prevent="find">
                <Input
                    v-model="email"
                    type="email"
                    autocomplete="off"
                    class="max-w-sm"
                    :aria-label="t('privacy.email')"
                    :placeholder="t('privacy.email')"
                    required
                />
                <Button type="submit" :disabled="busy">
                    <Search class="size-4" />
                    {{ t('privacy.find') }}
                </Button>
            </form>
            <p v-if="error" class="text-sm text-destructive">{{ error }}</p>

            <template v-if="found">
                <p v-if="total === 0" class="text-sm text-muted-foreground">
                    {{ t('privacy.none') }}
                </p>
                <template v-else>
                    <div
                        v-for="source in found.filter(
                            (item) => item.items.length > 0,
                        )"
                        :key="source.key"
                        class="space-y-2"
                    >
                        <h3 class="text-sm font-medium">
                            {{ source.label }} ·
                            {{
                                t('privacy.found', {
                                    count: String(source.items.length),
                                })
                            }}
                        </h3>
                        <details
                            v-for="item in source.items"
                            :key="item.id"
                            class="rounded-md border px-3 py-2 text-sm"
                        >
                            <summary class="cursor-pointer">
                                {{ item.title }}
                                <span class="text-muted-foreground"
                                    >· {{ item.date }}</span
                                >
                            </summary>
                            <dl
                                class="mt-2 grid grid-cols-[minmax(7rem,auto)_1fr] gap-x-4 gap-y-1"
                            >
                                <template
                                    v-for="(value, label) in item.fields"
                                    :key="label"
                                >
                                    <dt class="text-muted-foreground">
                                        {{ label }}
                                    </dt>
                                    <dd class="break-words whitespace-pre-wrap">
                                        {{ value }}
                                    </dd>
                                </template>
                                <template v-if="item.files.length > 0">
                                    <dt class="text-muted-foreground">
                                        {{ t('privacy.files') }}
                                    </dt>
                                    <dd>{{ item.files.join(', ') }}</dd>
                                </template>
                            </dl>
                        </details>
                    </div>
                    <div class="flex flex-wrap gap-2 pt-2">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="busy"
                            @click="download"
                        >
                            <Download class="size-4" />
                            {{ t('privacy.export') }}
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            :disabled="busy"
                            @click="erase"
                        >
                            <Trash2 class="size-4" />
                            {{ t('privacy.erase') }}
                        </Button>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ t('privacy.export_help') }}
                        {{ t('privacy.newsletter_note') }}
                    </p>
                </template>
            </template>
        </section>

        <form
            v-if="sources.length > 0"
            class="space-y-4 rounded-xl border bg-card p-5"
            @submit.prevent="saveRetention"
        >
            <div>
                <h2 class="font-medium">{{ t('privacy.retention') }}</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('privacy.retention_help') }}
                </p>
            </div>
            <label
                v-for="source in sources"
                :key="source.key"
                class="grid gap-1 text-sm sm:max-w-xs"
            >
                {{ source.label }}
                <NativeSelect
                    v-model="retention.retention[source.key]"
                    :options="monthOptions"
                />
            </label>
            <Button type="submit" :disabled="retention.processing">{{
                t('common.save')
            }}</Button>
        </form>

        <section class="space-y-4 rounded-xl border bg-card p-5">
            <div>
                <h2 class="font-medium">{{ t('privacy.disclosures') }}</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('privacy.disclosures_help') }}
                </p>
            </div>
            <div
                v-for="group in ['storage', 'services'] as const"
                :key="group"
                class="overflow-x-auto"
            >
                <table class="w-full text-left text-sm">
                    <caption class="mb-1 text-left font-medium">
                        {{ t(`privacy.disclosure_${group}`) }}
                    </caption>
                    <thead class="text-xs text-muted-foreground">
                        <tr>
                            <th scope="col" class="py-1 pr-3 font-normal">
                                {{ t('privacy.disclosure_name') }}
                            </th>
                            <th scope="col" class="py-1 pr-3 font-normal">
                                {{ t('privacy.disclosure_purpose') }}
                            </th>
                            <th scope="col" class="py-1 pr-3 font-normal">
                                {{ t('privacy.disclosure_kept') }}
                            </th>
                            <th scope="col" class="py-1 font-normal">
                                {{ t('privacy.disclosure_basis') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="item in disclosures[group]"
                            :key="item.name + item.purpose"
                            class="border-t align-top"
                        >
                            <td class="py-1.5 pr-3 font-mono text-xs">
                                {{ item.name }}
                            </td>
                            <td class="py-1.5 pr-3">{{ item.purpose }}</td>
                            <td class="py-1.5 pr-3">{{ item.kept }}</td>
                            <td class="py-1.5">{{ item.basis }}</td>
                        </tr>
                        <tr v-if="disclosures[group].length === 0">
                            <td
                                colspan="4"
                                class="border-t py-1.5 text-muted-foreground"
                            >
                                {{ t('privacy.disclosure_none') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
