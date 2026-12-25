<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import FormField from '@/components/FormField.vue';
import PriceInput from '@/components/shop/PriceInput.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { confirm } from '@/composables/useConfirm';
import { useFormats } from '@/composables/useFormats';
import { t, type TranslationKey } from '@/lib/i18n';
import { showAmount } from '@/lib/price';
import { urls } from '@/lib/urls';

/** The online payments of an order, a form or a booking, with the refund. */
export type OnlinePayment = {
    id: string;
    gateway: string;
    status: string;
    is_test: boolean;
    transaction: string | null;
    ref: string;
    error: string | null;
    amount: string;
    refunded: string | null;
    /** What can still be given back; null for nothing. */
    remaining: string | null;
    created_at: string;
};

const props = defineProps<{
    payments: OnlinePayment[];
    currency: string;
    /** What a refund does not do. */
    help?: string;
}>();

const format = useFormats();
const amounts = ref<Record<string, string | null>>(remaining());
const errors = ref<Record<string, string>>({});
const busy = ref(false);

function remaining(): Record<string, string | null> {
    return Object.fromEntries(
        props.payments.map((payment) => [payment.id, payment.remaining]),
    );
}

function send(payment: OnlinePayment, action: 'check' | 'refund'): void {
    router.post(
        urls.payment(payment.id, action),
        action === 'refund' ? { amount: amounts.value[payment.id] } : {},
        {
            preserveScroll: true,
            onStart: () => {
                busy.value = true;
                errors.value = {};
            },
            onSuccess: () => (amounts.value = remaining()),
            onError: (found) => (errors.value = { [payment.id]: found.amount }),
            onFinish: () => (busy.value = false),
        },
    );
}

async function refund(payment: OnlinePayment): Promise<void> {
    const amount = amounts.value[payment.id];
    const isSure = await confirm({
        title: t('payments.list.refund'),
        text: t('payments.list.confirm', {
            amount: `${amount ? showAmount(amount) : '0'} ${props.currency}`,
        }),
        button: t('payments.list.refund'),
        destructive: true,
    });

    if (isSure) {
        send(payment, 'refund');
    }
}
</script>

<template>
    <section class="space-y-4 rounded-lg border p-4 text-sm">
        <h2 class="font-semibold">{{ t('payments.list.title') }}</h2>
        <div
            v-for="payment in payments"
            :key="payment.id"
            class="space-y-2 border-t pt-4 first-of-type:border-t-0 first-of-type:pt-0"
        >
            <div class="flex flex-wrap items-center gap-2">
                <Badge
                    :variant="
                        payment.status === 'paid' ? 'default' : 'secondary'
                    "
                    >{{
                        t(
                            `payments.list.statuses.${payment.status}` as TranslationKey,
                        )
                    }}</Badge
                >
                <Badge v-if="payment.is_test" variant="outline">{{
                    t('payments.list.test')
                }}</Badge>
                <span class="ml-auto font-medium tabular-nums">{{
                    payment.amount
                }}</span>
            </div>
            <p class="text-xs break-all text-muted-foreground">
                {{
                    t(`payments.gateways.${payment.gateway}` as TranslationKey)
                }}
                · {{ format.dateTime(payment.created_at) }}<br />
                {{
                    t('payments.list.transaction', {
                        id: payment.transaction ?? payment.ref,
                    })
                }}
            </p>
            <p v-if="payment.error" class="text-destructive">
                {{
                    payment.error === 'mismatch'
                        ? t('payments.list.mismatch')
                        : payment.error
                }}
            </p>
            <p v-if="payment.refunded">
                {{
                    t('payments.list.refunded', {
                        amount: payment.refunded,
                    })
                }}
            </p>
            <p
                v-if="errors[payment.id] && !payment.remaining"
                class="text-destructive"
                role="alert"
            >
                {{ errors[payment.id] }}
            </p>
            <Button
                v-if="
                    ['started', 'processing', 'authorized'].includes(
                        payment.status,
                    )
                "
                variant="outline"
                size="sm"
                :disabled="busy"
                @click="send(payment, 'check')"
            >
                {{ t('payments.list.check') }}
            </Button>
            <form
                v-if="payment.remaining"
                class="space-y-2"
                @submit.prevent="refund(payment)"
            >
                <FormField
                    :label="t('payments.list.amount', { currency })"
                    :help="help"
                    :error="errors[payment.id]"
                    v-slot="{ field }"
                >
                    <PriceInput
                        v-bind="field"
                        v-model="amounts[payment.id]"
                        :rate="0"
                        :currency="currency"
                    />
                </FormField>
                <Button
                    type="submit"
                    variant="outline"
                    size="sm"
                    :disabled="busy || !amounts[payment.id]"
                >
                    {{ t('payments.list.refund') }}
                </Button>
            </form>
        </div>
    </section>
</template>
