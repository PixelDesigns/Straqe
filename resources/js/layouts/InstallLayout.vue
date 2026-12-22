<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { t } from '@/lib/i18n';

const steps = [
    'install/Start',
    'install/Database',
    'install/Site',
    'install/Account',
];

const page = usePage();
const current = computed(() => steps.indexOf(page.component) + 1);
</script>

<template>
    <div class="min-h-svh bg-background px-4 py-10 sm:py-16">
        <div class="mx-auto w-full max-w-xl">
            <div class="mb-10 flex items-center justify-between gap-4">
                <div class="flex items-center gap-2 font-semibold">
                    <AppLogoIcon class="size-6" />
                    {{ t('install.title') }}
                </div>
                <p class="text-sm text-muted-foreground">
                    {{ t('install.step', { current, last: steps.length }) }}
                </p>
            </div>
            <main>
                <slot />
            </main>
        </div>
    </div>
</template>
