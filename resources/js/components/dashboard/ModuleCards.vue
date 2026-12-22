<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { navIcon } from '@/lib/icons';
import type { DashboardCard } from '@/types/ui';

/** What the modules put on the dashboard (App\Core\Dashboard\DashboardCards). */
defineProps<{ cards: DashboardCard[] }>();
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <section
            v-for="card in cards"
            :key="card.title"
            class="space-y-3 rounded-xl border bg-card p-5"
        >
            <h2 class="text-sm font-semibold">
                <Link
                    :href="card.url"
                    class="flex items-center gap-2 underline-offset-4 hover:underline"
                >
                    <component
                        :is="navIcon(card.icon)"
                        class="size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                    {{ card.title }}
                </Link>
            </h2>
            <p>
                <span class="text-2xl font-semibold tabular-nums">{{
                    card.value
                }}</span>
                <span class="ml-2 text-sm text-muted-foreground">{{
                    card.note
                }}</span>
            </p>
            <ul v-if="card.lines.length" class="divide-y text-sm">
                <li
                    v-for="(line, index) in card.lines"
                    :key="index"
                    class="flex justify-between gap-3 py-1.5"
                >
                    <Link
                        v-if="line.url"
                        :href="line.url"
                        class="min-w-0 truncate underline-offset-4 hover:underline"
                        >{{ line.label }}</Link
                    >
                    <span v-else class="min-w-0 break-words">{{
                        line.label
                    }}</span>
                    <span class="shrink-0 text-muted-foreground tabular-nums">{{
                        line.value
                    }}</span>
                </li>
            </ul>
        </section>
    </div>
</template>
