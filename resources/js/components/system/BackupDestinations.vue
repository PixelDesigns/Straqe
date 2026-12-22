<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

import BackupCloud, { type CloudPlace } from './BackupCloud.vue';

export type BackupPlaces = {
    s3: {
        enabled: boolean;
        endpoint: string;
        region: string;
        bucket: string;
        path: string;
        key: string;
        has_secret: boolean;
    };
    ftp: {
        enabled: boolean;
        protocol: string;
        host: string;
        port: number;
        username: string;
        path: string;
        fingerprint: string;
        has_password: boolean;
        has_key: boolean;
    };
    google: CloudPlace;
    dropbox: CloudPlace;
};

/** Where copies of the backups go (M14.3). The secrets never come back from the server. */
const props = defineProps<{ places: BackupPlaces }>();

const s3 = useForm({
    enabled: props.places.s3.enabled,
    endpoint: props.places.s3.endpoint,
    region: props.places.s3.region,
    bucket: props.places.s3.bucket,
    path: props.places.s3.path,
    key: props.places.s3.key,
    secret: '',
});
const ftp = useForm({
    enabled: props.places.ftp.enabled,
    protocol: props.places.ftp.protocol,
    host: props.places.ftp.host,
    port: props.places.ftp.port,
    username: props.places.ftp.username,
    path: props.places.ftp.path,
    password: '',
    private_key: '',
    forget_key: false,
    forget_fingerprint: false,
});

// In the template the "//" would confuse vue-tsc.
const endpointSample = 'https://s3.eu-central-1.amazonaws.com';

type Place = 's3' | 'ftp';
const testing = ref<Place | null>(null);
const tested = ref<Partial<Record<Place, { ok: boolean; message: string }>>>(
    {},
);

function saveS3(): void {
    delete tested.value.s3;
    s3.put(`${urls.backups}/s3`, {
        preserveScroll: true,
        onSuccess: () => {
            s3.secret = '';
            s3.defaults();
        },
    });
}

function saveFtp(): void {
    delete tested.value.ftp;
    ftp.put(`${urls.backups}/ftp`, {
        preserveScroll: true,
        onSuccess: () => {
            ftp.password = '';
            ftp.private_key = '';
            ftp.forget_key = false;
            ftp.forget_fingerprint = false;
            ftp.defaults();
        },
    });
}

function changeProtocol(value: string | number | undefined): void {
    const usual: Record<string, number> = { sftp: 22, ftps: 21, ftp: 21 };

    // The usual port of the new protocol, unless another one was typed in.
    if (ftp.port === usual[ftp.protocol]) {
        ftp.port = usual[String(value)] ?? ftp.port;
    }

    ftp.protocol = String(value);
}

async function test(place: Place): Promise<void> {
    testing.value = place;
    const response = await requestJson<{ ok: boolean; message: string }>(
        'POST',
        `${urls.backups}/test/${place}`,
    );
    testing.value = null;
    tested.value[place] = response.ok
        ? response.data
        : { ok: false, message: response.message ?? '' };
}
</script>

<template>
    <section class="space-y-3">
        <div>
            <h2 class="text-sm font-semibold">
                {{ t('backups.remote.title') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ t('backups.remote.help') }}
            </p>
        </div>

        <details class="rounded-lg border" :open="s3.hasErrors || undefined">
            <summary class="cursor-pointer px-4 py-3 text-sm font-medium">
                {{ t('backups.remote.s3') }}
                <span
                    v-if="places.s3.enabled"
                    class="ml-2 font-normal text-muted-foreground"
                    >· {{ t('backups.remote.enabled') }}</span
                >
            </summary>
            <form class="space-y-4 border-t p-4" @submit.prevent="saveS3">
                <p class="text-sm text-muted-foreground">
                    {{ t('backups.remote.s3_help') }}
                </p>
                <Label class="flex items-center gap-2 font-normal">
                    <Checkbox v-model="s3.enabled" />
                    {{ t('backups.remote.enabled') }}
                </Label>
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField
                        :label="t('backups.remote.endpoint')"
                        :error="s3.errors.endpoint"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="s3.endpoint"
                            :placeholder="endpointSample"
                        />
                    </FormField>
                    <FormField
                        :label="t('backups.remote.region')"
                        :error="s3.errors.region"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="s3.region"
                            placeholder="eu-central-1"
                        />
                    </FormField>
                    <FormField
                        :label="t('backups.remote.bucket')"
                        :error="s3.errors.bucket"
                        v-slot="{ field }"
                    >
                        <Input v-bind="field" v-model="s3.bucket" />
                    </FormField>
                    <FormField
                        :label="t('backups.remote.path')"
                        :error="s3.errors.path"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="s3.path"
                            placeholder="pelda.hu"
                        />
                    </FormField>
                    <FormField
                        :label="t('backups.remote.key')"
                        :error="s3.errors.key"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="s3.key"
                            autocomplete="off"
                        />
                    </FormField>
                    <FormField
                        :label="t('backups.remote.secret')"
                        :help="
                            places.s3.has_secret
                                ? t('backups.remote.stored')
                                : undefined
                        "
                        :error="s3.errors.secret"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="s3.secret"
                            type="password"
                            autocomplete="new-password"
                        />
                    </FormField>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <Button
                        type="submit"
                        :disabled="s3.processing || !s3.isDirty"
                        >{{ t('backups.remote.save') }}</Button
                    >
                    <Button
                        type="button"
                        variant="outline"
                        :title="t('backups.remote.test_help')"
                        :disabled="testing !== null || s3.isDirty"
                        @click="test('s3')"
                    >
                        <Spinner v-if="testing === 's3'" />
                        {{ t('backups.remote.test') }}
                    </Button>
                    <p
                        v-if="tested.s3"
                        role="status"
                        class="text-sm"
                        :class="
                            tested.s3.ok
                                ? 'text-muted-foreground'
                                : 'text-destructive'
                        "
                    >
                        {{ tested.s3.message }}
                    </p>
                </div>
            </form>
        </details>

        <details class="rounded-lg border" :open="ftp.hasErrors || undefined">
            <summary class="cursor-pointer px-4 py-3 text-sm font-medium">
                {{ t('backups.remote.ftp') }}
                <span
                    v-if="places.ftp.enabled"
                    class="ml-2 font-normal text-muted-foreground"
                    >· {{ t('backups.remote.enabled') }}</span
                >
            </summary>
            <form class="space-y-4 border-t p-4" @submit.prevent="saveFtp">
                <p class="text-sm text-muted-foreground">
                    {{ t('backups.remote.ftp_help') }}
                </p>
                <Label class="flex items-center gap-2 font-normal">
                    <Checkbox v-model="ftp.enabled" />
                    {{ t('backups.remote.enabled') }}
                </Label>
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField
                        :label="t('backups.remote.protocol')"
                        :error="ftp.errors.protocol"
                        v-slot="{ field }"
                    >
                        <NativeSelect
                            v-bind="field"
                            :model-value="ftp.protocol"
                            :options="[
                                {
                                    value: 'sftp',
                                    label: t('backups.remote.protocols.sftp'),
                                },
                                {
                                    value: 'ftps',
                                    label: t('backups.remote.protocols.ftps'),
                                },
                                {
                                    value: 'ftp',
                                    label: t('backups.remote.protocols.ftp'),
                                },
                            ]"
                            @update:model-value="changeProtocol"
                        />
                    </FormField>
                    <FormField
                        :label="t('backups.remote.port')"
                        :error="ftp.errors.port"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model.number="ftp.port"
                            type="number"
                            min="1"
                            max="65535"
                        />
                    </FormField>
                    <FormField
                        :label="t('backups.remote.host')"
                        :error="ftp.errors.host"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="ftp.host"
                            placeholder="ftp.pelda.hu"
                        />
                    </FormField>
                    <FormField
                        :label="t('backups.remote.path')"
                        :error="ftp.errors.path"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="ftp.path"
                            placeholder="mentesek/pelda.hu"
                        />
                    </FormField>
                    <FormField
                        :label="t('backups.remote.username')"
                        :error="ftp.errors.username"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="ftp.username"
                            autocomplete="off"
                        />
                    </FormField>
                    <FormField
                        :label="t('backups.remote.password')"
                        :help="
                            places.ftp.has_password
                                ? t('backups.remote.stored')
                                : undefined
                        "
                        :error="ftp.errors.password"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="ftp.password"
                            type="password"
                            autocomplete="new-password"
                        />
                    </FormField>
                </div>
                <template v-if="ftp.protocol === 'sftp'">
                    <FormField
                        :label="t('backups.remote.private_key')"
                        :help="
                            places.ftp.has_key
                                ? t('backups.remote.stored')
                                : undefined
                        "
                        :error="ftp.errors.private_key"
                        v-slot="{ field }"
                    >
                        <textarea
                            v-bind="field"
                            v-model="ftp.private_key"
                            rows="3"
                            autocomplete="off"
                            spellcheck="false"
                            placeholder="-----BEGIN OPENSSH PRIVATE KEY-----"
                            class="w-full rounded-md border border-input bg-background px-3 py-2 font-mono text-xs shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        />
                    </FormField>
                    <Label
                        v-if="places.ftp.has_key"
                        class="flex items-center gap-2 font-normal"
                    >
                        <Checkbox v-model="ftp.forget_key" />
                        {{ t('backups.remote.forget_key') }}
                    </Label>
                    <div v-if="places.ftp.fingerprint" class="space-y-2">
                        <p class="text-xs break-all text-muted-foreground">
                            {{
                                t('backups.remote.fingerprint', {
                                    value: places.ftp.fingerprint,
                                })
                            }}
                        </p>
                        <Label class="flex items-center gap-2 font-normal">
                            <Checkbox v-model="ftp.forget_fingerprint" />
                            {{ t('backups.remote.forget_fingerprint') }}
                        </Label>
                    </div>
                </template>
                <div class="flex flex-wrap items-center gap-3">
                    <Button
                        type="submit"
                        :disabled="ftp.processing || !ftp.isDirty"
                        >{{ t('backups.remote.save') }}</Button
                    >
                    <Button
                        type="button"
                        variant="outline"
                        :title="t('backups.remote.test_help')"
                        :disabled="testing !== null || ftp.isDirty"
                        @click="test('ftp')"
                    >
                        <Spinner v-if="testing === 'ftp'" />
                        {{ t('backups.remote.test') }}
                    </Button>
                    <p
                        v-if="tested.ftp"
                        role="status"
                        class="text-sm"
                        :class="
                            tested.ftp.ok
                                ? 'text-muted-foreground'
                                : 'text-destructive'
                        "
                    >
                        {{ tested.ftp.message }}
                    </p>
                </div>
            </form>
        </details>

        <BackupCloud cloud="google" :place="places.google" />
        <BackupCloud cloud="dropbox" :place="places.dropbox" />
    </section>
</template>
