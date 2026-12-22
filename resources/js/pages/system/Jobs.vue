<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { RotateCcw, X } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { confirm } from '@/composables/useConfirm';
import { useFormats } from '@/composables/useFormats';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

defineProps<{
    pending: {
        id: number;
        name: string;
        queue: string;
        attempts: number;
        available_at: string;
        reserved: boolean;
    }[];
    pendingCount: number;
    failed: { uuid: string; name: string; error: string; failed_at: string }[];
    failedCount: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('jobs.title'), href: urls.jobs }],
    },
});

const formats = useFormats();

function retry(uuid: string | null): void {
    router.post(
        uuid === null
            ? `${urls.jobs}/failed/retry`
            : `${urls.jobs}/failed/${uuid}/retry`,
        {},
        { preserveScroll: true },
    );
}

async function forget(uuid: string): Promise<void> {
    if (
        await confirm({
            title: t('jobs.forget_title'),
            text: t('jobs.forget_text'),
            button: t('jobs.forget'),
            destructive: true,
        })
    ) {
        router.delete(`${urls.jobs}/failed/${uuid}`, { preserveScroll: true });
    }
}
</script>

<template>
    <div class="max-w-5xl space-y-6 px-4 py-6">
        <PageHeader
            :title="t('jobs.title')"
            :description="t('jobs.description')"
        />

        <section class="space-y-3 rounded-xl border bg-card p-5">
            <div class="flex items-center justify-between gap-2">
                <h2 class="font-medium">
                    {{ t('jobs.failed', { count: String(failedCount) }) }}
                </h2>
                <Button
                    v-if="failedCount > 1"
                    size="sm"
                    variant="outline"
                    @click="retry(null)"
                >
                    <RotateCcw class="size-4" />
                    {{ t('jobs.retry_all') }}
                </Button>
            </div>
            <p v-if="failed.length === 0" class="text-sm text-muted-foreground">
                {{ t('jobs.none_failed') }}
            </p>
            <ul v-else class="divide-y text-sm">
                <li
                    v-for="job in failed"
                    :key="job.uuid"
                    class="flex flex-wrap items-start gap-x-4 gap-y-1 py-2.5"
                >
                    <div class="min-w-0 flex-1">
                        <p class="font-medium">{{ job.name }}</p>
                        <p class="text-xs break-words text-destructive">
                            {{ job.error }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ formats.dateTime(job.failed_at) }}
                        </p>
                    </div>
                    <div class="flex gap-1">
                        <Button
                            size="sm"
                            variant="outline"
                            @click="retry(job.uuid)"
                        >
                            <RotateCcw class="size-4" />
                            {{ t('jobs.retry') }}
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            :aria-label="`${t('jobs.forget')}: ${job.name}`"
                            @click="forget(job.uuid)"
                        >
                            <X class="size-4" />
                        </Button>
                    </div>
                </li>
            </ul>
        </section>

        <section class="space-y-3 rounded-xl border bg-card p-5">
            <h2 class="font-medium">
                {{ t('jobs.pending', { count: String(pendingCount) }) }}
            </h2>
            <p
                v-if="pending.length === 0"
                class="text-sm text-muted-foreground"
            >
                {{ t('jobs.none_pending') }}
            </p>
            <table v-else class="w-full text-sm">
                <thead class="text-left text-xs text-muted-foreground">
                    <tr>
                        <th class="py-1.5 font-medium">{{ t('jobs.task') }}</th>
                        <th class="py-1.5 font-medium">
                            {{ t('jobs.queue') }}
                        </th>
                        <th class="py-1.5 font-medium">
                            {{ t('jobs.attempts') }}
                        </th>
                        <th class="py-1.5 font-medium">{{ t('jobs.when') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-for="job in pending" :key="job.id">
                        <td class="py-1.5">
                            {{ job.name }}
                            <span
                                v-if="job.reserved"
                                class="ml-1 text-xs text-primary"
                                >{{ t('jobs.running') }}</span
                            >
                        </td>
                        <td class="py-1.5 text-muted-foreground">
                            {{ job.queue }}
                        </td>
                        <td class="py-1.5 tabular-nums">{{ job.attempts }}</td>
                        <td class="py-1.5 text-muted-foreground">
                            {{ formats.dateTime(job.available_at) }}
                        </td>
                    </tr>
                </tbody>
            </table>
            <p class="text-xs text-muted-foreground">
                {{ t('jobs.cron_hint') }}
            </p>
        </section>
    </div>
</template>
