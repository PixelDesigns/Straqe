<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFormats } from '@/composables/useFormats';
import { t, type TranslationKey } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { Paginated } from '@/types/ui';

type Row = {
    id: string;
    order_number: string;
    /** Null when no order has this number and e-mail address together. */
    order_id: string | null;
    name: string;
    email: string;
    what: string | null;
    status: string;
    staff_note: string | null;
    created_at: string;
};

const props = defineProps<{
    statuses: string[];
    withdrawals: Paginated<Row>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: t('shop.withdrawals.title'), href: urls.shopWithdrawals },
        ],
    },
});

const format = useFormats();
const label = (status: string): string =>
    t(`shop.withdrawals.statuses.${status}` as TranslationKey);
const edited = ref<Record<string, { status: string; staff_note: string }>>(
    Object.fromEntries(
        props.withdrawals.data.map((row) => [
            row.id,
            { status: row.status, staff_note: row.staff_note ?? '' },
        ]),
    ),
);

function save(row: Row): void {
    router.put(urls.shopWithdrawal(row.id), edited.value[row.id], {
        preserveScroll: true,
        preserveState: true,
    });
}
</script>

<template>
    <div class="max-w-5xl space-y-6 px-4 py-6">
        <PageHeader
            :title="t('shop.withdrawals.title')"
            :description="t('shop.withdrawals.description')"
        />
        <p
            v-if="withdrawals.data.length === 0"
            class="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            {{ t('shop.withdrawals.empty') }}
        </p>
        <ul v-else class="space-y-4">
            <li
                v-for="row in withdrawals.data"
                :key="row.id"
                class="grid gap-4 rounded-lg border p-4 text-sm md:grid-cols-[1fr_18rem]"
            >
                <div class="space-y-1">
                    <p class="flex flex-wrap items-center gap-2 text-base">
                        <Link
                            v-if="row.order_id"
                            :href="urls.shopOrder(row.order_id)"
                            class="font-medium underline-offset-4 hover:underline"
                            >{{ row.order_number }}</Link
                        >
                        <span v-else class="font-medium">{{
                            row.order_number
                        }}</span>
                        <Badge variant="outline">{{ label(row.status) }}</Badge>
                    </p>
                    <p class="text-muted-foreground">
                        {{ format.dateTime(row.created_at) }}
                    </p>
                    <p>
                        {{ row.name }} ·
                        <a
                            :href="`mailto:${row.email}`"
                            class="underline-offset-4 hover:underline"
                            >{{ row.email }}</a
                        >
                    </p>
                    <p v-if="!row.order_id" class="text-destructive">
                        {{ t('shop.withdrawals.not_found') }}
                    </p>
                    <p v-if="row.what" class="whitespace-pre-line">
                        {{ row.what }}
                    </p>
                </div>
                <form class="space-y-3" @submit.prevent="save(row)">
                    <NativeSelect
                        v-model="edited[row.id].status"
                        :aria-label="t('common.status')"
                        :options="
                            statuses.map((status) => ({
                                value: status,
                                label: label(status),
                            }))
                        "
                    />
                    <Input
                        v-model="edited[row.id].staff_note"
                        maxlength="5000"
                        :placeholder="t('shop.orders.staff_note')"
                        :aria-label="t('shop.orders.staff_note')"
                    />
                    <Button type="submit" variant="outline" size="sm">
                        {{ t('common.save') }}
                    </Button>
                </form>
            </li>
        </ul>
        <Pagination :page="withdrawals" />
    </div>
</template>
