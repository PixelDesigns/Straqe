<script setup lang="ts">
import PageHeader from '@/components/PageHeader.vue';
import SystemCheckList from '@/components/SystemCheckList.vue';
import { Button } from '@/components/ui/button';
import { copyToClipboard } from '@/composables/useCopy';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { SystemCheck } from '@/types/ui';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('system.health_title'), href: urls.health }],
    },
});

defineProps<{
    checks: SystemCheck[];
    cronIsLate: boolean;
    cronCommand: string;
    version: string;
}>();
</script>

<template>
    <div class="max-w-3xl space-y-8 px-4 py-6">
        <PageHeader
            :title="t('system.health_title')"
            :description="t('system.health_description', { version })"
        />

        <section
            v-if="cronIsLate"
            class="space-y-4 rounded-lg border bg-muted/40 p-4"
        >
            <div class="space-y-1">
                <h2 class="font-medium">{{ t('system.cron_title') }}</h2>
                <p class="text-sm text-muted-foreground">
                    {{ t('system.cron_text') }}
                </p>
            </div>
            <pre
                class="rounded-md border bg-background p-3 font-mono text-xs break-all whitespace-pre-wrap"
                >{{ cronCommand }}</pre>
            <Button
                variant="outline"
                size="sm"
                @click="copyToClipboard(cronCommand)"
            >
                {{ t('system.cron_copy') }}
            </Button>
        </section>

        <SystemCheckList :checks="checks" />
    </div>
</template>
