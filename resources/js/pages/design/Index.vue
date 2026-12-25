<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Download, Plus, Upload, X } from '@lucide/vue';
import { computed, ref, useTemplateRef, watch } from 'vue';
import { toast } from 'vue-sonner';
import { breakpoints, elements, elementsByType } from '@/builder/definitions';
import { styleProfile } from '@/builder/styleLayout';
import config from '../../../builder/config.json';
import { baseSelectors, systemFonts } from '@/builder/design';
import type { Design, StyleClass } from '@/builder/design';
import { breakpointLabel, elementLabel } from '@/builder/labels';
import LengthField from '@/components/builder/LengthField.vue';
import StateOptions from '@/components/builder/StateOptions.vue';
import StyleMapEditor from '@/components/builder/StyleMapEditor.vue';
import DesignMotion from '@/components/builder/DesignMotion.vue';
import DesignVariables from '@/components/design/DesignVariables.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { confirm } from '@/composables/useConfirm';
import { useLeaveGuard } from '@/composables/useLeaveGuard';
import { useNestedForm } from '@/composables/useNestedForm';
import { useUploads } from '@/composables/useUploads';
import { guessFont } from '@/lib/fontFiles';
import { t, type TranslationKey } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { MediaSummary, UploadOptions } from '@/types/media';

defineOptions({
    layout: { breadcrumbs: [{ title: t('design.title'), href: urls.design }] },
});

const props = defineProps<{
    design: Design;
    classes: (StyleClass & { usage: number })[];
    fonts: { id: string; name: string; url: string }[];
    upload: UploadOptions;
}>();

/** PHP sends an empty map as a list. */
const start = (design: Design): { design: Design } => ({
    design: {
        ...design,
        base: Array.isArray(design.base) ? {} : design.base,
        elements:
            !design.elements || Array.isArray(design.elements)
                ? {}
                : design.elements,
        motion:
            !design.motion || Array.isArray(design.motion) ? {} : design.motion,
    },
});
const form = useNestedForm(start(props.design));

// --- Tabs: the address keeps the open one (#betutipusok …) -------------------

const tabs = [
    'colors',
    'typography',
    'base',
    'spacing',
    'other',
    'elements',
    'motion',
    'classes',
] as const;
type Tab = (typeof tabs)[number];
const hashes: Record<Tab, string> = {
    colors: 'szinek',
    typography: 'betutipusok',
    spacing: 'terkozok',
    other: 'valtozok',
    base: 'tipografiai-stilusok',
    elements: 'elemstilusok',
    motion: 'mozgas',
    classes: 'osztalyok',
};
// A link saved with an earlier name of a tab still opens it.
const oldHashes: Record<string, Tab> = {
    '#tipografia': 'typography',
    '#alapstilusok': 'base',
};
const fromHash = (): Tab =>
    tabs.find((item) => `#${hashes[item]}` === window.location.hash) ??
    oldHashes[window.location.hash] ??
    'colors';
const tab = ref<Tab>(fromHash());

function choose(item: Tab): void {
    tab.value = item;
    history.replaceState(history.state, '', `#${hashes[item]}`);
}

function move(step: number): void {
    const next =
        tabs[(tabs.indexOf(tab.value) + step + tabs.length) % tabs.length];
    choose(next);
    document.getElementById(`design-tab-${next}`)?.focus();
}

// --- Styles of every element of a kind (M4.2+) -------------------------------

const elementType = ref('section');
const parts: string[] = config.styleParts;
const elementOptions = [
    ...elements
        .filter(
            (element) =>
                !element.hidden ||
                element.type === 'tab' ||
                element.type === 'accordion-item',
        )
        .map((element) => ({
            value: element.type,
            label: elementLabel(element.type),
        })),
    ...parts.map((part) => ({
        value: part,
        label: t(`design.parts.${part}` as TranslationKey),
    })),
];
const elementStyle = computed(() => {
    const all = (form.data.design.elements ??= {});
    all[elementType.value] ??= {};

    return all[elementType.value];
});
const selector = ref('body');
const breakpoint = ref('desktop');
const state = ref('');
const renaming = ref<Record<string, string>>({});
const importInput = useTemplateRef('importInput');
const errors = computed(() =>
    Object.values(form.errors.value).filter(
        (message): message is string => !!message,
    ),
);

useLeaveGuard(() => form.isDirty.value);

// --- Fonts ------------------------------------------------------------------

/** The woff2 files of the media library, with the ones uploaded here. */
const fontFiles = ref([...props.fonts]);
watch(
    () => props.fonts,
    (fonts) => (fontFiles.value = [...fonts]),
);
/** Which font the files being uploaded go to; null makes a new one. */
const uploadTarget = ref<number | null>(null);
const fontInput = useTemplateRef('fontInput');
const fontUploads = useUploads(
    () => props.upload,
    () => ({ folder_id: null }),
    (media: MediaSummary) => addFontFile(media),
);

function pickFontFiles(target: number | null): void {
    uploadTarget.value = target;
    fontInput.value?.click();
}

function addFontFile(media: MediaSummary): void {
    if (media.kind !== 'font') {
        return;
    }

    if (!fontFiles.value.some((file) => file.id === media.id)) {
        fontFiles.value.push({
            id: media.id,
            name: media.name,
            url: media.url,
        });
    }

    const guess = guessFont(media.name);
    const fonts = form.data.design.fonts;
    // More files of one family at once: they all go to the same new font.
    let font =
        uploadTarget.value === null
            ? fonts.find((one) => one.family === guess.family)
            : fonts[uploadTarget.value];

    if (!font) {
        font = {
            key: guess.key || 'font',
            label: guess.family,
            family: guess.family,
            fallback: 'system-ui, sans-serif',
            files: [],
        };
        fonts.push(font);
        uploadTarget.value = fonts.length - 1;
    }

    if (!font.files.some((file) => file.media === media.id)) {
        font.files.push({
            media: media.id,
            weight: guess.weight,
            style: guess.style,
        });
    }
}

// --- Fonts of the text and the headings: base styles of body and h1–h6 ------

const headings = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'];

function fontOf(selector: string): string {
    const value = form.data.design.base[selector]?.base?.['font-family'] ?? '';
    const match = /^var\(--font-([a-z][a-z0-9-]*)\)$/.exec(value);

    return match ? match[1] : '';
}

function setFont(selectors: string[], key: string): void {
    for (const name of selectors) {
        const style = (form.data.design.base[name] ??= {});
        const base = (style.base ??= {});

        if (key) {
            base['font-family'] = `var(--font-${key})`;
        } else {
            delete base['font-family'];
        }
    }
}

const fontOptions = computed(() => [
    { value: '', label: t('design.font_default') },
    ...form.data.design.fonts
        .filter((font) => font.key)
        .map((font) => ({
            value: font.key,
            label: font.label || font.family || font.key,
        })),
]);
const textFont = computed({
    get: () => fontOf('body'),
    set: (key: string) => setFont(['body'], key),
});
const headingFont = computed({
    get: () => fontOf('h1'),
    set: (key: string) => setFont(headings, key),
});

/** The system's own fonts the design does not use yet: one click adds them, nothing to upload. */
const missingSystemFonts = computed(() =>
    Object.entries(systemFonts)
        .filter(
            ([key]) =>
                !form.data.design.fonts.some((font) => font.builtin === key),
        )
        .map(([key, font]) => ({ key, family: font.family })),
);

function addSystemFont(key: string): void {
    const font = systemFonts[key];
    const taken = form.data.design.fonts.map((one) => one.key);
    // "straqe-sans" is known as "sans" when that name is free.
    const short = key.replace(/^straqe-/, '');

    form.data.design.fonts.push({
        key: taken.includes(short) ? key : short,
        label: font.family,
        family: font.family,
        fallback: font.fallback,
        files: [],
        builtin: key,
    });
}

const weights = ['100', '200', '300', '400', '500', '600', '700', '800', '900'];
const field = 'h-8';

/** Base styles are edited in place; an empty one is made on demand. */
const baseStyle = computed(() => {
    form.data.design.base[selector.value] ??= {};

    return form.data.design.base[selector.value];
});

function save(): void {
    form.submit('put', urls.design, {
        onSuccess: () => form.reset(form.data),
        onError: () => toast.error(t('common.fix_errors')),
    });
}

function rename(item: StyleClass): void {
    router.put(
        urls.designClass(item.id),
        { name: renaming.value[item.id] ?? item.name },
        {
            preserveScroll: true,
            onSuccess: () => delete renaming.value[item.id],
            onError: (messages) =>
                toast.error(Object.values(messages)[0] ?? ''),
        },
    );
}

async function remove(item: StyleClass & { usage: number }): Promise<void> {
    const confirmed = await confirm({
        title: t('design.delete_class_title', { name: item.name }),
        text: t('design.delete_class_text', { count: item.usage }),
        button: t('common.delete'),
        destructive: true,
    });

    if (confirmed) {
        router.delete(urls.designClass(item.id), { preserveScroll: true });
    }
}

function importFile(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';

    if (file) {
        router.post(
            urls.designImport,
            { file },
            {
                forceFormData: true,
                onSuccess: () => form.reset(start(props.design)),
                onError: (messages) =>
                    toast.error(Object.values(messages).join('\n')),
            },
        );
    }
}
</script>

<template>
    <div class="max-w-4xl space-y-8 px-4 py-6">
        <PageHeader
            :title="t('design.title')"
            :description="t('design.description')"
        >
            <div class="flex gap-2">
                <Button variant="outline" as-child>
                    <a :href="urls.designExport"
                        ><Download />{{ t('design.export') }}</a
                    >
                </Button>
                <Button
                    variant="outline"
                    :title="t('design.import_help')"
                    @click="importInput?.click()"
                >
                    <Upload />{{ t('design.import') }}
                </Button>
                <input
                    ref="importInput"
                    type="file"
                    accept=".json,application/json"
                    class="hidden"
                    @change="importFile"
                />
            </div>
        </PageHeader>

        <div
            v-if="errors.length"
            role="alert"
            class="rounded-md border border-destructive/50 p-3 text-sm text-destructive"
        >
            <p v-for="message in errors" :key="message">{{ message }}</p>
        </div>

        <div
            role="tablist"
            :aria-label="t('design.title')"
            class="flex flex-wrap gap-1 border-b"
            @keydown.right.prevent="move(1)"
            @keydown.left.prevent="move(-1)"
        >
            <button
                v-for="item in tabs"
                :id="`design-tab-${item}`"
                :key="item"
                type="button"
                role="tab"
                :aria-selected="tab === item"
                :aria-controls="`design-panel-${item}`"
                :tabindex="tab === item ? 0 : -1"
                class="-mb-px border-b-2 px-3 py-2 text-sm font-medium transition-colors"
                :class="
                    tab === item
                        ? 'border-primary text-foreground'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                @click="choose(item)"
            >
                {{ t(`design.tabs.${item}`) }}
            </button>
        </div>

        <form class="space-y-8" @submit.prevent="save">
            <div
                v-show="tab === 'colors'"
                :id="`design-panel-colors`"
                role="tabpanel"
                :aria-labelledby="`design-tab-colors`"
                class="space-y-8"
            >
                <section
                    v-for="list in ['colors'] as const"
                    :key="list"
                    class="space-y-3"
                >
                    <div>
                        <h2 class="font-medium">{{ t(`design.${list}`) }}</h2>
                        <p class="text-sm text-muted-foreground">
                            {{ t(`design.${list}_help`) }}
                        </p>
                    </div>
                    <div
                        v-for="(row, index) in form.data.design[list]"
                        :key="index"
                        class="flex items-center gap-2"
                    >
                        <span
                            v-if="list === 'colors'"
                            class="size-8 shrink-0 rounded-md border"
                            :style="{ background: row.value }"
                            aria-hidden="true"
                        />
                        <Input
                            v-model="row.key"
                            :class="[field, 'w-40 font-mono']"
                            :aria-label="t('design.key')"
                            :placeholder="t('design.key')"
                            spellcheck="false"
                        />
                        <Input
                            v-model="row.label"
                            :class="[field, 'w-48']"
                            :aria-label="t('design.label')"
                            :placeholder="t('design.label')"
                        />
                        <Input
                            v-if="list === 'colors'"
                            v-model="row.value"
                            :class="[field, 'flex-1 font-mono']"
                            :aria-label="t('design.value')"
                            :placeholder="t('design.value')"
                            spellcheck="false"
                        />
                        <div
                            v-else
                            class="flex h-9 min-w-0 flex-1 items-center gap-1 rounded-md border border-input bg-transparent pr-1 pl-3 shadow-xs focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring"
                        >
                            <LengthField
                                v-model="row.value"
                                input-class="h-full min-w-0 flex-1 bg-transparent font-mono text-sm outline-none placeholder:text-muted-foreground"
                                :placeholder="t('design.value')"
                                :label="t('design.value')"
                                unitless
                            />
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            :aria-label="t('design.remove')"
                            @click="form.data.design[list].splice(index, 1)"
                        >
                            <X />
                        </Button>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="
                            form.data.design[list].push({
                                key: '',
                                label: '',
                                value: '',
                            })
                        "
                    >
                        <Plus />{{
                            t(
                                list === 'colors'
                                    ? 'design.add_color'
                                    : 'design.add_variable',
                            )
                        }}
                    </Button>
                </section>
            </div>
            <div
                v-show="tab === 'typography'"
                :id="`design-panel-typography`"
                role="tabpanel"
                :aria-labelledby="`design-tab-typography`"
                class="space-y-8"
            >
                <section class="space-y-3">
                    <div>
                        <h2 class="font-medium">{{ t('design.fonts') }}</h2>
                        <p class="text-sm text-muted-foreground">
                            {{ t('design.fonts_help') }}
                        </p>
                    </div>
                    <div
                        class="grid gap-3 rounded-lg bg-muted/50 p-3 sm:grid-cols-2"
                    >
                        <label class="space-y-1 text-sm">
                            <span class="font-medium">{{
                                t('design.text_font')
                            }}</span>
                            <NativeSelect
                                v-model="textFont"
                                :options="fontOptions"
                            />
                        </label>
                        <label class="space-y-1 text-sm">
                            <span class="font-medium">{{
                                t('design.heading_font')
                            }}</span>
                            <NativeSelect
                                v-model="headingFont"
                                :options="fontOptions"
                            />
                        </label>
                        <p class="text-xs text-muted-foreground sm:col-span-2">
                            {{ t('design.role_fonts_help') }}
                        </p>
                    </div>
                    <div
                        v-for="(font, index) in form.data.design.fonts"
                        :key="index"
                        class="space-y-2 rounded-lg border p-3"
                    >
                        <div class="flex items-center gap-2">
                            <Input
                                v-model="font.key"
                                :class="[field, 'w-32 font-mono']"
                                :aria-label="t('design.key')"
                                :placeholder="t('design.key')"
                            />
                            <span
                                v-if="font.builtin"
                                class="flex h-8 w-44 items-center gap-2 text-sm font-medium"
                            >
                                {{ font.family }}
                                <span
                                    class="rounded-full bg-muted px-2 py-0.5 text-xs font-normal text-muted-foreground"
                                    >{{ t('design.builtin_font') }}</span
                                >
                            </span>
                            <Input
                                v-else
                                v-model="font.family"
                                :class="[field, 'w-44']"
                                :aria-label="t('design.family')"
                                :placeholder="t('design.family')"
                            />
                            <Input
                                v-model="font.fallback"
                                :class="[field, 'flex-1']"
                                :aria-label="t('design.fallback')"
                                :placeholder="t('design.fallback')"
                            />
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="t('design.remove')"
                                @click="form.data.design.fonts.splice(index, 1)"
                            >
                                <X />
                            </Button>
                        </div>
                        <div
                            v-for="(file, fileIndex) in font.builtin
                                ? []
                                : font.files"
                            :key="fileIndex"
                            class="flex items-center gap-2 pl-4"
                        >
                            <NativeSelect
                                v-model="file.media"
                                :aria-label="t('design.file')"
                                :options="
                                    fontFiles.map((item) => ({
                                        value: item.id,
                                        label: item.name,
                                    }))
                                "
                                class="flex-1"
                            />
                            <NativeSelect
                                v-model="file.weight"
                                :aria-label="t('design.weight')"
                                :options="
                                    weights.map((weight) => ({
                                        value: weight,
                                        label: weight,
                                    }))
                                "
                                class="w-24"
                            />
                            <NativeSelect
                                v-model="file.style"
                                :aria-label="t('design.style')"
                                :options="[
                                    {
                                        value: 'normal',
                                        label: t('design.normal'),
                                    },
                                    {
                                        value: 'italic',
                                        label: t('design.italic'),
                                    },
                                ]"
                                class="w-28"
                            />
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="t('design.remove')"
                                @click="font.files.splice(fileIndex, 1)"
                            >
                                <X />
                            </Button>
                        </div>
                        <div
                            v-if="!font.builtin"
                            class="flex flex-wrap gap-1 pl-2"
                        >
                            <Button
                                v-if="upload.can.upload"
                                type="button"
                                variant="ghost"
                                size="sm"
                                :disabled="fontUploads.busy.value"
                                @click="pickFontFiles(index)"
                            >
                                <Upload />{{ t('design.upload_file') }}
                            </Button>
                            <Button
                                v-if="fontFiles.length"
                                type="button"
                                variant="ghost"
                                size="sm"
                                @click="
                                    font.files.push({
                                        media: fontFiles[0].id,
                                        weight: '400',
                                        style: 'normal',
                                    })
                                "
                            >
                                <Plus />{{ t('design.add_file') }}
                            </Button>
                        </div>
                    </div>
                    <ul
                        v-if="fontUploads.items.value.length"
                        class="space-y-1 text-sm"
                        aria-live="polite"
                    >
                        <li
                            v-for="item in fontUploads.items.value"
                            :key="item.key"
                            :class="
                                item.state === 'error'
                                    ? 'text-destructive'
                                    : 'text-muted-foreground'
                            "
                        >
                            {{
                                item.message ??
                                `${item.name}: ${t(`design.upload_states.${item.state}` as TranslationKey)}`
                            }}
                        </li>
                    </ul>
                    <input
                        ref="fontInput"
                        type="file"
                        accept=".woff2"
                        multiple
                        class="hidden"
                        @change="
                            (event) => {
                                const input = event.target as HTMLInputElement;
                                fontUploads.add(Array.from(input.files ?? []));
                                input.value = '';
                            }
                        "
                    />
                    <Button
                        v-if="upload.can.upload"
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="fontUploads.busy.value"
                        @click="pickFontFiles(null)"
                    >
                        <Upload />{{ t('design.upload_font') }}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="
                            form.data.design.fonts.push({
                                key: '',
                                label: '',
                                family: '',
                                fallback: 'system-ui, sans-serif',
                                files: [],
                            })
                        "
                    >
                        <Plus />{{ t('design.add_font') }}
                    </Button>
                    <Button
                        v-for="font in missingSystemFonts"
                        :key="font.key"
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="addSystemFont(font.key)"
                    >
                        <Plus />{{
                            t('design.add_builtin_font', {
                                name: font.family,
                            })
                        }}
                    </Button>
                </section>

                <section class="space-y-3">
                    <div>
                        <h2 class="font-medium">{{ t('design.sizes') }}</h2>
                        <p class="text-sm text-muted-foreground">
                            {{ t('design.sizes_help') }}
                        </p>
                    </div>
                    <DesignVariables
                        v-model="form.data.design.variables"
                        group="size"
                    />
                </section>
            </div>
            <div
                v-show="tab === 'spacing'"
                :id="`design-panel-spacing`"
                role="tabpanel"
                :aria-labelledby="`design-tab-spacing`"
                class="space-y-8"
            >
                <section class="space-y-3">
                    <div>
                        <h2 class="font-medium">{{ t('design.spacing') }}</h2>
                        <p class="text-sm text-muted-foreground">
                            {{ t('design.spacing_help') }}
                        </p>
                    </div>
                    <DesignVariables
                        v-model="form.data.design.variables"
                        group="spacing"
                    />
                </section>
            </div>
            <div
                v-show="tab === 'other'"
                :id="`design-panel-other`"
                role="tabpanel"
                :aria-labelledby="`design-tab-other`"
                class="space-y-8"
            >
                <section class="space-y-3">
                    <div>
                        <h2 class="font-medium">{{ t('design.variables') }}</h2>
                        <p class="text-sm text-muted-foreground">
                            {{ t('design.variables_help') }}
                        </p>
                    </div>
                    <DesignVariables
                        v-model="form.data.design.variables"
                        group="other"
                    />
                </section>
            </div>
            <div
                v-show="tab === 'base'"
                :id="`design-panel-base`"
                role="tabpanel"
                :aria-labelledby="`design-tab-base`"
                class="space-y-8"
            >
                <section class="space-y-3">
                    <div>
                        <h2 class="font-medium">{{ t('design.base') }}</h2>
                        <p class="text-sm text-muted-foreground">
                            {{ t('design.base_help') }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <NativeSelect
                            v-model="selector"
                            :aria-label="t('design.selector')"
                            :options="
                                baseSelectors.map((item) => ({
                                    value: item,
                                    label: item,
                                }))
                            "
                            class="w-32"
                        />
                        <NativeSelect
                            v-model="breakpoint"
                            :aria-label="t('builder.preview_size')"
                            :options="
                                [
                                    'desktop',
                                    ...breakpoints.map((item) => item.key),
                                ].map((key) => ({
                                    value: key,
                                    label: breakpointLabel(key),
                                }))
                            "
                            class="w-40"
                        />
                    </div>
                    <StateOptions
                        v-model="state"
                        :label="t('builder.state')"
                        :style-map="baseStyle"
                        :breakpoint="breakpoint"
                    />
                    <StyleMapEditor
                        :key="selector"
                        :style-map="baseStyle"
                        :breakpoint="breakpoint"
                        :state="state"
                        :design="form.data.design"
                        :without="['image']"
                    />
                </section>
            </div>
            <div
                v-show="tab === 'elements'"
                :id="`design-panel-elements`"
                role="tabpanel"
                :aria-labelledby="`design-tab-elements`"
                class="space-y-8"
            >
                <section class="space-y-3">
                    <div>
                        <h2 class="font-medium">{{ t('design.elements') }}</h2>
                        <p class="text-sm text-muted-foreground">
                            {{ t('design.elements_help') }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <NativeSelect
                            v-model="elementType"
                            :aria-label="t('design.element')"
                            :options="elementOptions"
                            class="w-56"
                        />
                        <NativeSelect
                            v-model="breakpoint"
                            :aria-label="t('builder.preview_size')"
                            :options="
                                [
                                    'desktop',
                                    ...breakpoints.map((item) => item.key),
                                ].map((key) => ({
                                    value: key,
                                    label: breakpointLabel(key),
                                }))
                            "
                            class="w-40"
                        />
                    </div>
                    <StateOptions
                        v-model="state"
                        :label="t('builder.state')"
                        :style-map="elementStyle"
                        :breakpoint="breakpoint"
                    />
                    <StyleMapEditor
                        :key="elementType"
                        :style-map="elementStyle"
                        :breakpoint="breakpoint"
                        :state="state"
                        :design="form.data.design"
                        :without="['image']"
                        :profile="
                            styleProfile(elementsByType[elementType]?.styles)
                        "
                    />
                </section>
            </div>
            <div
                v-show="tab === 'motion'"
                id="design-panel-motion"
                role="tabpanel"
                aria-labelledby="design-tab-motion"
                class="space-y-4"
            >
                <div>
                    <h2 class="font-medium">{{ t('design.motion.title') }}</h2>
                    <p class="text-sm text-muted-foreground">
                        {{ t('design.motion.help') }}
                    </p>
                </div>
                <DesignMotion
                    :model-value="form.data.design.motion ?? {}"
                    @update:model-value="form.data.design.motion = $event"
                />
            </div>
            <div v-show="tab !== 'classes'">
                <Button type="submit" :disabled="form.isSaving.value">{{
                    t('design.save')
                }}</Button>
            </div>
        </form>

        <div
            v-show="tab === 'classes'"
            id="design-panel-classes"
            role="tabpanel"
            aria-labelledby="design-tab-classes"
        >
            <section class="space-y-3">
                <div>
                    <h2 class="font-medium">{{ t('design.classes') }}</h2>
                    <p class="text-sm text-muted-foreground">
                        {{ t('design.classes_help') }}
                    </p>
                </div>
                <p
                    v-if="classes.length === 0"
                    class="rounded-lg border border-dashed p-4 text-sm text-muted-foreground"
                >
                    {{ t('design.no_classes') }}
                </p>
                <ul v-else class="divide-y rounded-lg border">
                    <li
                        v-for="item in classes"
                        :key="item.id"
                        class="flex items-center gap-2 px-3 py-2"
                    >
                        <span class="font-mono text-sm text-muted-foreground"
                            >.c-</span
                        >
                        <Input
                            :model-value="renaming[item.id] ?? item.name"
                            :aria-label="t('design.rename')"
                            :class="[field, 'w-56 font-mono']"
                            spellcheck="false"
                            @update:model-value="
                                renaming[item.id] = String($event)
                            "
                            @keydown.enter.prevent="rename(item)"
                        />
                        <Button
                            v-if="
                                renaming[item.id] !== undefined &&
                                renaming[item.id] !== item.name
                            "
                            size="sm"
                            variant="outline"
                            @click="rename(item)"
                        >
                            {{ t('design.rename') }}
                        </Button>
                        <span class="ml-auto text-sm text-muted-foreground">{{
                            t('design.usage', { count: item.usage })
                        }}</span>
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            :aria-label="`${t('common.delete')}: .c-${item.name}`"
                            @click="remove(item)"
                        >
                            <X />
                        </Button>
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>
