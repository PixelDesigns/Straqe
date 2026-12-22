<script setup lang="ts">
import IconPicker from './IconPicker.vue';
import { Database, ImageOff, X } from '@lucide/vue';
import { defineAsyncComponent, computed, ref, useId } from 'vue';
import { elementsByType } from '@/builder/definitions';
import { optionLabel, settingLabel } from '@/builder/labels';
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
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { useBuilder } from '@/composables/useBuilder';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { FieldValue } from '@/types/content';
import type { MediaSummary } from '@/types/media';

// The editor is a big library: only where there is a rich text.
const RichtextField = defineAsyncComponent(
    () => import('@/components/fields/RichtextField.vue'),
);

const props = defineProps<{ node: BuilderNode }>();
const builder = useBuilder();
const baseId = useId();
const picking = ref<SettingDefinition | null>(null);

// A client edits content only, and nothing that is locked (ClientTree on the server).
const CONTENT_TYPES = ['text', 'textarea', 'richtext', 'list', 'media', 'link'];
const locked = computed(
    () => !builder.asDeveloper && builder.isLocked(props.node.id),
);
/** What the page shows while the setting is empty. */
function defaultText(setting: SettingDefinition): string | undefined {
    const text = localized(setting.default, builder.locale);

    return typeof text === 'string' ? text : undefined;
}

const settings = computed(() =>
    locked.value
        ? []
        : (elementsByType[props.node.type]?.settings ?? []).filter(
              (setting) =>
                  // Nothing to set: the module fills it in.
                  setting.type !== 'module' &&
                  !(setting.type === 'embed' && setting.default) &&
                  (builder.asDeveloper ||
                      (CONTENT_TYPES.includes(setting.type) &&
                          setting.client !== false)),
          ),
);
const textarea =
    'min-h-24 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';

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

    if (setting && item) {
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
    media: ['media'],
    link: ['url'],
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
        builder.template?.sources.find((item) => item.key === source)?.label ??
        t('builder.template.missing_source')
    );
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
            : setting.key === 'url' || setting.key === 'title'
              ? source !== 'media'
              : true;
    }

    return true;
}
</script>

<template>
    <div class="space-y-4 p-3">
        <p v-if="settings.length === 0" class="text-sm text-muted-foreground">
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
                        {{ setting.label ?? settingLabel(setting.key) }}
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
                        :id="`${baseId}-${setting.key}`"
                        :aria-labelledby="`${baseId}-${setting.key}-label`"
                        :model-value="text(setting.key)"
                        @update:model-value="
                            (html: FieldValue | undefined) =>
                                set(setting.key, html ?? '')
                        "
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
                                label: optionLabel(option),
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
                        {{ setting.label ?? settingLabel(setting.key) }}
                    </label>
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
                                { value: '', label: t('builder.embed_choose') },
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
                                    ORDERS.map((order) => ({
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
                        <label
                            v-if="query(setting.key).source === 'current'"
                            class="flex items-center gap-2 text-sm"
                        >
                            <Checkbox
                                :model-value="query(setting.key).paginate"
                                @update:model-value="
                                    setQuery(setting.key, {
                                        paginate: $event === true,
                                    })
                                "
                            />
                            {{ t('builder.query.paginate') }}
                        </label>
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
                    </div>
                </template>
            </div>
        </template>
        <MediaPicker
            :open="picking !== null"
            :accept="picking?.accept ?? []"
            @update:open="(open: boolean) => !open && (picking = null)"
            @pick="picked"
        />
    </div>
</template>
