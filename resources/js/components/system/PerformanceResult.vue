<script setup lang="ts">
import { CircleAlert, CircleCheck, CircleX } from '@lucide/vue';
import { computed } from 'vue';
import { t } from '@/lib/i18n';
import { assess, formatBytes, formatCls, formatMs } from '@/lib/performance';
import type { Measurement } from '@/lib/performance';

/** One measurement (D-124): the figures beside those before, and what to do. */
type Check = { path: string; score: number; measurement: Measurement };

const props = defineProps<{ check: Check; previous: Check | null }>();

const findings = computed(() => assess(props.check.measurement).findings);

type Figure = {
    label: string;
    value: string;
    before: string | null;
    /** Below zero it got better; null when there is nothing to compare. */
    change: number | null;
};

function figure(
    label: string,
    read: (measurement: Measurement) => number | null,
    write: (value: number) => string,
): Figure {
    const now = read(props.check.measurement);
    const before = props.previous ? read(props.previous.measurement) : null;

    return {
        label,
        value: now === null ? '—' : write(now),
        before: before === null ? null : write(before),
        change: now === null || before === null ? null : now - before,
    };
}

const figures = computed<Figure[]>(() => [
    {
        label: t('performance.score'),
        value: `${props.check.score} / 100`,
        before: props.previous ? String(props.previous.score) : null,
        change: props.previous
            ? props.previous.score - props.check.score
            : null,
    },
    figure(t('performance.lcp'), (m) => m.lcp, formatMs),
    figure(t('performance.cls'), (m) => m.cls, formatCls),
    figure(t('performance.weight'), (m) => m.weight, formatBytes),
    figure(t('performance.requests'), (m) => m.requests, String),
    figure(t('performance.server'), (m) => m.server?.ms ?? null, formatMs),
    figure(t('performance.queries'), (m) => m.server?.queries ?? null, String),
    figure(t('performance.ttfb'), (m) => m.ttfb, formatMs),
]);
</script>

<template>
    <section class="space-y-6">
        <h2 class="font-medium">
            {{ t('performance.result', { path: check.path }) }}
        </h2>
        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div
                v-for="item in figures"
                :key="item.label"
                class="rounded-lg border p-3"
            >
                <dt class="text-xs text-muted-foreground">{{ item.label }}</dt>
                <dd class="text-lg font-semibold tabular-nums">
                    {{ item.value }}
                    <span
                        v-if="item.before !== null"
                        class="block text-xs font-normal"
                        :class="
                            !item.change
                                ? 'text-muted-foreground'
                                : item.change < 0
                                  ? 'text-green-700 dark:text-green-500'
                                  : 'text-red-700 dark:text-red-500'
                        "
                        >{{
                            t(
                                !item.change
                                    ? 'performance.same'
                                    : item.change < 0
                                      ? 'performance.better'
                                      : 'performance.worse',
                                { before: item.before },
                            )
                        }}</span
                    >
                </dd>
            </div>
        </dl>
        <p
            v-if="findings.length === 0"
            class="flex items-center gap-2 rounded-lg border px-4 py-3 text-sm"
        >
            <CircleCheck
                class="size-4 text-green-700 dark:text-green-500"
                aria-hidden="true"
            />
            {{ t('performance.no_findings') }}
        </p>
        <ul v-else class="divide-y rounded-lg border text-sm">
            <li
                v-for="item in findings"
                :key="item.key"
                class="flex gap-3 px-4 py-3"
            >
                <component
                    :is="item.level === 'error' ? CircleX : CircleAlert"
                    class="mt-0.5 size-4 shrink-0"
                    :class="
                        item.level === 'error'
                            ? 'text-red-700 dark:text-red-500'
                            : 'text-amber-700 dark:text-amber-500'
                    "
                    role="img"
                    :aria-label="t(`system.status_${item.level}`)"
                />
                <div class="min-w-0 space-y-1">
                    <p class="font-medium">
                        {{ t(`performance.findings.${item.key}`, item.values) }}
                    </p>
                    <p class="text-muted-foreground">
                        {{ t(`performance.advice.${item.key}`) }}
                    </p>
                    <ul
                        v-if="item.items.length"
                        class="list-disc pl-5 font-mono text-xs break-all text-muted-foreground"
                    >
                        <li v-for="file in item.items" :key="file">
                            {{ file }}
                        </li>
                    </ul>
                </div>
            </li>
        </ul>
        <p class="text-xs text-muted-foreground">
            {{ t('performance.note') }}
        </p>
    </section>
</template>
