<script setup lang="ts">
import { Copy, Pin, PinOff } from '@lucide/vue';
import { Head, Link, router, setLayoutProps } from '@inertiajs/vue3';
import { useEventListener, useIntervalFn } from '@vueuse/core';
import { computed, nextTick, onUnmounted, ref, watchEffect } from 'vue';
import { toast } from 'vue-sonner';
import { navIcon } from '@/lib/icons';
import {
    editorPanels,
    sidePanels,
    type EditorPanel,
} from '@/components/content/panels';
import StatusBadge from '@/components/content/StatusBadge.vue';
import TermChecklist from '@/components/content/TermChecklist.vue';
import FieldList from '@/components/fields/FieldList.vue';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { confirm } from '@/composables/useConfirm';
import MenuPanel from '@/components/content/MenuPanel.vue';
import SeoPanel from '@/components/content/SeoPanel.vue';
import TranslationsPanel from '@/components/content/TranslationsPanel.vue';
import { provideEditorContext } from '@/composables/useEditorContext';
import { useFormats } from '@/composables/useFormats';
import { useLeaveGuard } from '@/composables/useLeaveGuard';
import { copyOf, useNestedForm } from '@/composables/useNestedForm';
import { requestJson, xsrfToken } from '@/lib/http';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type {
    EntryOption,
    EntryStatus,
    EntryValues,
    FieldDefinition,
    TaxonomyOptions,
} from '@/types/content';
import type { MediaSummary } from '@/types/media';

const props = defineProps<{
    type: {
        key: string;
        singular: string;
        plural: string;
        hierarchical: boolean;
        public: boolean;
        supports: string[];
        fields: FieldDefinition[];
    };
    entry: {
        id: string;
        status: Exclude<EntryStatus, 'trash'>;
        published_at: string | null;
        expires_at: string | null;
        expiry_redirect: string | null;
        author_id: number | null;
        has_password: boolean;
        path: string | null;
        path_prefix: string;
        updated_at: string;
        values: EntryValues;
    };
    autosave: {
        saved_at: string;
        user: string | null;
        values: EntryValues;
    } | null;
    lockedBy: string | null;
    parents: { value: string; label: string }[];
    taxonomies: TaxonomyOptions[];
    authors: { id: number; name: string }[];
    linked: Record<string, EntryOption>;
    media: Record<string, MediaSummary>;
    referencedBy: EntryOption[];
    can: {
        publish: boolean;
        delete: boolean;
        canonical: boolean;
        create: boolean;
    };
    /** Opened with "New" and never saved: what needs a saved entry is not offered yet. */
    isNew: boolean;
    /** On this user's dashboard (M11.5). */
    pinned: boolean;
    site: { name: string; url: string };
    /** "Menübe" (M11.2); null without the right to change menus. */
    menus:
        | {
              id: string;
              name: string;
              contains: boolean;
              items: { id: string; label: string; depth: number }[];
          }[]
        | null;
    translations: {
        code: string;
        name: string;
        current: boolean;
        id: string | null;
        title: string | null;
        status: EntryStatus | null;
        can_create: boolean;
    }[];
    actions: {
        label: string;
        help: string;
        url: string;
        icon: string;
        /** Opens outside the admin, in a new tab (e.g. the preview). */
        external?: boolean;
    }[];
    /** Of modules, e.g. the price and stock of a product (EntryExtensions). */
    panels: { component: string; data: Record<string, unknown> }[];
}>();

const AUTOSAVE_SECONDS = 30;

const format = useFormats();
const context = provideEditorContext({
    linked: { ...props.linked },
    media: { ...props.media },
    taxonomies: copyOf(props.taxonomies),
});
const url = (action = ''): string =>
    urls.entry(props.type.key, props.entry.id, action);

type EntryFormData = EntryValues & {
    status: Exclude<EntryStatus, 'trash'>;
    published_at: string | null;
    expires_at: string | null;
    expiry_redirect: string;
    author_id: number | null;
    password: string;
    remove_password: boolean;
};

const initialForm = (): EntryFormData => ({
    ...props.entry.values,
    status: props.entry.status,
    published_at: props.entry.published_at,
    expires_at: props.entry.expires_at,
    expiry_redirect: props.entry.expiry_redirect ?? '',
    author_id: props.entry.author_id,
    password: '',
    remove_password: false,
});

const {
    data: form,
    isDirty: isFormDirty,
    isSaving,
    errors,
    reset,
    submit,
} = useNestedForm<EntryFormData>(initialForm());
const panels = ref<EditorPanel[]>([]);
const isSavingPanels = ref(false);
const mainPanels = computed(() =>
    props.panels.filter((panel) => !sidePanels.includes(panel.component)),
);
const asidePanels = computed(() =>
    props.panels.filter((panel) => sidePanels.includes(panel.component)),
);
const isDirty = computed(
    () => isFormDirty.value || panels.value.some((panel) => panel?.isDirty),
);
const isReleased = computed(() => props.entry.status !== 'draft');

// The title can change with every save.
watchEffect(() => {
    setLayoutProps({
        breadcrumbs: [
            { title: props.type.plural, href: urls.content(props.type.key) },
            {
                title:
                    props.entry.values.title ||
                    t('content.create', { name: props.type.singular }),
                href: url(),
            },
        ],
    });
});

// --- Saving --------------------------------------------------------------------

/** The panels of the modules first: what is wrong there stops the rest. */
async function savePanels(): Promise<boolean> {
    isSavingPanels.value = true;

    try {
        for (const panel of panels.value) {
            if (!(await panel.save())) {
                return false;
            }
        }

        return true;
    } finally {
        isSavingPanels.value = false;
    }
}

async function save(
    status: EntryFormData['status'] = form.status,
    next?: string,
): Promise<void> {
    if (isSaving.value || isSavingPanels.value || !(await savePanels())) {
        return;
    }

    submit('put', url(), {
        changes: { status },
        onSuccess: () => {
            // The server may have changed the slug or cleaned up the HTML.
            reset(initialForm());
            lastAutosave = '';

            if (next) {
                router.visit(next);
            }
        },
        onError: async (messages) => {
            if (messages.lock) {
                toast.error(messages.lock);
                void renewLock();

                return;
            }

            toast.error(t('common.fix_errors'));
            await nextTick();
            document
                .querySelector('[data-invalid], [aria-invalid=true]')
                ?.scrollIntoView({ block: 'center', behavior: 'smooth' });
        },
    });
}

useEventListener(window, 'keydown', (event: KeyboardEvent) => {
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 's') {
        event.preventDefault();

        if (!lockHolder.value) {
            void save();
        }
    }
});

useLeaveGuard(() => isDirty.value && !isSaving.value);

const isFuture = computed(
    () =>
        form.published_at !== null &&
        form.published_at !== '' &&
        new Date(form.published_at) > new Date(),
);

const statusOptions = computed(() => [
    { value: 'draft', label: t('content.status_draft') },
    ...(props.can.publish
        ? [
              {
                  value: isFuture.value ? 'scheduled' : 'published',
                  label: t(
                      isFuture.value
                          ? 'content.status_scheduled'
                          : 'content.status_published',
                  ),
              },
              { value: 'private', label: t('content.status_private') },
          ]
        : []),
]);
// "Scheduled" and "published" are the same choice, the date tells them apart.
const status = computed({
    get: () =>
        ['published', 'scheduled'].includes(form.status)
            ? isFuture.value
                ? 'scheduled'
                : 'published'
            : form.status,
    set: (value: string | number) => {
        form.status = value as typeof form.status;
    },
});

// --- Autosave and lock -----------------------------------------------------------

const lockHolder = ref(props.lockedBy);
const offered = ref(props.autosave);
const autosavedAt = ref<string | null>(null);
let lastAutosave = '';

async function renewLock(force = false): Promise<void> {
    const result = await requestJson<{ locked_by: string | null }>(
        'POST',
        url('lock'),
        { force },
    );

    if (result.ok) {
        lockHolder.value = result.data.locked_by;
    }
}

async function autosave(): Promise<void> {
    const data = JSON.stringify(form);

    if (!isFormDirty.value || isSaving.value || data === lastAutosave) {
        return renewLock();
    }

    const result = await requestJson<{ saved_at: string }>(
        'POST',
        url('autosave'),
        form,
    );

    if (result.ok) {
        lastAutosave = data;
        autosavedAt.value = result.data.saved_at;
    }

    // Unfinished input may be invalid for the autosave; the lock still counts.
    return renewLock();
}

useIntervalFn(() => {
    void (lockHolder.value ? renewLock() : autosave());
}, AUTOSAVE_SECONDS * 1000);

const unlock = (): void => {
    if (!lockHolder.value) {
        void fetch(url('unlock'), {
            method: 'POST',
            keepalive: true,
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': xsrfToken(),
            },
        });
    }
};
useEventListener(window, 'pagehide', unlock);
onUnmounted(unlock);

function duplicate(): void {
    // Unsaved changes stay here; the copy is made of what is stored.
    router.post(url('duplicate'));
}

async function takeOver(): Promise<void> {
    await renewLock(true);
    // The other one may have saved in the meantime.
    router.reload();
}

function loadAutosave(): void {
    if (offered.value) {
        Object.assign(form, copyOf(offered.value.values));
        offered.value = null;
    }
}

function discardAutosave(): void {
    router.delete(url('autosave'), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            offered.value = null;
        },
    });
}

// --- Trash -------------------------------------------------------------------------

async function trash(): Promise<void> {
    if (
        await confirm({
            title: t('content.trash_title'),
            text: t('content.trash_text', { count: 1 }),
            button: t('content.trash'),
        })
    ) {
        router.delete(url(), {
            onError: (messages) =>
                toast.error(Object.values(messages)[0] ?? ''),
        });
    }
}

const sidebarTaxonomies = computed(() =>
    context.taxonomies.filter((taxonomy) => taxonomy.in_sidebar),
);
</script>

<template>
    <Head :title="form.title || type.singular" />

    <form class="px-4 py-6" novalidate @submit.prevent="save()">
        <div
            class="sticky top-0 z-20 -mx-4 -mt-6 mb-6 flex flex-wrap items-center gap-3 border-b bg-background px-4 py-3"
        >
            <StatusBadge :status="entry.status" />
            <p class="text-sm text-muted-foreground" aria-live="polite">
                {{
                    autosavedAt && isDirty
                        ? t('editor.autosaved', {
                              time: format.dateTime(autosavedAt),
                          })
                        : isDirty
                          ? t('editor.unsaved')
                          : isNew
                            ? t('editor.new')
                            : t('editor.saved_at', {
                                  time: format.dateTime(entry.updated_at),
                              })
                }}
            </p>
            <div class="ml-auto flex gap-2">
                <!-- Added by modules, e.g. the builder (EntryExtensions). -->
                <Button
                    v-for="action in actions.filter(
                        (item) => !isNew || !item.external,
                    )"
                    :key="action.url"
                    variant="outline"
                    as-child
                    :title="action.help"
                >
                    <a
                        v-if="action.external"
                        :href="action.url"
                        target="_blank"
                        rel="noopener"
                    >
                        <component :is="navIcon(action.icon)" />
                        {{ action.label }}
                    </a>
                    <!-- The builder needs a saved entry. -->
                    <button
                        v-else-if="isNew"
                        type="button"
                        :disabled="isSaving || isSavingPanels"
                        @click="save(form.status, action.url)"
                    >
                        <component :is="navIcon(action.icon)" />
                        {{ action.label }}
                    </button>
                    <Link v-else :href="action.url">
                        <component :is="navIcon(action.icon)" />
                        {{ action.label }}
                    </Link>
                </Button>
                <Button
                    v-if="!isNew"
                    type="button"
                    variant="ghost"
                    size="icon"
                    :title="pinned ? t('editor.unpin') : t('editor.pin')"
                    :aria-label="pinned ? t('editor.unpin') : t('editor.pin')"
                    :aria-pressed="pinned"
                    @click="
                        router.post(
                            url('pin'),
                            {},
                            { preserveScroll: true, preserveState: true },
                        )
                    "
                >
                    <component :is="pinned ? PinOff : Pin" />
                </Button>
                <Button
                    v-if="can.create && !isNew"
                    type="button"
                    variant="ghost"
                    size="icon"
                    :title="t('editor.duplicate')"
                    :aria-label="t('editor.duplicate')"
                    @click="duplicate"
                >
                    <Copy />
                </Button>
                <Button
                    v-if="type.supports.includes('revisions') && !isNew"
                    variant="ghost"
                    as-child
                >
                    <Link :href="url('revisions')">
                        {{ t('editor.history') }}
                    </Link>
                </Button>
                <Button
                    type="submit"
                    :variant="
                        form.status === 'draft' && can.publish
                            ? 'outline'
                            : 'default'
                    "
                    :disabled="
                        isSaving || isSavingPanels || lockHolder !== null
                    "
                >
                    <Spinner v-if="isSaving || isSavingPanels" />
                    {{
                        t(
                            form.status === 'draft'
                                ? 'editor.save_draft'
                                : isReleased
                                  ? 'editor.save'
                                  : isFuture
                                    ? 'editor.schedule'
                                    : 'editor.publish',
                        )
                    }}
                </Button>
                <Button
                    v-if="form.status === 'draft' && can.publish"
                    type="button"
                    :disabled="
                        isSaving || isSavingPanels || lockHolder !== null
                    "
                    @click="save('published')"
                >
                    {{ t(isFuture ? 'editor.schedule' : 'editor.publish') }}
                </Button>
            </div>
        </div>

        <div
            v-if="lockHolder"
            role="alert"
            class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-lg border px-4 py-3 text-sm"
        >
            <div>
                <p class="font-medium">
                    {{ t('editor.locked_title', { name: lockHolder }) }}
                </p>
                <p class="text-muted-foreground">
                    {{ t('editor.locked_text') }}
                </p>
            </div>
            <Button type="button" variant="outline" @click="takeOver">
                {{ t('editor.take_over') }}
            </Button>
        </div>

        <div
            v-if="offered && !lockHolder"
            class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-lg border px-4 py-3 text-sm"
        >
            <div>
                <p class="font-medium">{{ t('editor.autosave_title') }}</p>
                <p class="text-muted-foreground">
                    {{
                        t('editor.autosave_text', {
                            name: offered.user ?? t('revisions.unknown_user'),
                            time: format.dateTime(offered.saved_at),
                        })
                    }}
                </p>
            </div>
            <div class="flex gap-2">
                <Button type="button" @click="loadAutosave">
                    {{ t('editor.autosave_load') }}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    @click="discardAutosave"
                >
                    {{ t('editor.autosave_discard') }}
                </Button>
            </div>
        </div>

        <div class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="min-w-0 space-y-6">
                <FormField
                    :label="t('content.title')"
                    :error="errors.title"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="form.title"
                        :autofocus="isNew"
                        maxlength="255"
                        class="h-11 text-lg font-medium md:text-lg"
                    />
                </FormField>
                <FormField
                    v-if="type.public"
                    :label="t('editor.slug')"
                    :help="t('editor.slug_help')"
                    :error="errors.slug"
                    v-slot="{ field }"
                >
                    <div
                        class="flex items-center rounded-md border border-input shadow-xs focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50"
                    >
                        <span
                            class="max-w-1/2 truncate pl-3 text-sm text-muted-foreground"
                        >
                            {{ entry.path_prefix }}
                        </span>
                        <input
                            v-bind="field"
                            v-model="form.slug"
                            maxlength="200"
                            spellcheck="false"
                            class="h-9 min-w-0 flex-1 bg-transparent pr-3 text-sm outline-none"
                        />
                    </div>
                </FormField>
                <component
                    :is="editorPanels[panel.component]"
                    v-for="panel in mainPanels"
                    :key="panel.component"
                    ref="panels"
                    :data="panel.data"
                />
                <FieldList
                    v-model="form.fields"
                    :fields="type.fields"
                    path="fields"
                    :errors="errors"
                />
                <SeoPanel
                    v-if="type.public"
                    v-model="form.seo"
                    :title="form.title"
                    :path="entry.path ?? `${entry.path_prefix}${form.slug}`"
                    :site="site"
                    :can-canonical="can.canonical"
                    :errors="errors"
                />
            </div>

            <aside class="space-y-6">
                <TranslationsPanel
                    v-if="translations.length > 1 && !isNew"
                    :type="type.key"
                    :entry-id="entry.id"
                    :translations="translations"
                />
                <section class="space-y-4 rounded-lg border p-4">
                    <h2 class="text-sm font-semibold">
                        {{ t('editor.release') }}
                    </h2>
                    <FormField
                        :label="t('editor.status')"
                        :error="errors.status"
                        v-slot="{ field }"
                    >
                        <NativeSelect
                            v-bind="field"
                            v-model="status"
                            :options="statusOptions"
                        />
                    </FormField>
                    <FormField
                        v-if="type.supports.includes('scheduling')"
                        :label="t('editor.published_at')"
                        :help="t('editor.published_at_help')"
                        :error="errors.published_at"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            :model-value="form.published_at ?? ''"
                            type="datetime-local"
                            @update:model-value="
                                (value) =>
                                    (form.published_at = String(value) || null)
                            "
                        />
                    </FormField>
                    <FormField
                        v-if="type.supports.includes('scheduling')"
                        :label="t('editor.expires_at')"
                        :help="t('editor.expires_at_help')"
                        :error="errors.expires_at"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            :model-value="form.expires_at ?? ''"
                            type="datetime-local"
                            @update:model-value="
                                (value) =>
                                    (form.expires_at = String(value) || null)
                            "
                        />
                    </FormField>
                    <FormField
                        v-if="
                            type.supports.includes('scheduling') &&
                            type.public &&
                            form.expires_at
                        "
                        :label="t('editor.expiry_redirect')"
                        :help="t('editor.expiry_redirect_help')"
                        :error="errors.expiry_redirect"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="form.expiry_redirect"
                            placeholder="/akciok"
                        />
                    </FormField>
                    <template v-if="type.supports.includes('password')">
                        <FormField
                            :label="t('editor.password')"
                            :help="
                                entry.has_password
                                    ? t('editor.password_set')
                                    : undefined
                            "
                            :error="errors.password"
                            v-slot="{ field }"
                        >
                            <PasswordInput
                                v-bind="field"
                                v-model="form.password"
                                autocomplete="new-password"
                                :disabled="form.remove_password"
                            />
                        </FormField>
                        <Label
                            v-if="entry.has_password"
                            class="flex items-center gap-2 font-normal"
                        >
                            <Checkbox v-model="form.remove_password" />
                            {{ t('editor.password_remove') }}
                        </Label>
                    </template>
                    <FormField
                        v-if="authors.length"
                        :label="t('editor.author')"
                        :error="errors.author_id"
                        v-slot="{ field }"
                    >
                        <NativeSelect
                            v-bind="field"
                            :model-value="form.author_id ?? ''"
                            :options="
                                authors.map(({ id, name }) => ({
                                    value: id,
                                    label: name,
                                }))
                            "
                            @update:model-value="
                                (id) => (form.author_id = Number(id))
                            "
                        />
                    </FormField>
                </section>

                <component
                    :is="editorPanels[panel.component]"
                    v-for="panel in asidePanels"
                    :key="panel.component"
                    ref="panels"
                    :data="panel.data"
                />

                <section v-if="type.hierarchical" class="rounded-lg border p-4">
                    <FormField
                        :label="t('editor.parent')"
                        :error="errors.parent_id"
                        v-slot="{ field }"
                    >
                        <NativeSelect
                            v-bind="field"
                            :model-value="form.parent_id ?? ''"
                            :options="[
                                { value: '', label: t('editor.no_parent') },
                                ...parents,
                            ]"
                            @update:model-value="
                                (id) => (form.parent_id = String(id) || null)
                            "
                        />
                    </FormField>
                </section>

                <section
                    v-for="taxonomy in sidebarTaxonomies"
                    :key="taxonomy.key"
                    class="space-y-3 rounded-lg border p-4"
                >
                    <h2 class="text-sm font-semibold">
                        {{ taxonomy.plural }}
                    </h2>
                    <TermChecklist
                        v-model="form.terms[taxonomy.key]"
                        :taxonomy="taxonomy"
                    />
                </section>

                <MenuPanel
                    v-if="menus && menus.length && !isNew"
                    :menus="menus"
                    :entry-id="entry.id"
                />

                <section
                    v-if="referencedBy.length"
                    class="space-y-2 rounded-lg border p-4 text-sm"
                >
                    <h2 class="font-semibold">
                        {{ t('editor.referenced_by') }}
                    </h2>
                    <ul class="space-y-1">
                        <li v-for="other in referencedBy" :key="other.id">
                            <Link
                                :href="other.url ?? ''"
                                class="underline-offset-4 hover:underline"
                            >
                                {{ other.title }}
                            </Link>
                            <span class="text-muted-foreground">
                                · {{ other.type }}
                            </span>
                        </li>
                    </ul>
                </section>

                <Button
                    v-if="can.delete && !isNew"
                    type="button"
                    variant="ghost"
                    class="text-destructive hover:text-destructive"
                    @click="trash"
                >
                    {{ t('editor.trash') }}
                </Button>
            </aside>
        </div>
    </form>
</template>
