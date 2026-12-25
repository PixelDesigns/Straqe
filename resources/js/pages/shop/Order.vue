<script setup lang="ts">
import LeadSource from '@/components/LeadSource.vue';
import type { LeadSourceRow } from '@/types/ui';
import { router, useForm, setLayoutProps } from '@inertiajs/vue3';
import { ExternalLink } from '@lucide/vue';
import { computed, watch } from 'vue';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import OnlinePayments from '@/components/payments/OnlinePayments.vue';
import type { OnlinePayment } from '@/components/payments/OnlinePayments.vue';
import OrderBadge from '@/components/shop/OrderBadge.vue';
import OrderInvoices from '@/components/shop/OrderInvoices.vue';
import type { OrderInvoice } from '@/components/shop/OrderInvoices.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { confirm } from '@/composables/useConfirm';
import { useFormats } from '@/composables/useFormats';
import { t, type TranslationKey } from '@/lib/i18n';
import { urls } from '@/lib/urls';

type Address = {
    name: string;
    country: string;
    zip: string;
    city: string;
    address: string;
};

const props = defineProps<{
    order: {
        id: string;
        number: string;
        status: string;
        payment_status: string;
        locale: string;
        name: string;
        email: string;
        phone: string | null;
        billing: Address & {
            company: string | null;
            tax_number: string | null;
        };
        /** Null when it is fetched, or there is nothing to ship. */
        shipping: Address | null;
        /** The pickup point it goes to. */
        point: {
            carrier: string;
            id: string;
            name: string;
            zip: string;
            city: string;
            address: string;
        } | null;
        /** Why this VAT was charged (Taxation). */
        tax: {
            mode: string;
            country: string;
            vat_number?: string;
            name?: string;
            checked_at: string | null;
        } | null;
        /** Only what the invoice needs is left of the customer. */
        anonymized: boolean;
        shipping_name: string | null;
        payment_name: string;
        note: string | null;
        staff_note: string | null;
        tracking: string | null;
        /** The parcels in it, with the carrier's page. */
        parcels: { code: string; url: string | null }[];
        coupon: string | null;
        lead: LeadSourceRow | null;
        total: string;
        net: string;
        vat: string;
        created_at: string;
        url: string;
    };
    lines: {
        id: number;
        kind: string;
        name: string;
        variant: string;
        sku: string | null;
        quantity: number;
        unit: string;
        vat: string;
        total: string;
        /** What the customer gave for it; a file has its admin link. */
        custom: {
            id: string;
            label: string;
            value: string;
            url: string | null;
        }[];
    }[];
    /** The links of the bought files. */
    downloads: {
        name: string;
        usable: boolean;
        count: number;
        max_count: number;
        expires_at: string;
    }[];
    /** When the customer asked for the download at once. */
    waiver_at: string | null;
    events: {
        id: number;
        type: string;
        value: string;
        user: string | null;
        created_at: string;
    }[];
    payments: OnlinePayment[];
    invoices: OrderInvoice[];
    invoicing: boolean;
    currency: string;
    statuses: string[];
    paymentStatuses: string[];
}>();

setLayoutProps({
    breadcrumbs: [
        { title: t('shop.orders.title'), href: urls.shopOrders },
        { title: props.order.number, href: urls.shopOrder(props.order.id) },
    ],
});

const format = useFormats();
const form = useForm({
    status: props.order.status,
    payment_status: props.order.payment_status,
    tracking: props.order.tracking ?? '',
    staff_note: props.order.staff_note ?? '',
    notify: true,
});
async function renewDownloads(): Promise<void> {
    const isSure = await confirm({
        title: t('shop.orders.downloads.renew'),
        text: t('shop.orders.downloads.renew_confirm'),
        button: t('shop.orders.downloads.renew'),
    });

    if (isSure) {
        router.post(
            urls.shopOrderDownloads(props.order.id),
            {},
            { preserveScroll: true },
        );
    }
}

// A refund made beside the form changes it too.
watch(
    () => props.order.payment_status,
    (status) => (form.payment_status = status),
);
const options = (kind: 'statuses' | 'payments', keys: string[]) =>
    keys.map((key) => ({
        value: key,
        label: t(`shop.orders.${kind}.${key}` as TranslationKey),
    }));
const statusChanges = computed(() => form.status !== props.order.status);

function eventText(event: (typeof props.events)[number]): string {
    const value =
        event.type === 'status'
            ? t(`shop.orders.statuses.${event.value}` as TranslationKey)
            : event.type === 'payment'
              ? t(`shop.orders.payments.${event.value}` as TranslationKey)
              : event.type === 'payment_problem'
                ? t(`shop.orders.problems.${event.value}` as TranslationKey)
                : event.type === 'mail'
                  ? t(
                        `shop.orders.${props.statuses.includes(event.value) ? 'statuses' : 'mails'}.${event.value}` as TranslationKey,
                    )
                  : event.value;

    return t(`shop.orders.events.${event.type}` as TranslationKey, { value });
}
</script>

<template>
    <div class="max-w-6xl space-y-6 px-4 py-6">
        <PageHeader
            :title="t('shop.orders.one', { number: order.number })"
            :description="format.dateTime(order.created_at)"
        >
            <Button v-if="!order.anonymized" variant="outline" as-child>
                <a :href="order.url" target="_blank" rel="noopener">
                    <ExternalLink />{{ t('shop.orders.customer_page') }}
                </a>
            </Button>
        </PageHeader>
        <p v-if="order.anonymized" class="text-sm text-muted-foreground">
            {{ t('shop.orders.anonymized') }}
        </p>
        <div class="flex gap-2">
            <OrderBadge kind="statuses" :state="order.status" />
            <OrderBadge kind="payments" :state="order.payment_status" />
        </div>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="min-w-0 space-y-6">
                <div class="rounded-md border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{{
                                    t('shop.orders.item')
                                }}</TableHead>
                                <TableHead class="text-right">{{
                                    t('shop.orders.unit')
                                }}</TableHead>
                                <TableHead>{{
                                    t('shop.settings.vat')
                                }}</TableHead>
                                <TableHead class="text-right">{{
                                    t('shop.orders.total')
                                }}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="line in lines" :key="line.id">
                                <TableCell>
                                    <template v-if="line.kind === 'item'"
                                        >{{ line.quantity }} ×
                                    </template>
                                    {{ line.name }}
                                    <span
                                        v-if="line.variant || line.sku"
                                        class="block text-xs text-muted-foreground"
                                        >{{
                                            [line.variant, line.sku]
                                                .filter(Boolean)
                                                .join(' · ')
                                        }}</span
                                    >
                                    <span
                                        v-for="given in line.custom"
                                        :key="given.id"
                                        class="block text-xs whitespace-pre-line"
                                        >{{ given.label }}:
                                        <a
                                            v-if="given.url"
                                            :href="given.url"
                                            target="_blank"
                                            rel="noopener"
                                            class="underline underline-offset-4"
                                            >{{ given.value }}</a
                                        ><template v-else>{{
                                            given.value
                                        }}</template></span
                                    >
                                </TableCell>
                                <TableCell
                                    class="text-right whitespace-nowrap tabular-nums"
                                    >{{ line.unit }}</TableCell
                                >
                                <TableCell>{{ line.vat }}</TableCell>
                                <TableCell
                                    class="text-right whitespace-nowrap tabular-nums"
                                    >{{ line.total }}</TableCell
                                >
                            </TableRow>
                        </TableBody>
                    </Table>
                    <dl
                        class="grid grid-cols-[1fr_auto] gap-x-6 gap-y-1 border-t p-4 text-right text-sm tabular-nums"
                    >
                        <template v-if="order.coupon">
                            <dt class="text-muted-foreground">
                                {{ t('shop.orders.coupon') }}
                            </dt>
                            <dd class="font-mono">{{ order.coupon }}</dd>
                        </template>
                        <dt class="text-muted-foreground">
                            {{ t('shop.orders.net') }}
                        </dt>
                        <dd>{{ order.net }}</dd>
                        <dt class="text-muted-foreground">
                            {{ t('shop.settings.vat') }}
                        </dt>
                        <dd>{{ order.vat }}</dd>
                        <dt class="text-base font-semibold">
                            {{ t('shop.orders.total') }}
                        </dt>
                        <dd class="text-base font-semibold">
                            {{ order.total }}
                        </dd>
                    </dl>
                </div>

                <div class="grid gap-4 text-sm wrap-anywhere sm:grid-cols-2">
                    <section class="space-y-1 rounded-lg border p-4">
                        <h2 class="font-semibold">
                            {{ t('shop.orders.customer') }}
                        </h2>
                        <p>{{ order.name }}</p>
                        <p>
                            <a
                                :href="`mailto:${order.email}`"
                                class="underline-offset-4 hover:underline"
                                >{{ order.email }}</a
                            >
                        </p>
                        <p v-if="order.phone">
                            <a
                                :href="`tel:${order.phone.replace(/[^+\d]/g, '')}`"
                                class="underline-offset-4 hover:underline"
                                >{{ order.phone }}</a
                            >
                        </p>
                    </section>
                    <section class="space-y-1 rounded-lg border p-4">
                        <h2 class="font-semibold">
                            {{ t('shop.orders.billing') }}
                        </h2>
                        <p>{{ order.billing.company || order.billing.name }}</p>
                        <p v-if="order.billing.tax_number">
                            {{ t('shop.orders.tax_number') }}:
                            {{ order.billing.tax_number }}
                        </p>
                        <p>{{ order.billing.zip }} {{ order.billing.city }}</p>
                        <p>{{ order.billing.address }}</p>
                        <p>{{ order.billing.country }}</p>
                    </section>
                    <section class="space-y-1 rounded-lg border p-4">
                        <h2 class="font-semibold">
                            {{ t('shop.orders.shipping') }}
                        </h2>
                        <p>
                            {{
                                order.shipping_name ??
                                t('shop.orders.no_shipping')
                            }}
                        </p>
                        <template v-if="order.point">
                            <p>{{ order.point.name }}</p>
                            <p>
                                {{ order.point.zip }} {{ order.point.city }},
                                {{ order.point.address }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ t('shop.orders.point') }}:
                                {{ order.point.id }}
                            </p>
                        </template>
                        <template v-if="order.shipping">
                            <p>{{ order.shipping.name }}</p>
                            <p>
                                {{ order.shipping.zip }}
                                {{ order.shipping.city }}
                            </p>
                            <p>{{ order.shipping.address }}</p>
                            <p>{{ order.shipping.country }}</p>
                        </template>
                    </section>
                    <section class="space-y-1 rounded-lg border p-4">
                        <h2 class="font-semibold">
                            {{ t('shop.orders.payment') }}
                        </h2>
                        <p>{{ order.payment_name }}</p>
                        <div v-if="order.lead" class="pt-2">
                            <h3 class="text-sm font-semibold">
                                {{ t('leads.lead') }}
                            </h3>
                            <LeadSource :lead="order.lead" />
                        </div>
                        <template v-if="order.tax">
                            <p>
                                {{
                                    t(
                                        `shop.orders.tax.${order.tax.mode}` as TranslationKey,
                                        { country: order.tax.country },
                                    )
                                }}
                            </p>
                            <p
                                v-if="
                                    order.tax.vat_number && order.tax.checked_at
                                "
                                class="text-muted-foreground"
                            >
                                {{ order.tax.name }}
                                {{
                                    t('shop.orders.tax.checked', {
                                        number: order.tax.vat_number,
                                        time: format.dateTime(
                                            order.tax.checked_at,
                                        ),
                                    })
                                }}
                            </p>
                        </template>
                    </section>
                    <section
                        v-if="order.note"
                        class="space-y-1 rounded-lg border p-4 sm:col-span-2"
                    >
                        <h2 class="font-semibold">
                            {{ t('shop.orders.note') }}
                        </h2>
                        <p class="whitespace-pre-line">{{ order.note }}</p>
                    </section>
                </div>
            </div>

            <aside class="space-y-6">
                <form
                    class="space-y-4 rounded-lg border p-4"
                    @submit.prevent="
                        form.put(urls.shopOrder(order.id), {
                            preserveScroll: true,
                        })
                    "
                >
                    <FormField
                        :label="t('common.status')"
                        :error="form.errors.status"
                        v-slot="{ field }"
                    >
                        <NativeSelect
                            v-bind="field"
                            v-model="form.status"
                            :options="options('statuses', statuses)"
                        />
                    </FormField>
                    <FormField
                        :label="t('shop.orders.payment')"
                        :error="form.errors.payment_status"
                        v-slot="{ field }"
                    >
                        <NativeSelect
                            v-bind="field"
                            v-model="form.payment_status"
                            :options="options('payments', paymentStatuses)"
                        />
                    </FormField>
                    <FormField
                        :label="t('shop.orders.tracking')"
                        :help="t('shop.orders.tracking_help')"
                        :error="form.errors.tracking"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="form.tracking"
                            maxlength="200"
                        />
                        <p
                            v-if="order.parcels.some((parcel) => parcel.url)"
                            class="flex flex-wrap gap-x-3 text-sm"
                        >
                            <a
                                v-for="parcel in order.parcels.filter(
                                    (item) => item.url,
                                )"
                                :key="parcel.code"
                                :href="parcel.url ?? ''"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="underline underline-offset-4"
                                >{{
                                    t('shop.orders.follow', {
                                        code: parcel.code,
                                    })
                                }}</a
                            >
                        </p>
                    </FormField>
                    <FormField
                        :label="t('shop.orders.staff_note')"
                        :help="t('shop.orders.staff_note_help')"
                        :error="form.errors.staff_note"
                        v-slot="{ field }"
                    >
                        <textarea
                            v-bind="field"
                            v-model="form.staff_note"
                            rows="3"
                            maxlength="5000"
                            class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring"
                        />
                    </FormField>
                    <Label
                        v-if="statusChanges"
                        class="flex items-center gap-2 font-normal"
                    >
                        <Checkbox v-model="form.notify" />
                        {{ t('shop.orders.notify') }}
                    </Label>
                    <p
                        v-if="statusChanges && form.status === 'cancelled'"
                        class="text-sm text-muted-foreground"
                    >
                        {{ t('shop.orders.cancel_help') }}
                    </p>
                    <Button type="submit" :disabled="form.processing">
                        {{ t('common.save') }}
                    </Button>
                </form>
                <section
                    v-if="downloads.length"
                    class="space-y-3 rounded-lg border p-4 text-sm"
                >
                    <h2 class="font-semibold">
                        {{ t('shop.orders.downloads.title') }}
                    </h2>
                    <ul class="space-y-1">
                        <li v-for="file in downloads" :key="file.name">
                            {{ file.name }}
                            <span class="block text-xs text-muted-foreground"
                                >{{
                                    t('shop.orders.downloads.count', {
                                        count: file.count,
                                        max: file.max_count,
                                    })
                                }}
                                ·
                                {{
                                    t('shop.orders.downloads.until', {
                                        date: format.dateTime(file.expires_at),
                                    })
                                }}</span
                            >
                        </li>
                    </ul>
                    <p v-if="waiver_at" class="text-xs text-muted-foreground">
                        {{
                            t('shop.orders.downloads.waiver', {
                                date: format.dateTime(waiver_at),
                            })
                        }}
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="renewDownloads"
                    >
                        {{ t('shop.orders.downloads.renew') }}
                    </Button>
                </section>
                <OrderInvoices
                    v-if="invoicing || invoices.length"
                    :order-id="order.id"
                    :invoices="invoices"
                    :invoicing="invoicing"
                    :paid="order.payment_status === 'paid'"
                />
                <OnlinePayments
                    v-if="payments.length"
                    :payments="payments"
                    :currency="currency"
                    :help="t('payments.list.help_order')"
                />
                <section class="space-y-3 rounded-lg border p-4 text-sm">
                    <h2 class="font-semibold">
                        {{ t('shop.orders.history') }}
                    </h2>
                    <ol class="space-y-3">
                        <li v-for="event in events" :key="event.id">
                            <p>{{ eventText(event) }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ format.dateTime(event.created_at)
                                }}{{ event.user ? ` · ${event.user}` : '' }}
                            </p>
                        </li>
                    </ol>
                </section>
            </aside>
        </div>
    </div>
</template>
