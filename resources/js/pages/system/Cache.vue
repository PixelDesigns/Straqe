<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { confirm } from '@/composables/useConfirm';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('cache.title'), href: urls.cache }],
    },
});

defineProps<{ pages: number }>();

async function clear(): Promise<void> {
    if (
        await confirm({
            title: t('cache.clear_title'),
            text: t('cache.clear_text'),
            button: t('cache.clear'),
        })
    ) {
        router.delete(urls.cache, { preserveScroll: true });
    }
}
</script>

<template>
    <div class="max-w-2xl space-y-6 px-4 py-6">
        <PageHeader
            :title="t('cache.title')"
            :description="t('cache.description')"
        />
        <div class="flex items-center gap-4 rounded-lg border p-4">
            <div>
                <div class="text-sm text-muted-foreground">
                    {{ t('cache.pages') }}
                </div>
                <div class="text-2xl font-semibold tabular-nums">
                    {{ pages }}
                </div>
            </div>
            <Button variant="outline" class="ml-auto" @click="clear">
                {{ t('cache.clear') }}
            </Button>
        </div>
    </div>
</template>
