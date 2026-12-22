<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Download, Search } from '@lucide/vue';
import { ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import OrderBadge from '@/components/shop/OrderBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useFormats } from '@/composables/useFormats';
import { t, type TranslationKey } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { Paginated } from '@/types/ui';

const props = defineProps<{
    filters: { status: string; q: string };
    /** Carriers of pickup points the shop ships with. */
    carriers: string[];
    statuses: string[];
    counts: Record<string, number>;
    orders: Paginated<{
        id: string;
        number: string;
        name: string;
        email: string;
        status: string;
        payment_status: string;
        total: string;
        created_at: string;
    }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('shop.orders.title'), href: urls.shopOrders }],
    },
});

const format = useFormats();
const query = ref(props.filters.q);
const total = (): number =>
    Object.values(props.counts).reduce((sum, count) => sum + count, 0);

function load(changes: Partial<{ status: string; q: string }>): void {
    router.get(
        urls.shopOrders,
        Object.fromEntries(
            Object.entries({
                status: props.filters.status,
                q: query.value,
                ...changes,
            }).filter(([, value]) => value),
        ),
        { preserveState: true, replace: true },
    );
}
</script>

<template>
    <div class="space-y-6 px-4 py-6">
        <PageHeader
            :title="t('shop.orders.title')"
            :description="t('shop.orders.description')"
        >
            <div v-if="carriers.length" class="flex flex-wrap gap-2">
                <Button
                    v-for="carrier in carriers"
                    :key="carrier"
                    variant="outline"
                    as-child
                    :title="t('shop.orders.export_help')"
                >
                    <a :href="urls.shopOrdersExport(carrier)"
                        ><Download />{{
                            t('shop.orders.export', {
                                carrier: t(
                                    `shop.checkout.kinds.${carrier}` as TranslationKey,
                                ),
                            })
                        }}</a
                    >
                </Button>
            </div>
        </PageHeader>
        <nav
            class="flex gap-1 overflow-x-auto border-b"
            :aria-label="t('common.status')"
        >
            <button
                v-for="status in ['', ...statuses]"
                :key="status"
                type="button"
                class="-mb-px cursor-pointer border-b-2 border-transparent px-3 py-2 text-sm whitespace-nowrap text-muted-foreground hover:text-foreground aria-[current=page]:border-foreground aria-[current=page]:text-foreground"
                :aria-current="filters.status === status ? 'page' : undefined"
                @click="load({ status })"
            >
                {{
                    status
                        ? t(`shop.orders.statuses.${status}` as TranslationKey)
                        : t('common.all')
                }}
                <span class="tabular-nums opacity-70">{{
                    status ? (counts[status] ?? 0) : total()
                }}</span>
            </button>
        </nav>
        <form
            class="relative max-w-sm"
            role="search"
            @submit.prevent="load({ q: query })"
        >
            <Search
                class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                v-model="query"
                type="search"
                class="pl-8"
                :placeholder="t('shop.orders.search')"
                :aria-label="t('shop.orders.search')"
            />
        </form>
        <p
            v-if="orders.data.length === 0"
            class="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            {{
                filters.q || filters.status
                    ? t('common.no_results')
                    : t('shop.orders.empty')
            }}
        </p>
        <div v-else class="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ t('shop.orders.number') }}</TableHead>
                        <TableHead>{{ t('shop.orders.date') }}</TableHead>
                        <TableHead>{{ t('shop.orders.customer') }}</TableHead>
                        <TableHead>{{ t('common.status') }}</TableHead>
                        <TableHead>{{ t('shop.orders.payment') }}</TableHead>
                        <TableHead class="text-right">{{
                            t('shop.orders.total')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="order in orders.data" :key="order.id">
                        <TableCell class="font-medium">
                            <Link
                                :href="urls.shopOrder(order.id)"
                                class="underline-offset-4 hover:underline"
                            >
                                {{ order.number }}
                            </Link>
                        </TableCell>
                        <TableCell class="whitespace-nowrap">{{
                            format.dateTime(order.created_at)
                        }}</TableCell>
                        <TableCell>
                            {{ order.name }}
                            <span class="block text-xs text-muted-foreground">{{
                                order.email
                            }}</span>
                        </TableCell>
                        <TableCell
                            ><OrderBadge kind="statuses" :state="order.status"
                        /></TableCell>
                        <TableCell
                            ><OrderBadge
                                kind="payments"
                                :state="order.payment_status"
                        /></TableCell>
                        <TableCell
                            class="text-right whitespace-nowrap tabular-nums"
                            >{{ order.total }}</TableCell
                        >
                    </TableRow>
                </TableBody>
            </Table>
        </div>
        <Pagination :page="orders" />
    </div>
</template>
