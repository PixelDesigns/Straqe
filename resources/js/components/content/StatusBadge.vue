<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { t } from '@/lib/i18n';
import type { EntryStatus } from '@/types/content';

defineProps<{ status: EntryStatus }>();
</script>

<template>
    <Badge :variant="status === 'published' ? 'secondary' : 'outline'">
        {{ t(`content.status_${status}`) }}
    </Badge>
</template>
