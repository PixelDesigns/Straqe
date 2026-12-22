<script setup lang="ts">
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { t, type TranslationKey } from '@/lib/i18n';

const props = defineProps<{ kind: 'statuses' | 'payments'; state: string }>();

const COLORS: Record<string, string> = {
    new: 'border-blue-300 bg-blue-50 text-blue-800 dark:border-blue-800 dark:bg-blue-950 dark:text-blue-200',
    paid: 'border-green-300 bg-green-50 text-green-800 dark:border-green-800 dark:bg-green-950 dark:text-green-200',
    completed:
        'border-green-300 bg-green-50 text-green-800 dark:border-green-800 dark:bg-green-950 dark:text-green-200',
    cancelled: 'text-muted-foreground',
};
const label = computed(() =>
    t(`shop.orders.${props.kind}.${props.state}` as TranslationKey),
);
</script>

<template>
    <Badge variant="outline" :class="COLORS[state]">{{ label }}</Badge>
</template>
