<script setup lang="ts">
import { FileText, Music, Video } from '@lucide/vue';
import { computed } from 'vue';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import type { MediaSummary } from '@/types/media';

const props = defineProps<{ item: MediaSummary; contain?: boolean }>();

const icon = computed(
    () =>
        ({ video: Video, audio: Music })[props.item.kind as string] ?? FileText,
);
</script>

<template>
    <div
        class="relative flex size-full items-center justify-center overflow-hidden bg-muted"
    >
        <img
            v-if="item.kind === 'image' && (item.thumb ?? item.url)"
            :src="item.thumb ?? item.url"
            :alt="item.alt"
            loading="lazy"
            decoding="async"
            class="size-full"
            :class="
                contain || item.extension === 'svg'
                    ? 'object-contain p-2'
                    : 'object-cover'
            "
        />
        <div
            v-else
            class="flex flex-col items-center gap-1 text-muted-foreground"
        >
            <component :is="icon" class="size-8" aria-hidden="true" />
            <span class="text-xs font-medium uppercase">
                {{ item.extension }}
            </span>
        </div>
        <span
            v-if="item.status === 'pending'"
            class="absolute inset-x-1 bottom-1 flex items-center gap-1 rounded bg-background/90 px-1.5 py-0.5 text-[11px]"
        >
            <Spinner class="size-3" />
            {{ t('media.processing') }}
        </span>
        <span
            v-else-if="item.status !== 'ready'"
            class="absolute inset-x-1 bottom-1 rounded bg-amber-100 px-1.5 py-0.5 text-[11px] text-amber-900 dark:bg-amber-900 dark:text-amber-100"
        >
            {{
                t(item.status === 'limited' ? 'media.limited' : 'media.failed')
            }}
        </span>
    </div>
</template>
