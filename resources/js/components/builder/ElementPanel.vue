<script setup lang="ts">
import { Ellipsis, Lock, Plus } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { elementIcon, elementTone } from '@/builder/icons';
import { elementLabel } from '@/builder/labels';
import { useBuilder } from '@/composables/useBuilder';
import { t } from '@/lib/i18n';
import ContentSettings from './ContentSettings.vue';
import SaveSectionDialog from './SaveSectionDialog.vue';
import SelectionActions from './SelectionActions.vue';

/**
 * The left panel's top: the selected element, its menu and its content
 * (the style is on the right, StylePanel).
 */
const builder = useBuilder();
const emit = defineEmits<{ add: [] }>();
const saving = ref<'global_section' | 'section_template' | null>(null);
</script>

<template>
    <div v-if="builder.selected.value" class="flex min-h-0 flex-1 flex-col">
        <div class="flex h-10 shrink-0 items-center gap-2 border-b px-3">
            <component
                :is="elementIcon(builder.selected.value.type)"
                :class="[
                    'duo-icon size-4',
                    elementTone(builder.selected.value.type),
                ]"
            />
            <span class="truncate text-sm font-medium">
                {{
                    builder.selected.value.label ||
                    elementLabel(builder.selected.value.type)
                }}
            </span>
            <code
                v-if="builder.asDeveloper"
                class="ml-auto text-[11px] text-muted-foreground"
                >.e-{{ builder.selected.value.id }}</code
            >
            <Lock
                v-else-if="builder.isLocked(builder.selected.value.id)"
                class="ml-auto size-3.5 text-muted-foreground"
                :aria-label="t('builder.client.locked')"
            />
            <span v-else class="ml-auto" />
            <Button
                variant="ghost"
                size="icon-sm"
                :aria-label="t('builder.add_element')"
                :title="t('builder.add_element')"
                @click="emit('add')"
            >
                <Plus />
            </Button>
            <DropdownMenu v-if="builder.asDeveloper">
                <DropdownMenuTrigger as-child>
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        :aria-label="t('builder.sections.menu')"
                        :title="t('builder.sections.menu')"
                    >
                        <Ellipsis />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <SelectionActions />
                    <DropdownMenuSeparator />
                    <DropdownMenuItem
                        v-if="builder.selected.value.type !== 'global-section'"
                        @select="saving = 'global_section'"
                    >
                        {{ t('builder.sections.as_global') }}
                    </DropdownMenuItem>
                    <DropdownMenuItem @select="saving = 'section_template'">
                        {{ t('builder.sections.as_template') }}
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        v-if="builder.selected.value.type === 'global-section'"
                        @select="builder.detach(builder.selected.value.id)"
                    >
                        {{ t('builder.sections.detach') }}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
        <div class="relative min-h-0 flex-1 overflow-y-auto">
            <ContentSettings
                :key="`c-${builder.selected.value.id}`"
                :node="builder.selected.value"
            />
        </div>
    </div>
    <SaveSectionDialog v-model:kind="saving" />
</template>
