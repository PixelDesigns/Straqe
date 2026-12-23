<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import SessionGuard from '@/components/SessionGuard.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import { SidebarInset } from '@/components/ui/sidebar';
import { Toaster } from '@/components/ui/sonner';
import { t } from '@/lib/i18n';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});
</script>

<template>
    <AppShell>
        <AppSidebar />
        <SidebarInset class="min-w-0 overflow-x-clip">
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <slot />
        </SidebarInset>
        <ConfirmDialog />
        <SessionGuard />
        <Toaster :container-aria-label="t('common.notifications')" />
    </AppShell>
</template>
