<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import {
    Check,
    ExternalLink,
    MessageSquareReply,
    ShieldAlert,
    Trash2,
    Undo2,
} from '@lucide/vue';
import { ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Button } from '@/components/ui/button';
import { confirm } from '@/composables/useConfirm';
import { useFormats } from '@/composables/useFormats';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { Paginated } from '@/types/ui';

type Status = 'pending' | 'approved' | 'spam';
type Row = {
    id: string;
    name: string;
    email: string;
    body: string;
    status: Status;
    staff: boolean;
    created_at: string;
    entry: { id: string; title: string; url: string | null };
    parent: { name: string } | null;
};

defineProps<{
    status: Status;
    counts: Partial<Record<Status, number>>;
    comments: Paginated<Row>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('comments.title'), href: urls.comments }],
    },
});

const formats = useFormats();
const tabs: Status[] = ['pending', 'approved', 'spam'];
const replying = ref<string | null>(null);
const reply = useForm({ body: '' });

function act(comment: Row, action: 'approve' | 'hold' | 'spam'): void {
    router.post(
        `${urls.comments}/${comment.id}/${action}`,
        {},
        { preserveScroll: true },
    );
}

async function remove(comment: Row): Promise<void> {
    const confirmed = await confirm({
        title: t('comments.delete_title'),
        text: t('comments.delete_text'),
        button: t('comments.delete'),
        destructive: true,
    });

    if (confirmed) {
        router.delete(`${urls.comments}/${comment.id}`, {
            preserveScroll: true,
        });
    }
}

function openReply(comment: Row): void {
    replying.value = comment.id;
    reply.reset();
}

function sendReply(comment: Row): void {
    reply.post(`${urls.comments}/${comment.id}/reply`, {
        preserveScroll: true,
        onSuccess: () => {
            replying.value = null;
            reply.reset();
        },
    });
}
</script>

<template>
    <div class="max-w-4xl space-y-6 px-4 py-6">
        <PageHeader
            :title="t('comments.title')"
            :description="t('comments.description')"
        />

        <nav class="flex gap-1 border-b" :aria-label="t('comments.title')">
            <Link
                v-for="tab in tabs"
                :key="tab"
                :href="`${urls.comments}?status=${tab}`"
                class="-mb-px flex items-center gap-2 border-b-2 px-3 py-2 text-sm"
                :class="
                    status === tab
                        ? 'border-primary font-medium text-foreground'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                :aria-current="status === tab ? 'page' : undefined"
            >
                {{ t(`comments.tabs.${tab}`) }}
                <span
                    v-if="counts[tab]"
                    class="rounded-full bg-muted px-1.5 text-xs tabular-nums"
                    >{{ counts[tab] }}</span
                >
            </Link>
        </nav>

        <p
            v-if="comments.data.length === 0"
            class="py-10 text-center text-sm text-muted-foreground"
        >
            {{ t('comments.empty') }}
        </p>

        <ul v-else class="divide-y rounded-xl border bg-card">
            <li
                v-for="comment in comments.data"
                :key="comment.id"
                class="space-y-2 p-4"
            >
                <div
                    class="flex flex-wrap items-baseline gap-x-2 gap-y-1 text-sm"
                >
                    <strong>{{ comment.name }}</strong>
                    <span
                        v-if="comment.staff"
                        class="text-xs text-muted-foreground"
                        >({{ t('comments.staff') }})</span
                    >
                    <span class="text-muted-foreground">{{
                        comment.email
                    }}</span>
                    <span class="text-muted-foreground"
                        >· {{ formats.dateTime(comment.created_at) }}</span
                    >
                </div>
                <p class="text-xs text-muted-foreground">
                    {{ t('comments.on') }}
                    <a
                        v-if="comment.entry.url"
                        :href="comment.entry.url"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex items-center gap-1 font-medium text-foreground hover:underline"
                        >{{ comment.entry.title }}
                        <ExternalLink class="size-3" />
                    </a>
                    <span v-else class="font-medium text-foreground">{{
                        comment.entry.title
                    }}</span>
                    <template v-if="comment.parent">
                        ·
                        {{
                            t('comments.reply_to', {
                                name: comment.parent.name,
                            })
                        }}
                    </template>
                </p>
                <p class="text-sm break-words whitespace-pre-wrap">
                    {{ comment.body }}
                </p>

                <div class="flex flex-wrap gap-1 pt-1">
                    <Button
                        v-if="comment.status !== 'approved'"
                        size="sm"
                        @click="act(comment, 'approve')"
                    >
                        <Check class="size-4" />
                        {{
                            comment.status === 'spam'
                                ? t('comments.not_spam')
                                : t('comments.approve')
                        }}
                    </Button>
                    <Button
                        v-else
                        size="sm"
                        variant="outline"
                        @click="act(comment, 'hold')"
                    >
                        <Undo2 class="size-4" />
                        {{ t('comments.hold') }}
                    </Button>
                    <Button
                        v-if="comment.status !== 'spam'"
                        size="sm"
                        variant="ghost"
                        @click="openReply(comment)"
                    >
                        <MessageSquareReply class="size-4" />
                        {{ t('comments.reply') }}
                    </Button>
                    <Button
                        v-if="comment.status !== 'spam'"
                        size="sm"
                        variant="ghost"
                        @click="act(comment, 'spam')"
                    >
                        <ShieldAlert class="size-4" />
                        {{ t('comments.spam') }}
                    </Button>
                    <Button
                        size="sm"
                        variant="ghost"
                        class="text-destructive hover:text-destructive"
                        @click="remove(comment)"
                    >
                        <Trash2 class="size-4" />
                        {{ t('comments.delete') }}
                    </Button>
                </div>

                <form
                    v-if="replying === comment.id"
                    class="space-y-2 pt-2"
                    @submit.prevent="sendReply(comment)"
                >
                    <textarea
                        v-model="reply.body"
                        rows="3"
                        maxlength="5000"
                        required
                        :aria-label="t('comments.reply')"
                        :placeholder="t('comments.reply_placeholder')"
                        class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    />
                    <p
                        v-if="reply.errors.body"
                        class="text-xs text-destructive"
                    >
                        {{ reply.errors.body }}
                    </p>
                    <div class="flex gap-2">
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="reply.processing"
                            >{{ t('comments.send') }}</Button
                        >
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            @click="replying = null"
                            >{{ t('comments.cancel') }}</Button
                        >
                    </div>
                </form>
            </li>
        </ul>

        <Pagination :page="comments" />
    </div>
</template>
