<script setup lang="ts">
import { ExternalLink, LayoutTemplate } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('shop.pages.title'), href: urls.shopPages }],
    },
});

defineProps<{
    pages: {
        id: string;
        name: string;
        url: string | null;
        edit: string | null;
    }[];
}>();
</script>

<template>
    <div class="max-w-3xl space-y-6 px-4 py-6">
        <PageHeader
            :title="t('shop.pages.title')"
            :description="t('shop.pages.description')"
        />
        <ul class="divide-y rounded-lg border">
            <li
                v-for="page in pages"
                :key="page.id"
                class="flex flex-wrap items-center gap-3 px-4 py-3"
            >
                <div class="min-w-0 flex-1">
                    <p class="font-medium">{{ page.name }}</p>
                    <p class="truncate text-sm text-muted-foreground">
                        {{ page.url ?? t('shop.pages.no_address') }}
                    </p>
                </div>
                <Button
                    v-if="page.url"
                    as="a"
                    :href="page.url"
                    target="_blank"
                    rel="noopener"
                    variant="ghost"
                    size="sm"
                >
                    <ExternalLink />{{ t('shop.pages.open') }}
                </Button>
                <Button v-if="page.edit" as="a" :href="page.edit" size="sm">
                    <LayoutTemplate />{{ t('shop.pages.edit') }}
                </Button>
            </li>
        </ul>
        <p
            v-if="pages.every((page) => !page.edit)"
            class="text-sm text-muted-foreground"
        >
            {{ t('shop.pages.no_builder') }}
        </p>
        <p class="text-sm text-muted-foreground">
            {{ t('shop.pages.styles') }}
        </p>
    </div>
</template>
