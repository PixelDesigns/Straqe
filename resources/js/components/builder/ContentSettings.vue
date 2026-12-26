<script setup lang="ts">
import A11ySettings from './A11ySettings.vue';
import ChartPoints from './ChartPoints.vue';
import IconPicker from './IconPicker.vue';
import ItemList from './ItemList.vue';
import LogoRules from './LogoRules.vue';
import VisualOptions from './VisualOptions.vue';
import QueryExtras from './QueryExtras.vue';
import { Database, ImageOff, X } from '@lucide/vue';
import { defineAsyncComponent, computed, ref, useId } from 'vue';
import { CHART_SLOTS } from '@/builder/chartData';
import { swapSample } from '@/builder/chartTable';
import { elementsByType } from '@/builder/definitions';
import { elementLabel, optionLabel, settingLabel } from '@/builder/labels';
import { NONE, SLOTS } from '@/builder/slideData';
import type { Slot } from '@/builder/slideData';
import { localized } from '@/builder/localized';
import type {
    BuilderNode,
    DynamicKind,
    DynamicSource,
    QuerySettings,
    SettingDefinition,
} from '@/builder/types';
import MediaPicker from '@/components/media/MediaPicker.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { useBuilder } from '@/composables/useBuilder';
import { requestJson } from '@/lib/http';
import { findText, t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { EntryOption, FieldValue } from '@/types/content';
import type { MediaSummary } from '@/types/media';

// The editor is a big library: only where there is a rich text.
const EntryPicker = defineAsyncComponent(
    () => import('@/components/content/EntryPicker.vue'),
);
const RichtextField = defineAsyncComponent(
    () => import('@/components/fields/RichtextField.vue'),
);

const props = defineProps<{
    node: BuilderNode;
    /** Inside the item list of its parent: only its own settings, in less room. */
    nested?: boolean;
}>();
const builder = useBuilder();
const baseId = useId();
const picking = ref<SettingDefinition | null>(null);
/** The link setting an entry of the site is being picked for. */
const linking = ref<SettingDefinition | null>(null);

// A client edits content only, and nothing that is locked (ClientTree on the server).
const CONTENT_TYPES = [
    'text',
    'textarea',
    'richtext',
    'list',
    'media',
    'gallery',
    'link',
    'number',
    'points',
];
const locked = computed(
    () => !builder.asDeveloper && builder.isLocked(props.node.id),
);
/** What the page shows while the setting is empty. */
function defaultText(setting: SettingDefinition): string | undefined {
    const text = localized(setting.default, builder.locale);

    return typeof text === 'string' ? text : undefined;
}

/** A setting that belongs to a switch or a choice shows only while that is on. */
function wanted(setting: SettingDefinition): boolean {
    if (setting.legacy) {
        const held = props.node.settings[setting.key];

        return Array.isArray(held)
            ? held.length > 0
            : held !== undefined && held !== '';
    }

    if (!setting.when) {
        return true;
    }

    const rule =
        typeof setting.when === 'string'
            ? { key: setting.when, is: ['true'] }
            : setting.when;
    // Of the element around it: a slide's settings follow the layout of all of them.
    const holder =
        'parent' in rule && rule.parent
            ? builder.parentOf(props.node.id)
            : props.node;
    const current =
        holder?.settings[rule.key] ??
        elementsByType[holder?.type ?? '']?.settings.find(
            (one) => one.key === rule.key,
        )?.default;

    return rule.is
        ? rule.is.includes(String(current ?? ''))
        : Array.isArray(current)
          ? current.length > 0
          : current !== undefined && current !== null && current !== '';
}

const settings = computed(() =>
    locked.value
        ? []
        : (elementsByType[props.node.type]?.settings ?? []).filter(
              (setting) =>
                  // Nothing to set: the module fills it in.
                  setting.type !== 'module' &&
                  // Beside the other backgrounds, in the style panel.
                  !setting.panel &&
                  wanted(setting) &&
                  !(setting.type === 'embed' && setting.default) &&
                  (builder.asDeveloper ||
                      (CONTENT_TYPES.includes(setting.type) &&
                          setting.client !== false)),
          ),
);
/** The type of the items this element holds (a list's rows): one can be added from here. */
const itemType = computed(() =>
    fromData.value ? '' : (elementsByType[props.node.type]?.item ?? ''),
);
/** Slides made of entries, rows or pictures: none is typed by hand (SlideData). */
const fromData = computed(
    () =>
        (elementsByType[props.node.type]?.slides ?? false) &&
        !['', 'picked'].includes(text('source')),
);

/** The data that can fill in a part of a slide ("Automatic" picks what fits). */
function slotOptions(
    setting: SettingDefinition,
): { value: string; label: string }[] {
    const part = setting.fills ?? 'heading';
    const chart = props.node.type === 'chart';
    const kinds: string[] = chart ? CHART_SLOTS[part] : SLOTS[part as Slot];
    // Filled in only when it is asked for: nothing fits these by itself.
    const optional = (chart ? ['to', 'image'] : ['kicker']).includes(part);

    return [
        {
            value: '',
            label: t(
                optional ? 'builder.slides.nothing' : 'builder.slides.auto',
            ),
        },
        ...(optional
            ? []
            : [{ value: NONE, label: t('builder.slides.nothing') }]),
        ...builder
            .slideSources(props.node)
            .filter((source) => kinds.includes(source.kind))
            .map((source) => ({ value: source.key, label: source.label })),
    ];
}

const textarea =
    'min-h-24 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring';

function value(key: string): unknown {
    return props.node.settings[key];
}

function set(key: string, next: unknown): void {
    if (next === '' || next === null || next === undefined) {
        delete props.node.settings[key];
    } else {
        props.node.settings[key] = next;
    }
}

/** A chart that still shows its sample gets the one of its new kind. */
function choose(key: string, next: string): void {
    if (props.node.type === 'chart' && key === 'kind') {
        swapSample(props.node.settings, next, builder.locale);
    }

    set(key, next);
}

/** The files of a gallery, in their order. */
function ids(key: string): string[] {
    const found = value(key);

    return Array.isArray(found)
        ? found.filter((id): id is string => typeof id === 'string')
        : [];
}

function moveImage(key: string, index: number, by: number): void {
    const list = ids(key);
    const to = index + by;

    if (to >= 0 && to < list.length) {
        list.splice(to, 0, ...list.splice(index, 1));
        set(key, list);
    }
}

function removeImage(key: string, index: number): void {
    const list = ids(key).filter((_, at) => at !== index);
    set(key, list.length > 0 ? list : null);
}

function text(key: string): string {
    const found = value(key);

    return typeof found === 'string' ? found : '';
}

function link(key: string): { url: string; target: string } {
    const found = value(key);

    return typeof found === 'object' && found !== null
        ? { url: '', target: '_self', ...(found as Record<string, string>) }
        : { url: '', target: '_self' };
}

function setLink(
    key: string,
    change: Partial<{ url: string; target: string }>,
): void {
    const next = { ...link(key), ...change };
    set(key, next.url.trim() === '' ? null : next);
}

function picked(items: MediaSummary[]): void {
    const setting = picking.value;
    const item = items[0];

    if (setting?.type === 'gallery') {
        // Several at once, after those already there.
        set(setting.key, [
            ...new Set([...ids(setting.key), ...items.map((one) => one.id)]),
        ]);
        void builder.loadMedia(items.map((one) => one.id));
    } else if (setting && item) {
        set(setting.key, item.id);
        void builder.loadMedia([item.id]);
    }
}

// The picture of a YouTube or Vimeo video, into the media library.
const fetchingPoster = ref(false);
const posterError = ref<string | null>(null);

async function fetchPoster(key: string): Promise<void> {
    fetchingPoster.value = true;
    posterError.value = null;
    const result = await requestJson<{ id: string }>(
        'POST',
        urls.builderVideoPoster,
        { source: text('source'), url: text('url') },
    );
    fetchingPoster.value = false;

    if (result.ok) {
        set(key, result.data.id);
        void builder.loadMedia([result.data.id]);
    } else {
        posterError.value = t('builder.poster_failed');
    }
}

function pickSection(key: string, id: string | number | undefined): void {
    set(key, id ? String(id) : null);

    if (id) {
        void builder.loadSection(String(id));
    }
}

/** What a setting can show of the entry, when a content type's template is edited. */
const COMPATIBLE: Record<string, DynamicKind[]> = {
    text: ['text', 'url'],
    textarea: ['text', 'url'],
    richtext: ['text', 'html'],
    media: ['media', 'gallery'],
    gallery: ['gallery', 'media'],
    link: ['url'],
    rows: ['rows'],
};

function sourcesFor(setting: SettingDefinition): DynamicSource[] {
    const kinds = COMPATIBLE[setting.type] ?? [];
    // Inside a list: what each listed entry can show; otherwise the template's.
    const available =
        builder.sourcesInside(props.node.id) ?? builder.template?.sources ?? [];

    return available.filter((source) => kinds.includes(source.kind));
}

/** The list element's query: what, in which order, how many. */
function query(key: string): QuerySettings {
    const found = value(key);

    return {
        source: '',
        order: 'newest',
        limit: 10,
        paginate: false,
        ...(typeof found === 'object' && found !== null
            ? (found as Partial<QuerySettings>)
            : {}),
    };
}

function setQuery(key: string, change: Partial<QuerySettings>): void {
    const next = { ...query(key), ...change };
    set(key, next.source === '' ? null : next);
}

const ORDERS = ['newest', 'oldest', 'title', 'title_desc'] as const;

/** The fields of the listed type a list can filter and order by. */
function queryFields(key: string) {
    const source = query(key).source;

    return builder.queryTypes.find((type) => type.key === source)?.fields ?? [];
}

/** An order by a field or by the picking only where there is one. */
function orders(key: string): QuerySettings['order'][] {
    return [
        ...ORDERS,
        ...(queryFields(key).length > 0
            ? (['field', 'field_desc'] as const)
            : []),
        ...((query(key).pick ?? []).length > 0 ? (['picked'] as const) : []),
    ];
}

/** A page or entry picked for a link: its public address (a moved entry leaves a redirect behind). */
function linkTo(entry: EntryOption): void {
    if (linking.value && entry.public) {
        setLink(linking.value.key, { url: entry.public });
    }

    linking.value = null;
}

function bound(key: string): string | null {
    const found = value(key);

    return typeof found === 'object' &&
        found !== null &&
        typeof (found as { dynamic?: unknown }).dynamic === 'string'
        ? (found as { dynamic: string }).dynamic
        : null;
}

function boundLabel(key: string): string {
    const source = bound(key);

    return (
        (
            builder.sourcesInside(props.node.id) ??
            builder.template?.sources ??
            []
        ).find((item) => item.key === source)?.label ??
        builder.template?.sources.find((item) => item.key === source)?.label ??
        t('builder.template.missing_source')
    );
}

/** Texts whose own words may hold data of the entry in braces: "From {fields.price}". */
function insertable(setting: SettingDefinition): DynamicSource[] {
    return ['text', 'textarea', 'richtext'].includes(setting.type)
        ? sourcesFor(setting).filter(
              (source) => source.kind === 'text' || source.kind === 'url',
          )
        : [];
}

function insertToken(setting: SettingDefinition, source: string): void {
    const current = text(setting.key);
    const token = `{${source}}`;

    if (setting.type === 'richtext') {
        set(
            setting.key,
            current.endsWith('</p>')
                ? `${current.slice(0, -4)} ${token}</p>`
                : `${current}<p>${token}</p>`,
        );
    } else {
        set(
            setting.key,
            current === '' || current.endsWith(' ')
                ? current + token
                : `${current} ${token}`,
        );
    }
}

function bind(key: string, source: string): void {
    set(key, { dynamic: source });
}

function visible(setting: SettingDefinition): boolean {
    // The fields of the other video sources are hidden.
    if (props.node.type === 'video') {
        const source = text('source') || 'media';

        return setting.key === 'video'
            ? source === 'media'
            : setting.key === 'captions'
              ? source === 'media'
              : setting.key === 'url'
                ? source !== 'media'
                : true;
    }

    return true;
}
</script>

<template>
    <div :class="nested ? 'space-y-3 p-2' : 'space-y-4 p-3'">
        <ItemList
            v-if="itemType && !locked"
            :node="node"
            :item-type="itemType"
            :editable="builder.asDeveloper"
        >
            <template #item="{ item }">
                <ContentSettings :key="item.id" :node="item" nested />
            </template>
        </ItemList>
        <p
            v-if="fromData && node.children?.length"
            class="rounded-md bg-muted/60 px-3 py-2 text-xs text-muted-foreground"
        >
            {{ t('builder.slides.kept', { count: node.children.length }) }}
        </p>
        <p
            v-if="settings.length === 0 && !itemType"
            class="text-sm text-muted-foreground"
        >
            {{
                t(
                    locked
                        ? 'builder.client.locked'
                        : builder.asDeveloper
                          ? 'builder.no_content'
                          : 'builder.client.nothing_to_edit',
                )
            }}
        </p>
        <template v-for="setting in settings" :key="setting.key">
            <div v-if="visible(setting)" class="grid gap-1.5">
                <div
                    v-if="setting.type !== 'toggle'"
                    class="flex items-center gap-1"
                >
                    <label
                        :id="`${baseId}-${setting.key}-label`"
                        :for="`${baseId}-${setting.key}`"
                        class="text-sm font-medium"
                    >
                        {{
                            setting.label ??
                            settingLabel(setting.key, node.type)
                        }}
                    </label>
                    <DropdownMenu v-if="sourcesFor(setting).length">
                        <DropdownMenuTrigger as-child>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                class="ml-auto size-6 text-muted-foreground aria-pressed:text-primary"
                                :aria-pressed="bound(setting.key) !== null"
                                :aria-label="t('builder.template.bind')"
                                :title="t('builder.template.bind')"
                            >
                                <Database class="size-3.5" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="max-h-80">
                            <DropdownMenuItem
                                v-for="source in sourcesFor(setting)"
                                :key="source.key"
                                @select="bind(setting.key, source.key)"
                            >
                                {{ source.label }}
                            </DropdownMenuItem>
                            <template v-if="insertable(setting).length">
                                <DropdownMenuSeparator />
                                <DropdownMenuLabel
                                    class="text-xs font-normal text-muted-foreground"
                                >
                                    {{ t('builder.template.insert') }}
                                </DropdownMenuLabel>
                                <DropdownMenuItem
                                    v-for="source in insertable(setting)"
                                    :key="`in-${source.key}`"
                                    @select="insertToken(setting, source.key)"
                                >
                                    {{ source.label }}
                                </DropdownMenuItem>
                            </template>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>

                <div
                    v-if="bound(setting.key) !== null"
                    class="flex h-9 items-center gap-2 rounded-md border border-primary/40 bg-primary/5 px-3 text-sm"
                >
                    <Database class="size-3.5 shrink-0 text-primary" />
                    <span class="truncate">{{ boundLabel(setting.key) }}</span>
                    <button
                        v-if="builder.asDeveloper"
                        type="button"
                        class="ml-auto shrink-0 rounded p-0.5 text-muted-foreground hover:text-foreground"
                        :aria-label="t('builder.template.unbind')"
                        :title="t('builder.template.unbind')"
                        @click="set(setting.key, null)"
                    >
                        <X class="size-3.5" />
                    </button>
                </div>
                <template v-else>
                    <Input
                        v-if="setting.type === 'text'"
                        :id="`${baseId}-${setting.key}`"
                        :model-value="text(setting.key)"
                        :placeholder="defaultText(setting)"
                        @update:model-value="set(setting.key, $event)"
                    />
                    <template v-else-if="setting.type === 'folder'">
                        <NativeSelect
                            :id="`${baseId}-${setting.key}`"
                            :model-value="text(setting.key)"
                            :options="[
                                {
                                    value: '',
                                    label: t('builder.folder_choose'),
                                },
                                ...builder.mediaFolders.map((folder) => ({
                                    value: folder.id,
                                    label: `${'– '.repeat(folder.depth)}${folder.name} (${folder.count})`,
                                })),
                            ]"
                            @update:model-value="set(setting.key, $event)"
                        />
                        <p class="text-xs text-muted-foreground">
                            {{ t('builder.folder_help') }}
                        </p>
                    </template>
                    <div
                        v-else-if="setting.type === 'color'"
                        class="flex items-center gap-2"
                    >
                        <input
                            type="color"
                            class="size-9 shrink-0 cursor-pointer rounded-md border border-input bg-transparent p-1"
                            :aria-label="settingLabel(setting.key, node.type)"
                            :value="
                                /^#[0-9a-f]{6}$/i.test(text(setting.key))
                                    ? text(setting.key)
                                    : '#000000'
                            "
                            @input="
                                set(
                                    setting.key,
                                    ($event.target as HTMLInputElement).value,
                                )
                            "
                        />
                        <Input
                            :id="`${baseId}-${setting.key}`"
                            :model-value="text(setting.key)"
                            :placeholder="t('builder.color_placeholder')"
                            @update:model-value="
                                set(setting.key, String($event).trim())
                            "
                        />
                    </div>
                    <template v-else-if="setting.type === 'number'">
                        <Input
                            :id="`${baseId}-${setting.key}`"
                            type="number"
                            step="1"
                            :min="setting.min ?? 0"
                            :max="setting.max ?? 1000000"
                            :aria-describedby="`${baseId}-${setting.key}-help`"
                            :model-value="
                                typeof value(setting.key) === 'number'
                                    ? (value(setting.key) as number)
                                    : Number(setting.default ?? 0)
                            "
                            @update:model-value="
                                set(
                                    setting.key,
                                    Math.max(
                                        setting.min ?? 0,
                                        Math.min(
                                            setting.max ?? 1000000,
                                            Math.round(Number($event) || 0),
                                        ),
                                    ),
                                )
                            "
                        />
                        <p
                            :id="`${baseId}-${setting.key}-help`"
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                t('builder.number_help', {
                                    min: setting.min ?? 0,
                                    max: setting.max ?? 1000000,
                                })
                            }}
                        </p>
                    </template>
                    <textarea
                        v-else-if="
                            setting.type === 'textarea' ||
                            setting.type === 'code'
                        "
                        :id="`${baseId}-${setting.key}`"
                        :value="text(setting.key)"
                        :class="[
                            textarea,
                            setting.type === 'code' && 'font-mono text-xs',
                        ]"
                        :spellcheck="setting.type !== 'code'"
                        @input="
                            set(
                                setting.key,
                                ($event.target as HTMLTextAreaElement).value,
                            )
                        "
                    />
                    <template v-else-if="setting.type === 'list'">
                        <textarea
                            :id="`${baseId}-${setting.key}`"
                            :value="
                                (
                                    value(setting.key) as string[] | undefined
                                )?.join('\n') ?? ''
                            "
                            :class="textarea"
                            :aria-describedby="`${baseId}-${setting.key}-help`"
                            @input="
                                set(
                                    setting.key,
                                    (
                                        $event.target as HTMLTextAreaElement
                                    ).value.split('\n'),
                                )
                            "
                        />
                        <p
                            :id="`${baseId}-${setting.key}-help`"
                            class="text-xs text-muted-foreground"
                        >
                            {{ t('builder.list_help') }}
                        </p>
                    </template>
                    <RichtextField
                        v-else-if="setting.type === 'richtext'"
                        panel
                        :id="`${baseId}-${setting.key}`"
                        :aria-labelledby="`${baseId}-${setting.key}-label`"
                        :model-value="text(setting.key)"
                        @update:model-value="
                            (html: FieldValue | undefined) =>
                                set(setting.key, html ?? '')
                        "
                    />
                    <LogoRules
                        v-else-if="setting.type === 'logos'"
                        :model-value="value(setting.key)"
                        @update:model-value="set(setting.key, $event)"
                    />
                    <ChartPoints
                        v-else-if="setting.type === 'points'"
                        :kind="text('kind') || 'bars'"
                        :model-value="value(setting.key)"
                        @update:model-value="set(setting.key, $event)"
                    />
                    <VisualOptions
                        v-else-if="setting.type === 'select' && setting.visual"
                        :element="node.type"
                        :setting="setting.key"
                        :options="setting.options ?? []"
                        :labelledby="`${baseId}-${setting.key}-label`"
                        :model-value="
                            text(setting.key) ||
                            String(
                                setting.default ?? setting.options?.[0] ?? '',
                            )
                        "
                        @update:model-value="choose(setting.key, $event)"
                    />
                    <NativeSelect
                        v-else-if="setting.type === 'select'"
                        :id="`${baseId}-${setting.key}`"
                        :model-value="
                            text(setting.key) ||
                            String(
                                setting.default ?? setting.options?.[0] ?? '',
                            )
                        "
                        :options="
                            (setting.options ?? []).map((option) => ({
                                value: option,
                                label: optionLabel(
                                    option,
                                    setting.key,
                                    node.type,
                                ),
                            }))
                        "
                        @update:model-value="set(setting.key, $event)"
                    />
                    <IconPicker
                        v-else-if="setting.type === 'icon'"
                        :model-value="
                            typeof value(setting.key) === 'string' &&
                            value(setting.key) !== ''
                                ? (value(setting.key) as string)
                                : String(setting.default ?? '')
                        "
                        @update:model-value="set(setting.key, $event)"
                    />
                    <label
                        v-else-if="setting.type === 'toggle'"
                        class="flex items-center gap-2 text-sm"
                    >
                        <Checkbox
                            :model-value="
                                typeof value(setting.key) === 'boolean'
                                    ? (value(setting.key) as boolean)
                                    : setting.default === true
                            "
                            @update:model-value="
                                set(setting.key, $event === true)
                            "
                        />
                        {{
                            setting.label ??
                            settingLabel(setting.key, node.type)
                        }}
                    </label>
                    <div
                        v-else-if="setting.type === 'gallery'"
                        class="grid gap-2"
                    >
                        <ul
                            v-if="ids(setting.key).length > 0"
                            class="grid grid-cols-3 gap-1.5"
                        >
                            <li
                                v-for="(id, index) in ids(setting.key)"
                                :key="id"
                                class="group relative aspect-square overflow-hidden rounded-md border bg-muted"
                            >
                                <img
                                    v-if="builder.media[id]"
                                    :src="builder.media[id].url"
                                    :alt="builder.media[id].alt"
                                    class="size-full object-cover"
                                />
                                <ImageOff
                                    v-else
                                    class="m-auto mt-5 size-5 text-muted-foreground"
                                    :aria-label="t('builder.missing_media')"
                                />
                                <div
                                    class="absolute inset-x-0 bottom-0 flex justify-between bg-background/85 opacity-0 group-focus-within:opacity-100 group-hover:opacity-100"
                                >
                                    <button
                                        type="button"
                                        class="px-1.5 py-0.5 text-xs disabled:opacity-30"
                                        :disabled="index === 0"
                                        :aria-label="
                                            t('builder.gallery.earlier', {
                                                number: index + 1,
                                            })
                                        "
                                        @click="
                                            moveImage(setting.key, index, -1)
                                        "
                                    >
                                        ←
                                    </button>
                                    <button
                                        type="button"
                                        class="px-1.5 py-0.5 text-xs text-destructive"
                                        :aria-label="
                                            t('builder.gallery.remove', {
                                                number: index + 1,
                                            })
                                        "
                                        @click="removeImage(setting.key, index)"
                                    >
                                        ×
                                    </button>
                                    <button
                                        type="button"
                                        class="px-1.5 py-0.5 text-xs disabled:opacity-30"
                                        :disabled="
                                            index ===
                                            ids(setting.key).length - 1
                                        "
                                        :aria-label="
                                            t('builder.gallery.later', {
                                                number: index + 1,
                                            })
                                        "
                                        @click="
                                            moveImage(setting.key, index, 1)
                                        "
                                    >
                                        →
                                    </button>
                                </div>
                            </li>
                        </ul>
                        <Button
                            :id="`${baseId}-${setting.key}`"
                            type="button"
                            variant="outline"
                            size="sm"
                            class="justify-self-start"
                            @click="picking = setting"
                        >
                            {{ t('builder.gallery.add') }}
                        </Button>
                    </div>
                    <div
                        v-else-if="setting.type === 'media'"
                        class="flex items-center gap-2"
                    >
                        <div
                            class="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-md border bg-muted"
                        >
                            <img
                                v-if="
                                    text(setting.key) &&
                                    builder.media[text(setting.key)] &&
                                    setting.accept?.includes('image')
                                "
                                :src="builder.media[text(setting.key)].url"
                                alt=""
                                class="size-full object-cover"
                            />
                            <ImageOff
                                v-else-if="
                                    text(setting.key) &&
                                    !builder.media[text(setting.key)]
                                "
                                class="size-5 text-muted-foreground"
                                :aria-label="t('builder.missing_media')"
                            />
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            <Button
                                :id="`${baseId}-${setting.key}`"
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="picking = setting"
                            >
                                {{
                                    t(
                                        text(setting.key)
                                            ? 'builder.change_media'
                                            : 'builder.choose_media',
                                    )
                                }}
                            </Button>
                            <Button
                                v-if="text(setting.key)"
                                type="button"
                                variant="ghost"
                                size="sm"
                                @click="set(setting.key, null)"
                            >
                                {{ t('builder.remove_media') }}
                            </Button>
                            <Button
                                v-if="
                                    node.type === 'video' &&
                                    setting.key === 'poster' &&
                                    ['youtube', 'vimeo'].includes(
                                        text('source'),
                                    ) &&
                                    text('url')
                                "
                                type="button"
                                variant="ghost"
                                size="sm"
                                :disabled="fetchingPoster"
                                @click="fetchPoster(setting.key)"
                            >
                                {{ t('builder.poster_from_video') }}
                            </Button>
                            <p
                                v-if="posterError && setting.key === 'poster'"
                                class="w-full text-xs text-destructive"
                            >
                                {{ posterError }}
                            </p>
                        </div>
                    </div>
                    <div
                        v-else-if="setting.type === 'embed'"
                        class="grid gap-2"
                    >
                        <NativeSelect
                            :id="`${baseId}-${setting.key}`"
                            :model-value="text(setting.key)"
                            :options="[
                                {
                                    value: '',
                                    label:
                                        findText(
                                            `builder.own.${node.type}.${setting.key}.empty`,
                                        ) ?? t('builder.embed_choose'),
                                },
                                ...(
                                    builder.embeds[setting.source ?? ''] ?? []
                                ).map((item) => ({
                                    value: item.id,
                                    label: item.name,
                                })),
                            ]"
                            @update:model-value="
                                set(
                                    setting.key,
                                    $event === '' ? null : String($event),
                                )
                            "
                        />
                        <p
                            v-if="
                                (builder.embeds[setting.source ?? ''] ?? [])
                                    .length === 0
                            "
                            class="text-xs text-muted-foreground"
                        >
                            {{ t('builder.embed_none') }}
                        </p>
                    </div>
                    <NativeSelect
                        v-else-if="setting.type === 'slot'"
                        :id="`${baseId}-${setting.key}`"
                        :model-value="text(setting.key)"
                        :options="slotOptions(setting)"
                        @update:model-value="set(setting.key, $event)"
                    />
                    <div v-else-if="setting.type === 'rows'" class="grid gap-2">
                        <NativeSelect
                            v-if="sourcesFor(setting).length"
                            :id="`${baseId}-${setting.key}`"
                            model-value=""
                            :options="[
                                { value: '', label: t('builder.rows.choose') },
                                ...sourcesFor(setting).map((source) => ({
                                    value: source.key,
                                    label: source.label,
                                })),
                            ]"
                            @update:model-value="
                                set(
                                    setting.key,
                                    $event ? { dynamic: String($event) } : null,
                                )
                            "
                        />
                        <p class="text-xs text-muted-foreground">
                            {{
                                t(
                                    sourcesFor(setting).length
                                        ? 'builder.rows.help'
                                        : 'builder.rows.none',
                                )
                            }}
                        </p>
                    </div>
                    <div v-else-if="setting.type === 'menu'" class="grid gap-2">
                        <NativeSelect
                            :id="`${baseId}-${setting.key}`"
                            :model-value="text(setting.key)"
                            :options="[
                                { value: '', label: t('builder.menu_choose') },
                                ...builder.menus.map((item) => ({
                                    value: item.id,
                                    label: item.name,
                                })),
                            ]"
                            @update:model-value="
                                set(
                                    setting.key,
                                    $event === '' ? null : String($event),
                                )
                            "
                        />
                        <p
                            v-if="builder.menus.length === 0"
                            class="text-xs text-muted-foreground"
                        >
                            {{ t('builder.menu_none') }}
                        </p>
                        <p
                            v-else-if="
                                text(setting.key) &&
                                !builder.menuMarkup[text(setting.key)]
                            "
                            class="text-xs text-muted-foreground"
                        >
                            {{ t('builder.menu_empty') }}
                        </p>
                    </div>
                    <div
                        v-else-if="setting.type === 'entry'"
                        class="grid gap-2"
                    >
                        <NativeSelect
                            :id="`${baseId}-${setting.key}`"
                            :model-value="text(setting.key)"
                            :options="[
                                {
                                    value: '',
                                    label: t('builder.sections.choose'),
                                },
                                ...builder.globalSections.value.map((item) => ({
                                    value: item.id,
                                    label: item.title,
                                })),
                            ]"
                            @update:model-value="
                                pickSection(setting.key, $event)
                            "
                        />
                        <p
                            v-if="builder.globalSections.value.length === 0"
                            class="text-xs text-muted-foreground"
                        >
                            {{ t('builder.sections.none_yet') }}
                        </p>
                        <div
                            v-if="text(setting.key)"
                            class="flex flex-wrap gap-1.5"
                        >
                            <Button variant="outline" size="sm" as-child>
                                <a
                                    :href="
                                        urls.builder(
                                            'global_section',
                                            text(setting.key),
                                        )
                                    "
                                    target="_blank"
                                    >{{ t('builder.sections.edit') }}</a
                                >
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                @click="builder.detach(node.id)"
                                >{{ t('builder.sections.detach') }}</Button
                            >
                        </div>
                    </div>
                    <div
                        v-else-if="setting.type === 'query'"
                        class="grid gap-2"
                    >
                        <NativeSelect
                            :id="`${baseId}-${setting.key}`"
                            :model-value="query(setting.key).source"
                            :options="[
                                { value: '', label: t('builder.query.choose') },
                                {
                                    value: 'current',
                                    label: t('builder.query.current'),
                                },
                                ...builder.queryTypes.map((item) => ({
                                    value: item.key,
                                    label: item.label,
                                })),
                            ]"
                            @update:model-value="
                                setQuery(setting.key, {
                                    source: String($event),
                                })
                            "
                        />
                        <div class="grid grid-cols-2 gap-2">
                            <NativeSelect
                                :aria-label="t('builder.query.order')"
                                :model-value="query(setting.key).order"
                                :options="
                                    orders(setting.key).map((order) => ({
                                        value: order,
                                        label: t(
                                            `builder.query.orders.${order}`,
                                        ),
                                    }))
                                "
                                @update:model-value="
                                    setQuery(setting.key, {
                                        order: String(
                                            $event,
                                        ) as QuerySettings['order'],
                                    })
                                "
                            />
                            <Input
                                type="number"
                                min="1"
                                max="50"
                                :aria-label="t('builder.query.limit')"
                                :title="t('builder.query.limit')"
                                :model-value="query(setting.key).limit"
                                @update:model-value="
                                    setQuery(setting.key, {
                                        limit: Math.max(
                                            1,
                                            Math.min(50, Number($event) || 1),
                                        ),
                                    })
                                "
                            />
                        </div>
                        <QueryExtras
                            v-if="query(setting.key).source !== ''"
                            :query="query(setting.key)"
                            :fields="queryFields(setting.key)"
                            :base-id="`${baseId}-${setting.key}`"
                            :pages="
                                !elementsByType[node.type]?.slides &&
                                !elementsByType[node.type]?.feeds
                            "
                            @change="setQuery(setting.key, $event)"
                        />
                        <p class="text-xs text-muted-foreground">
                            {{ t('builder.query.help') }}
                        </p>
                    </div>
                    <div v-else-if="setting.type === 'link'" class="grid gap-2">
                        <Input
                            :id="`${baseId}-${setting.key}`"
                            :model-value="link(setting.key).url"
                            :placeholder="t('builder.link_url')"
                            @update:model-value="
                                setLink(setting.key, { url: String($event) })
                            "
                        />
                        <label class="flex items-center gap-2 text-sm">
                            <Checkbox
                                :model-value="
                                    link(setting.key).target === '_blank'
                                "
                                @update:model-value="
                                    setLink(setting.key, {
                                        target:
                                            $event === true
                                                ? '_blank'
                                                : '_self',
                                    })
                                "
                            />
                            {{ t('builder.link_new_tab') }}
                        </label>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="justify-self-start"
                            @click="linking = setting"
                        >
                            {{ t('builder.link_pick') }}
                        </Button>
                    </div>
                </template>
            </div>
        </template>
        <A11ySettings
            v-if="builder.asDeveloper && !locked && !nested"
            :node="node"
        />
        <EntryPicker
            v-if="linking"
            :open="true"
            :types="builder.queryTypes.map((type) => type.key)"
            @update:open="(open: boolean) => !open && (linking = null)"
            @pick="linkTo"
        />
        <MediaPicker
            :open="picking !== null"
            :accept="
                picking?.accept ??
                (picking?.type === 'gallery' ? ['image'] : [])
            "
            :multiple="picking?.type === 'gallery'"
            @update:open="(open: boolean) => !open && (picking = null)"
            @pick="picked"
        />
    </div>
</template>
