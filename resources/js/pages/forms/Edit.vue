<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    ChevronDown,
    ChevronRight,
    Copy,
    Plus,
    Trash2,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import FieldEditor from '@/components/forms/FieldEditor.vue';
import PaymentSettings from '@/components/forms/PaymentSettings.vue';
import type { FormPayment } from '@/components/forms/PaymentSettings.vue';
import {
    keyFrom,
    type EditedField,
    type FormFieldDefinition,
} from '@/components/forms/types';
import TranslationLinks from '@/components/content/TranslationLinks.vue';
import PageHeader from '@/components/PageHeader.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { confirm } from '@/composables/useConfirm';
import { useLeaveGuard } from '@/composables/useLeaveGuard';
import { requestJson } from '@/lib/http';
import { t, type TranslationKey } from '@/lib/i18n';
import { urls } from '@/lib/urls';

const props = defineProps<{
    form: {
        id: string;
        name: string;
        fields: FormFieldDefinition[];
        settings: FormSettings;
        submissions: number;
        locale: string;
        translations: Record<string, string>;
    };
    /** Empty on a one-language site. */
    languages: { code: string; name: string }[];
    types: string[];
    fileTypes: string[];
    uploadLimit: number;
    newsletterProviders: string[];
    captchaProvider: string;
    /** The payment providers that are ready, by currency. */
    gateways: Record<string, string[]>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('forms.title'), href: urls.forms }],
    },
});

const typeLabel = (type: string): string =>
    t(`forms.types.${type}` as TranslationKey);

type MailSettings = { enabled: boolean; subject: string; body: string };
type NewsletterSettings = {
    provider: string;
    list: string;
    signup: boolean;
    double_optin: boolean;
    tags: string[];
    template: string;
};
type FormSettings = {
    captcha: boolean;
    payment: FormPayment;
    newsletter: NewsletterSettings;
    submit: string;
    success: string;
    redirect: string;
    notify: MailSettings & { to: string[] };
    confirm: MailSettings & { field: string };
};

let counter = 0;
const withUid = (field: FormFieldDefinition): EditedField => ({
    ...(JSON.parse(JSON.stringify(field)) as FormFieldDefinition),
    uid: `f${++counter}`,
});

const name = ref(props.form.name);
const fields = ref<EditedField[]>(props.form.fields.map(withUid));
const settings = ref<FormSettings>(
    JSON.parse(JSON.stringify(props.form.settings)) as FormSettings,
);
const recipients = computed({
    get: () => settings.value.notify.to.join(', '),
    set: (value: string) => {
        settings.value.notify.to = value
            .split(',')
            .map((item) => item.trim())
            .filter(Boolean);
    },
});
const emailFields = computed(() =>
    fields.value.filter((field) => field.type === 'email'),
);
const lists = ref<{ id: string; name: string }[]>([]);
const listError = ref('');
const tags = computed({
    get: () => settings.value.newsletter.tags.join(', '),
    set: (value: string) => {
        settings.value.newsletter.tags = value
            .split(',')
            .map((item) => item.trim())
            .filter(Boolean);
    },
});
const hasNewsletterField = computed(() =>
    fields.value.some((field) => field.type === 'newsletter'),
);
const providerLabel = (key: string): string =>
    t(`integrations.providers.${key}` as TranslationKey);

async function loadLists(): Promise<void> {
    lists.value = [];
    listError.value = '';
    const provider = settings.value.newsletter.provider;

    if (!provider) {
        return;
    }

    const result = await requestJson<{ lists: { id: string; name: string }[] }>(
        'GET',
        urls.newsletterLists(provider),
    );

    if (result.ok) {
        lists.value = result.data.lists;
    } else {
        listError.value = result.message ?? t('integrations.failed');
    }
}

watch(() => settings.value.newsletter.provider, loadLists, { immediate: true });

function confirmOn(on: boolean): void {
    settings.value.confirm.enabled = on;

    if (
        on &&
        !emailFields.value.some(
            (field) => field.key === settings.value.confirm.field,
        )
    ) {
        settings.value.confirm.field = emailFields.value[0]?.key ?? '';
    }
}

const placeholders = computed(() =>
    fields.value
        .filter((field) => field.type !== 'content')
        .map((field) => `{${field.key}}`)
        .join(', '),
);
const open = ref<string | null>(null);
const errors = ref<string[]>([]);
const saving = ref(false);

const plain = (): unknown => ({
    name: name.value,
    settings: settings.value,
    fields: fields.value.map(({ uid: _uid, ...field }) => field),
});
const saved = ref(JSON.stringify(plain()));
const dirty = computed(() => JSON.stringify(plain()) !== saved.value);

useLeaveGuard(() => dirty.value);

function add(type: string): void {
    const taken = fields.value.map((item) => item.key);
    // The usual single checkbox: accepting the privacy notice.
    const consent = type === 'checkbox';
    const label =
        type === 'hidden'
            ? ''
            : consent
              ? t('forms.field.consent_label')
              : typeLabel(type);
    const field = withUid({
        key: keyFrom(
            consent
                ? 'adatkezeles'
                : type === 'newsletter'
                  ? 'hirlevel'
                  : label || type,
            taken,
        ),
        type,
        label,
        required: consent,
        width: 'full',
        ...(['select', 'radio', 'checkboxes'].includes(type)
            ? { options: [t('forms.field.option_sample')] }
            : {}),
        ...(type === 'calculation' ? { formula: '0', decimals: 0 } : {}),
        ...(type === 'file'
            ? {
                  accept: ['pdf', 'doc', 'docx', 'jpg', 'png'],
                  max_mb: Math.min(10, props.uploadLimit),
              }
            : {}),
        ...(consent
            ? {
                  link: {
                      url: '/adatkezeles',
                      text: t('forms.field.link_text_placeholder'),
                  },
              }
            : {}),
    });
    fields.value.push(field);
    open.value = field.uid;
}

function duplicate(index: number): void {
    const copy = withUid(fields.value[index]);
    copy.key = keyFrom(
        copy.key,
        fields.value.map((item) => item.key),
    );
    fields.value.splice(index + 1, 0, copy);
    open.value = copy.uid;
}

function move(index: number, step: number): void {
    const target = index + step;

    if (target >= 0 && target < fields.value.length) {
        fields.value.splice(target, 0, ...fields.value.splice(index, 1));
    }
}

function save(): void {
    saving.value = true;
    router.put(urls.form(props.form.id), plain() as never, {
        preserveScroll: true,
        onSuccess: () => {
            saved.value = JSON.stringify(plain());
            errors.value = [];
        },
        onError: (found) => (errors.value = Object.values(found)),
        onFinish: () => (saving.value = false),
    });
}

async function destroy(): Promise<void> {
    if (
        await confirm({
            title: t('forms.delete_title'),
            text: t('forms.delete_text', {
                name: props.form.name,
                count: String(props.form.submissions),
            }),
            button: t('common.delete'),
            destructive: true,
        })
    ) {
        router.delete(urls.form(props.form.id));
    }
}
</script>

<template>
    <div class="max-w-6xl space-y-6 px-4 py-6">
        <PageHeader :title="name || t('forms.title')" />

        <div class="flex flex-wrap items-end gap-3">
            <label class="grid min-w-64 flex-1 gap-1 text-sm font-medium">
                {{ t('forms.name') }}
                <Input v-model="name" maxlength="100" />
            </label>
            <TranslationLinks
                v-if="languages.length > 1"
                :languages="languages"
                :current="form.locale"
                :translations="form.translations"
                :edit-url="(id) => urls.formEdit(id)"
                :translate-url="`${urls.form(form.id)}/translate`"
            />
            <Button variant="ghost" @click="destroy">
                {{ t('common.delete') }}
            </Button>
            <Button :disabled="saving || !dirty" @click="save">
                {{ t('common.save') }}
            </Button>
        </div>
        <ul
            v-if="errors.length"
            class="rounded-md border border-destructive/40 p-3 text-sm text-destructive"
        >
            <li v-for="error in errors" :key="error">{{ error }}</li>
        </ul>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_16rem]">
            <section class="space-y-2" :aria-label="t('forms.fields')">
                <h2 class="text-sm font-semibold">{{ t('forms.fields') }}</h2>
                <ol class="space-y-2">
                    <li
                        v-for="(field, index) in fields"
                        :key="field.uid"
                        class="rounded-md border bg-background"
                    >
                        <div class="flex items-center gap-2 px-3 py-2">
                            <button
                                type="button"
                                class="flex min-w-0 flex-1 items-center gap-2 text-left text-sm"
                                :aria-expanded="open === field.uid"
                                @click="
                                    open = open === field.uid ? null : field.uid
                                "
                            >
                                <component
                                    :is="
                                        open === field.uid
                                            ? ChevronDown
                                            : ChevronRight
                                    "
                                    class="size-4 shrink-0 text-muted-foreground"
                                />
                                <span class="truncate font-medium">{{
                                    field.label || field.key
                                }}</span>
                                <span
                                    v-if="field.required"
                                    class="text-destructive"
                                    :aria-label="t('forms.field.required')"
                                    >*</span
                                >
                                <span
                                    class="shrink-0 text-xs text-muted-foreground"
                                    >{{ typeLabel(field.type) }}</span
                                >
                            </button>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="size-7"
                                :aria-label="t('menus.moves.up')"
                                :disabled="index === 0"
                                @click="move(index, -1)"
                            >
                                <ArrowUp class="size-4" />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="size-7"
                                :aria-label="t('menus.moves.down')"
                                :disabled="index === fields.length - 1"
                                @click="move(index, 1)"
                            >
                                <ArrowDown class="size-4" />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="size-7"
                                :aria-label="t('forms.duplicate')"
                                @click="duplicate(index)"
                            >
                                <Copy class="size-4" />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="size-7 hover:text-destructive"
                                :aria-label="t('common.delete')"
                                @click="fields.splice(index, 1)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                        <div v-if="open === field.uid" class="border-t p-3">
                            <FieldEditor
                                :field="field"
                                :file-types="fileTypes"
                                :upload-limit="uploadLimit"
                                :others="
                                    fields.filter(
                                        (other) => other.uid !== field.uid,
                                    )
                                "
                                :above="fields.slice(0, index)"
                            />
                        </div>
                    </li>
                </ol>
                <p
                    v-if="fields.length === 0"
                    class="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground"
                >
                    {{ t('forms.no_fields') }}
                </p>

                <h2 class="pt-4 text-sm font-semibold">
                    {{ t('forms.settings') }}
                </h2>
                <div class="grid gap-3 rounded-md border p-3 sm:grid-cols-2">
                    <label class="grid gap-1 text-sm">
                        {{ t('forms.submit_label') }}
                        <Input v-model="settings.submit" maxlength="100" />
                    </label>
                    <label class="grid gap-1 text-sm">
                        {{ t('forms.redirect') }}
                        <Input
                            v-model="settings.redirect"
                            maxlength="1000"
                            placeholder="/koszonjuk"
                            aria-describedby="form-redirect-help"
                        />
                        <span
                            id="form-redirect-help"
                            class="text-xs text-muted-foreground"
                            >{{ t('forms.redirect_help') }}</span
                        >
                    </label>
                    <label class="grid gap-1 text-sm sm:col-span-2">
                        {{ t('forms.success') }}
                        <textarea
                            v-model="settings.success"
                            rows="3"
                            maxlength="1000"
                            class="rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring"
                        />
                    </label>
                </div>
                <p class="text-xs text-muted-foreground">
                    {{ t('forms.spam_note') }}
                </p>
                <label
                    class="flex items-center gap-2 text-sm"
                    :class="{ 'opacity-60': !captchaProvider }"
                >
                    <Checkbox
                        :model-value="settings.captcha"
                        :disabled="!captchaProvider"
                        @update:model-value="settings.captcha = $event === true"
                    />
                    {{
                        captchaProvider
                            ? t('forms.captcha_on', {
                                  provider: t(
                                      `integrations.captcha.providers.${captchaProvider}` as TranslationKey,
                                  ),
                              })
                            : t('forms.captcha_none')
                    }}
                </label>

                <h2 class="pt-4 text-sm font-semibold">
                    {{ t('forms.payment.title') }}
                </h2>
                <PaymentSettings
                    v-model="settings.payment"
                    :fields="fields"
                    :gateways="gateways"
                />

                <h2 class="pt-4 text-sm font-semibold">
                    {{ t('forms.notify_title') }}
                </h2>
                <div class="grid gap-3 rounded-md border p-3">
                    <label class="flex items-center gap-2 text-sm">
                        <Checkbox
                            :model-value="settings.notify.enabled"
                            @update:model-value="
                                settings.notify.enabled = $event === true
                            "
                        />
                        {{ t('forms.notify_enabled') }}
                    </label>
                    <template v-if="settings.notify.enabled">
                        <label class="grid gap-1 text-sm">
                            {{ t('forms.notify_to') }}
                            <Input
                                v-model.lazy="recipients"
                                placeholder="info@pelda.hu"
                            />
                            <span class="text-xs text-muted-foreground">{{
                                t('forms.notify_to_help')
                            }}</span>
                        </label>
                        <label class="grid gap-1 text-sm">
                            {{ t('forms.mail_subject') }}
                            <Input
                                v-model="settings.notify.subject"
                                maxlength="200"
                            />
                        </label>
                        <label class="grid gap-1 text-sm">
                            {{ t('forms.mail_body') }}
                            <textarea
                                v-model="settings.notify.body"
                                rows="5"
                                maxlength="5000"
                                class="rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring"
                            />
                        </label>
                    </template>
                </div>

                <h2 class="pt-4 text-sm font-semibold">
                    {{ t('forms.confirm_title') }}
                </h2>
                <div class="grid gap-3 rounded-md border p-3">
                    <label class="flex items-center gap-2 text-sm">
                        <Checkbox
                            :model-value="settings.confirm.enabled"
                            :disabled="emailFields.length === 0"
                            @update:model-value="confirmOn($event === true)"
                        />
                        {{ t('forms.confirm_enabled') }}
                    </label>
                    <p
                        v-if="emailFields.length === 0"
                        class="text-xs text-muted-foreground"
                    >
                        {{ t('forms.confirm_no_email') }}
                    </p>
                    <template v-else-if="settings.confirm.enabled">
                        <label class="grid gap-1 text-sm">
                            {{ t('forms.confirm_field') }}
                            <NativeSelect
                                v-model="settings.confirm.field"
                                :options="
                                    emailFields.map((field) => ({
                                        value: field.key,
                                        label: field.label || field.key,
                                    }))
                                "
                            />
                        </label>
                        <label class="grid gap-1 text-sm">
                            {{ t('forms.mail_subject') }}
                            <Input
                                v-model="settings.confirm.subject"
                                maxlength="200"
                            />
                        </label>
                        <label class="grid gap-1 text-sm">
                            {{ t('forms.mail_body') }}
                            <textarea
                                v-model="settings.confirm.body"
                                rows="5"
                                maxlength="5000"
                                class="rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring"
                            />
                        </label>
                    </template>
                </div>
                <p class="text-xs text-muted-foreground">
                    {{ t('forms.placeholders', { keys: placeholders }) }}
                </p>

                <h2 class="pt-4 text-sm font-semibold">
                    {{ t('forms.newsletter.title') }}
                </h2>
                <div class="grid gap-3 rounded-md border p-3 sm:grid-cols-2">
                    <p
                        v-if="newsletterProviders.length === 0"
                        class="text-sm text-muted-foreground sm:col-span-2"
                    >
                        {{ t('forms.newsletter.no_provider') }}
                        <a
                            :href="urls.integrations"
                            class="text-primary hover:underline"
                            >{{ t('integrations.title') }}</a
                        >
                    </p>
                    <template v-else>
                        <label class="grid gap-1 text-sm">
                            {{ t('forms.newsletter.provider') }}
                            <NativeSelect
                                v-model="settings.newsletter.provider"
                                :options="[
                                    {
                                        value: '',
                                        label: t('forms.newsletter.none'),
                                    },
                                    ...newsletterProviders.map((key) => ({
                                        value: key,
                                        label: providerLabel(key),
                                    })),
                                ]"
                            />
                        </label>
                        <label
                            v-if="
                                settings.newsletter.provider &&
                                !hasNewsletterField
                            "
                            class="flex items-start gap-2 text-sm sm:col-span-2"
                        >
                            <Checkbox
                                class="mt-0.5"
                                :model-value="settings.newsletter.signup"
                                @update:model-value="
                                    settings.newsletter.signup = $event === true
                                "
                            />
                            <span>
                                {{ t('forms.newsletter.signup') }}
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{
                                        t('forms.newsletter.signup_help')
                                    }}</span
                                >
                            </span>
                        </label>
                        <label
                            v-if="settings.newsletter.provider"
                            class="grid gap-1 text-sm"
                        >
                            {{ t('forms.newsletter.list') }}
                            <NativeSelect
                                v-model="settings.newsletter.list"
                                :options="[
                                    { value: '', label: t('menus.choose') },
                                    ...lists.map((item) => ({
                                        value: item.id,
                                        label: item.name,
                                    })),
                                    ...(settings.newsletter.list &&
                                    !lists.some(
                                        (item) =>
                                            item.id ===
                                            settings.newsletter.list,
                                    )
                                        ? [
                                              {
                                                  value: settings.newsletter
                                                      .list,
                                                  label: settings.newsletter
                                                      .list,
                                              },
                                          ]
                                        : []),
                                ]"
                            />
                            <span
                                v-if="listError"
                                class="text-xs text-destructive"
                                >{{ listError }}</span
                            >
                        </label>
                        <template v-if="settings.newsletter.provider">
                            <label
                                class="flex items-center gap-2 text-sm sm:col-span-2"
                            >
                                <Checkbox
                                    :model-value="
                                        settings.newsletter.double_optin
                                    "
                                    @update:model-value="
                                        settings.newsletter.double_optin =
                                            $event === true
                                    "
                                />
                                {{ t('forms.newsletter.double_optin') }}
                            </label>
                            <p
                                v-if="
                                    ['mailerlite', 'sender'].includes(
                                        settings.newsletter.provider,
                                    )
                                "
                                class="text-xs text-muted-foreground sm:col-span-2"
                            >
                                {{ t('forms.newsletter.optin_account') }}
                            </p>
                            <label
                                v-if="
                                    settings.newsletter.provider === 'brevo' &&
                                    settings.newsletter.double_optin
                                "
                                class="grid gap-1 text-sm"
                            >
                                {{ t('forms.newsletter.template') }}
                                <Input
                                    v-model="settings.newsletter.template"
                                    inputmode="numeric"
                                />
                                <span class="text-xs text-muted-foreground">{{
                                    t('forms.newsletter.template_help')
                                }}</span>
                            </label>
                            <label
                                v-if="
                                    settings.newsletter.provider === 'mailchimp'
                                "
                                class="grid gap-1 text-sm"
                            >
                                {{ t('forms.newsletter.tags') }}
                                <Input
                                    v-model.lazy="tags"
                                    :placeholder="
                                        t('forms.newsletter.tags_example')
                                    "
                                />
                            </label>
                            <p
                                class="text-xs text-muted-foreground sm:col-span-2"
                            >
                                {{
                                    hasNewsletterField
                                        ? t('forms.newsletter.with_field')
                                        : t('forms.newsletter.without_field')
                                }}
                            </p>
                        </template>
                    </template>
                </div>
            </section>

            <aside class="space-y-2">
                <h2 class="text-sm font-semibold">
                    {{ t('forms.add_field') }}
                </h2>
                <div class="grid grid-cols-2 gap-2 lg:grid-cols-1">
                    <Button
                        v-for="type in types"
                        :key="type"
                        variant="outline"
                        class="justify-start"
                        @click="add(type)"
                    >
                        <Plus class="size-4" />{{ typeLabel(type) }}
                    </Button>
                </div>
            </aside>
        </div>
    </div>
</template>
