<script setup lang="ts">
import { intlLocale } from '@/lib/i18n';
import { router, useForm } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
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
import { t, type TranslationKey } from '@/lib/i18n';
import { urls } from '@/lib/urls';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('leads.title'), href: urls.siteLeads }],
    },
});

type Counts = { forms: number; orders: number; value: number };

const props = defineProps<{
    enabled: boolean;
    conversion: string;
    days: number;
    periods: number[];
    report: Counts & {
        total: number;
        currency: string | null;
        channels: (Counts & { channel: string })[];
        sources: (Counts & {
            source: string | null;
            medium: string | null;
            campaign: string | null;
        })[];
        landings: { page: string; count: number }[];
    };
}>();

const form = useForm({ enabled: props.enabled, conversion: props.conversion });

function period(days: string | number | undefined): void {
    router.get(urls.siteLeads, { days }, { preserveScroll: true });
}

/** Ten-thousandths of the shop's currency. */
const money = (value: number): string =>
    props.report.currency
        ? new Intl.NumberFormat(intlLocale(), {
              style: 'currency',
              currency: props.report.currency,
              maximumFractionDigits: props.report.currency === 'HUF' ? 0 : 2,
          }).format(value / 10000)
        : '—';
const channel = (key: string): string =>
    t(`leads.channels.${key}` as TranslationKey);
</script>

<template>
    <div class="max-w-5xl space-y-8 px-4 py-6">
        <PageHeader
            :title="t('leads.title')"
            :description="t('leads.description')"
        />

        <form
            class="space-y-4 rounded-lg border p-4"
            @submit.prevent="form.put(urls.siteLeads, { preserveScroll: true })"
        >
            <div>
                <Label class="flex items-center gap-2 font-normal">
                    <Checkbox v-model="form.enabled" />
                    {{ t('leads.enabled') }}
                </Label>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ t('leads.enabled_help') }}
                </p>
            </div>
            <FormField
                :label="t('leads.conversion')"
                :help="t('leads.conversion_help')"
                :error="form.errors.conversion"
                v-slot="{ field }"
            >
                <Input
                    v-bind="field"
                    v-model="form.conversion"
                    maxlength="100"
                    class="max-w-sm"
                />
            </FormField>
            <Button type="submit" :disabled="form.processing">{{
                t('common.save')
            }}</Button>
        </form>

        <section class="space-y-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div class="grid gap-1">
                    <Label for="leads-period">{{ t('leads.period') }}</Label>
                    <NativeSelect
                        id="leads-period"
                        :model-value="days"
                        :options="
                            periods.map((value) => ({
                                value,
                                label: t('leads.days', { days: value }),
                            }))
                        "
                        class="w-48"
                        @update:model-value="period"
                    />
                </div>
                <Button
                    v-if="conversion"
                    as="a"
                    variant="outline"
                    :href="`${urls.siteLeadsGoogleAds}?days=${days}`"
                    :title="t('leads.google_ads_help')"
                >
                    <Download />{{ t('leads.google_ads') }}
                </Button>
            </div>

            <dl class="grid gap-3 sm:grid-cols-4">
                <div
                    v-for="[label, value] in [
                        [t('leads.total'), String(report.total)],
                        [t('leads.forms'), String(report.forms)],
                        [t('leads.orders'), String(report.orders)],
                        [t('leads.value'), money(report.value)],
                    ]"
                    :key="label"
                    class="rounded-lg border p-3"
                >
                    <dt class="text-sm text-muted-foreground">{{ label }}</dt>
                    <dd class="text-xl font-semibold tabular-nums">
                        {{ value }}
                    </dd>
                </div>
            </dl>

            <p
                v-if="report.total === 0"
                class="rounded-lg border border-dashed p-4 text-sm text-muted-foreground"
            >
                {{ t('leads.empty') }}
            </p>

            <template v-else>
                <h2 class="text-sm font-semibold">
                    {{ t('leads.channels_title') }}
                </h2>
                <div class="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{{ t('leads.channel') }}</TableHead>
                                <TableHead class="text-right">{{
                                    t('leads.forms')
                                }}</TableHead>
                                <TableHead class="text-right">{{
                                    t('leads.orders')
                                }}</TableHead>
                                <TableHead class="text-right">{{
                                    t('leads.value')
                                }}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="row in report.channels"
                                :key="row.channel"
                            >
                                <TableCell>{{
                                    channel(row.channel)
                                }}</TableCell>
                                <TableCell class="text-right tabular-nums">{{
                                    row.forms
                                }}</TableCell>
                                <TableCell class="text-right tabular-nums">{{
                                    row.orders
                                }}</TableCell>
                                <TableCell class="text-right tabular-nums">{{
                                    money(row.value)
                                }}</TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>

                <h2 class="text-sm font-semibold">
                    {{ t('leads.sources_title') }}
                </h2>
                <div class="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{{ t('leads.source') }}</TableHead>
                                <TableHead>{{ t('leads.medium') }}</TableHead>
                                <TableHead>{{ t('leads.campaign') }}</TableHead>
                                <TableHead class="text-right">{{
                                    t('leads.forms')
                                }}</TableHead>
                                <TableHead class="text-right">{{
                                    t('leads.orders')
                                }}</TableHead>
                                <TableHead class="text-right">{{
                                    t('leads.value')
                                }}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="(row, index) in report.sources"
                                :key="index"
                            >
                                <TableCell>{{
                                    row.source ?? t('leads.none')
                                }}</TableCell>
                                <TableCell>{{
                                    row.medium ?? t('leads.none')
                                }}</TableCell>
                                <TableCell class="max-w-56 truncate">{{
                                    row.campaign ?? t('leads.none')
                                }}</TableCell>
                                <TableCell class="text-right tabular-nums">{{
                                    row.forms
                                }}</TableCell>
                                <TableCell class="text-right tabular-nums">{{
                                    row.orders
                                }}</TableCell>
                                <TableCell class="text-right tabular-nums">{{
                                    money(row.value)
                                }}</TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>

                <template v-if="report.landings.length">
                    <h2 class="text-sm font-semibold">
                        {{ t('leads.landings_title') }}
                    </h2>
                    <ul class="divide-y rounded-lg border text-sm">
                        <li
                            v-for="row in report.landings"
                            :key="row.page"
                            class="flex justify-between gap-3 px-3 py-2"
                        >
                            <span class="truncate font-mono text-xs">{{
                                row.page
                            }}</span>
                            <span class="tabular-nums">{{ row.count }}</span>
                        </li>
                    </ul>
                </template>
            </template>
        </section>
    </div>
</template>
