<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ExternalLink } from '@lucide/vue';
import { ref } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { confirm } from '@/composables/useConfirm';
import { useFormats } from '@/composables/useFormats';
import { t, type TranslationKey } from '@/lib/i18n';
import { urls } from '@/lib/urls';

/** The invoices of an order, made at the invoicing service. */
export type OrderInvoice = {
    id: string;
    kind: 'invoice' | 'storno';
    status: 'pending' | 'issued' | 'failed' | 'cancelled';
    number: string | null;
    provider: string;
    error: string | null;
    /** The service knows that it is paid. */
    paid: boolean;
    created_at: string;
};

const props = defineProps<{
    orderId: string;
    invoices: OrderInvoice[];
    /** A service is set up. */
    invoicing: boolean;
    /** The order is paid. */
    paid: boolean;
}>();

const format = useFormats();
const busy = ref(false);
const error = ref<string | null>(null);
const standing = () =>
    props.invoices.some(
        (invoice) => invoice.kind === 'invoice' && invoice.status === 'issued',
    );

function send(url: string): void {
    router.post(
        url,
        {},
        {
            preserveScroll: true,
            onStart: () => {
                busy.value = true;
                error.value = null;
            },
            onError: (found) => (error.value = found.invoice),
            onFinish: () => (busy.value = false),
        },
    );
}

async function issue(): Promise<void> {
    const isSure = await confirm({
        title: t('shop.orders.invoices.issue'),
        text: t('shop.orders.invoices.issue_confirm'),
        button: t('shop.orders.invoices.issue'),
    });

    if (isSure) {
        send(urls.shopOrderInvoice(props.orderId));
    }
}

async function cancel(invoice: OrderInvoice): Promise<void> {
    const isSure = await confirm({
        title: t('shop.orders.invoices.cancel'),
        text: t('shop.orders.invoices.cancel_confirm', {
            number: invoice.number ?? '',
        }),
        button: t('shop.orders.invoices.cancel'),
        destructive: true,
    });

    if (isSure) {
        send(urls.shopInvoice(invoice.id, 'cancel'));
    }
}
</script>

<template>
    <section class="space-y-3 rounded-lg border p-4 text-sm">
        <h2 class="font-semibold">{{ t('shop.orders.invoices.title') }}</h2>
        <p v-if="!invoices.length" class="text-muted-foreground">
            {{
                invoicing
                    ? t('shop.orders.invoices.none')
                    : t('shop.orders.invoices.off')
            }}
        </p>
        <div v-for="invoice in invoices" :key="invoice.id" class="space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <Badge
                    :variant="
                        invoice.status === 'issued' ? 'default' : 'secondary'
                    "
                    >{{
                        t(
                            `shop.orders.invoices.statuses.${invoice.status}` as TranslationKey,
                        )
                    }}</Badge
                >
                <span class="font-medium">{{
                    invoice.number ??
                    t(
                        `shop.orders.invoices.kinds.${invoice.kind}` as TranslationKey,
                    )
                }}</span>
            </div>
            <p class="text-xs text-muted-foreground">
                {{
                    t(
                        `shop.orders.invoices.kinds.${invoice.kind}` as TranslationKey,
                    )
                }}
                ·
                {{
                    t(
                        `shop.invoicing.providers.${invoice.provider}` as TranslationKey,
                    )
                }}
                · {{ format.dateTime(invoice.created_at) }}
                <template v-if="invoice.paid">
                    · {{ t('shop.orders.invoices.paid') }}</template
                >
            </p>
            <p v-if="invoice.error" class="text-destructive">
                {{ invoice.error }}
            </p>
            <p
                v-if="invoice.status === 'pending'"
                class="text-xs text-muted-foreground"
            >
                {{ t('shop.orders.invoices.pending_help') }}
            </p>
            <div
                v-if="['issued', 'cancelled'].includes(invoice.status)"
                class="flex flex-wrap gap-2"
            >
                <Button variant="outline" size="sm" as-child>
                    <a
                        :href="urls.shopInvoice(invoice.id, 'pdf')"
                        target="_blank"
                        rel="noopener"
                        ><ExternalLink />{{ t('shop.orders.invoices.open') }}</a
                    >
                </Button>
                <Button
                    v-if="
                        invoice.kind === 'invoice' &&
                        invoice.status === 'issued'
                    "
                    variant="outline"
                    size="sm"
                    :disabled="busy"
                    @click="cancel(invoice)"
                >
                    {{ t('shop.orders.invoices.cancel') }}
                </Button>
                <Button
                    v-if="
                        paid &&
                        !invoice.paid &&
                        invoice.kind === 'invoice' &&
                        invoice.status === 'issued'
                    "
                    variant="outline"
                    size="sm"
                    :disabled="busy"
                    @click="send(urls.shopInvoice(invoice.id, 'pay'))"
                >
                    {{ t('shop.orders.invoices.pay') }}
                </Button>
            </div>
        </div>
        <p v-if="error" class="text-destructive" role="alert">{{ error }}</p>
        <Button
            v-if="invoicing && !standing()"
            variant="outline"
            size="sm"
            :disabled="busy"
            @click="issue"
        >
            {{ t('shop.orders.invoices.issue') }}
        </Button>
    </section>
</template>
