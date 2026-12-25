<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import { ref } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { confirm } from '@/composables/useConfirm';
import { navIcon } from '@/lib/icons';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { ModuleOffer } from '@/types/ui';

/**
 * The features that are off (App\Core\Modules\ModuleOffers): seen here, switched
 * on with one click. Some keep their box when they are on, to be switched off.
 */
defineProps<{ offers: ModuleOffer[] }>();

const busy = ref('');

async function toggle(offer: ModuleOffer): Promise<void> {
    if (
        offer.enabled &&
        !(await confirm({
            title: t('modules.disable_title', { name: offer.name }),
            text: t('modules.disable_text'),
            button: t('modules.disable'),
            destructive: true,
        }))
    ) {
        return;
    }

    busy.value = offer.key;
    router.put(
        urls.module(offer.key),
        { enabled: !offer.enabled },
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
                class="flex flex-col gap-3 rounded-xl border bg-card p-5"
                :class="{ 'border-dashed': !offer.enabled }"
            >
                <div class="flex items-start gap-3">
                    <span class="rounded-lg bg-muted p-2" aria-hidden="true">
                        <component :is="navIcon(offer.icon)" class="size-4" />
                    </span>
                    <h3
                        class="flex min-w-0 flex-1 flex-wrap items-center gap-x-2 gap-y-1 pt-1.5 text-sm font-semibold"
                    >
                        {{ offer.name }}
                        <Badge v-if="offer.enabled" variant="secondary">{{
                            t('modules.on')
                        }}</Badge>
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
                    :aria-label="`${t(offer.enabled ? 'modules.disable' : 'modules.enable')}: ${offer.name}`"
                    @click="toggle(offer)"
                >
                    {{
                        t(offer.enabled ? 'modules.disable' : 'modules.enable')
                    }}
                </Button>
            </li>
        </ul>
    </section>
</template>
