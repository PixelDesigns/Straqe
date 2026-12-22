<script setup lang="ts">
import { ref, useId, watch } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useBuilder } from '@/composables/useBuilder';
import { t } from '@/lib/i18n';

/** Saves the selected element as a global section or a section template. */
const kind = defineModel<'global_section' | 'section_template' | null>('kind', {
    required: true,
});
const builder = useBuilder();
const inputId = useId();
const title = ref('');
const saving = ref(false);

watch(kind, (value) => {
    if (value) {
        title.value =
            builder.selected.value?.label ?? t('builder.sections.untitled');
    }
});

async function save(): Promise<void> {
    if (!kind.value || title.value.trim() === '') {
        return;
    }

    saving.value = true;
    const failed = await builder.saveSelectedAs(kind.value, title.value.trim());
    saving.value = false;

    if (failed) {
        toast.error(failed);

        return;
    }

    toast.success(
        t(
            kind.value === 'global_section'
                ? 'builder.sections.saved_global'
                : 'builder.sections.saved_template',
        ),
    );
    kind.value = null;
}
</script>

<template>
    <Dialog
        :open="kind !== null"
        @update:open="(open: boolean) => !open && (kind = null)"
    >
        <DialogContent class="sm:max-w-md">
            <form class="grid gap-4" @submit.prevent="save">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            t(
                                kind === 'section_template'
                                    ? 'builder.sections.as_template'
                                    : 'builder.sections.as_global',
                            )
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        {{
                            t(
                                kind === 'section_template'
                                    ? 'builder.sections.template_help'
                                    : 'builder.sections.global_help',
                            )
                        }}
                    </DialogDescription>
                </DialogHeader>
                <div class="grid gap-1.5">
                    <label :for="inputId" class="text-sm font-medium">{{
                        t('builder.sections.name')
                    }}</label>
                    <Input
                        :id="inputId"
                        v-model="title"
                        required
                        maxlength="200"
                    />
                </div>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="kind = null"
                        >{{ t('common.cancel') }}</Button
                    >
                    <Button type="submit" :disabled="saving">
                        <Spinner v-if="saving" />
                        {{ t('common.save') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
