<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import type { Paginated } from '@/types/ui';

defineProps<{ page: Paginated<unknown> }>();
</script>

<template>
    <nav
        v-if="page.last_page > 1"
        class="flex items-center justify-between gap-4"
    >
        <p class="text-sm text-muted-foreground">
            {{
                t('common.page', {
                    current: page.current_page,
                    last: page.last_page,
                })
            }}
        </p>
        <div class="flex gap-2">
            <Button
                v-for="[url, label] in [
                    [page.prev_page_url, t('common.previous')],
                    [page.next_page_url, t('common.next')],
                ]"
                :key="label ?? ''"
                variant="outline"
                size="sm"
                :as-child="url !== null"
                :disabled="url === null"
            >
                <Link v-if="url" :href="url" preserve-scroll>{{ label }}</Link>
                <template v-else>{{ label }}</template>
            </Button>
        </div>
    </nav>
</template>
