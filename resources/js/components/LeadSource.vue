<script setup lang="ts">
import { computed } from 'vue';
import { t, type TranslationKey } from '@/lib/i18n';

/** Where a lead came from (D-123): a channel and what the campaign said. */
const props = defineProps<{
    lead: {
        channel: string;
        source: string | null;
        medium: string | null;
        campaign: string | null;
        landing_page: string | null;
        gclid: string | null;
    };
}>();

const details = computed(() =>
    [props.lead.source, props.lead.medium, props.lead.campaign]
        .filter((part) => part)
        .join(' / '),
);
</script>

<template>
    <p>
        <span class="font-medium">{{
            t(`leads.channels.${lead.channel}` as TranslationKey)
        }}</span>
        <span v-if="details" class="text-muted-foreground">
            · {{ details }}</span
        >
    </p>
    <p
        v-if="lead.landing_page"
        class="truncate font-mono text-xs text-muted-foreground"
    >
        {{ t('leads.landing') }}: {{ lead.landing_page }}
    </p>
</template>
