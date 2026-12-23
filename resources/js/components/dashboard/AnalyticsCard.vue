<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, RefreshCw } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { requestJson } from '@/lib/http';
import { intlLocale, t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

/** The site's visits from GA4 (D-096), fetched after the page so it never waits for Google. */
const props = defineProps<{ canSetUp: boolean }>();

type Report = {
    days: number;
    totals: Record<'users' | 'sessions' | 'views', [number, number]>;
    daily: { date: string; users: number; views: number }[];
    pages: { path: string; views: number }[];
    sources: { name: string; sessions: number }[];
    devices: { name: string; users: number }[];
    fetched_at: string;
};

const days = ref(28);
const loading = ref(true);
const configured = ref(true);
const error = ref('');
const report = ref<Report | null>(null);
const number = new Intl.NumberFormat(intlLocale());

async function load(fresh = false): Promise<void> {
    loading.value = true;
    const query = new URLSearchParams({
        days: String(days.value),
        ...(fresh ? { fresh: '1' } : {}),
    });
    const result = await requestJson<{
        configured: boolean;
        report?: Report;
        error?: string;
    }>('GET', `${urls.dashboardAnalytics}?${query.toString()}`);
    loading.value = false;

    if (!result.ok) {
        error.value = result.message ?? t('integrations.failed');

        return;
    }

    configured.value = result.data.configured;
    error.value = result.data.error ?? '';
    report.value = result.data.report ?? null;
}

onMounted(() => void load());

function pick(value: number): void {
    days.value = value;
    void load();
}

const tiles = computed(() =>
    report.value
        ? (['users', 'sessions', 'views'] as const).map((key) => {
              const [now, before] = report.value!.totals[key];
              const change =
                  before > 0
                      ? Math.round(((now - before) / before) * 100)
                      : null;

              return { key, now, change };
          })
        : [],
);

// A simple line of the daily visitors, drawn as SVG: no chart library needed.
const chart = computed(() => {
    const points = report.value?.daily ?? [];
    const max = Math.max(1, ...points.map((point) => point.users));
    const width = 600;
    const height = 120;
    const step = points.length > 1 ? width / (points.length - 1) : width;
    const coordinates = points.map((point, index) => [
        index * step,
        height - (point.users / max) * (height - 8) - 4,
    ]);

    return {
        width,
        height,
        max,
        line: coordinates
            .map(
                ([x, y], index) =>
                    `${index === 0 ? 'M' : 'L'}${x.toFixed(1)},${y.toFixed(1)}`,
            )
            .join(' '),
        area: coordinates.length
            ? `M0,${height} ${coordinates.map(([x, y]) => `L${x.toFixed(1)},${y.toFixed(1)}`).join(' ')} L${width},${height} Z`
            : '',
    };
});

const share = (value: number, list: number[]): number => {
    const total = list.reduce((sum, item) => sum + item, 0);

    return total > 0 ? Math.round((value / total) * 100) : 0;
};
</script>

<template>
    <section
        class="space-y-5 rounded-xl border bg-card p-5"
        :aria-label="t('analytics.card')"
    >
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold">{{ t('analytics.card') }}</h2>
            <div v-if="configured" class="flex items-center gap-2">
                <div
                    class="flex gap-1 rounded-lg bg-muted p-1"
                    role="group"
                    :aria-label="t('analytics.period')"
                >
                    <button
                        v-for="value in [7, 28, 90]"
                        :key="value"
                        type="button"
                        class="rounded-md px-2.5 py-1 text-sm text-muted-foreground hover:text-foreground"
                        :class="{
                            'bg-background text-foreground shadow-sm':
                                days === value,
                        }"
                        :aria-pressed="days === value"
                        @click="pick(value)"
                    >
                        {{ t('analytics.days', { count: String(value) }) }}
                    </button>
                </div>
                <Button
                    variant="ghost"
                    size="icon"
                    :aria-label="t('analytics.refresh')"
                    :disabled="loading"
                    @click="load(true)"
                >
                    <RefreshCw
                        class="size-4"
                        :class="{ 'animate-spin': loading }"
                    />
                </Button>
            </div>
        </div>

        <div
            v-if="!configured"
            class="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            {{ t('analytics.not_set') }}
            <Link
                v-if="props.canSetUp"
                :href="urls.analytics"
                class="ml-1 text-primary hover:underline"
                >{{ t('analytics.set_up') }}</Link
            >
        </div>
        <p
            v-else-if="error"
            class="rounded-md border border-destructive/40 p-4 text-sm text-destructive"
        >
            {{ error }}
        </p>
        <p
            v-else-if="loading && !report"
            class="py-8 text-center text-sm text-muted-foreground"
        >
            {{ t('common.loading') }}…
        </p>
        <template v-else-if="report">
            <div class="grid gap-3 sm:grid-cols-3">
                <div
                    v-for="tile in tiles"
                    :key="tile.key"
                    class="rounded-lg border p-4"
                >
                    <p class="text-sm text-muted-foreground">
                        {{ t(`analytics.metrics.${tile.key}`) }}
                    </p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums">
                        {{ number.format(tile.now) }}
                    </p>
                    <p
                        v-if="tile.change !== null"
                        class="mt-1 inline-flex items-center gap-1 text-xs"
                        :class="
                            tile.change >= 0
                                ? 'text-green-700 dark:text-green-400'
                                : 'text-destructive'
                        "
                    >
                        <component
                            :is="tile.change >= 0 ? ArrowUp : ArrowDown"
                            class="size-3"
                        />
                        {{
                            t('analytics.change', {
                                percent:
                                    (tile.change >= 0 ? '+' : '−') +
                                    String(Math.abs(tile.change)),
                            })
                        }}
                    </p>
                </div>
            </div>

            <figure>
                <svg
                    :viewBox="`0 0 ${chart.width} ${chart.height}`"
                    class="h-32 w-full"
                    preserveAspectRatio="none"
                    role="img"
                    :aria-label="
                        t('analytics.chart', { max: String(chart.max) })
                    "
                >
                    <path :d="chart.area" class="fill-primary/10" />
                    <path
                        :d="chart.line"
                        class="fill-none stroke-primary"
                        stroke-width="2"
                        vector-effect="non-scaling-stroke"
                    />
                </svg>
                <figcaption
                    class="mt-1 flex justify-between text-xs text-muted-foreground"
                >
                    <span>{{ report.daily[0]?.date }}</span>
                    <span>{{ t('analytics.daily_users') }}</span>
                    <span>{{
                        report.daily[report.daily.length - 1]?.date
                    }}</span>
                </figcaption>
            </figure>

            <div class="grid gap-6 lg:grid-cols-3">
                <div class="lg:col-span-2">
                    <h3 class="mb-2 text-sm font-medium">
                        {{ t('analytics.pages') }}
                    </h3>
                    <ol class="divide-y text-sm">
                        <li
                            v-for="item in report.pages"
                            :key="item.path"
                            class="flex justify-between gap-3 py-1.5"
                        >
                            <span class="truncate">{{ item.path }}</span>
                            <span class="text-muted-foreground tabular-nums">{{
                                number.format(item.views)
                            }}</span>
                        </li>
                        <li
                            v-if="report.pages.length === 0"
                            class="py-2 text-muted-foreground"
                        >
                            {{ t('analytics.empty') }}
                        </li>
                    </ol>
                </div>
                <div class="space-y-5">
                    <div>
                        <h3 class="mb-2 text-sm font-medium">
                            {{ t('analytics.sources') }}
                        </h3>
                        <ul class="space-y-1.5 text-sm">
                            <li v-for="item in report.sources" :key="item.name">
                                <div class="flex justify-between gap-2">
                                    <span class="truncate">{{
                                        item.name
                                    }}</span>
                                    <span
                                        class="text-muted-foreground tabular-nums"
                                        >{{
                                            share(
                                                item.sessions,
                                                report.sources.map(
                                                    (s) => s.sessions,
                                                ),
                                            )
                                        }}%</span
                                    >
                                </div>
                                <div class="mt-0.5 h-1.5 rounded bg-muted">
                                    <div
                                        class="h-1.5 rounded bg-primary"
                                        :style="{
                                            width: `${share(
                                                item.sessions,
                                                report.sources.map(
                                                    (s) => s.sessions,
                                                ),
                                            )}%`,
                                        }"
                                    />
                                </div>
                            </li>
                        </ul>
                    </div>
                    <div>
                        <h3 class="mb-2 text-sm font-medium">
                            {{ t('analytics.devices') }}
                        </h3>
                        <ul class="space-y-1 text-sm">
                            <li
                                v-for="item in report.devices"
                                :key="item.name"
                                class="flex justify-between"
                            >
                                <span class="capitalize">{{ item.name }}</span>
                                <span class="text-muted-foreground tabular-nums"
                                    >{{
                                        share(
                                            item.users,
                                            report.devices.map((d) => d.users),
                                        )
                                    }}%</span
                                >
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </template>
    </section>
</template>
