<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useFormats } from '@/composables/useFormats';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { Paginated } from '@/types/ui';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('system.log_title'), href: urls.log }],
    },
});

type Entry = {
    id: number;
    action: string;
    user: string | null;
    details: string;
    ip: string | null;
    created_at: string | null;
};

defineProps<{
    entries: Paginated<Entry>;
    action: string;
    actions: { key: string; label: string }[];
}>();

const format = useFormats();

function filter(action: string | number | undefined): void {
    router.get(urls.log, action ? { action } : {}, {
        preserveState: true,
        preserveScroll: true,
    });
}
</script>

<template>
    <div class="space-y-6 px-4 py-6">
        <PageHeader :title="t('system.log_title')" />

        <div class="max-w-sm">
            <NativeSelect
                :aria-label="t('system.log_action')"
                :model-value="action"
                :options="[
                    { value: '', label: t('common.all') },
                    ...actions.map(({ key, label }) => ({ value: key, label })),
                ]"
                @update:model-value="filter"
            />
        </div>

        <div class="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ t('system.log_time') }}</TableHead>
                        <TableHead>{{ t('system.log_action') }}</TableHead>
                        <TableHead>{{ t('system.log_user') }}</TableHead>
                        <TableHead>{{ t('system.log_details') }}</TableHead>
                        <TableHead>{{ t('system.log_ip') }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-if="entries.data.length === 0">
                        <TableCell
                            colspan="5"
                            class="py-10 text-center text-muted-foreground"
                        >
                            {{ t('system.log_empty') }}
                        </TableCell>
                    </TableRow>
                    <TableRow v-for="entry in entries.data" :key="entry.id">
                        <TableCell class="whitespace-nowrap">
                            {{
                                entry.created_at
                                    ? format.dateTime(entry.created_at)
                                    : ''
                            }}
                        </TableCell>
                        <TableCell class="font-medium">
                            {{ entry.action }}
                        </TableCell>
                        <TableCell>{{ entry.user }}</TableCell>
                        <TableCell class="text-muted-foreground">
                            {{ entry.details }}
                        </TableCell>
                        <TableCell class="text-muted-foreground">
                            {{ entry.ip }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>

        <Pagination :page="entries" />
    </div>
</template>
