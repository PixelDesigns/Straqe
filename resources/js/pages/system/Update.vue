<script setup lang="ts">
import { useEventListener } from '@vueuse/core';
import { computed, ref } from 'vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { driveRunner, post, UpdateError, uploadInChunks } from '@/lib/update';
import type { RunnerStatus, UpdatePhase } from '@/lib/update';
import { urls } from '@/lib/urls';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('update.title'), href: urls.update }],
    },
});

const props = defineProps<{
    version: string;
    available: boolean;
    result: {
        status: 'done' | 'rolled_back';
        from: string;
        to: string;
        error: string | null;
    } | null;
    runnerUrl: string;
}>();

type Phase =
    | Exclude<UpdatePhase, 'done' | 'rolled_back'>
    | 'upload'
    | 'verify'
    | 'extract'
    | 'wait';

const file = ref<File | null>(null);
const versions = ref<{ from: string; to: string } | null>(null);
const phase = ref<Phase | null>(null);
const fraction = ref<number | null>(null);
const error = ref('');

const isBusy = computed(() => phase.value !== null);
const percent = computed(() =>
    fraction.value === null ? null : Math.round(fraction.value * 100),
);

useEventListener(window, 'beforeunload', (event: BeforeUnloadEvent) => {
    if (isBusy.value) {
        event.preventDefault();
    }
});

const messages = {
    expired: t('update.session_expired'),
    lost: t('update.connection_lost'),
};

async function guarded(action: () => Promise<void>): Promise<void> {
    error.value = '';

    try {
        await action();
    } catch (reason) {
        error.value =
            reason instanceof UpdateError ? reason.message : messages.lost;
    } finally {
        phase.value = null;
        fraction.value = null;
    }
}

function choose(event: Event): void {
    file.value = (event.target as HTMLInputElement).files?.[0] ?? null;
    versions.value = null;
    error.value = '';
}

const prepare = (): Promise<void> =>
    guarded(async () => {
        if (!file.value) {
            return;
        }

        phase.value = 'upload';
        await uploadInChunks(
            file.value,
            (offset, chunk) =>
                post(
                    `${urls.updateStep('upload')}?offset=${offset}`,
                    messages,
                    chunk,
                ),
            (value) => (fraction.value = value),
        );

        phase.value = 'verify';
        fraction.value = null;
        const found = await post<{ from: string; to: string }>(
            urls.updateStep('verify'),
            messages,
        );

        phase.value = 'extract';
        let progress = { extracted: 0, total: 1 };

        while (progress.extracted < progress.total) {
            progress = await post<typeof progress>(
                urls.updateStep('extract'),
                messages,
            );
            fraction.value = progress.extracted / progress.total;
        }

        versions.value = found;
    });

async function askRunner(token: string): Promise<RunnerStatus> {
    const response = await fetch(props.runnerUrl, {
        method: 'POST',
        headers: { 'X-Update-Token': token },
    });

    if (!response.ok) {
        throw new Error(String(response.status));
    }

    return (await response.json()) as RunnerStatus;
}

const start = (): Promise<void> =>
    guarded(async () => {
        phase.value = 'wait';
        let token: string | null = null;

        while (token === null) {
            ({ token } = await post<{ token: string | null }>(
                urls.updateStep('start'),
                messages,
            ));

            if (token === null) {
                await new Promise((resolve) => setTimeout(resolve, 3000));
            }
        }

        const secret = token;
        phase.value = 'backup';
        const status = await driveRunner(
            () => askRunner(secret),
            (current) => {
                if (
                    current.phase !== 'done' &&
                    current.phase !== 'rolled_back'
                ) {
                    phase.value = current.phase;
                }
            },
        );

        if (status?.stuck) {
            throw new UpdateError(`${t('update.stuck')} ${status.error ?? ''}`);
        }

        if (status === null) {
            throw new UpdateError(messages.lost);
        }

        // A full reload: this page still runs the old JavaScript.
        phase.value = null;
        window.location.assign(urls.update);
    });
</script>

<template>
    <div class="max-w-2xl space-y-8 px-4 py-6">
        <PageHeader
            :title="t('update.title')"
            :description="t('update.description', { version })"
        />

        <Alert v-if="result && !isBusy && !versions">
            <AlertTitle>
                {{
                    t(
                        result.status === 'done'
                            ? 'update.done_title'
                            : 'update.failed_title',
                        { from: result.from, to: result.to },
                    )
                }}
            </AlertTitle>
            <AlertDescription>
                <p v-if="result.status === 'done'">
                    {{ t('update.done_text') }}
                </p>
                <template v-else>
                    <p>{{ t('update.failed_text') }}</p>
                    <p class="font-mono text-xs break-all">
                        {{ result.error }}
                    </p>
                </template>
            </AlertDescription>
        </Alert>

        <p v-if="!available" class="text-sm text-muted-foreground">
            {{ t('update.development') }}
        </p>

        <template v-else>
            <p
                v-if="error"
                role="alert"
                class="text-sm break-words text-red-600 dark:text-red-500"
            >
                {{ error }}
            </p>

            <div
                v-if="phase"
                class="space-y-3 rounded-lg border p-4"
                aria-live="polite"
            >
                <div class="flex items-center gap-3 text-sm font-medium">
                    <Spinner />
                    {{ t(`update.phase_${phase}`) }}
                    <span
                        v-if="percent !== null"
                        class="ml-auto text-muted-foreground tabular-nums"
                    >
                        {{ percent }}%
                    </span>
                </div>
                <div
                    v-if="percent !== null"
                    class="h-1.5 overflow-hidden rounded-full bg-muted"
                >
                    <div
                        class="h-full bg-primary transition-[width]"
                        :style="{ width: `${percent}%` }"
                    />
                </div>
                <p class="text-sm text-muted-foreground">
                    {{ t('update.keep_open') }}
                </p>
            </div>

            <section
                v-else-if="versions"
                class="space-y-4 rounded-lg border p-4"
            >
                <div class="space-y-1">
                    <h2 class="font-medium">
                        {{ t('update.ready_title', versions) }}
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{ t('update.ready_text') }}
                    </p>
                </div>
                <div class="flex gap-3">
                    <Button @click="start">{{ t('update.start') }}</Button>
                    <Button variant="outline" @click="versions = null">
                        {{ t('common.cancel') }}
                    </Button>
                </div>
            </section>

            <form v-else class="space-y-6" @submit.prevent="prepare">
                <FormField
                    :label="t('update.file')"
                    :help="t('update.choose')"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        type="file"
                        accept=".zip"
                        required
                        @change="choose"
                    />
                </FormField>
                <Button type="submit" :disabled="!file">
                    {{ t('update.check') }}
                </Button>
            </form>
        </template>
    </div>
</template>
