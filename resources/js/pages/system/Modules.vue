<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { confirm } from '@/composables/useConfirm';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('modules.title'), href: urls.modules }],
    },
});

type Module = {
    key: string;
    name: string;
    description: string;
    enabled: boolean;
    requires: string[];
    dependents: string[];
};
type ContentTypeRow = {
    key: string;
    name: string;
    enabled: boolean;
    entries: number;
};

defineProps<{ modules: Module[]; types: ContentTypeRow[] }>();

async function toggleModule(module: Module): Promise<void> {
    if (module.enabled) {
        const confirmed = await confirm({
            title: t('modules.disable_title', { name: module.name }),
            text: [
                t('modules.disable_text'),
                module.dependents.length
                    ? t('modules.disable_dependents', {
                          names: module.dependents.join(', '),
                      })
                    : '',
            ]
                .filter(Boolean)
                .join(' '),
            button: t('modules.disable'),
            destructive: true,
        });

        if (!confirmed) {
            return;
        }
    }

    router.put(
        urls.module(module.key),
        { enabled: !module.enabled },
        { preserveScroll: true },
    );
}

async function toggleType(type: ContentTypeRow): Promise<void> {
    if (type.enabled) {
        const confirmed = await confirm({
            title: t('modules.disable_title', { name: type.name }),
            text: t('modules.disable_type_text', { count: type.entries }),
            button: t('modules.disable'),
            destructive: true,
        });

        if (!confirmed) {
            return;
        }
    }

    router.put(
        urls.moduleType(type.key),
        { enabled: !type.enabled },
        { preserveScroll: true },
    );
}
</script>

<template>
    <div class="max-w-3xl space-y-8 px-4 py-6">
        <PageHeader
            :title="t('modules.title')"
            :description="t('modules.description')"
        />

        <section class="space-y-3">
            <h2 class="text-sm font-medium">{{ t('modules.builtin') }}</h2>
            <ul class="divide-y rounded-lg border">
                <li
                    v-for="module in modules"
                    :key="module.key"
                    class="flex items-start gap-4 p-4"
                >
                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex items-center gap-2">
                            <span class="font-medium">{{ module.name }}</span>
                            <Badge
                                :variant="
                                    module.enabled ? 'secondary' : 'outline'
                                "
                            >
                                {{
                                    t(
                                        module.enabled
                                            ? 'modules.on'
                                            : 'modules.off',
                                    )
                                }}
                            </Badge>
                        </div>
                        <p class="text-sm text-muted-foreground">
                            {{ module.description }}
                        </p>
                        <p
                            v-if="module.requires.length"
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                t('modules.requires', {
                                    names: module.requires.join(', '),
                                })
                            }}
                        </p>
                        <p
                            v-if="module.dependents.length"
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                t('modules.needed_by', {
                                    names: module.dependents.join(', '),
                                })
                            }}
                        </p>
                    </div>
                    <Button
                        :variant="module.enabled ? 'outline' : 'default'"
                        size="sm"
                        :aria-label="`${t(module.enabled ? 'modules.disable' : 'modules.enable')}: ${module.name}`"
                        @click="toggleModule(module)"
                    >
                        {{
                            t(
                                module.enabled
                                    ? 'modules.disable'
                                    : 'modules.enable',
                            )
                        }}
                    </Button>
                </li>
            </ul>
        </section>

        <section class="space-y-3">
            <div>
                <h2 class="text-sm font-medium">{{ t('modules.types') }}</h2>
                <p class="text-sm text-muted-foreground">
                    {{ t('modules.types_help') }}
                </p>
            </div>
            <p
                v-if="types.length === 0"
                class="rounded-lg border border-dashed p-4 text-sm text-muted-foreground"
            >
                {{ t('modules.no_types') }}
            </p>
            <ul v-else class="divide-y rounded-lg border">
                <li
                    v-for="type in types"
                    :key="type.key"
                    class="flex items-center gap-4 p-4"
                >
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <span class="font-medium">{{ type.name }}</span>
                            <Badge
                                :variant="
                                    type.enabled ? 'secondary' : 'outline'
                                "
                            >
                                {{
                                    t(
                                        type.enabled
                                            ? 'modules.on'
                                            : 'modules.off',
                                    )
                                }}
                            </Badge>
                        </div>
                        <p class="text-sm text-muted-foreground">
                            <code>{{ type.key }}</code> ·
                            {{ t('modules.entries', { count: type.entries }) }}
                        </p>
                    </div>
                    <Button
                        :variant="type.enabled ? 'outline' : 'default'"
                        size="sm"
                        :aria-label="`${t(type.enabled ? 'modules.disable' : 'modules.enable')}: ${type.name}`"
                        @click="toggleType(type)"
                    >
                        {{
                            t(
                                type.enabled
                                    ? 'modules.disable'
                                    : 'modules.enable',
                            )
                        }}
                    </Button>
                </li>
            </ul>
        </section>
    </div>
</template>
