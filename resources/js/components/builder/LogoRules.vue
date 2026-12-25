<script setup lang="ts">
import { ArrowDown, ArrowUp, ImagePlus, Plus, Trash2, X } from '@lucide/vue';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { logoRules } from '@/builder/logos';
import type { LogoRule } from '@/builder/logos';
import MediaPicker from '@/components/media/MediaPicker.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { useBuilder } from '@/composables/useBuilder';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { EntryOption } from '@/types/content';
import type { MediaSummary } from '@/types/media';

/**
 * Another logo on certain pages, all in the one logo element: a picture,
 * the pages it belongs to (with those under them, if asked), or whole
 * content types (Logos on the server picks the one for the page).
 */
const EntryPicker = defineAsyncComponent(
    () => import('@/components/content/EntryPicker.vue'),
);
const props = defineProps<{ modelValue: unknown }>();
const emit = defineEmits<{ 'update:modelValue': [rules: LogoRule[] | null] }>();
const builder = useBuilder();

const rules = computed(() => logoRules(props.modelValue));
const picking = ref<{ index: number; field: 'image' | 'scrolled' } | null>(
    null,
);
const choosing = ref<number | null>(null);

const save = (next: LogoRule[]): void =>
    emit('update:modelValue', next.length > 0 ? next : null);
const change = (index: number, patch: Partial<LogoRule>): void =>
    save(
        rules.value.map((rule, at) =>
            at === index ? { ...rule, ...patch } : rule,
        ),
    );

function add(): void {
    save([
        ...rules.value,
        {
            image: '',
            scrolled: '',
            alt: '',
            url: '',
            pages: [],
            below: false,
            types: [],
        },
    ]);
}

function move(index: number, by: number): void {
    const next = [...rules.value];
    next.splice(index + by, 0, ...next.splice(index, 1));
    save(next);
}

function picked([item]: MediaSummary[]): void {
    if (picking.value && item) {
        change(picking.value.index, { [picking.value.field]: item.id });
        void builder.loadMedia([item.id]);
    }
}

// The titles of the pages: the element only keeps their ids.
const titles = ref<Record<string, string>>({});

watch(
    () => rules.value.flatMap((rule) => rule.pages),
    async (ids) => {
        const unknown = ids.filter((id) => !(id in titles.value));

        if (unknown.length === 0) {
            return;
        }

        const parameters = new URLSearchParams();
        unknown.forEach((id) => parameters.append('ids[]', id));
        const result = await requestJson<{ entries: EntryOption[] }>(
            'GET',
            `${urls.contentLookup}?${parameters.toString()}`,
        );

        if (result.ok) {
            titles.value = {
                ...titles.value,
                ...Object.fromEntries(
                    result.data.entries.map((entry) => [entry.id, entry.title]),
                ),
            };
        }
    },
    { immediate: true },
);

function choose(entry: EntryOption): void {
    if (choosing.value === null) {
        return;
    }

    titles.value = { ...titles.value, [entry.id]: entry.title };
    const pages = rules.value[choosing.value].pages;

    if (!pages.includes(entry.id)) {
        change(choosing.value, { pages: [...pages, entry.id] });
    }
}

const toggleType = (index: number, type: string, on: boolean): void =>
    change(index, {
        types: on
            ? [...rules.value[index].types, type]
            : rules.value[index].types.filter((one) => one !== type),
    });
</script>

<template>
    <div class="grid gap-2">
        <p class="text-xs text-muted-foreground">
            {{ t('builder.logos.help') }}
        </p>
        <fieldset
            v-for="(rule, index) in rules"
            :key="index"
            class="grid gap-2.5 rounded-lg border p-2.5"
        >
            <legend class="sr-only">
                {{ t('builder.logos.number', { number: index + 1 }) }}
            </legend>
            <div class="flex items-start gap-2">
                <button
                    v-for="field in ['image', 'scrolled'] as const"
                    :key="field"
                    type="button"
                    class="grid min-w-0 flex-1 justify-items-center gap-1 text-[11px] leading-tight text-muted-foreground outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
                    @click="picking = { index, field }"
                >
                    <span
                        class="flex h-12 w-full items-center justify-center overflow-hidden rounded-md border border-input bg-[repeating-conic-gradient(#8883_0_25%,transparent_0_50%)] bg-size-[10px_10px] p-1"
                    >
                        <img
                            v-if="builder.media[rule[field]]"
                            :src="builder.media[rule[field]].url"
                            alt=""
                            class="max-h-full max-w-full object-contain"
                        />
                        <ImagePlus v-else class="size-4" aria-hidden="true" />
                    </span>
                    {{ t(`builder.logos.${field}`) }}
                </button>
            </div>
            <button
                v-if="rule.scrolled"
                type="button"
                class="justify-self-end text-xs text-muted-foreground hover:text-foreground"
                @click="change(index, { scrolled: '' })"
            >
                {{ t('builder.logos.remove_scrolled') }}
            </button>

            <div class="grid gap-1.5">
                <span class="text-xs font-medium">{{
                    t('builder.logos.pages')
                }}</span>
                <ul
                    v-if="rule.pages.length"
                    class="flex flex-wrap gap-1"
                    :aria-label="t('builder.logos.pages')"
                >
                    <li
                        v-for="id in rule.pages"
                        :key="id"
                        class="inline-flex max-w-full items-center gap-1 rounded-md border bg-muted/50 pl-2 text-xs"
                    >
                        <span class="truncate">{{
                            titles[id] ?? t('builder.query.picked_unknown')
                        }}</span>
                        <button
                            type="button"
                            class="flex size-6 shrink-0 items-center justify-center text-muted-foreground hover:text-destructive"
                            :aria-label="
                                t('builder.logos.remove_page', {
                                    title: titles[id] ?? '',
                                })
                            "
                            @click="
                                change(index, {
                                    pages: rule.pages.filter(
                                        (one) => one !== id,
                                    ),
                                })
                            "
                        >
                            <X class="size-3" aria-hidden="true" />
                        </button>
                    </li>
                </ul>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="justify-self-start"
                    @click="choosing = index"
                >
                    <Plus class="size-4" aria-hidden="true" />
                    {{ t('builder.logos.add_page') }}
                </Button>
                <label
                    v-if="rule.pages.length"
                    class="flex items-center gap-2 text-xs"
                >
                    <Checkbox
                        :model-value="rule.below"
                        @update:model-value="
                            change(index, { below: $event === true })
                        "
                    />
                    {{ t('builder.logos.below') }}
                </label>
            </div>

            <details class="text-xs">
                <summary class="cursor-pointer text-muted-foreground">
                    {{ t('builder.logos.more') }}
                </summary>
                <div class="mt-2 grid gap-2">
                    <span class="font-medium">{{
                        t('builder.logos.types')
                    }}</span>
                    <label
                        v-for="type in builder.queryTypes"
                        :key="type.key"
                        class="flex items-center gap-2"
                    >
                        <Checkbox
                            :model-value="rule.types.includes(type.key)"
                            @update:model-value="
                                toggleType(index, type.key, $event === true)
                            "
                        />
                        {{ type.label }}
                    </label>
                    <label class="grid gap-1">
                        <span class="font-medium">{{
                            t('builder.logos.url')
                        }}</span>
                        <Input
                            :model-value="rule.url"
                            :placeholder="t('builder.logos.url_placeholder')"
                            @update:model-value="
                                change(index, { url: String($event) })
                            "
                        />
                    </label>
                    <label class="grid gap-1">
                        <span class="font-medium">{{
                            t('builder.logos.alt')
                        }}</span>
                        <Input
                            :model-value="rule.alt"
                            @update:model-value="
                                change(index, { alt: String($event) })
                            "
                        />
                    </label>
                </div>
            </details>

            <div class="flex justify-end gap-1 border-t pt-2">
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :disabled="index === 0"
                    :aria-label="t('builder.logos.up', { number: index + 1 })"
                    @click="move(index, -1)"
                >
                    <ArrowUp aria-hidden="true" />
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :disabled="index === rules.length - 1"
                    :aria-label="t('builder.logos.down', { number: index + 1 })"
                    @click="move(index, 1)"
                >
                    <ArrowDown aria-hidden="true" />
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :aria-label="
                        t('builder.logos.remove', { number: index + 1 })
                    "
                    @click="save(rules.filter((_, at) => at !== index))"
                >
                    <Trash2 aria-hidden="true" />
                </Button>
            </div>
        </fieldset>
        <Button
            type="button"
            variant="outline"
            size="sm"
            class="justify-self-start"
            @click="add"
        >
            <Plus class="size-4" aria-hidden="true" />
            {{ t('builder.logos.add') }}
        </Button>
        <MediaPicker
            :open="picking !== null"
            :accept="['image']"
            @update:open="(open: boolean) => !open && (picking = null)"
            @pick="picked"
        />
        <EntryPicker
            v-if="choosing !== null"
            :open="true"
            :types="builder.queryTypes.map((type) => type.key)"
            :exclude="rules[choosing]?.pages"
            @update:open="(open: boolean) => !open && (choosing = null)"
            @pick="choose"
        />
    </div>
</template>
