<script setup lang="ts">
import {
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogOverlay,
    AlertDialogPortal,
    AlertDialogRoot,
    AlertDialogTitle,
} from 'reka-ui';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { useConfirmDialog } from '@/composables/useConfirm';
import type { ConfirmOptions } from '@/composables/useConfirm';
import { t } from '@/lib/i18n';

const { options, answer } = useConfirmDialog();

// Keeps the texts on screen while the closing animation runs.
const shown = ref<ConfirmOptions | null>(null);
watch(options, (value) => {
    shown.value = value ?? shown.value;
});
</script>

<template>
    <AlertDialogRoot
        :open="options !== null"
        @update:open="(open) => !open && answer(false)"
    >
        <AlertDialogPortal>
            <AlertDialogOverlay
                class="fixed inset-0 z-50 bg-black/60 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0"
            />
            <AlertDialogContent
                class="fixed top-1/2 left-1/2 z-50 grid w-[calc(100%-2rem)] max-w-md -translate-x-1/2 -translate-y-1/2 gap-6 rounded-lg border bg-background p-6 shadow-lg data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0"
            >
                <div class="space-y-2">
                    <AlertDialogTitle class="text-lg font-semibold">
                        {{ shown?.title }}
                    </AlertDialogTitle>
                    <AlertDialogDescription
                        class="text-sm text-muted-foreground"
                    >
                        {{ shown?.text }}
                    </AlertDialogDescription>
                </div>
                <div
                    class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end"
                >
                    <AlertDialogCancel as-child>
                        <Button variant="outline">
                            {{ t('common.cancel') }}
                        </Button>
                    </AlertDialogCancel>
                    <!-- Not AlertDialogAction: it closes the dialog first, which
                         would already count as a "no". -->
                    <Button
                        :variant="
                            shown?.destructive ? 'destructive' : 'default'
                        "
                        @click="answer(true)"
                    >
                        {{ shown?.button }}
                    </Button>
                </div>
            </AlertDialogContent>
        </AlertDialogPortal>
    </AlertDialogRoot>
</template>
