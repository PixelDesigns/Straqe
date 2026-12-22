<script setup lang="ts">
import {
    DropdownMenuItem,
    DropdownMenuShortcut,
} from '@/components/ui/dropdown-menu';
import { useBuilder } from '@/composables/useBuilder';
import { useBuilderClipboard } from '@/composables/useBuilderClipboard';
import { t } from '@/lib/i18n';

/** The menu items that work on whatever is selected. */
const builder = useBuilder();
const clipboard = useBuilderClipboard(builder);
</script>

<template>
    <DropdownMenuItem @select="clipboard.copy">
        {{ t('builder.selection.copy') }}
        <DropdownMenuShortcut>⌘C</DropdownMenuShortcut>
    </DropdownMenuItem>
    <DropdownMenuItem @select="builder.duplicateSelected">
        {{ t('builder.duplicate') }}
        <DropdownMenuShortcut>⌘D</DropdownMenuShortcut>
    </DropdownMenuItem>
    <DropdownMenuItem
        :disabled="!builder.canWrap.value"
        @select="builder.wrapSelected('container')"
    >
        {{ t('builder.selection.wrap_container') }}
        <DropdownMenuShortcut>⌘G</DropdownMenuShortcut>
    </DropdownMenuItem>
    <DropdownMenuItem
        :disabled="!builder.canWrap.value"
        @select="builder.wrapSelected('block')"
    >
        {{ t('builder.selection.wrap_block') }}
    </DropdownMenuItem>
    <DropdownMenuItem
        :disabled="!builder.canUnwrap.value"
        @select="builder.unwrapSelected"
    >
        {{ t('builder.selection.unwrap') }}
        <DropdownMenuShortcut>⇧⌘G</DropdownMenuShortcut>
    </DropdownMenuItem>
</template>
