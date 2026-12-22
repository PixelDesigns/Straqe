<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { CircleCheck, CircleDashed } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { requestJson } from '@/lib/http';
import { t, type TranslationKey } from '@/lib/i18n';
import { urls } from '@/lib/urls';

const props = defineProps<{
    providers: { key: string; configured: boolean }[];
    captcha: {
        provider: string;
        site_key: string;
        has_secret: boolean;
        score: number;
    };
    captchaProviders: string[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: t('integrations.title'), href: urls.integrations },
        ],
    },
});

const keys = ref<Record<string, string>>(
    Object.fromEntries(props.providers.map((item) => [item.key, ''])),
);
const captcha = ref({
    provider: props.captcha.provider,
    site_key: props.captcha.site_key,
    secret: '',
    score: props.captcha.score,
});
const savingCaptcha = ref(false);
const page = usePage();
const errors = computed(() => page.props.errors as Record<string, string>);
/** The saved secret belongs to the saved service. */
const keepsSecret = computed(
    () =>
        props.captcha.has_secret &&
        captcha.value.provider === props.captcha.provider,
);

function saveCaptcha(): void {
    savingCaptcha.value = true;
    router.put(
        urls.integrations,
        { captcha: captcha.value },
        {
            preserveScroll: true,
            onSuccess: () => (captcha.value.secret = ''),
            onFinish: () => (savingCaptcha.value = false),
        },
    );
}

const results = ref<Record<string, { ok: boolean; text: string }>>({});
const saving = ref(false);
const label = (key: string): string =>
    t(`integrations.providers.${key}` as TranslationKey);
const help = (key: string): string =>
    t(`integrations.help.${key}` as TranslationKey);

function save(remove: string[] = []): void {
    saving.value = true;
    router.put(
        urls.integrations,
        { keys: keys.value, remove },
        {
            preserveScroll: true,
            onSuccess: () => {
                keys.value = Object.fromEntries(
                    props.providers.map((item) => [item.key, '']),
                );
            },
            onFinish: () => (saving.value = false),
        },
    );
}

async function test(provider: string): Promise<void> {
    const result = await requestJson<{ lists?: unknown[]; message?: string }>(
        'GET',
        urls.newsletterLists(provider),
    );
    results.value[provider] = result.ok
        ? {
              ok: true,
              text: t('integrations.tested', {
                  count: String(result.data.lists?.length ?? 0),
              }),
          }
        : { ok: false, text: result.message ?? t('integrations.failed') };
}
</script>

<template>
    <div class="max-w-3xl space-y-6 px-4 py-6">
        <PageHeader
            :title="t('integrations.title')"
            :description="t('integrations.description')"
        />

        <h2 class="pt-2 text-sm font-semibold">
            {{ t('integrations.newsletter') }}
        </h2>
        <section
            v-for="provider in providers"
            :key="provider.key"
            class="space-y-3 rounded-xl border bg-card p-5"
        >
            <div class="flex items-center gap-2">
                <component
                    :is="provider.configured ? CircleCheck : CircleDashed"
                    class="size-4"
                    :class="
                        provider.configured
                            ? 'text-green-600'
                            : 'text-muted-foreground'
                    "
                />
                <h2 class="font-medium">{{ label(provider.key) }}</h2>
                <span class="text-xs text-muted-foreground">{{
                    provider.configured
                        ? t('integrations.configured')
                        : t('integrations.not_configured')
                }}</span>
            </div>
            <p class="text-sm text-muted-foreground">
                {{ help(provider.key) }}
            </p>
            <div class="flex flex-wrap gap-2">
                <Input
                    v-model="keys[provider.key]"
                    type="password"
                    autocomplete="off"
                    class="min-w-64 flex-1 font-mono"
                    :placeholder="
                        provider.configured
                            ? t('integrations.key_kept')
                            : t('integrations.key')
                    "
                    :aria-label="`${label(provider.key)} – ${t('integrations.key')}`"
                />
                <Button
                    v-if="provider.configured"
                    variant="outline"
                    @click="test(provider.key)"
                >
                    {{ t('integrations.test') }}
                </Button>
                <Button
                    v-if="provider.configured"
                    variant="ghost"
                    @click="save([provider.key])"
                >
                    {{ t('integrations.remove') }}
                </Button>
            </div>
            <p
                v-if="results[provider.key]"
                class="text-sm"
                :class="
                    results[provider.key].ok
                        ? 'text-green-700 dark:text-green-400'
                        : 'text-destructive'
                "
                role="status"
            >
                {{ results[provider.key].text }}
            </p>
        </section>

        <div class="flex justify-end">
            <Button
                :disabled="
                    saving ||
                    Object.values(keys).every((value) => !value.trim())
                "
                @click="save()"
            >
                {{ t('common.save') }}
            </Button>
        </div>

        <!-- For forms that still get spam; switched on form by form. -->
        <form
            class="space-y-4 rounded-xl border bg-card p-5"
            @submit.prevent="saveCaptcha"
        >
            <div>
                <h2 class="font-medium">
                    {{ t('integrations.captcha.title') }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{ t('integrations.captcha.description') }}
                </p>
            </div>
            <FormField
                :label="t('integrations.captcha.provider')"
                :error="errors['captcha.provider']"
                v-slot="{ field }"
            >
                <NativeSelect
                    v-bind="field"
                    v-model="captcha.provider"
                    :options="[
                        { value: '', label: t('integrations.captcha.none') },
                        ...captchaProviders.map((key) => ({
                            value: key,
                            label: t(
                                `integrations.captcha.providers.${key}` as TranslationKey,
                            ),
                        })),
                    ]"
                />
            </FormField>
            <template v-if="captcha.provider">
                <p
                    v-if="captcha.provider.startsWith('recaptcha')"
                    class="text-sm text-muted-foreground"
                >
                    {{ t('integrations.captcha.google') }}
                </p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField
                        :label="t('integrations.captcha.site_key')"
                        :error="errors['captcha.site_key']"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="captcha.site_key"
                            required
                            autocomplete="off"
                            class="font-mono"
                        />
                    </FormField>
                    <FormField
                        :label="t('integrations.captcha.secret')"
                        :help="
                            keepsSecret ? t('integrations.key_kept') : undefined
                        "
                        :error="errors['captcha.secret']"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="captcha.secret"
                            type="password"
                            :required="!keepsSecret"
                            autocomplete="new-password"
                            class="font-mono"
                        />
                    </FormField>
                </div>
                <FormField
                    v-if="captcha.provider === 'recaptcha_v3'"
                    :label="t('integrations.captcha.score')"
                    :help="t('integrations.captcha.score_help')"
                    :error="errors['captcha.score']"
                    class="max-w-xs"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model.number="captcha.score"
                        type="number"
                        min="0.1"
                        max="0.9"
                        step="0.1"
                    />
                </FormField>
            </template>
            <div class="flex justify-end">
                <Button type="submit" :disabled="savingCaptcha">
                    {{ t('common.save') }}
                </Button>
            </div>
        </form>
    </div>
</template>
