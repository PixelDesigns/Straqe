<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Pin } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import StatusBadge from '@/components/content/StatusBadge.vue';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { EntryStatus } from '@/types/content';

/** The user's pinned entries (M11.5), asked from the content layer after the page. */
type Pinned = {
    id: string;
    title: string;
    type: string;
    status: EntryStatus;
    url: string;
};

const pins = ref<Pinned[] | null>(null);

onMounted(async () => {
    const result = await requestJson<{ data: Pinned[] }>('GET', urls.pins);
    pins.value = result.ok ? result.data.data : [];
});
</script>

<template>
    <section
        class="space-y-3 rounded-xl border bg-card p-5"
        :aria-label="t('dashboard.pins')"
    >
        <h2 class="flex items-center gap-2 font-semibold">
            <Pin class="size-4 text-muted-foreground" />
            {{ t('dashboard.pins') }}
        </h2>
        <p
            v-if="pins !== null && pins.length === 0"
            class="text-sm text-muted-foreground"
        >
            {{ t('dashboard.pins_empty') }}
        </p>
        <ul v-else-if="pins" class="divide-y text-sm">
            <li
                v-for="pin in pins"
                :key="pin.id"
                class="flex items-center gap-3 py-2"
            >
                <Link
                    :href="pin.url"
                    class="min-w-0 flex-1 truncate font-medium underline-offset-4 hover:underline"
                >
                    {{ pin.title }}
                </Link>
                <span class="text-xs text-muted-foreground">{{
                    pin.type
                }}</span>
                <StatusBadge :status="pin.status" />
            </li>
        </ul>
    </section>
</template>
