<script setup lang="ts">
import type { MockupShape } from '@/builder/mockups';

/** A small drawing of what a choice looks like (builder/mockups.ts). */
defineProps<{ shapes: MockupShape[] }>();
</script>

<template>
    <svg
        viewBox="0 0 48 36"
        class="aspect-[4/3] overflow-hidden rounded"
        fill="currentColor"
        aria-hidden="true"
    >
        <template v-for="(shape, index) in shapes" :key="index">
            <rect
                v-if="shape.kind === 'box'"
                :x="shape.x"
                :y="shape.y"
                :width="shape.w"
                :height="shape.h"
                :rx="shape.r"
                :fill-opacity="shape.o"
            />
            <circle
                v-else-if="shape.kind === 'dot'"
                :cx="shape.x"
                :cy="shape.y"
                :r="shape.r"
                :fill-opacity="shape.o"
            />
            <path
                v-else
                :d="shape.d"
                :fill="shape.d.endsWith('Z') ? 'currentColor' : 'none'"
                :fill-opacity="shape.o"
                :stroke="shape.d.endsWith('Z') ? 'none' : 'currentColor'"
                :stroke-opacity="shape.o"
                stroke-width="1.4"
                stroke-linecap="round"
                stroke-linejoin="round"
            />
        </template>
    </svg>
</template>
