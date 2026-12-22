<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Copy, KeyRound, Trash2 } from '@lucide/vue';
import { onBeforeUnmount, ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { confirm } from '@/composables/useConfirm';
import { useFormats } from '@/composables/useFormats';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

type Key = {
    id: string;
    name: string;
    prefix: string;
    created_at: string;
    last_used_at: string | null;
};

defineProps<{ keys: Key[]; base: string }>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('api.title'), href: urls.api }],
    },
});

const formats = useFormats();
const form = useForm({ name: '' });
// The new key comes once, as flash data: afterwards only its hash is known.
const created = ref<string | null>(null);
const copied = ref(false);
const stop = router.on('flash', (event) => {
    const key = (event as CustomEvent).detail?.flash?.apiKey;

    if (typeof key === 'string') {
        created.value = key;
        copied.value = false;
    }
});
onBeforeUnmount(stop);

const endpoints = ['types', 'entries', 'entry', 'path', 'terms'] as const;
const paths: Record<(typeof endpoints)[number], string> = {
    types: '/types',
    entries: '/entries',
    entry: '/entries/{id}',
    path: '/path',
    terms: '/terms',
};

function create(): void {
    form.post(urls.api, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

async function copy(): Promise<void> {
    if (created.value) {
        await navigator.clipboard.writeText(created.value);
        copied.value = true;
    }
}

async function revoke(key: Key): Promise<void> {
    const confirmed = await confirm({
        title: t('api.revoke_title'),
        text: t('api.revoke_text', { name: key.name }),
        button: t('api.revoke'),
        destructive: true,
    });

    if (confirmed) {
        router.delete(`${urls.api}/${key.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <div class="max-w-3xl space-y-6 px-4 py-6">
        <PageHeader
            :title="t('api.title')"
            :description="t('api.description')"
        />

        <section class="space-y-4 rounded-xl border bg-card p-5">
            <h2 class="font-medium">{{ t('api.new') }}</h2>
            <form class="flex flex-wrap gap-2" @submit.prevent="create">
                <Input
                    v-model="form.name"
                    class="max-w-sm"
                    maxlength="100"
                    required
                    :aria-label="t('api.name')"
                    :placeholder="t('api.name')"
                />
                <Button type="submit" :disabled="form.processing">
                    <KeyRound class="size-4" />
                    {{ t('api.create') }}
                </Button>
            </form>
            <p v-if="form.errors.name" class="text-xs text-destructive">
                {{ form.errors.name }}
            </p>
            <div
                v-if="created"
                class="space-y-2 rounded-md border border-green-600/30 bg-green-600/5 p-3 text-sm"
                role="status"
            >
                <p>{{ t('api.created') }}</p>
                <div class="flex flex-wrap items-center gap-2">
                    <code
                        class="rounded bg-background px-2 py-1 font-mono text-xs break-all select-all"
                        >{{ created }}</code
                    >
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="copy"
                    >
                        <Copy class="size-4" />
                        {{ copied ? t('api.copied') : t('api.copy') }}
                    </Button>
                </div>
            </div>
        </section>

        <section class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-medium">{{ t('api.keys') }}</h2>
            <p v-if="keys.length === 0" class="text-sm text-muted-foreground">
                {{ t('api.none') }}
            </p>
            <ul v-else class="divide-y text-sm">
                <li
                    v-for="key in keys"
                    :key="key.id"
                    class="flex flex-wrap items-center gap-x-4 gap-y-1 py-2.5"
                >
                    <span class="font-medium">{{ key.name }}</span>
                    <code class="font-mono text-xs text-muted-foreground"
                        >{{ key.prefix }}…</code
                    >
                    <span class="text-xs text-muted-foreground">
                        {{ t('api.created_at') }}:
                        {{ formats.date(key.created_at) }} ·
                        {{ t('api.last_used') }}:
                        {{
                            key.last_used_at
                                ? formats.dateTime(key.last_used_at)
                                : t('api.never')
                        }}
                    </span>
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        class="ml-auto text-destructive hover:text-destructive"
                        @click="revoke(key)"
                    >
                        <Trash2 class="size-4" />
                        {{ t('api.revoke') }}
                    </Button>
                </li>
            </ul>
        </section>

        <section class="space-y-3 rounded-xl border bg-card p-5 text-sm">
            <h2 class="font-medium">{{ t('api.usage') }}</h2>
            <p class="text-muted-foreground">{{ t('api.usage_help') }}</p>
            <dl class="space-y-2">
                <div v-for="endpoint in endpoints" :key="endpoint">
                    <dt class="font-mono text-xs break-all">
                        GET {{ base }}{{ paths[endpoint] }}
                    </dt>
                    <dd class="text-xs text-muted-foreground">
                        {{ t(`api.endpoints.${endpoint}`) }}
                    </dd>
                </div>
            </dl>
        </section>
    </div>
</template>
