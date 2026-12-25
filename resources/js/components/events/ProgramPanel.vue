<script setup lang="ts">
import { Download, Upload } from '@lucide/vue';
import { ref, useTemplateRef } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { confirm } from '@/composables/useConfirm';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

/** The program of an event as a table, out and back (ProgramController). */
const props = defineProps<{
    data: { id: string; rows: number; feed: string };
}>();

const picker = useTemplateRef<HTMLInputElement>('picker');
const replace = ref(true);
const isBusy = ref(false);
const error = ref('');

async function read(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';

    if (
        !file ||
        !(await confirm({
            title: t('events.panel.lost_title'),
            text: t('events.panel.lost_text'),
            button: t('events.panel.import'),
        }))
    ) {
        return;
    }

    isBusy.value = true;
    error.value = '';
    const body = new FormData();
    body.append('file', file);
    body.append('replace', replace.value ? '1' : '0');
    const result = await requestJson<{ count: number; unknown: string[] }>(
        'POST',
        urls.eventProgram(props.data.id),
        body,
    );
    isBusy.value = false;

    if (!result.ok) {
        error.value =
            Object.values(result.errors)[0]?.[0] ?? t('events.panel.failed');

        return;
    }

    toast.success(t('events.panel.done', { count: String(result.data.count) }));

    if (result.data.unknown.length > 0) {
        toast.warning(
            t('events.panel.unknown', {
                names: result.data.unknown.join(', '),
            }),
            { duration: 10000 },
        );
        await new Promise((resolve) => setTimeout(resolve, 6000));
    }

    // The whole editor again: the program is one of its fields.
    window.location.reload();
}

// Nothing of its own to save with the entry.
defineExpose({ isDirty: ref(false), save: () => Promise.resolve(true) });
</script>

<template>
    <section class="space-y-3 rounded-lg border p-4 text-sm">
        <h2 class="font-semibold">{{ t('events.panel.title') }}</h2>
        <p class="text-xs text-muted-foreground">
            {{ t('events.panel.help') }}
        </p>
        <div class="flex flex-wrap gap-2">
            <Button variant="outline" size="sm" as-child>
                <a :href="urls.eventProgram(data.id)" download
                    ><Download />{{ t('events.panel.export') }}</a
                >
            </Button>
            <Button
                variant="outline"
                size="sm"
                :disabled="isBusy"
                @click="picker?.click()"
                ><Upload />{{ t('events.panel.import') }}</Button
            >
        </div>
        <input
            ref="picker"
            type="file"
            accept=".csv,.txt,text/csv"
            class="hidden"
            :aria-label="t('events.panel.import')"
            @change="read"
        />
        <Label v-if="data.rows > 0" class="flex items-center gap-2 font-normal">
            <Checkbox v-model="replace" />{{ t('events.panel.replace') }}
        </Label>
        <p v-if="error" role="alert" class="text-destructive">{{ error }}</p>
        <p class="text-xs text-muted-foreground">
            {{ t('events.panel.feed') }}:<br /><a
                :href="data.feed"
                class="break-all underline"
                >{{ data.feed }}</a
            >
        </p>
    </section>
</template>
