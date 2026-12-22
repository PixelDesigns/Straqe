<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { DashboardCard, ModuleOffer } from '@/types/ui';
import AnalyticsCard from '@/components/dashboard/AnalyticsCard.vue';
import ModuleCards from '@/components/dashboard/ModuleCards.vue';
import ModuleOffers from '@/components/dashboard/ModuleOffers.vue';
import PinnedCard from '@/components/dashboard/PinnedCard.vue';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('dashboard.title'), href: urls.dashboard }],
    },
});

defineProps<{
    problemCount: number;
    offers: ModuleOffer[];
    cards: DashboardCard[];
    analytics: { canView: boolean; canSetUp: boolean };
}>();

const page = usePage();
</script>

<template>
    <Head :title="t('dashboard.title')" />

    <div class="px-4 py-6">
        <h1 class="text-xl font-semibold tracking-tight">
            {{ t('dashboard.welcome', { name: page.props.auth.user.name }) }}
        </h1>
        <p class="mt-1 max-w-prose text-sm text-muted-foreground">
            {{ t('dashboard.text') }}
        </p>
        <ModuleOffers
            v-if="offers.length"
            :offers="offers"
            class="mt-6 max-w-5xl"
        />
        <p
            v-if="problemCount > 0"
            class="mt-6 flex max-w-prose flex-wrap items-center justify-between gap-3 rounded-lg border px-4 py-3 text-sm"
        >
            {{ t('dashboard.problems', { count: problemCount }) }}
            <Link
                :href="urls.health"
                class="font-medium underline underline-offset-4"
            >
                {{ t('dashboard.problems_link') }}
            </Link>
        </p>
        <ModuleCards
            v-if="cards.length"
            :cards="cards"
            class="mt-6 max-w-5xl"
        />
        <PinnedCard class="mt-6 max-w-5xl" />
        <AnalyticsCard
            v-if="analytics.canView"
            class="mt-6 max-w-5xl"
            :can-set-up="analytics.canSetUp"
        />
    </div>
</template>
