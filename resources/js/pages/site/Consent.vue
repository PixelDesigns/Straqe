<script setup lang="ts">
import { ShieldCheck } from '@lucide/vue';
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import EntryPicker from '@/components/content/EntryPicker.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { EntryOption } from '@/types/content';

type Texts = Record<string, { title: string; text: string }>;

const props = defineProps<{
    values: {
        ga4: string;
        gtm: string;
        meta_pixel: string;
        mode: 'basic' | 'advanced';
        events: boolean;
        always: boolean;
        custom_code: string;
        custom_category: 'statistics' | 'marketing';
        gtm_category: 'statistics' | 'marketing' | 'any';
        privacy_page: string | null;
        texts: Texts;
    };
    privacyPage: { id: string; title: string; type: string } | null;
    languages: { code: string; name: string }[];
    defaults: Texts;
    canCode: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('consent.title'), href: urls.consent }],
    },
});

const form = useForm({
    ...props.values,
    texts: Object.fromEntries(
        props.languages.map((language) => [
            language.code,
            {
                title: props.values.texts[language.code]?.title ?? '',
                text: props.values.texts[language.code]?.text ?? '',
            },
        ]),
    ) as Texts,
});
const privacyTitle = ref(props.privacyPage?.title ?? '');
const picking = ref(false);

function pickPrivacy(entry: EntryOption): void {
    form.privacy_page = entry.id;
    privacyTitle.value = entry.title;
}

const textareaClass =
    'w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring';

function save(): void {
    form.put(urls.consent, { preserveScroll: true });
}
</script>

<template>
    <form class="max-w-3xl space-y-6 px-4 py-6" @submit.prevent="save">
        <PageHeader
            :title="t('consent.title')"
            :description="t('consent.description')"
        />

        <section class="space-y-4 rounded-xl border bg-card p-5">
            <h2 class="font-medium">{{ t('consent.codes') }}</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                <label class="grid gap-1 text-sm">
                    Google Analytics 4
                    <Input
                        v-model="form.ga4"
                        placeholder="G-XXXXXXXXXX"
                        class="font-mono"
                    />
                    <span
                        v-if="form.errors.ga4"
                        class="text-xs text-destructive"
                        >{{ form.errors.ga4 }}</span
                    >
                </label>
                <label class="grid gap-1 text-sm">
                    Google Tag Manager
                    <Input
                        v-model="form.gtm"
                        :disabled="!canCode"
                        placeholder="GTM-XXXXXXX"
                        class="font-mono"
                    />
                    <span
                        v-if="form.errors.gtm"
                        class="text-xs text-destructive"
                        >{{ form.errors.gtm }}</span
                    >
                    <span
                        v-if="!canCode"
                        class="text-xs text-muted-foreground"
                        >{{ t('consent.gtm_developer') }}</span
                    >
                </label>
                <label v-if="form.gtm" class="grid gap-1 text-sm">
                    {{ t('consent.gtm_category') }}
                    <NativeSelect
                        v-model="form.gtm_category"
                        :options="[
                            {
                                value: 'marketing',
                                label: t('consent.categories.marketing'),
                            },
                            {
                                value: 'statistics',
                                label: t('consent.categories.statistics'),
                            },
                            {
                                value: 'any',
                                label: t('consent.categories.any'),
                            },
                        ]"
                    />
                    <span class="text-xs text-muted-foreground">{{
                        t('consent.gtm_category_help')
                    }}</span>
                </label>
                <label class="grid gap-1 text-sm">
                    Meta Pixel
                    <Input
                        v-model="form.meta_pixel"
                        inputmode="numeric"
                        placeholder="123456789012345"
                        class="font-mono"
                    />
                    <span
                        v-if="form.errors.meta_pixel"
                        class="text-xs text-destructive"
                        >{{ form.errors.meta_pixel }}</span
                    >
                </label>
            </div>
            <label class="grid gap-1 text-sm">
                {{ t('consent.mode') }}
                <NativeSelect
                    v-model="form.mode"
                    :options="[
                        { value: 'basic', label: t('consent.modes.basic') },
                        {
                            value: 'advanced',
                            label: t('consent.modes.advanced'),
                        },
                    ]"
                />
                <span class="text-xs text-muted-foreground">{{
                    t('consent.mode_help')
                }}</span>
            </label>
            <div class="space-y-1.5 rounded-md bg-muted/60 p-3 text-xs">
                <p
                    class="flex items-center gap-1.5 font-medium text-foreground"
                >
                    <ShieldCheck class="size-4 text-green-600" />
                    {{ t('consent.gcm_title') }}
                </p>
                <p class="text-muted-foreground">{{ t('consent.gcm_text') }}</p>
                <ul
                    class="space-y-0.5 font-mono text-[11px] text-muted-foreground"
                >
                    <li>{{ t('consent.gcm_statistics') }}</li>
                    <li>{{ t('consent.gcm_marketing') }}</li>
                    <li>{{ t('consent.gcm_always') }}</li>
                </ul>
                <p class="text-muted-foreground">
                    {{ t('consent.gcm_event') }}
                </p>
            </div>
            <label
                v-if="form.ga4 || form.gtm || form.meta_pixel"
                class="flex items-start gap-2 text-sm"
            >
                <Checkbox
                    class="mt-0.5"
                    :model-value="form.events"
                    @update:model-value="form.events = $event === true"
                />
                <span class="grid gap-1">
                    {{ t('consent.events') }}
                    <span class="text-xs text-muted-foreground">{{
                        t('consent.events_help')
                    }}</span>
                </span>
            </label>
            <label class="flex items-center gap-2 text-sm">
                <Checkbox
                    :model-value="form.always"
                    @update:model-value="form.always = $event === true"
                />
                {{ t('consent.always') }}
            </label>
        </section>

        <section class="space-y-4 rounded-xl border bg-card p-5">
            <h2 class="font-medium">{{ t('consent.banner') }}</h2>
            <div class="grid gap-2 text-sm">
                {{ t('consent.privacy') }}
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        class="min-w-0 flex-1 truncate"
                        :class="{ 'text-muted-foreground': !form.privacy_page }"
                        >{{
                            form.privacy_page
                                ? privacyTitle
                                : t('consent.privacy_none')
                        }}</span
                    >
                    <Button
                        type="button"
                        variant="outline"
                        @click="picking = true"
                        >{{ t('consent.privacy_pick') }}</Button
                    >
                    <Button
                        v-if="form.privacy_page"
                        type="button"
                        variant="ghost"
                        @click="form.privacy_page = null"
                        >{{ t('common.delete') }}</Button
                    >
                </div>
            </div>
            <div
                v-for="language in languages"
                :key="language.code"
                class="grid gap-2 rounded-md border p-3"
            >
                <p class="text-sm font-medium">{{ language.name }}</p>
                <label class="grid gap-1 text-sm">
                    {{ t('consent.banner_title') }}
                    <Input
                        v-model="form.texts[language.code].title"
                        maxlength="120"
                        :placeholder="defaults[language.code]?.title"
                    />
                </label>
                <label class="grid gap-1 text-sm">
                    {{ t('consent.banner_text') }}
                    <textarea
                        v-model="form.texts[language.code].text"
                        rows="3"
                        maxlength="1000"
                        :placeholder="defaults[language.code]?.text"
                        :class="textareaClass"
                    />
                </label>
            </div>
            <p class="text-xs text-muted-foreground">
                {{ t('consent.banner_help') }}
            </p>
        </section>

        <section v-if="canCode" class="space-y-4 rounded-xl border bg-card p-5">
            <h2 class="font-medium">{{ t('consent.custom') }}</h2>
            <p class="text-sm text-muted-foreground">
                {{ t('consent.custom_help') }}
            </p>
            <textarea
                v-model="form.custom_code"
                :aria-label="t('consent.custom')"
                rows="6"
                :class="[textareaClass, 'font-mono']"
                spellcheck="false"
            />
            <label class="grid gap-1 text-sm sm:max-w-xs">
                {{ t('consent.custom_category') }}
                <NativeSelect
                    v-model="form.custom_category"
                    :options="[
                        {
                            value: 'statistics',
                            label: t('consent.categories.statistics'),
                        },
                        {
                            value: 'marketing',
                            label: t('consent.categories.marketing'),
                        },
                    ]"
                />
            </label>
        </section>

        <div class="flex justify-end">
            <Button type="submit" :disabled="form.processing">{{
                t('common.save')
            }}</Button>
        </div>
        <EntryPicker
            v-model:open="picking"
            :types="['page']"
            @pick="pickPrivacy"
        />
    </form>
</template>
