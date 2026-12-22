<script setup lang="ts">
import { computed, ref } from 'vue';
import { iconNames, iconSvg } from '@/builder/iconSet';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';

/** The icon of the Icon element: a search over the Lucide set, a grid of the hits. */
const model = defineModel<string>({ required: true });
const search = ref('');
const LIMIT = 96;

const hits = computed(() => {
    const words = search.value
        .trim()
        .toLowerCase()
        .split(/\s+/)
        .filter(Boolean);
    const found = words.length
        ? iconNames.filter((name) => words.every((word) => name.includes(word)))
        : iconNames;

    return { shown: found.slice(0, LIMIT), more: found.length > LIMIT };
});
</script>

<template>
    <div class="space-y-2">
        <div class="flex items-center gap-2">
            <span
                class="flex size-9 shrink-0 items-center justify-center rounded-md border bg-muted [&_svg]:size-5"
                v-html="iconSvg(model)"
            />
            <Input
                v-model="search"
                type="search"
                :placeholder="t('builder.icon_search')"
                :aria-label="t('builder.icon_search')"
            />
        </div>
        <div
            class="grid max-h-56 grid-cols-6 gap-1 overflow-y-auto rounded-md border p-1"
            role="listbox"
            :aria-label="t('builder.settings.icon')"
        >
            <button
                v-for="name in hits.shown"
                :key="name"
                type="button"
                role="option"
                class="flex aspect-square items-center justify-center rounded hover:bg-muted aria-selected:bg-primary aria-selected:text-primary-foreground [&_svg]:size-5"
                :aria-selected="model === name"
                :title="name"
                :aria-label="name"
                @click="model = name"
                v-html="iconSvg(name)"
            />
        </div>
        <p v-if="hits.more" class="text-xs text-muted-foreground">
            {{ t('builder.icon_more') }}
        </p>
    </div>
</template>
