<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import GatewaySettings from '@/components/payments/GatewaySettings.vue';
import type {
    Gateway,
    GatewayKey,
} from '@/components/payments/GatewaySettings.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

type Values = {
    gateways: Record<GatewayKey, Gateway>;
    secrets: Record<string, string>;
};

const props = defineProps<{
    values: Values;
    notifyUrls: Record<GatewayKey, string>;
    currencies: Record<GatewayKey, string[]>;
    hasSecret: Record<string, boolean>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('payments.title'), href: urls.payments }],
    },
});

const copy = (): Values => JSON.parse(JSON.stringify(props.values)) as Values;
const form = useForm(copy());
const errors = computed(() => form.errors as Record<string, string>);
const keys = Object.keys(props.values.gateways) as GatewayKey[];

function save(): void {
    form.put(urls.payments, {
        preserveScroll: true,
        // The typed keys are there now: they never come back.
        onSuccess: () => {
            form.defaults(copy());
            form.reset();
        },
    });
}
</script>

<template>
    <form class="max-w-3xl space-y-6 px-4 py-6" @submit.prevent="save">
        <PageHeader
            :title="t('payments.title')"
            :description="t('payments.description')"
        />
        <section
            v-for="key in keys"
            :key="key"
            class="space-y-4 rounded-xl border bg-card p-5"
        >
            <div class="space-y-1">
                <Label class="flex items-center gap-2 text-base font-medium">
                    <Checkbox v-model="form.gateways[key].enabled" />
                    {{ t(`payments.gateways.${key}`) }}
                </Label>
                <p class="text-sm text-muted-foreground">
                    {{
                        t('payments.currencies', {
                            list: currencies[key].join(', '),
                        })
                    }}
                </p>
                <p
                    v-if="
                        values.gateways[key].enabled &&
                        !form.gateways[key].enabled
                    "
                    class="text-sm text-destructive"
                    role="status"
                >
                    {{ t('payments.off_note') }}
                </p>
            </div>
            <GatewaySettings
                v-if="form.gateways[key].enabled"
                v-model:gateway="form.gateways[key]"
                v-model:secrets="form.secrets"
                :name="key"
                :has-secret="hasSecret"
                :notify-url="notifyUrls[key]"
                :errors="errors"
            />
        </section>
        <Button type="submit" :disabled="form.processing">{{
            t('common.save')
        }}</Button>
    </form>
</template>
