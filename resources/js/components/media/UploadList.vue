<script setup lang="ts">
import { CircleAlert, CircleCheck } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { UploadItem } from '@/composables/useUploads';
import { t } from '@/lib/i18n';
import { formatBytes } from '@/lib/media';

defineProps<{ items: UploadItem[]; done: number; busy: boolean }>();
defineEmits<{ clear: [] }>();
</script>

<template>
    <section
        class="rounded-lg border bg-muted/30 p-3 text-sm"
        :aria-label="t('media.uploads')"
    >
        <div class="mb-2 flex items-center justify-between gap-2">
            <p class="font-medium" aria-live="polite">
                {{ t('media.uploading', { done, total: items.length }) }}
            </p>
            <Button
                v-if="!busy"
                variant="ghost"
                size="sm"
                @click="$emit('clear')"
            >
                {{ t('media.clear_finished') }}
            </Button>
        </div>
        <ul class="max-h-48 space-y-1.5 overflow-y-auto">
            <li v-for="item in items" :key="item.key" class="grid gap-1">
                <div class="flex items-center gap-2">
                    <CircleCheck
                        v-if="item.state === 'done'"
                        class="size-4 shrink-0 text-emerald-600"
                    />
                    <CircleAlert
                        v-else-if="item.state === 'error'"
                        class="size-4 shrink-0 text-destructive"
                    />
                    <Spinner v-else class="size-4 shrink-0" />
                    <span class="min-w-0 flex-1 truncate">{{ item.name }}</span>
                    <span class="shrink-0 text-muted-foreground">
                        {{
                            item.state === 'done'
                                ? t(
                                      item.duplicate
                                          ? 'media.upload_duplicate'
                                          : 'media.upload_done',
                                  )
                                : item.state === 'waiting'
                                  ? t('media.upload_waiting')
                                  : formatBytes(item.size)
                        }}
                    </span>
                </div>
                <p v-if="item.message" class="pl-6 text-destructive">
                    {{ item.message }}
                </p>
                <div
                    v-else-if="item.state === 'uploading'"
                    class="ml-6 h-1.5 overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    :aria-valuenow="Math.round(item.progress * 100)"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    :aria-label="item.name"
                >
                    <div
                        class="h-full bg-primary transition-[width]"
                        :style="{ width: `${item.progress * 100}%` }"
                    />
                </div>
            </li>
        </ul>
    </section>
</template>
