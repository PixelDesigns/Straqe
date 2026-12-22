<script setup lang="ts">
import { CircleAlert, CircleCheck, CircleX } from '@lucide/vue';
import { t } from '@/lib/i18n';
import type { SystemCheck } from '@/types/ui';

defineProps<{ checks: SystemCheck[] }>();

const looks = {
    ok: {
        icon: CircleCheck,
        class: 'text-green-700 dark:text-green-500',
        label: t('system.status_ok'),
    },
    warning: {
        icon: CircleAlert,
        class: 'text-amber-700 dark:text-amber-500',
        label: t('system.status_warning'),
    },
    error: {
        icon: CircleX,
        class: 'text-red-700 dark:text-red-500',
        label: t('system.status_error'),
    },
};
</script>

<template>
    <ul class="divide-y rounded-lg border">
        <li
            v-for="check in checks"
            :key="check.key"
            class="flex gap-3 px-4 py-3 text-sm"
        >
            <component
                :is="looks[check.status].icon"
                class="mt-0.5 size-4 shrink-0"
                :class="looks[check.status].class"
                :aria-label="looks[check.status].label"
                role="img"
            />
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap justify-between gap-x-4">
                    <span class="font-medium">{{ check.label }}</span>
                    <span class="break-all text-muted-foreground">
                        {{ check.value }}
                    </span>
                </div>
                <p v-if="check.hint" class="mt-1 text-muted-foreground">
                    {{ check.hint }}
                </p>
            </div>
        </li>
    </ul>
</template>
