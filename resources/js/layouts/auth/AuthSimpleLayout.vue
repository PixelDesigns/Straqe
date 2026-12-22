<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

defineProps<{
    title?: string;
    description?: string;
}>();

// The sign-in pages in the site's look (M11.5): the logo and colour set for the e-mails.
const brand = computed(() => usePage().props.brand);
const colors = computed(() =>
    brand.value?.color
        ? {
              '--primary': brand.value.color,
              '--primary-foreground': brand.value.text,
              '--ring': brand.value.color,
          }
        : {},
);
</script>

<template>
    <div
        class="flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 md:p-10"
        :style="colors"
    >
        <div class="w-full max-w-sm">
            <div class="flex flex-col gap-8">
                <div class="flex flex-col items-center gap-4">
                    <img
                        v-if="brand?.logo"
                        :src="brand.logo"
                        :alt="brand.name"
                        class="mb-1 max-h-14 max-w-56 object-contain"
                    />
                    <div
                        v-else
                        class="mb-1 flex h-9 w-9 items-center justify-center rounded-md"
                    >
                        <AppLogoIcon
                            class="size-9 fill-current text-[var(--foreground)] dark:text-white"
                        />
                    </div>
                    <div class="space-y-2 text-center">
                        <h1 class="text-xl font-medium">{{ title }}</h1>
                        <p class="text-center text-sm text-muted-foreground">
                            {{ description }}
                        </p>
                    </div>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>
