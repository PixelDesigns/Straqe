<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { CircleCheck } from '@lucide/vue';
import { ref } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

const props = defineProps<{ propertyId: string; account: string | null }>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('analytics.title'), href: urls.analytics }],
    },
});

const form = useForm({
    property_id: props.propertyId,
    credentials: '',
    remove: false,
});
const result = ref<{ ok: boolean; text: string } | null>(null);
const checking = ref(false);

function save(): void {
    form.put(urls.analytics, {
        preserveScroll: true,
        onSuccess: () => form.reset('credentials', 'remove'),
    });
}

function remove(): void {
    form.remove = true;
    save();
}

async function check(): Promise<void> {
    checking.value = true;
    const response = await requestJson<{ ok: boolean; message: string }>(
        'POST',
        urls.analyticsCheck,
    );
    checking.value = false;
    result.value = response.ok
        ? { ok: true, text: response.data.message }
        : { ok: false, text: response.message ?? t('integrations.failed') };
}
</script>

<template>
    <form class="max-w-3xl space-y-6 px-4 py-6" @submit.prevent="save">
        <PageHeader
            :title="t('analytics.title')"
            :description="t('analytics.description')"
        />

        <section class="space-y-4 rounded-xl border bg-card p-5">
            <label class="grid gap-1 text-sm sm:max-w-xs">
                {{ t('analytics.property') }}
                <Input
                    v-model="form.property_id"
                    inputmode="numeric"
                    placeholder="123456789"
                    class="font-mono"
                />
                <span class="text-xs text-muted-foreground">{{
                    t('analytics.property_help')
                }}</span>
                <span
                    v-if="form.errors.property_id"
                    class="text-xs text-destructive"
                    >{{ form.errors.property_id }}</span
                >
            </label>

            <div class="grid gap-1 text-sm">
                <span>{{ t('analytics.key') }}</span>
                <p
                    v-if="account"
                    class="flex items-center gap-2 text-sm text-muted-foreground"
                >
                    <CircleCheck class="size-4 text-green-600" />
                    {{ t('analytics.key_set', { account }) }}
                </p>
                <textarea
                    v-model="form.credentials"
                    :aria-label="t('analytics.key')"
                    rows="5"
                    spellcheck="false"
                    autocomplete="off"
                    :placeholder="
                        account
                            ? t('analytics.key_replace')
                            : '{ &quot;type&quot;: &quot;service_account&quot;, … }'
                    "
                    class="w-full rounded-md border border-input bg-background px-3 py-2 font-mono text-xs shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring"
                />
                <span
                    v-if="form.errors.credentials"
                    class="text-xs text-destructive"
                    >{{ form.errors.credentials }}</span
                >
            </div>

            <div class="flex flex-wrap gap-2">
                <Button type="submit" :disabled="form.processing">{{
                    t('common.save')
                }}</Button>
                <Button
                    v-if="account && propertyId"
                    type="button"
                    variant="outline"
                    :disabled="checking"
                    @click="check"
                    >{{ t('integrations.test') }}</Button
                >
                <Button
                    v-if="account"
                    type="button"
                    variant="ghost"
                    @click="remove"
                    >{{ t('integrations.remove') }}</Button
                >
            </div>
            <p
                v-if="result"
                role="status"
                class="text-sm"
                :class="
                    result.ok
                        ? 'text-green-700 dark:text-green-400'
                        : 'text-destructive'
                "
            >
                {{ result.text }}
            </p>
        </section>

        <section class="space-y-3 rounded-xl border bg-card p-5 text-sm">
            <h2 class="font-medium">{{ t('analytics.how') }}</h2>
            <ol class="list-decimal space-y-2 pl-5 text-muted-foreground">
                <li>{{ t('analytics.steps.project') }}</li>
                <li>{{ t('analytics.steps.api') }}</li>
                <li>{{ t('analytics.steps.account') }}</li>
                <li>{{ t('analytics.steps.key') }}</li>
                <li>{{ t('analytics.steps.access') }}</li>
                <li>{{ t('analytics.steps.property') }}</li>
            </ol>
        </section>
    </form>
</template>
