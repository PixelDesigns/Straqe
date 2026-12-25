<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { overlays } from '@/builder/filters';
import { propertyLabel } from '@/builder/labels';
import { backgroundDrawings } from '@/builder/mockups';
import MediaPicker from '@/components/media/MediaPicker.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useOptionalBuilder } from '@/composables/useBuilder';
import { useStyleEditor } from '@/composables/useStyleEditor';
import { findText, t } from '@/lib/i18n';
import type { MediaSummary } from '@/types/media';
import GradientField from './GradientField.vue';
import MockupDrawing from './MockupDrawing.vue';
import StyleInput from './StyleInput.vue';

/**
 * Everything behind an element in one place: a color, on it a picture, a
 * video or a gradient, and over a picture or a video a gradient again so
 * the text stays readable. What is not chosen is taken off.
 */
type Kind = 'color' | 'image' | 'video' | 'gradient';

const editor = useStyleEditor();
const builder = useOptionalBuilder();
const IMAGE = 'background-image';
const OVERLAY = 'background-overlay';
const FIRST = 'linear-gradient(135deg, #1f1f1f 0%, #7a7a7a 100%)';

/** The Design page has no pictures: there a gradient alone is the "overlay" (StyleCompiler). */
const pictures = computed(() => editor.property(IMAGE) !== undefined);
const isGradient = (value: string): boolean => value.includes('-gradient(');
const own = (name: string): string => editor.current(name);
const holds = (name: string): string =>
    own(name) || (editor.inherited(name) ?? '');
const mediaOf = (value: string): string | null =>
    value.startsWith('media:') ? value.slice(6) : null;

const kindNow = computed<Kind>(() =>
    editor.video?.current()
        ? 'video'
        : mediaOf(holds(IMAGE))
          ? 'image'
          : isGradient(holds(IMAGE)) ||
              (holds(IMAGE) === '' && holds(OVERLAY) !== '')
            ? 'gradient'
            : 'color',
);
/** Chosen, but its file is not there yet. */
const asked = ref<Kind | null>(null);
const kind = computed(() => asked.value ?? kindNow.value);
// Taking the earlier one off leaves only the color: what was asked for still waits for its file.
watch(kindNow, (now) => {
    if (now !== 'color') {
        asked.value = null;
    }
});
watch(
    () => builder?.selectedId.value,
    () => (asked.value = null),
);

const kinds = computed<Kind[]>(() => [
    'color',
    ...(pictures.value ? (['image'] as const) : []),
    ...(editor.video ? (['video'] as const) : []),
    'gradient',
]);
const image = computed(() => own(IMAGE));
const thumbnail = computed(
    () => builder?.media[mediaOf(holds(IMAGE)) ?? '']?.url ?? null,
);
const videoName = computed(() => {
    const id = editor.video?.current();

    return id ? (builder?.media[id]?.url.split('/').pop() ?? id) : null;
});
/** Where a picture of a wider view would still show, it has to be switched off. */
const off = (): string => (editor.inherited(IMAGE) ? 'none' : '');

function choose(next: Kind): void {
    if (next === kind.value) {
        return;
    }

    asked.value = next;

    if (next !== 'video' && editor.video?.current()) {
        editor.video.set(null);
    }

    if (next === 'color') {
        editor.set(IMAGE, off());
        editor.set(OVERLAY, '');
    } else if (next === 'gradient') {
        editor.set(OVERLAY, '');
        editor.set(pictures.value ? IMAGE : OVERLAY, FIRST);
    } else if (isGradient(own(IMAGE)) || own(IMAGE) === 'none') {
        editor.set(IMAGE, '');
    }
}

const gradient = computed({
    get: () => holds(IMAGE) || holds(OVERLAY) || FIRST,
    set: (value: string) =>
        editor.set(
            pictures.value && !(own(OVERLAY) && !own(IMAGE)) ? IMAGE : OVERLAY,
            value,
        ),
});
const overlay = computed({
    get: () => holds(OVERLAY),
    set: (value: string) => editor.set(OVERLAY, value),
});

const picking = ref<'image' | 'video' | null>(null);

function picked([item]: MediaSummary[]): void {
    const wanted = picking.value;

    if (!item || !wanted) {
        return;
    }

    void builder?.loadMedia([item.id]);

    if (wanted === 'video') {
        editor.video?.set(item.id);
    } else {
        editor.set(IMAGE, `media:${item.id}`);

        // A photo as a background should fill its place; what was set stays.
        if (!holds('background-size')) {
            editor.set('background-size', 'cover');
            editor.set('background-position', 'center');
            editor.set('background-repeat', 'no-repeat');
        }
    }
}

const PLACES = ['top', 'center', 'bottom'].flatMap((row) =>
    ['left', 'center', 'right'].map((column) =>
        row === 'center' && column === 'center' ? 'center' : `${column} ${row}`,
    ),
);
const place = computed(() => {
    const value = holds('background-position').trim();

    return value === 'center center' ? 'center' : value;
});
const row = 'grid min-h-8 grid-cols-[minmax(5.5rem,36%)_minmax(0,1fr)] gap-3';
const name = 'text-[13px] leading-tight text-muted-foreground';
</script>

<template>
    <div class="grid gap-3 @2xl:col-span-2">
        <div
            role="radiogroup"
            :aria-label="t('builder.background.kind')"
            class="grid gap-1.5 @md:max-w-md"
            :style="{
                gridTemplateColumns: `repeat(${kinds.length}, minmax(0, 1fr))`,
            }"
        >
            <button
                v-for="option in kinds"
                :key="option"
                type="button"
                role="radio"
                :aria-checked="option === kind"
                class="group flex flex-col items-center gap-1 rounded-lg border border-input bg-muted/40 px-1 py-1.5 text-muted-foreground outline-none hover:border-ring hover:text-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring aria-checked:border-primary aria-checked:bg-primary/10 aria-checked:text-primary"
                @click="choose(option)"
            >
                <MockupDrawing
                    :shapes="backgroundDrawings[option]"
                    class="w-12"
                />
                <span
                    class="text-center text-[11px] leading-tight font-medium text-foreground group-aria-checked:text-primary"
                    >{{ t(`builder.background.kinds.${option}`) }}</span
                >
            </button>
        </div>

        <div :class="[row, 'items-center']">
            <span :class="name" aria-hidden="true">{{
                t(
                    kind === 'color'
                        ? 'builder.background.color'
                        : 'builder.background.color_under',
                )
            }}</span>
            <StyleInput name="background-color" />
        </div>

        <GradientField v-if="kind === 'gradient'" v-model="gradient" />

        <div v-if="kind === 'video'" :class="[row, 'items-center']">
            <span :class="name">{{ t('builder.background.video') }}</span>
            <div class="flex min-w-0 items-center gap-2">
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    @click="picking = 'video'"
                >
                    {{
                        t(
                            videoName
                                ? 'builder.change_media'
                                : 'builder.choose_media',
                        )
                    }}
                </Button>
                <span
                    v-if="videoName"
                    class="truncate text-xs text-muted-foreground"
                    :title="videoName"
                    >{{ videoName }}</span
                >
            </div>
        </div>
        <p v-if="kind === 'video'" class="text-xs text-muted-foreground">
            {{ t('builder.background.video_help') }}
        </p>

        <template v-if="kind === 'image' || kind === 'video'">
            <div :class="[row, 'items-center']">
                <span :class="name">{{
                    t(
                        kind === 'image'
                            ? 'builder.background.image'
                            : 'builder.background.poster',
                    )
                }}</span>
                <div class="flex min-w-0 items-center gap-2">
                    <img
                        v-if="thumbnail"
                        :src="thumbnail"
                        alt=""
                        class="h-8 w-12 shrink-0 rounded border object-cover"
                    />
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="picking = 'image'"
                    >
                        {{
                            t(
                                thumbnail
                                    ? 'builder.change_media'
                                    : 'builder.choose_media',
                            )
                        }}
                    </Button>
                    <Button
                        v-if="mediaOf(image)"
                        type="button"
                        size="sm"
                        variant="ghost"
                        @click="editor.set(IMAGE, '')"
                    >
                        {{ t('builder.background.remove') }}
                    </Button>
                </div>
            </div>
            <template v-if="mediaOf(holds(IMAGE))">
                <div :class="[row, 'items-center']">
                    <span :class="name" aria-hidden="true">{{
                        propertyLabel('background-size')
                    }}</span>
                    <StyleInput name="background-size" />
                </div>
                <div :class="[row, 'items-start']">
                    <span :class="[name, 'pt-2']">{{
                        propertyLabel('background-position')
                    }}</span>
                    <div class="flex items-start gap-2">
                        <div
                            role="group"
                            :aria-label="propertyLabel('background-position')"
                            class="grid shrink-0 grid-cols-3 gap-0.5 rounded-md border border-input bg-muted/70 p-1"
                        >
                            <button
                                v-for="spot in PLACES"
                                :key="spot"
                                type="button"
                                class="group flex size-5 items-center justify-center rounded outline-none hover:bg-background focus-visible:ring-2 focus-visible:ring-ring"
                                :aria-pressed="place === spot"
                                :aria-label="spot"
                                :title="spot"
                                @click="editor.set('background-position', spot)"
                            >
                                <span
                                    class="size-1.5 rounded-full bg-muted-foreground/50 group-aria-pressed:size-2.5 group-aria-pressed:bg-primary"
                                />
                            </button>
                        </div>
                        <StyleInput
                            name="background-position"
                            class="min-w-0 flex-1"
                        />
                    </div>
                </div>
                <div :class="[row, 'items-center']">
                    <span :class="name" aria-hidden="true">{{
                        propertyLabel('background-repeat')
                    }}</span>
                    <StyleInput name="background-repeat" />
                </div>
            </template>

            <div class="grid gap-2 border-t pt-3">
                <label class="flex items-center gap-2 text-[13px]">
                    <Checkbox
                        :model-value="overlay !== ''"
                        @update:model-value="
                            overlay = $event === true ? overlays.dark : ''
                        "
                    />
                    {{
                        t(
                            kind === 'image'
                                ? 'builder.background.over_image'
                                : 'builder.background.over_video',
                        )
                    }}
                </label>
                <template v-if="overlay !== ''">
                    <div
                        class="flex flex-wrap gap-1"
                        role="group"
                        :aria-label="t('builder.background.ready')"
                    >
                        <button
                            v-for="(value, key) in overlays"
                            :key="key"
                            type="button"
                            class="rounded-md border border-input bg-muted/40 px-2 py-1 text-xs outline-none hover:border-ring focus-visible:ring-2 focus-visible:ring-ring aria-pressed:border-primary aria-pressed:text-primary"
                            :aria-pressed="overlay === value"
                            @click="overlay = value"
                        >
                            {{ findText(`builder.overlays.${key}`) ?? key }}
                        </button>
                    </div>
                    <GradientField v-model="overlay" />
                </template>
            </div>
        </template>

        <MediaPicker
            :open="picking !== null"
            :accept="picking === 'video' ? ['video'] : ['image']"
            @update:open="$event ? null : (picking = null)"
            @pick="picked"
        />
    </div>
</template>
