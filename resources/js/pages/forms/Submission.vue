<script setup lang="ts">
import LeadSource from '@/components/LeadSource.vue';
import type { LeadSourceRow } from '@/types/ui';
import { router } from '@inertiajs/vue3';
import { Download, Star, Trash2 } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import OnlinePayments from '@/components/payments/OnlinePayments.vue';
import type { OnlinePayment } from '@/components/payments/OnlinePayments.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { confirm } from '@/composables/useConfirm';
import { useFormats } from '@/composables/useFormats';
import { t, type TranslationKey } from '@/lib/i18n';
import { formatBytes } from '@/lib/media';
import { urls } from '@/lib/urls';

const props = defineProps<{
    form: { id: string; name: string };
    submission: {
        id: string;
        created_at: string;
        page: string | null;
        lead: LeadSourceRow | null;
        starred: boolean;
        newsletter: string | null;
        pay_status: string | null;
        pay_currency: string | null;
        payments: OnlinePayment[];
        answers: {
            key: string;
            label: string;
            type: string;
            value: string | string[];
        }[];
        files: {
            id: string;
            field: string;
            name: string;
            size: number;
            url: string;
        }[];
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('forms.title'), href: urls.forms }],
    },
});

const formats = useFormats();
const filesOf = (key: string) =>
    props.submission.files.filter((file) => file.field === key);
const value = (answer: { value: string | string[] }): string =>
    Array.isArray(answer.value) ? answer.value.join(', ') : answer.value;

function star(): void {
    router.put(
        urls.submission(props.submission.id),
        { starred: !props.submission.starred },
        { preserveScroll: true },
    );
}

function unread(): void {
    router.put(
        urls.submission(props.submission.id),
        { read: false },
        { onSuccess: () => router.get(urls.formSubmissions(props.form.id)) },
    );
}

async function remove(): Promise<void> {
    if (
        await confirm({
            title: t('forms.delete_submissions_title'),
            text: t('forms.delete_submissions_text', { count: '1' }),
            button: t('common.delete'),
            destructive: true,
        })
    ) {
        router.delete(urls.formSubmissions(props.form.id), {
            data: { ids: [props.submission.id] },
        });
    }
}
</script>

<template>
    <div class="max-w-3xl space-y-6 px-4 py-6">
        <PageHeader
            :title="form.name"
            :description="
                t('forms.sent_at', {
                    date: formats.dateTime(submission.created_at),
                    page: submission.page ?? '—',
                })
            "
        >
            <div class="flex gap-2">
                <Button
                    variant="outline"
                    :aria-pressed="submission.starred"
                    @click="star"
                >
                    <Star
                        :class="{
                            'fill-amber-400 text-amber-500': submission.starred,
                        }"
                    />{{ t('forms.star') }}
                </Button>
                <Button variant="outline" @click="unread">{{
                    t('forms.mark_unread')
                }}</Button>
                <Button variant="ghost" @click="remove"
                    ><Trash2 />{{ t('common.delete') }}</Button
                >
            </div>
        </PageHeader>
        <section
            v-if="submission.lead"
            class="space-y-1 rounded-lg border p-4 text-sm"
        >
            <h2 class="font-semibold">{{ t('leads.lead') }}</h2>
            <LeadSource :lead="submission.lead" />
        </section>

        <template v-if="submission.pay_status">
            <Badge
                :variant="
                    submission.pay_status === 'paid' ? 'default' : 'secondary'
                "
                >{{
                    t(
                        `payments.statuses.${submission.pay_status}` as TranslationKey,
                    )
                }}</Badge
            >
            <OnlinePayments
                v-if="submission.payments.length && submission.pay_currency"
                :payments="submission.payments"
                :currency="submission.pay_currency"
            />
        </template>

        <dl class="divide-y rounded-xl border bg-card">
            <div
                v-for="answer in submission.answers"
                :key="answer.key"
                class="grid gap-1 px-5 py-4 sm:grid-cols-[12rem_minmax(0,1fr)] sm:gap-4"
            >
                <dt class="text-sm text-muted-foreground">
                    {{ answer.label || answer.key }}
                </dt>
                <dd class="text-sm break-words whitespace-pre-line">
                    <template v-if="answer.type === 'file'">
                        <span v-if="filesOf(answer.key).length === 0">—</span>
                        <a
                            v-for="file in filesOf(answer.key)"
                            :key="file.id"
                            :href="file.url"
                            class="inline-flex items-center gap-2 text-primary hover:underline"
                        >
                            <Download class="size-4" />{{ file.name }}
                            <span class="text-muted-foreground"
                                >({{ formatBytes(file.size) }})</span
                            >
                        </a>
                    </template>
                    <a
                        v-else-if="answer.type === 'email' && value(answer)"
                        :href="`mailto:${value(answer)}`"
                        class="text-primary hover:underline"
                        >{{ value(answer) }}</a
                    >
                    <template v-else>{{ value(answer) || '—' }}</template>
                </dd>
            </div>
        </dl>
        <p
            v-if="submission.newsletter"
            class="text-sm"
            :class="
                submission.newsletter.startsWith('error|')
                    ? 'text-destructive'
                    : 'text-muted-foreground'
            "
        >
            {{ t('forms.newsletter.status') }}:
            {{
                submission.newsletter === 'ok'
                    ? t('forms.newsletter.ok')
                    : submission.newsletter === 'pending'
                      ? t('forms.newsletter.pending')
                      : t('forms.newsletter.error', {
                            message: submission.newsletter.slice(6),
                        })
            }}
        </p>
        <p v-if="submission.files.length" class="text-xs text-muted-foreground">
            {{ t('forms.file_warning') }}
        </p>
    </div>
</template>
