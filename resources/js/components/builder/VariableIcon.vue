<script setup lang="ts">
/** A design variable: a hexagon with a core, solid where the field holds one now. */
defineProps<{ bound?: boolean }>();
</script>

<template>
    <svg
        viewBox="0 0 16 16"
        fill="none"
        stroke="currentColor"
        stroke-width="1.3"
        stroke-linejoin="round"
        aria-hidden="true"
    >
        <path
            v-if="bound"
            fill="currentColor"
            fill-rule="evenodd"
            d="M8 1.7l5.45 3.15v6.3L8 14.3l-5.45-3.15v-6.3zM8 5.1L5.5 6.55v2.9L8 10.9l2.5-1.45v-2.9z"
        />
        <template v-else>
            <path d="M8 1.7l5.45 3.15v6.3L8 14.3l-5.45-3.15v-6.3z" />
            <path
                fill="currentColor"
                stroke="none"
                d="M8 5.1l2.5 1.45v2.9L8 10.9 5.5 9.45v-2.9z"
            />
        </template>
    </svg>
</template>
