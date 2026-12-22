<script setup lang="ts">
import { ChevronRight, ImageOff } from '@lucide/vue';
import { useLocalStorage } from '@vueuse/core';
import { computed, ref, useId } from 'vue';
import MediaPicker from '@/components/media/MediaPicker.vue';
import MediaThumb from '@/components/media/MediaThumb.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { useEditorContext } from '@/composables/useEditorContext';
import { t } from '@/lib/i18n';
import type { MediaSummary } from '@/types/media';

/**
 * The SEO panel of an entry (FRONTEND.md 6., D-071), like Rank Math's box:
 * what search engines and shares show, with a search result preview.
 */
export type SeoValues = {
    title: string;
    description: string;
    image: string;
    noindex: boolean;
    canonical: string;
};

const seo = defineModel<SeoValues>({ required: true });
const props = defineProps<{
    title: string;
    path: string;
    site: { name: string; url: string };
    canCanonical: boolean;
    errors: Record<string, string | undefined>;
}>();
const context = useEditorContext();
const id = useId();
const open = useLocalStorage('cms.editor.seo-open', true);
const picking = ref(false);

const TITLE_MAX = 60;
const DESCRIPTION_MAX = 160;

const shownTitle = computed(
    () =>
        seo.value.title ||
        (props.site.name && props.site.name !== props.title
            ? `${props.title} – ${props.site.name}`
            : props.title),
);
const shownUrl = computed(() => `${props.site.url}${props.path}`);
const image = computed(() =>
    seo.value.image ? context.media[seo.value.image] : undefined,
);

function picked([item]: MediaSummary[]): void {
    if (item) {
        context.media[item.id] = item;
        seo.value.image = item.id;
    }
}

const counter = (length: number, max: number): string =>
    length > max ? 'text-destructive' : 'text-muted-foreground';
</script>

<template>
    <section class="rounded-lg border">
        <button
            type="button"
            class="flex w-full items-center gap-2 px-4 py-3 text-sm font-semibold"
            :aria-expanded="open"
            @click="open = !open"
        >
            <ChevronRight
                class="size-4 text-muted-foreground transition-transform"
                :class="{ 'rotate-90': open }"
            />
            {{ t('seo.title') }}
            <span
                v-if="seo.noindex"
                class="ml-auto rounded bg-muted px-1.5 py-0.5 text-xs font-normal text-muted-foreground"
                >{{ t('seo.hidden') }}</span
            >
        </button>
        <div v-if="open" class="space-y-4 border-t p-4">
            <div
                class="space-y-0.5 rounded-md bg-muted/50 p-3"
                :aria-label="t('seo.preview')"
                role="group"
            >
                <p class="truncate text-xs text-muted-foreground">
                    {{ shownUrl }}
                </p>
                <p
                    class="truncate text-lg leading-snug text-[#1a0dab] dark:text-[#8ab4f8]"
                >
                    {{ shownTitle }}
                </p>
                <p class="line-clamp-2 text-sm text-muted-foreground">
                    {{ seo.description || t('seo.auto_description') }}
                </p>
            </div>

            <div class="grid gap-1.5">
                <div class="flex items-baseline justify-between">
                    <label :for="`${id}-title`" class="text-sm font-medium">{{
                        t('seo.meta_title')
                    }}</label>
                    <span
                        class="text-xs tabular-nums"
                        :class="counter(shownTitle.length, TITLE_MAX)"
                        >{{ shownTitle.length }} / {{ TITLE_MAX }}</span
                    >
                </div>
                <Input
                    :id="`${id}-title`"
                    v-model="seo.title"
                    maxlength="120"
                    :placeholder="shownTitle"
                    :aria-invalid="!!errors['seo.title'] || undefined"
                />
                <p v-if="errors['seo.title']" class="text-xs text-destructive">
                    {{ errors['seo.title'] }}
                </p>
            </div>

            <div class="grid gap-1.5">
                <div class="flex items-baseline justify-between">
                    <label
                        :for="`${id}-description`"
                        class="text-sm font-medium"
                        >{{ t('seo.description') }}</label
                    >
                    <span
                        class="text-xs tabular-nums"
                        :class="
                            counter(seo.description.length, DESCRIPTION_MAX)
                        "
                        >{{ seo.description.length }} /
                        {{ DESCRIPTION_MAX }}</span
                    >
                </div>
                <textarea
                    :id="`${id}-description`"
                    v-model="seo.description"
                    maxlength="320"
                    rows="3"
                    :placeholder="t('seo.auto_description')"
                    class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                />
            </div>

            <div class="grid gap-1.5">
                <span class="text-sm font-medium">{{ t('seo.image') }}</span>
                <div class="flex items-center gap-3">
                    <div
                        class="flex h-16 w-28 shrink-0 items-center justify-center overflow-hidden rounded-md border bg-muted"
                    >
                        <MediaThumb v-if="image" :item="image" />
                        <ImageOff
                            v-else-if="seo.image"
                            class="size-5 text-muted-foreground"
                        />
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="picking = true"
                        >
                            {{
                                t(
                                    seo.image
                                        ? 'seo.change_image'
                                        : 'seo.choose_image',
                                )
                            }}
                        </Button>
                        <Button
                            v-if="seo.image"
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="seo.image = ''"
                        >
                            {{ t('seo.remove_image') }}
                        </Button>
                    </div>
                </div>
                <p class="text-xs text-muted-foreground">
                    {{ t('seo.image_help') }}
                </p>
            </div>

            <label class="flex items-start gap-2 text-sm">
                <Checkbox
                    class="mt-0.5"
                    :model-value="seo.noindex"
                    @update:model-value="seo.noindex = $event === true"
                />
                <span>
                    {{ t('seo.noindex') }}
                    <span class="block text-xs text-muted-foreground">{{
                        t('seo.noindex_help')
                    }}</span>
                </span>
            </label>

            <div v-if="canCanonical" class="grid gap-1.5">
                <label :for="`${id}-canonical`" class="text-sm font-medium">{{
                    t('seo.canonical')
                }}</label>
                <Input
                    :id="`${id}-canonical`"
                    v-model="seo.canonical"
                    type="url"
                    maxlength="500"
                    :placeholder="shownUrl"
                    :aria-invalid="!!errors['seo.canonical'] || undefined"
                />
                <p
                    v-if="errors['seo.canonical']"
                    class="text-xs text-destructive"
                >
                    {{ errors['seo.canonical'] }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ t('seo.canonical_help') }}
                </p>
            </div>
        </div>
        <MediaPicker
            v-model:open="picking"
            :accept="['image']"
            @pick="picked"
        />
    </section>
</template>
