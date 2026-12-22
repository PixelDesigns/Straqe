<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import {
    FileText,
    LogOut,
    Search,
    ShieldCheck,
    SunMoon,
    UserRound,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { useDebounceFn, useEventListener } from '@vueuse/core';
import {
    ListboxContent,
    ListboxFilter,
    ListboxGroup,
    ListboxGroupLabel,
    ListboxItem,
    ListboxRoot,
} from 'reka-ui';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { navIcon } from '@/lib/icons';
import { matches } from '@/lib/search';
import { urls } from '@/lib/urls';
import type { EntryOption } from '@/types/content';

type Command = { title: string; icon: LucideIcon; run: () => void };

const page = usePage();
const isOpen = ref(false);
const query = ref('');

const groups = computed<{ label: string; items: Command[] }[]>(() => [
    ...page.props.navigation.map((group) => ({
        label: group.label,
        // A submenu is searchable by both names: "Blogbejegyzések › Kategóriák".
        items: group.items.flatMap((item) =>
            (item.children ?? [item]).map((child) => ({
                title: item.children
                    ? `${item.title} › ${child.title}`
                    : item.title,
                icon: navIcon(item.icon),
                run: () => router.visit(child.href),
            })),
        ),
    })),
    {
        label: t('nav.account'),
        items: [
            {
                title: t('settings.profile'),
                icon: UserRound,
                run: () => router.visit(urls.profile),
            },
            {
                title: t('settings.security'),
                icon: ShieldCheck,
                run: () => router.visit(urls.security),
            },
            {
                title: t('settings.appearance'),
                icon: SunMoon,
                run: () => router.visit(urls.appearance),
            },
            {
                title: t('nav.log_out'),
                icon: LogOut,
                run: () => router.post(urls.logout),
            },
        ],
    },
]);

const entries = ref<EntryOption[]>([]);

const searchEntries = useDebounceFn(async (text: string) => {
    const result = await requestJson<{ entries: EntryOption[] }>(
        'GET',
        `${urls.contentLookup}?${new URLSearchParams({ q: text }).toString()}`,
    );

    // Not when the query has changed in the meantime.
    if (result.ok && text === query.value.trim()) {
        entries.value = result.data.entries.slice(0, 8);
    }
}, 200);

watch(query, (value) => {
    entries.value = [];

    if (value.trim().length >= 2) {
        void searchEntries(value.trim());
    }
});

const entryGroup = computed(() => ({
    label: t('nav.results'),
    items: entries.value.map((entry) => ({
        title: `${entry.title} (${entry.type})`,
        icon: FileText,
        run: () => router.visit(entry.url ?? urls.dashboard),
    })),
}));

const results = computed(() => [
    ...menuResults.value,
    ...(entries.value.length ? [entryGroup.value] : []),
]);

const menuResults = computed(() =>
    groups.value
        .map((group) => ({
            ...group,
            items: group.items.filter((item) =>
                matches(`${group.label} ${item.title}`, query.value),
            ),
        }))
        .filter((group) => group.items.length > 0),
);

const isMac = /Mac|iPhone|iPad/.test(navigator.userAgent);

useEventListener(window, 'keydown', (event: KeyboardEvent) => {
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        isOpen.value = !isOpen.value;
    }
});

watch(isOpen, () => {
    query.value = '';
});

function choose(command: Command): void {
    isOpen.value = false;
    command.run();
}
</script>

<template>
    <Button
        variant="outline"
        size="sm"
        class="text-muted-foreground"
        :aria-label="t('nav.search')"
        @click="isOpen = true"
    >
        <Search />
        <span class="hidden sm:inline">{{ t('nav.search') }}</span>
        <kbd class="hidden font-sans text-xs sm:inline">
            {{ isMac ? '⌘K' : 'Ctrl K' }}
        </kbd>
    </Button>

    <Dialog v-model:open="isOpen">
        <DialogContent class="gap-0 overflow-hidden p-0 sm:max-w-lg">
            <DialogTitle class="sr-only">{{ t('nav.search') }}</DialogTitle>
            <DialogDescription class="sr-only">
                {{ t('nav.search_placeholder') }}
            </DialogDescription>
            <ListboxRoot highlight-on-hover>
                <div class="flex items-center gap-2 border-b px-4">
                    <Search class="size-4 shrink-0 text-muted-foreground" />
                    <ListboxFilter
                        v-model="query"
                        auto-focus
                        :placeholder="t('nav.search_placeholder')"
                        class="h-12 w-full bg-transparent pr-8 text-sm outline-none placeholder:text-muted-foreground"
                    />
                </div>
                <ListboxContent class="max-h-80 overflow-y-auto p-2">
                    <p
                        v-if="results.length === 0"
                        class="py-6 text-center text-sm text-muted-foreground"
                    >
                        {{ t('common.no_results') }}
                    </p>
                    <ListboxGroup v-for="group in results" :key="group.label">
                        <ListboxGroupLabel
                            class="px-2 py-1.5 text-xs text-muted-foreground"
                        >
                            {{ group.label }}
                        </ListboxGroupLabel>
                        <ListboxItem
                            v-for="item in group.items"
                            :key="item.title"
                            :value="`${group.label}/${item.title}`"
                            class="flex cursor-pointer items-center gap-3 rounded-md px-2 py-2 text-sm outline-none data-highlighted:bg-accent data-highlighted:text-accent-foreground"
                            @select="choose(item)"
                        >
                            <component
                                :is="item.icon"
                                class="size-4 text-muted-foreground"
                            />
                            {{ item.title }}
                        </ListboxItem>
                    </ListboxGroup>
                </ListboxContent>
            </ListboxRoot>
        </DialogContent>
    </Dialog>
</template>
