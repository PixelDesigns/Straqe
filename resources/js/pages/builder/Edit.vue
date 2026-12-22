<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Check,
    ChevronDown,
    Files,
    Laptop,
    Monitor,
    Plus,
    Redo2,
    Smartphone,
    Tablet,
    Undo2,
} from '@lucide/vue';
import { useEventListener, useIntervalFn } from '@vueuse/core';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { breakpoints, registerSiteElements } from '@/builder/definitions';
import { breakpointLabel } from '@/builder/labels';
import type { Design, StyleClass } from '@/builder/design';
import { parsePaste } from '@/builder/clipboard';
import { mediaIds, normalize, toPlain, walk } from '@/builder/tree';
import { ulid } from '@/builder/ulid';
import type {
    BuilderMedia,
    BuilderNode,
    DynamicSource,
    ElementDefinition,
    QueryResult,
} from '@/builder/types';
import BuilderCanvas from '@/components/builder/BuilderCanvas.vue';
import ElementLibrary from '@/components/builder/ElementLibrary.vue';
import ElementPanel from '@/components/builder/ElementPanel.vue';
import StylePanel from '@/components/builder/StylePanel.vue';
import StructureTree from '@/components/builder/StructureTree.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { createBuilder, provideBuilder } from '@/composables/useBuilder';
import type {
    Breakpoint,
    Frame,
    SavedSection,
    SectionTemplate,
    TemplateData,
} from '@/composables/useBuilder';
import { useFormats } from '@/composables/useFormats';
import { useLeaveGuard } from '@/composables/useLeaveGuard';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

const props = defineProps<{
    entry: {
        id: string;
        type: string;
        type_label: string;
        title: string;
        path: string | null;
        status: string;
        locale: string;
    };
    blocks: BuilderNode[];
    media: Record<string, BuilderMedia>;
    autosave: {
        saved_at: string;
        user: string | null;
        blocks: BuilderNode[];
    } | null;
    lockedBy: string | null;
    design: Design;
    classes: StyleClass[];
    designMedia: Record<string, { url: string }>;
    sections: Record<string, BuilderNode[]>;
    frames: { header?: Frame; footer?: Frame };
    globalSections: SavedSection[];
    templates: SectionTemplate[];
    siteElements: ElementDefinition[];
    siteProblems: string[];
    template: Omit<TemplateData, 'entryId'> | null;
    /** false: client mode (BUILDER.md 9.). */
    asDeveloper: boolean;
    queries: Record<string, QueryResult> | [];
    queryTypes: { key: string; label: string }[];
    typeSources: Record<string, DynamicSource[]> | [];
    menus: { id: string; name: string; html: string }[];
    embeds: Record<string, { id: string; name: string; html: string }[]> | [];
    /** The language prefix of the entry's addresses ("/en") and its language switcher's list. */
    prefix: string;
    languages: string;
    /** The social icons' list and the page the share element shares. */
    social: string;
    share: { url: string; title: string };
    pages: {
        id: string;
        title: string;
        path: string | null;
        published: boolean;
    }[];
}>();

// Before anything is drawn: the panels list the elements once.
registerSiteElements(props.siteElements);

if (props.siteProblems.length > 0) {
    toast.warning(t('builder.site_problems'), {
        description: props.siteProblems.join('\n'),
        duration: Infinity,
    });
}

const AUTOSAVE_SECONDS = 30;

const builder = createBuilder(
    props.blocks,
    props.media,
    {
        design: props.design,
        classes: props.classes,
        media: props.designMedia,
    },
    {
        sections: props.sections,
        frames: props.frames,
        globalSections: props.globalSections,
        templates: props.templates,
        template: props.template
            ? { ...props.template, entryId: props.entry.id }
            : null,
        queries: Array.isArray(props.queries) ? {} : props.queries,
        queryTypes: props.queryTypes,
        typeSources: Array.isArray(props.typeSources) ? {} : props.typeSources,
        menus: props.menus,
        embeds: Array.isArray(props.embeds) ? {} : props.embeds,
        locale: props.entry.locale,
        prefix: props.prefix,
        languages: props.languages,
        social: props.social,
        share: props.share,
    },
    props.asDeveloper,
);
provideBuilder(builder);

const formats = useFormats();
/** The left panel shows the elements to add instead of the settings. */
const showLibrary = ref(false);
// A new selection (also an element just added) opens its settings.
watch(builder.selectedId, () => (showLibrary.value = false));
const saving = ref(false);
const saved = ref(JSON.stringify(builder.tree.value));
const autosaved = ref(saved.value);
const offered = ref(props.autosave);
const lockHolder = ref(props.lockedBy);
// The classes count too: a changed class has to be saved.
const isDirty = computed(
    () =>
        JSON.stringify(builder.tree.value) !== saved.value ||
        (builder.classes.value.length >= 0 &&
            builder.changedClasses().length > 0),
);
const editUrl = urls.entry(props.entry.type, props.entry.id);

const sizes: { key: Breakpoint; icon: typeof Monitor }[] = [
    { key: 'desktop', icon: Monitor },
    ...breakpoints.map((item) => ({
        key: item.key,
        icon:
            item.key === 'tablet'
                ? Tablet
                : item.key === 'mobile_landscape'
                  ? Laptop
                  : Smartphone,
    })),
];

/** Validation messages of the server, one per line. */
function problems(errors: Record<string, string[]>, message?: string): string {
    return (
        Object.values(errors).flat().join('\n') ||
        message ||
        t('common.error_title')
    );
}

async function save(): Promise<void> {
    if (saving.value || lockHolder.value) {
        return;
    }

    saving.value = true;
    const snapshot = JSON.stringify(builder.tree.value);
    const result = await requestJson<{ saved_at: string }>(
        'PUT',
        urls.builder(props.entry.type, props.entry.id),
        {
            blocks: toPlain(builder.tree.value),
            classes: toPlain(builder.changedClasses()),
        },
    );
    saving.value = false;

    if (result.ok) {
        saved.value = snapshot;
        autosaved.value = snapshot;
        builder.markClassesSaved();
        offered.value = null;
        toast.success(t('builder.saved'));
    } else if (result.status === 423) {
        toast.error(result.message ?? t('common.error_title'));
        void renewLock();
    } else {
        toast.error(t('builder.save_failed'), {
            description: problems(result.errors, result.message),
            duration: 15000,
        });
    }
}

async function autosave(): Promise<void> {
    const snapshot = JSON.stringify(builder.tree.value);

    if (
        lockHolder.value ||
        snapshot === autosaved.value ||
        snapshot === saved.value
    ) {
        return;
    }

    const result = await requestJson(
        'POST',
        urls.builder(props.entry.type, props.entry.id, 'autosave'),
        {
            blocks: toPlain(builder.tree.value),
        },
    );

    // Unfinished styles may be invalid, the next real save reports them.
    if (result.ok) {
        autosaved.value = snapshot;
    }
}

async function renewLock(force = false): Promise<void> {
    const result = await requestJson<{ locked_by: string | null }>(
        'POST',
        urls.entry(props.entry.type, props.entry.id, 'lock'),
        { force },
    );

    if (result.ok) {
        lockHolder.value = result.data.locked_by;
    }
}

useIntervalFn(() => void autosave(), AUTOSAVE_SECONDS * 1000);
useIntervalFn(() => void renewLock(), 60 * 1000);
useLeaveGuard(() => isDirty.value);
onBeforeUnmount(() => {
    void requestJson(
        'POST',
        urls.entry(props.entry.type, props.entry.id, 'unlock'),
    );
});

function restoreAutosave(): void {
    if (offered.value) {
        builder.replaceTree(offered.value.blocks);
        offered.value = null;
    }
}

function discardAutosave(): void {
    offered.value = null;
    router.delete(urls.entry(props.entry.type, props.entry.id, 'autosave'), {
        preserveState: true,
        preserveScroll: true,
    });
}

/**
 * The selected element as text on the clipboard, with the classes it uses,
 * so it can be pasted on another page or another site.
 */
async function copySelected(): Promise<void> {
    const node = builder.selected.value;

    if (!node) {
        return;
    }

    const used = new Set<string>();
    walk([node], (item) => item.classes?.forEach((id) => used.add(id)));

    try {
        await navigator.clipboard.writeText(
            JSON.stringify({
                cms: 'elements',
                version: 1,
                nodes: [toPlain(node)],
                classes: toPlain(
                    builder.classes.value.filter((item) => used.has(item.id)),
                ),
            }),
        );
        toast.success(t('builder.copied'));
    } catch {
        toast.error(t('common.copy_failed'));
    }
}

async function paste(): Promise<void> {
    const text = await navigator.clipboard.readText().catch(() => '');
    const pasted = parsePaste(text);

    if (!pasted) {
        toast.error(t('builder.paste_failed'));

        return;
    }

    // Classes of the other site are matched by name, missing ones are created.
    const ids = new Map<string, string>();

    for (const item of pasted.classes) {
        const found = builder.classes.value.find(
            (own) => own.name === item.name,
        );

        if (found) {
            ids.set(item.id, found.id);
        } else {
            const copy = { ...item, id: ulid() };
            builder.classes.value.push(copy);
            ids.set(item.id, copy.id);
        }
    }

    const nodes = normalize(pasted.nodes);
    walk(nodes, (item) => {
        if (item.classes) {
            item.classes = item.classes
                .map((id) => ids.get(id))
                .filter((id) => id !== undefined);
        }
    });
    builder.insertCopies(nodes);
    void builder.loadMedia(mediaIds(nodes));
    toast.success(t('builder.pasted'));
}

/** A click on the header or footer: they are edited on their own page. */
function openFrame(kind: 'header' | 'footer'): void {
    const frame = props.frames[kind];

    if (frame) {
        toast(
            t('builder.sections.frame_hint', {
                name: t(`builder.sections.${kind}`).toLowerCase(),
            }),
            {
                action: {
                    label: t('builder.sections.open'),
                    onClick: () =>
                        window.open(urls.builder(kind, frame.id), '_blank'),
                },
            },
        );
    }
}

/** Typing in a field is not a command for the builder. */
function isTyping(event: KeyboardEvent): boolean {
    const target = event.target;

    return (
        target instanceof HTMLElement &&
        (target.isContentEditable ||
            ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName))
    );
}

useEventListener(window, 'keydown', (event: KeyboardEvent) => {
    const command = event.metaKey || event.ctrlKey;
    const key = event.key.toLowerCase();

    if (command && key === 's') {
        event.preventDefault();
        void save();
    } else if (command && key === 'z' && !isTyping(event)) {
        event.preventDefault();
        (event.shiftKey ? builder.redo : builder.undo)();
    } else if (
        command &&
        key === 'd' &&
        props.asDeveloper &&
        builder.selectedId.value &&
        !isTyping(event)
    ) {
        event.preventDefault();
        builder.duplicate(builder.selectedId.value);
    } else if (
        (key === 'delete' || key === 'backspace') &&
        builder.selectedId.value &&
        builder.canRestructure(builder.selectedId.value) &&
        !isTyping(event)
    ) {
        event.preventDefault();
        builder.remove(builder.selectedId.value);
    } else if (
        command &&
        key === 'c' &&
        props.asDeveloper &&
        builder.selectedId.value &&
        !isTyping(event)
    ) {
        event.preventDefault();
        void copySelected();
    } else if (
        command &&
        key === 'v' &&
        props.asDeveloper &&
        !isTyping(event)
    ) {
        event.preventDefault();
        void paste();
    } else if (key === 'escape' && !isTyping(event)) {
        builder.selectedId.value = null;
    }
});
</script>

<template>
    <Head :title="`${t('builder.open')}: ${entry.title}`" />

    <header class="flex h-12 shrink-0 items-center gap-2 border-b px-2">
        <Button variant="ghost" size="sm" as-child>
            <Link :href="editUrl">
                <ArrowLeft />
                <span class="max-w-48 truncate">{{ entry.title }}</span>
            </Link>
        </Button>
        <span class="hidden text-xs text-muted-foreground md:inline">{{
            entry.type_label
        }}</span>
        <label
            v-if="builder.template"
            class="ml-2 hidden items-center gap-1.5 text-xs text-muted-foreground lg:flex"
        >
            {{
                t('builder.template.sample', {
                    type: builder.template.typeLabel,
                })
            }}
            <select
                class="h-7 max-w-48 rounded-md border border-input bg-background px-2 text-xs text-foreground"
                :value="builder.template.sampleId ?? ''"
                :disabled="builder.template.samples.length === 0"
                @change="
                    builder.loadSample(
                        ($event.target as HTMLSelectElement).value,
                    )
                "
            >
                <option v-if="builder.template.samples.length === 0" value="">
                    {{ t('builder.template.no_samples') }}
                </option>
                <option
                    v-for="item in builder.template.samples"
                    :key="item.id"
                    :value="item.id"
                >
                    {{ item.title }}
                </option>
            </select>
        </label>

        <div class="mx-auto flex items-center gap-2">
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button variant="outline" size="sm" class="h-8">
                        <Files />
                        {{ t('builder.pages_menu') }}
                        <ChevronDown class="text-muted-foreground" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" class="max-h-96 w-72">
                    <DropdownMenuItem
                        v-for="page in pages"
                        :key="page.id"
                        as-child
                        :disabled="page.id === entry.id"
                    >
                        <Link
                            :href="urls.builder('page', page.id)"
                            class="flex w-full items-center gap-2"
                        >
                            <Check
                                class="size-4 shrink-0"
                                :class="{ invisible: page.id !== entry.id }"
                            />
                            <span class="min-w-0 flex-1 truncate">{{
                                page.title
                            }}</span>
                            <span
                                v-if="!page.published"
                                class="shrink-0 text-xs text-muted-foreground"
                                >{{ t('builder.page_draft') }}</span
                            >
                        </Link>
                    </DropdownMenuItem>
                    <p
                        v-if="pages.length === 0"
                        class="px-2 py-1.5 text-sm text-muted-foreground"
                    >
                        {{ t('builder.no_pages') }}
                    </p>
                </DropdownMenuContent>
            </DropdownMenu>
            <div
                role="group"
                :aria-label="t('builder.preview_size')"
                class="flex rounded-md border p-0.5"
            >
                <Button
                    v-for="size in sizes"
                    :key="size.key"
                    variant="ghost"
                    size="icon-sm"
                    class="aria-pressed:bg-accent"
                    :aria-pressed="builder.breakpoint.value === size.key"
                    :title="breakpointLabel(size.key)"
                    :aria-label="breakpointLabel(size.key)"
                    @click="builder.breakpoint.value = size.key"
                >
                    <component :is="size.icon" />
                </Button>
            </div>
        </div>

        <Button
            variant="ghost"
            size="icon-sm"
            :disabled="!builder.canUndo.value"
            :title="t('builder.undo')"
            :aria-label="t('builder.undo')"
            @click="builder.undo()"
        >
            <Undo2 />
        </Button>
        <Button
            variant="ghost"
            size="icon-sm"
            :disabled="!builder.canRedo.value"
            :title="t('builder.redo')"
            :aria-label="t('builder.redo')"
            @click="builder.redo()"
        >
            <Redo2 />
        </Button>
        <span
            class="hidden w-36 text-right text-xs text-muted-foreground lg:inline"
            aria-live="polite"
        >
            {{ isDirty ? t('builder.unsaved') : t('builder.all_saved') }}
        </span>
        <Button
            size="sm"
            :disabled="saving || !!lockHolder"
            :title="t('builder.shortcuts')"
            @click="save"
        >
            <Spinner v-if="saving" />
            {{ saving ? t('builder.saving') : t('builder.save') }}
        </Button>
    </header>

    <div
        v-if="lockHolder"
        class="flex items-center gap-3 border-b bg-amber-50 px-4 py-2 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100"
    >
        {{ t('builder.locked', { name: lockHolder }) }}
        <Button
            size="sm"
            variant="outline"
            class="ml-auto"
            @click="renewLock(true)"
            >{{ t('builder.take_over') }}</Button
        >
    </div>
    <div
        v-else-if="offered"
        class="flex flex-wrap items-center gap-3 border-b bg-muted px-4 py-2 text-sm"
    >
        {{
            t('builder.autosave_title', {
                date: formats.dateTime(offered.saved_at),
                name: offered.user ?? '',
            })
        }}
        <div class="ml-auto flex gap-2">
            <Button size="sm" variant="outline" @click="discardAutosave">{{
                t('builder.autosave_discard')
            }}</Button>
            <Button size="sm" @click="restoreAutosave">{{
                t('builder.autosave_restore')
            }}</Button>
        </div>
    </div>

    <div class="flex min-h-0 flex-1">
        <!-- Left: the element's content (or the elements to add), the structure below. -->
        <aside class="flex w-80 shrink-0 flex-col border-r">
            <div class="flex min-h-0 flex-1 flex-col">
                <ElementPanel
                    v-if="builder.selected.value && !showLibrary"
                    @add="showLibrary = true"
                />
                <template v-else>
                    <div
                        class="flex h-10 shrink-0 items-center gap-2 border-b px-3 text-sm font-medium"
                    >
                        <Button
                            v-if="builder.selected.value"
                            variant="ghost"
                            size="icon-sm"
                            :aria-label="t('builder.back_to_settings')"
                            :title="t('builder.back_to_settings')"
                            @click="showLibrary = false"
                        >
                            <ArrowLeft />
                        </Button>
                        {{
                            t(
                                asDeveloper
                                    ? 'builder.add_element'
                                    : 'builder.add_section',
                            )
                        }}
                    </div>
                    <div class="relative min-h-0 flex-1 overflow-y-auto">
                        <ElementLibrary :as-developer="asDeveloper" />
                    </div>
                </template>
            </div>
            <div class="flex h-[42%] min-h-40 shrink-0 flex-col border-t">
                <div
                    class="flex h-10 shrink-0 items-center gap-2 border-b px-3 text-sm font-medium"
                >
                    {{ t('builder.structure_title') }}
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        class="ml-auto"
                        :aria-label="t('builder.add_element')"
                        :title="t('builder.add_element')"
                        @click="showLibrary = true"
                    >
                        <Plus />
                    </Button>
                </div>
                <div class="relative min-h-0 flex-1 overflow-y-auto">
                    <StructureTree />
                </div>
            </div>
        </aside>

        <BuilderCanvas @frame="openFrame" />

        <!-- Right: the style and the advanced settings, for developers only. -->
        <aside v-if="asDeveloper" class="flex w-96 shrink-0 flex-col border-l">
            <StylePanel />
        </aside>
    </div>
</template>
