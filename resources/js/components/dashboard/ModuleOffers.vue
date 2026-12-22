<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { navIcon } from '@/lib/icons';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { ModuleOffer } from '@/types/ui';

/** The features that are off (App\Core\Modules\ModuleOffers): seen here, switched on with one click. */
defineProps<{ offers: ModuleOffer[] }>();

const busy = ref('');

function enable(offer: ModuleOffer): void {
    busy.value = offer.key;
    router.put(
        urls.module(offer.key),
        { enabled: true },
        { preserveScroll: true, onFinish: () => (busy.value = '') },
    );
}

function hide(offer: ModuleOffer): void {
    router.delete(urls.moduleOffer(offer.key), { preserveScroll: true });
}
</script>

<template>
    <section class="space-y-3" aria-labelledby="module-offers">
        <div class="flex flex-wrap items-baseline justify-between gap-x-4">
            <h2 id="module-offers" class="text-sm font-semibold">
                {{ t('dashboard.offers') }}
            </h2>
            <Link
                :href="urls.modules"
                class="text-sm text-muted-foreground underline-offset-4 hover:underline"
            >
                {{ t('dashboard.offers_all') }}
            </Link>
        </div>
        <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <li
                v-for="offer in offers"
                :key="offer.key"
                class="flex flex-col gap-3 rounded-xl border border-dashed bg-card p-5"
            >
                <div class="flex items-start gap-3">
                    <span class="rounded-lg bg-muted p-2" aria-hidden="true">
                        <component :is="navIcon(offer.icon)" class="size-4" />
                    </span>
                    <h3 class="min-w-0 flex-1 pt-1.5 text-sm font-semibold">
                        {{ offer.name }}
                    </h3>
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        class="-mt-1 -mr-2 text-muted-foreground"
                        :aria-label="`${t('dashboard.offers_hide')}: ${offer.name}`"
                        :title="t('dashboard.offers_hide')"
                        @click="hide(offer)"
                    >
                        <X aria-hidden="true" />
                    </Button>
                </div>
                <p class="flex-1 text-sm text-muted-foreground">
                    {{ offer.description }}
                    <template v-if="offer.requires.length">
                        {{
                            t('dashboard.offers_with', {
                                names: offer.requires.join(', '),
                            })
                        }}
                    </template>
                </p>
                <Button
                    variant="outline"
                    size="sm"
                    class="self-start"
                    :disabled="busy !== ''"
                    :aria-label="`${t('modules.enable')}: ${offer.name}`"
                    @click="enable(offer)"
                >
                    {{ t('modules.enable') }}
                </Button>
            </li>
        </ul>
    </section>
</template>
