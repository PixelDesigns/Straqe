<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { useLocalStorage } from '@vueuse/core';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { t } from '@/lib/i18n';
import { navIcon } from '@/lib/icons';
import { urls } from '@/lib/urls';
import type { NavGroup, NavItem } from '@/types/navigation';

type Item = NavGroup['items'][number];

const page = usePage();
const sidebar = useSidebar();
const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
/** Submenus opened or closed by hand, by title. */
const toggled = useLocalStorage<Record<string, boolean>>('cms.nav.open', {});

// Every admin page is below the dashboard's URL, so that one must match fully.
const isActive = (href: string): boolean =>
    href === urls.dashboard ? isCurrentUrl(href) : isCurrentOrParentUrl(href);
const hasActiveChild = (item: Item): boolean =>
    (item.children ?? []).some((child: NavItem) => isActive(child.href));
const isOpen = (item: Item): boolean =>
    hasActiveChild(item) || (toggled.value[item.title] ?? false);

/** With the sidebar folded to icons there is no room for a submenu: its first page opens. */
function openSection(item: Item): void {
    if (sidebar.state.value === 'collapsed' && !sidebar.isMobile.value) {
        router.visit(item.href);

        return;
    }

    toggled.value = { ...toggled.value, [item.title]: !isOpen(item) };
}
</script>

<template>
    <nav :aria-label="t('nav.main')">
        <SidebarGroup
            v-for="group in page.props.navigation"
            :key="group.label"
            class="px-2 py-2"
        >
            <SidebarGroupLabel>{{ group.label }}</SidebarGroupLabel>
            <SidebarMenu>
                <SidebarMenuItem
                    v-for="item in group.items"
                    :key="item.title + item.href"
                >
                    <template v-if="item.children">
                        <SidebarMenuButton
                            :is-active="hasActiveChild(item) && !isOpen(item)"
                            :tooltip="item.title"
                            :aria-expanded="isOpen(item)"
                            @click="openSection(item)"
                        >
                            <component :is="navIcon(item.icon)" />
                            <span>{{ item.title }}</span>
                            <ChevronRight
                                class="ml-auto transition-transform"
                                :class="{ 'rotate-90': isOpen(item) }"
                            />
                        </SidebarMenuButton>
                        <SidebarMenuSub v-if="isOpen(item)">
                            <SidebarMenuSubItem
                                v-for="child in item.children"
                                :key="child.href"
                            >
                                <SidebarMenuSubButton
                                    as-child
                                    :is-active="isActive(child.href)"
                                >
                                    <Link
                                        :href="child.href"
                                        :aria-current="
                                            isActive(child.href)
                                                ? 'page'
                                                : undefined
                                        "
                                    >
                                        <span>{{ child.title }}</span>
                                    </Link>
                                </SidebarMenuSubButton>
                            </SidebarMenuSubItem>
                        </SidebarMenuSub>
                    </template>
                    <SidebarMenuButton
                        v-else
                        as-child
                        :is-active="isActive(item.href)"
                        :tooltip="item.title"
                    >
                        <Link
                            :href="item.href"
                            :aria-current="
                                isActive(item.href) ? 'page' : undefined
                            "
                        >
                            <component :is="navIcon(item.icon)" />
                            <span>{{ item.title }}</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarGroup>
    </nav>
</template>
