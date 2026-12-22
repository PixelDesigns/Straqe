<script setup lang="ts">
import { Gauge } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import PerformanceResult from '@/components/system/PerformanceResult.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useFormats } from '@/composables/useFormats';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import { measurePage } from '@/lib/measurePage';
import { assess } from '@/lib/performance';
import type { Measurement } from '@/lib/performance';
import { urls } from '@/lib/urls';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: t('performance.title'), href: urls.performance },
        ],
    },
});

type Device = 'mobile' | 'desktop';
type Check = {
    id: string;
    path: string;
    device: Device;
    score: number;
    measurement: Measurement;
    created_at: string;
};

const props = defineProps<{
    pages: { title: string; path: string }[];
    checks: Check[];
}>();

const formats = useFormats();
const screens: Record<Device, { width: number; height: number }> = {
    mobile: { width: 390, height: 780 },
    desktop: { width: 1366, height: 768 },
};
const FRAME_HEIGHT = 320;

const checks = ref([...props.checks]);
const path = ref(props.pages[0]?.path ?? '/');
const device = ref<Device>('mobile');
const running = ref(false);
const failed = ref<string | null>(null);
const frame = ref<HTMLIFrameElement | null>(null);
const shownId = ref<string | null>(props.checks[0]?.id ?? null);

const screen = computed(() => screens[device.value]);
const scale = computed(() => FRAME_HEIGHT / screen.value.height);
const shown = computed(
    () => checks.value.find((check) => check.id === shownId.value) ?? null,
);
/** The one before it, of the same page on the same device. */
const previous = computed(() => {
    const current = shown.value;

    if (!current) {
        return null;
    }

    const same = checks.value.filter(
        (check) =>
            check.path === current.path && check.device === current.device,
    );

    return same[same.indexOf(current) + 1] ?? null;
});

/** What making the page cost, without the page cache. */
async function askServer(): Promise<Measurement['server']> {
    const address = await requestJson<{ url: string }>(
        'GET',
        `${urls.performanceAddress}?${new URLSearchParams({ path: path.value }).toString()}`,
    );

    if (!address.ok) {
        throw new Error(address.errors.path?.[0] ?? '');
    }

    const response = await fetch(address.data.url, { credentials: 'omit' });
    const told = response.headers.get('X-CMS-Measure');

    if (!response.ok) {
        throw new Error(
            t('performance.not_found', { status: String(response.status) }),
        );
    }

    return told === null ? null : (JSON.parse(told) as Measurement['server']);
}

async function run(): Promise<void> {
    path.value = `/${path.value.trim().replace(/^\/+|\/+$/g, '')}`;
    running.value = true;
    failed.value = null;
    await nextTick();

    try {
        const server = await askServer();

        if (!frame.value) {
            return;
        }

        const measurement = await measurePage(frame.value, path.value, server);
        const { score } = assess(measurement);
        const result = await requestJson<{ id: string; created_at: string }>(
            'POST',
            urls.performance,
            { path: path.value, device: device.value, score, measurement },
        );

        if (!result.ok) {
            throw new Error('');
        }

        checks.value.unshift({
            ...result.data,
            path: path.value,
            device: device.value,
            score,
            measurement,
        });
        shownId.value = result.data.id;
    } catch (error) {
        const message = error instanceof Error ? error.message : '';
        const known: Record<string, TranslationKey> = {
            '': 'performance.failed',
            timeout: 'performance.failed',
            elsewhere: 'performance.moved',
            unseen: 'performance.unseen',
        };
        failed.value = message in known ? t(known[message]) : message;
    } finally {
        running.value = false;
    }
}
</script>

<template>
    <div class="max-w-5xl space-y-8 px-4 py-6">
        <PageHeader
            :title="t('performance.title')"
            :description="t('performance.description')"
        />

        <form
            class="flex flex-wrap items-end gap-3 rounded-lg border p-4"
            @submit.prevent="run"
        >
            <div class="grid min-w-64 flex-1 gap-2">
                <Label for="performance-path">{{
                    t('performance.path')
                }}</Label>
                <Input
                    id="performance-path"
                    v-model="path"
                    list="performance-pages"
                    class="font-mono"
                    spellcheck="false"
                    :disabled="running"
                    required
                />
                <datalist id="performance-pages">
                    <option
                        v-for="page in pages"
                        :key="page.path"
                        :value="page.path"
                    >
                        {{ page.title }}
                    </option>
                </datalist>
            </div>
            <div class="grid gap-2">
                <Label for="performance-device">{{
                    t('performance.device')
                }}</Label>
                <NativeSelect
                    id="performance-device"
                    v-model="device"
                    class="w-40"
                    :disabled="running"
                    :options="[
                        { value: 'mobile', label: t('performance.mobile') },
                        { value: 'desktop', label: t('performance.desktop') },
                    ]"
                />
            </div>
            <Button type="submit" :disabled="running">
                <Gauge />
                {{ t(running ? 'performance.running' : 'performance.run') }}
            </Button>
        </form>

        <p v-if="failed" role="alert" class="text-sm text-destructive">
            {{ failed }}
        </p>

        <!-- The page has to be really drawn: an unseen frame has no figures. -->
        <div v-if="running" class="space-y-2" role="status">
            <p class="text-sm text-muted-foreground">
                {{ t('performance.wait') }}
            </p>
            <div
                class="overflow-hidden rounded-lg border bg-white"
                :style="{
                    width: `${screen.width * scale}px`,
                    height: `${FRAME_HEIGHT}px`,
                }"
            >
                <iframe
                    ref="frame"
                    :title="t('performance.frame')"
                    tabindex="-1"
                    class="pointer-events-none origin-top-left border-0"
                    :style="{
                        width: `${screen.width}px`,
                        height: `${screen.height}px`,
                        transform: `scale(${scale})`,
                    }"
                />
            </div>
        </div>

        <PerformanceResult
            v-if="shown && !running"
            :key="shown.id"
            :check="shown"
            :previous="previous"
        />

        <section v-if="checks.length" class="space-y-3">
            <h2 class="text-sm font-semibold">
                {{ t('performance.history') }}
            </h2>
            <ul class="divide-y rounded-lg border text-sm">
                <li v-for="check in checks" :key="check.id">
                    <button
                        type="button"
                        class="flex w-full flex-wrap items-center gap-x-4 gap-y-1 px-4 py-2 text-left hover:bg-muted/50"
                        :aria-pressed="check.id === shownId"
                        :class="check.id === shownId && 'bg-muted'"
                        @click="shownId = check.id"
                    >
                        <span class="w-10 font-semibold tabular-nums">{{
                            check.score
                        }}</span>
                        <span
                            class="min-w-0 flex-1 truncate font-mono text-xs"
                            >{{ check.path }}</span
                        >
                        <span class="text-muted-foreground">{{
                            t(`performance.${check.device}`)
                        }}</span>
                        <span class="text-muted-foreground">{{
                            formats.dateTime(check.created_at)
                        }}</span>
                    </button>
                </li>
            </ul>
        </section>
    </div>
</template>
