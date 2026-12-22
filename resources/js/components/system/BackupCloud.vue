<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { useClipboard } from '@vueuse/core';
import { computed, ref } from 'vue';
import FormField from '@/components/FormField.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { confirm } from '@/composables/useConfirm';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

export type CloudPlace = {
    enabled: boolean;
    client_id: string;
    account: string;
    has_secret: boolean;
    connected: boolean;
    /** Where the service sends the person back. */
    redirect: string;
};

/** Google Drive or Dropbox for the backups (M14.4): the site's client first, then the sign-in. */
const props = defineProps<{
    cloud: 'google' | 'dropbox';
    place: CloudPlace;
}>();

const form = useForm({
    enabled: props.place.enabled,
    client_id: props.place.client_id,
    client_secret: '',
});
const url = `${urls.backups}/cloud/${props.cloud}`;
const { copy, copied } = useClipboard();
const busy = ref(false);
const tested = ref<{ ok: boolean; message: string } | null>(null);
const secure = /^https:|^http:\/\/localhost[:/]/.test(props.place.redirect);

const steps = computed(() =>
    props.cloud === 'google'
        ? [
              t('backups.remote.cloud.google_steps.project'),
              t('backups.remote.cloud.google_steps.api'),
              t('backups.remote.cloud.google_steps.consent'),
              t('backups.remote.cloud.google_steps.publish'),
              t('backups.remote.cloud.google_steps.client'),
              t('backups.remote.cloud.google_steps.paste'),
          ]
        : [
              t('backups.remote.cloud.dropbox_steps.create'),
              t('backups.remote.cloud.dropbox_steps.folder'),
              t('backups.remote.cloud.dropbox_steps.scope'),
              t('backups.remote.cloud.dropbox_steps.redirect'),
              t('backups.remote.cloud.dropbox_steps.paste'),
          ],
);

function save(): void {
    tested.value = null;
    form.put(url, {
        preserveScroll: true,
        onSuccess: () => {
            form.client_secret = '';
            // Another client takes the account off: the switch follows the server.
            form.enabled = props.place.enabled;
            form.defaults();
        },
    });
}

async function disconnect(): Promise<void> {
    if (
        await confirm({
            title: t('backups.remote.cloud.disconnect_title'),
            text: t('backups.remote.cloud.disconnect_text'),
            button: t('backups.remote.cloud.disconnect'),
            destructive: true,
        })
    ) {
        router.delete(url, {
            preserveScroll: true,
            onSuccess: () => {
                form.enabled = false;
                form.defaults();
            },
        });
    }
}

async function test(): Promise<void> {
    busy.value = true;
    const response = await requestJson<{ ok: boolean; message: string }>(
        'POST',
        `${urls.backups}/test/${props.cloud}`,
    );
    busy.value = false;
    tested.value = response.ok
        ? response.data
        : { ok: false, message: response.message ?? '' };
}
</script>

<template>
    <details class="rounded-lg border" :open="form.hasErrors || undefined">
        <summary class="cursor-pointer px-4 py-3 text-sm font-medium">
            {{ t(`backups.remote.cloud.${cloud}`) }}
            <span
                v-if="place.enabled"
                class="ml-2 font-normal text-muted-foreground"
                >· {{ t('backups.remote.enabled') }}</span
            >
        </summary>
        <form class="space-y-4 border-t p-4" @submit.prevent="save">
            <p class="text-sm text-muted-foreground">
                {{ t(`backups.remote.cloud.${cloud}_help`) }}
            </p>

            <div
                v-if="place.connected"
                class="flex flex-wrap items-center justify-between gap-3 rounded-md bg-muted px-3 py-2 text-sm"
            >
                <span>{{
                    t('backups.remote.cloud.connected', {
                        account: place.account || '–',
                    })
                }}</span>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="disconnect"
                    >{{ t('backups.remote.cloud.disconnect') }}</Button
                >
            </div>
            <Label
                v-if="place.connected"
                class="flex items-center gap-2 font-normal"
            >
                <Checkbox v-model="form.enabled" />
                {{ t('backups.remote.cloud.sending') }}
            </Label>

            <details :open="!place.connected || undefined">
                <summary class="cursor-pointer text-sm">
                    {{ t('backups.remote.cloud.guide') }}
                </summary>
                <ol
                    class="mt-2 list-decimal space-y-1 pl-5 text-sm text-muted-foreground"
                >
                    <li v-for="step in steps" :key="step">{{ step }}</li>
                </ol>
                <p class="mt-3 text-sm">
                    {{ t('backups.remote.cloud.redirect') }}:
                </p>
                <div class="mt-1 flex items-center gap-2">
                    <code
                        class="min-w-0 rounded bg-muted px-2 py-1 text-xs break-all"
                        >{{ place.redirect }}</code
                    >
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="copy(place.redirect)"
                        >{{
                            copied
                                ? t('backups.remote.cloud.copied')
                                : t('backups.remote.cloud.copy')
                        }}</Button
                    >
                </div>
                <p v-if="!secure" class="mt-1 text-xs text-destructive">
                    {{ t('backups.remote.cloud.https') }}
                </p>
            </details>

            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    :label="t('backups.remote.cloud.client_id')"
                    :error="form.errors.client_id"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="form.client_id"
                        autocomplete="off"
                    />
                </FormField>
                <FormField
                    :label="t('backups.remote.cloud.client_secret')"
                    :help="
                        place.has_secret
                            ? t('backups.remote.stored')
                            : undefined
                    "
                    :error="form.errors.client_secret"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="form.client_secret"
                        type="password"
                        autocomplete="new-password"
                    />
                </FormField>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <Button
                    type="submit"
                    :disabled="form.processing || !form.isDirty"
                    >{{ t('backups.remote.save') }}</Button
                >
                <Button
                    v-if="!place.connected"
                    type="button"
                    variant="outline"
                    :disabled="
                        !place.client_id || !place.has_secret || form.isDirty
                    "
                    @click="router.post(`${url}/connect`)"
                    >{{ t('backups.remote.cloud.connect') }}</Button
                >
                <Button
                    v-else
                    type="button"
                    variant="outline"
                    :disabled="busy || !place.enabled || form.isDirty"
                    @click="test"
                >
                    <Spinner v-if="busy" />
                    {{ t('backups.remote.test') }}
                </Button>
                <p
                    v-if="tested"
                    role="status"
                    class="text-sm"
                    :class="
                        tested.ok ? 'text-muted-foreground' : 'text-destructive'
                    "
                >
                    {{ tested.message }}
                </p>
            </div>
        </form>
    </details>
</template>
