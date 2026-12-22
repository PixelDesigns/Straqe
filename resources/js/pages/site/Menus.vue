<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { FileText, Link2, List, Plus, Tag, Type } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import EntryPicker from '@/components/content/EntryPicker.vue';
import MenuNodeRow from '@/components/menus/MenuNodeRow.vue';
import type { DropPosition, MenuNode } from '@/components/menus/types';
import NativeSelect from '@/components/NativeSelect.vue';
import TranslationLinks from '@/components/content/TranslationLinks.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { confirm } from '@/composables/useConfirm';
import { useLeaveGuard } from '@/composables/useLeaveGuard';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { EntryOption } from '@/types/content';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('menus.title'), href: urls.menus }],
    },
});

type ServerNode = Omit<MenuNode, 'uid' | 'children'> & {
    id: string;
    children: ServerNode[];
};

const props = defineProps<{
    menus: { id: string; name: string; locale: string }[];
    menu: {
        id: string;
        name: string;
        locale: string;
        items: ServerNode[];
        translations: Record<string, string>;
    } | null;
    /** Empty on a one-language site. */
    languages: { code: string; name: string }[];
    types: { key: string; label: string; archive: boolean }[];
    terms: { id: string; name: string; taxonomy: string }[];
}>();

const MAX_DEPTH = 3;
let counter = 0;
const uid = (): string => `n${++counter}`;
const toNodes = (items: ServerNode[]): MenuNode[] =>
    items.map(({ id: _id, children, ...rest }) => ({
        ...rest,
        uid: uid(),
        children: toNodes(children),
    }));

/** What is compared to tell unsaved changes: the uids do not count. */
const plain = (nodes: MenuNode[]): unknown[] =>
    nodes.map(
        ({
            uid: _uid,
            target: _target,
            missing: _missing,
            children,
            ...rest
        }) => ({ ...rest, children: plain(children) }),
    );

const name = ref(props.menu?.name ?? '');
const items = ref<MenuNode[]>(toNodes(props.menu?.items ?? []));
const snapshot = (): string => JSON.stringify([name.value, plain(items.value)]);
const saved = ref(snapshot());
const dirty = computed(() => snapshot() !== saved.value);
const saving = ref(false);
const errors = ref<string[]>([]);
const newName = ref('');
const picking = ref(false);
const archive = ref<string | number>('');
const term = ref<string | number>('');
const link = ref({ url: '', label: '' });
const label = ref('');
const creating = ref(false);
type Kind = MenuNode['kind'];
const kind = ref<Kind>('entry');
const kinds = computed(() =>
    (
        [
            { key: 'entry', icon: FileText },
            { key: 'archive', icon: List },
            { key: 'term', icon: Tag },
            { key: 'url', icon: Link2 },
            { key: 'label', icon: Type },
        ] as const
    ).filter(
        (item) =>
            (item.key !== 'archive' || archiveTypes.value.length > 0) &&
            (item.key !== 'term' || props.terms.length > 0),
    ),
);

function open(id: string | number | undefined): void {
    router.get(urls.menus, { menu: String(id) });
}

useLeaveGuard(() => dirty.value);

watch(
    () => props.menu,
    (menu) => {
        name.value = menu?.name ?? '';
        items.value = toNodes(menu?.items ?? []);
        saved.value = snapshot();
        errors.value = [];
    },
);

const archiveTypes = computed(() => props.types.filter((type) => type.archive));
const typeLabel = (key: string | null): string =>
    props.types.find((type) => type.key === key)?.label ?? '';

function blank(kind: MenuNode['kind']): MenuNode {
    return {
        uid: uid(),
        kind,
        entry_id: null,
        term_id: null,
        type_key: null,
        url: null,
        label: null,
        new_tab: false,
        css_class: null,
        target: null,
        missing: false,
        children: [],
    };
}

function addEntry(entry: EntryOption): void {
    items.value.push({
        ...blank('entry'),
        entry_id: entry.id,
        target: entry.title,
    });
}

function addArchive(): void {
    if (archive.value) {
        items.value.push({
            ...blank('archive'),
            type_key: String(archive.value),
        });
        archive.value = '';
    }
}

function addTerm(): void {
    const found = props.terms.find((item) => item.id === term.value);

    if (found) {
        items.value.push({
            ...blank('term'),
            term_id: found.id,
            target: found.name,
        });
        term.value = '';
    }
}

function addLink(): void {
    if (link.value.url.trim() && link.value.label.trim()) {
        items.value.push({
            ...blank('url'),
            url: link.value.url.trim(),
            label: link.value.label.trim(),
        });
        link.value = { url: '', label: '' };
    }
}

function addLabel(): void {
    if (label.value.trim()) {
        items.value.push({ ...blank('label'), label: label.value.trim() });
        label.value = '';
    }
}

/** The list holding the node, and where. */
function locate(
    list: MenuNode[],
    id: string,
): { list: MenuNode[]; index: number } | null {
    for (const [index, node] of list.entries()) {
        if (node.uid === id) {
            return { list, index };
        }

        const inside = locate(node.children, id);

        if (inside) {
            return inside;
        }
    }

    return null;
}

const depthOf = (node: MenuNode): number =>
    1 + Math.max(0, ...node.children.map(depthOf));

function levelOf(list: MenuNode[], id: string, level = 1): number {
    for (const node of list) {
        if (node.uid === id) {
            return level;
        }

        const inside = levelOf(node.children, id, level + 1);

        if (inside) {
            return inside;
        }
    }

    return 0;
}

const contains = (node: MenuNode, id: string): boolean =>
    node.children.some((child) => child.uid === id || contains(child, id));

function remove(id: string): void {
    const found = locate(items.value, id);
    found?.list.splice(found.index, 1);
}

/** Moves an item, never into itself and never below the third level. */
function move(id: string, targetId: string, position: DropPosition): void {
    const source = locate(items.value, id);

    if (!source) {
        return;
    }

    const node = source.list[source.index];
    const level =
        levelOf(items.value, targetId) + (position === 'inside' ? 1 : 0);

    if (contains(node, targetId) || level + depthOf(node) - 1 > MAX_DEPTH) {
        return;
    }

    source.list.splice(source.index, 1);
    const target = locate(items.value, targetId);

    if (!target) {
        source.list.splice(source.index, 0, node);

        return;
    }

    if (position === 'inside') {
        target.list[target.index].children.push(node);
    } else {
        target.list.splice(
            target.index + (position === 'after' ? 1 : 0),
            0,
            node,
        );
    }
}

/** The same moves from the keyboard: up, down, under the one above, out of the parent. */
function shift(id: string, direction: 'up' | 'down' | 'in' | 'out'): void {
    const found = locate(items.value, id);

    if (!found) {
        return;
    }

    const { list, index } = found;

    if (direction === 'up' && index > 0) {
        list.splice(index - 1, 0, ...list.splice(index, 1));
    } else if (direction === 'down' && index < list.length - 1) {
        list.splice(index + 1, 0, ...list.splice(index, 1));
    } else if (direction === 'in' && index > 0) {
        move(id, list[index - 1].uid, 'inside');
    } else if (direction === 'out') {
        const parent = findParent(items.value, id);

        if (parent) {
            move(id, parent.uid, 'after');
        }
    }
}

function findParent(list: MenuNode[], id: string): MenuNode | null {
    for (const node of list) {
        if (node.children.some((child) => child.uid === id)) {
            return node;
        }

        const inside = findParent(node.children, id);

        if (inside) {
            return inside;
        }
    }

    return null;
}

function save(): void {
    if (!props.menu) {
        return;
    }

    saving.value = true;
    router.put(
        urls.menu(props.menu.id),
        { name: name.value, items: plain(items.value) } as never,
        {
            preserveScroll: true,
            onSuccess: () => {
                saved.value = snapshot();
                errors.value = [];
            },
            onError: (found) => (errors.value = Object.values(found)),
            onFinish: () => (saving.value = false),
        },
    );
}

function create(): void {
    if (newName.value.trim()) {
        router.post(urls.menus, { name: newName.value.trim() });
        newName.value = '';
        creating.value = false;
    }
}

async function destroy(): Promise<void> {
    if (
        props.menu &&
        (await confirm({
            title: t('menus.delete_title'),
            text: t('menus.delete_text', { name: props.menu.name }),
            button: t('common.delete'),
            destructive: true,
        }))
    ) {
        router.delete(urls.menu(props.menu.id));
    }
}
</script>

<template>
    <div class="max-w-6xl space-y-6 px-4 py-6">
        <PageHeader
            :title="t('menus.title')"
            :description="t('menus.description')"
        >
            <div class="flex items-center gap-2">
                <NativeSelect
                    v-if="menus.length > 1 && menu"
                    :model-value="menu.id"
                    class="w-56"
                    :aria-label="t('menus.pick')"
                    :options="
                        menus.map((item) => ({
                            value: item.id,
                            label:
                                languages.length > 1
                                    ? `${item.name} (${item.locale.toUpperCase()})`
                                    : item.name,
                        }))
                    "
                    @update:model-value="open"
                />
                <Button variant="outline" @click="creating = true">
                    <Plus />{{ t('menus.new') }}
                </Button>
            </div>
        </PageHeader>

        <div
            v-if="!menu"
            class="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            {{ t('menus.none') }}
        </div>

        <div
            v-else
            class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]"
        >
            <section class="space-y-4 rounded-xl border bg-card p-4 sm:p-5">
                <div class="flex flex-wrap items-center gap-2">
                    <Input
                        v-model="name"
                        maxlength="100"
                        class="h-10 min-w-48 flex-1 text-base font-medium"
                        :aria-label="t('menus.name')"
                    />
                    <TranslationLinks
                        v-if="languages.length > 1"
                        :languages="languages"
                        :current="menu.locale"
                        :translations="menu.translations"
                        :edit-url="(id) => `${urls.menus}?menu=${id}`"
                        :translate-url="`${urls.menu(menu.id)}/translate`"
                    />
                    <Button variant="ghost" @click="destroy">
                        {{ t('common.delete') }}
                    </Button>
                    <Button :disabled="saving || !dirty" @click="save">
                        {{ t('common.save') }}
                    </Button>
                </div>
                <ul
                    v-if="errors.length"
                    class="rounded-md border border-destructive/40 p-3 text-sm text-destructive"
                >
                    <li v-for="error in errors" :key="error">{{ error }}</li>
                </ul>
                <ul v-if="items.length" class="space-y-2" :aria-label="name">
                    <MenuNodeRow
                        v-for="node in items"
                        :key="node.uid"
                        :node="node"
                        :depth="1"
                        :max-depth="MAX_DEPTH"
                        :type-label="typeLabel"
                        @remove="remove"
                        @drop="move"
                        @shift="shift"
                    />
                </ul>
                <p
                    v-else
                    class="rounded-md border border-dashed p-8 text-center text-sm text-muted-foreground"
                >
                    {{ t('menus.empty') }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ t('menus.help') }}
                </p>
            </section>

            <aside
                class="space-y-4 rounded-xl border bg-card p-4 sm:p-5 lg:sticky lg:top-4"
            >
                <h2 class="text-sm font-semibold">{{ t('menus.add') }}</h2>
                <div
                    class="grid gap-1 rounded-lg bg-muted p-1"
                    :style="{
                        gridTemplateColumns: `repeat(${kinds.length}, minmax(0, 1fr))`,
                    }"
                    role="tablist"
                    :aria-label="t('menus.add')"
                >
                    <button
                        v-for="item in kinds"
                        :key="item.key"
                        type="button"
                        role="tab"
                        :aria-selected="kind === item.key"
                        :title="t(`menus.kinds.${item.key}`)"
                        class="flex h-8 items-center justify-center rounded-md text-muted-foreground transition-colors hover:text-foreground"
                        :class="{
                            'bg-background text-foreground shadow-sm':
                                kind === item.key,
                        }"
                        @click="kind = item.key"
                    >
                        <component :is="item.icon" class="size-4" />
                        <span class="sr-only">{{
                            t(`menus.kinds.${item.key}`)
                        }}</span>
                    </button>
                </div>
                <p class="text-sm font-medium">
                    {{ t(`menus.kinds.${kind}`) }}
                </p>

                <div v-if="kind === 'entry'" class="space-y-3">
                    <p class="text-xs text-muted-foreground">
                        {{ t('menus.entry_help') }}
                    </p>
                    <Button class="w-full" @click="picking = true">
                        {{ t('menus.pick_entry') }}
                    </Button>
                </div>
                <form
                    v-else-if="kind === 'archive'"
                    class="space-y-3"
                    @submit.prevent="addArchive"
                >
                    <NativeSelect
                        v-model="archive"
                        :aria-label="t('menus.kinds.archive')"
                        :options="[
                            { value: '', label: t('menus.choose') },
                            ...archiveTypes.map((type) => ({
                                value: type.key,
                                label: type.label,
                            })),
                        ]"
                    />
                    <Button type="submit" class="w-full" :disabled="!archive">
                        {{ t('menus.add_item') }}
                    </Button>
                </form>
                <form
                    v-else-if="kind === 'term'"
                    class="space-y-3"
                    @submit.prevent="addTerm"
                >
                    <NativeSelect
                        v-model="term"
                        :aria-label="t('menus.kinds.term')"
                        :options="[
                            { value: '', label: t('menus.choose') },
                            ...terms.map((item) => ({
                                value: item.id,
                                label: `${item.name} (${item.taxonomy})`,
                            })),
                        ]"
                    />
                    <Button type="submit" class="w-full" :disabled="!term">
                        {{ t('menus.add_item') }}
                    </Button>
                </form>
                <form
                    v-else-if="kind === 'url'"
                    class="space-y-3"
                    @submit.prevent="addLink"
                >
                    <label class="grid gap-1 text-sm">
                        {{ t('menus.label') }}
                        <Input v-model="link.label" maxlength="200" />
                    </label>
                    <label class="grid gap-1 text-sm">
                        {{ t('menus.url') }}
                        <Input
                            v-model="link.url"
                            maxlength="1000"
                            :placeholder="t('menus.url_placeholder')"
                        />
                    </label>
                    <Button
                        type="submit"
                        class="w-full"
                        :disabled="!link.url.trim() || !link.label.trim()"
                    >
                        {{ t('menus.add_item') }}
                    </Button>
                </form>
                <form v-else class="space-y-3" @submit.prevent="addLabel">
                    <p class="text-xs text-muted-foreground">
                        {{ t('menus.label_help') }}
                    </p>
                    <Input
                        v-model="label"
                        maxlength="200"
                        :aria-label="t('menus.label')"
                        :placeholder="t('menus.label')"
                    />
                    <Button
                        type="submit"
                        class="w-full"
                        :disabled="!label.trim()"
                    >
                        {{ t('menus.add_item') }}
                    </Button>
                </form>
            </aside>
        </div>

        <Dialog v-model:open="creating">
            <DialogContent class="sm:max-w-md">
                <form class="grid gap-4" @submit.prevent="create">
                    <DialogHeader>
                        <DialogTitle>{{ t('menus.new') }}</DialogTitle>
                        <DialogDescription>{{
                            t('menus.new_help')
                        }}</DialogDescription>
                    </DialogHeader>
                    <Input
                        v-model="newName"
                        maxlength="100"
                        :placeholder="t('menus.new_placeholder')"
                        :aria-label="t('menus.name')"
                    />
                    <DialogFooter>
                        <Button type="submit" :disabled="!newName.trim()">
                            {{ t('menus.create') }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
        <EntryPicker
            v-model:open="picking"
            :types="types.map((type) => type.key)"
            @pick="addEntry"
        />
    </div>
</template>
