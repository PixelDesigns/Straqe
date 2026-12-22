<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Languages, Plus } from '@lucide/vue';
import StatusBadge from '@/components/content/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { EntryStatus } from '@/types/content';

/** The language versions of the entry in the editor (MULTILINGUAL.md 3.). */
const props = defineProps<{
    type: string;
    entryId: string;
    translations: {
        code: string;
        name: string;
        current: boolean;
        id: string | null;
        title: string | null;
        status: EntryStatus | null;
        can_create: boolean;
    }[];
}>();

function make(code: string): void {
    router.post(urls.content(props.type, `${props.entryId}/translate`), {
        locale: code,
    });
}
</script>

<template>
    <section class="space-y-3 rounded-lg border p-4">
        <h2 class="flex items-center gap-2 text-sm font-semibold">
            <Languages class="size-4" />{{ t('translations.title') }}
        </h2>
        <ul class="space-y-2">
            <li
                v-for="item in translations"
                :key="item.code"
                class="flex items-center gap-2 text-sm"
            >
                <span
                    class="w-7 rounded border px-1 text-center font-mono text-[11px] uppercase"
                    :class="{
                        'border-primary bg-primary text-primary-foreground':
                            item.current,
                    }"
                    :title="item.name"
                    >{{ item.code }}</span
                >
                <template v-if="item.current">
                    <span class="text-muted-foreground">{{
                        t('translations.this', { language: item.name })
                    }}</span>
                </template>
                <template v-else-if="item.id">
                    <Link
                        :href="urls.entry(type, item.id)"
                        class="min-w-0 flex-1 truncate hover:underline"
                        >{{ item.title }}</Link
                    >
                    <StatusBadge v-if="item.status" :status="item.status" />
                </template>
                <template v-else>
                    <span class="flex-1 text-muted-foreground">{{
                        item.name
                    }}</span>
                    <Button
                        v-if="item.can_create"
                        size="sm"
                        variant="outline"
                        @click="make(item.code)"
                        ><Plus />{{ t('translations.make') }}</Button
                    >
                </template>
            </li>
        </ul>
        <p class="text-xs text-muted-foreground">
            {{ t('translations.make_help') }}
        </p>
    </section>
</template>
