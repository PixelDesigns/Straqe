<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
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
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { Paginated } from '@/types/ui';

const props = defineProps<{
    filters: { q: string };
    customers: Paginated<{
        id: string;
        name: string;
        email: string;
        verified: boolean;
        orders: number;
        created_at: string;
        last_login_at: string | null;
    }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: t('shop.customers.title'), href: urls.shopCustomers },
        ],
    },
});

const format = useFormats();
const query = ref(props.filters.q);

function search(): void {
    router.get(urls.shopCustomers, query.value ? { q: query.value } : {}, {
        preserveState: true,
    });
}
</script>

<template>
    <div class="space-y-6 px-4 py-6">
        <PageHeader
            :title="t('shop.customers.title')"
            :description="t('shop.customers.description')"
        />
        <p class="text-sm text-muted-foreground">
            {{ t('shop.customers.page_help') }}
        </p>
        <form class="relative max-w-sm" role="search" @submit.prevent="search">
            <Search
                class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                v-model="query"
                type="search"
                class="pl-8"
                :placeholder="t('shop.customers.search')"
                :aria-label="t('shop.customers.search')"
            />
        </form>
        <p
            v-if="customers.data.length === 0"
            class="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            {{ filters.q ? t('common.no_results') : t('shop.customers.empty') }}
        </p>
        <div v-else class="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ t('shop.customers.name') }}</TableHead>
                        <TableHead class="text-right">{{
                            t('shop.customers.orders')
                        }}</TableHead>
                        <TableHead>{{ t('shop.customers.created') }}</TableHead>
                        <TableHead>{{
                            t('shop.customers.last_login')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="customer in customers.data"
                        :key="customer.id"
                    >
                        <TableCell>
                            {{ customer.name }}
                            <Badge
                                v-if="!customer.verified"
                                variant="outline"
                                class="ml-1"
                                >{{ t('shop.customers.unverified') }}</Badge
                            >
                            <span class="block text-xs text-muted-foreground">{{
                                customer.email
                            }}</span>
                        </TableCell>
                        <TableCell class="text-right tabular-nums">
                            <Link
                                v-if="customer.orders"
                                :href="urls.shopOrders"
                                :data="{ q: customer.email }"
                                class="underline-offset-4 hover:underline"
                                >{{ customer.orders }}</Link
                            >
                            <template v-else>0</template>
                        </TableCell>
                        <TableCell class="whitespace-nowrap">{{
                            format.dateTime(customer.created_at)
                        }}</TableCell>
                        <TableCell class="whitespace-nowrap">{{
                            customer.last_login_at
                                ? format.dateTime(customer.last_login_at)
                                : t('shop.customers.never')
                        }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
        <Pagination :page="customers" />
    </div>
</template>
