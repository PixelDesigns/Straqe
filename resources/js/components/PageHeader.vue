<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineProps<{ title: string; description?: string }>();
</script>

<template>
    <Head :title="title" />
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">{{ title }}</h1>
            <p
                v-if="description"
                class="mt-1 max-w-prose text-sm text-muted-foreground"
            >
                {{ description }}
            </p>
        </div>
        <slot />
    </header>
</template>
