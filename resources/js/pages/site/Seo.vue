<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import FormField from '@/components/FormField.vue';
import MediaPicker from '@/components/media/MediaPicker.vue';
import MediaThumb from '@/components/media/MediaThumb.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { MediaSummary } from '@/types/media';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('seo_settings.title'), href: urls.siteSeo }],
    },
});

type Values = {
    description: string;
    image: string;
    logo: string;
    icon: string;
    hidden: boolean;
    ai_training: boolean;
    llms_txt: boolean;
};

const props = defineProps<{
    values: Values;
    media: Record<string, MediaSummary>;
}>();

const form = useForm<Values>({ ...props.values });
const media = ref<Record<string, MediaSummary>>(
    Array.isArray(props.media) ? {} : { ...props.media },
);
const picking = ref<'image' | 'logo' | 'icon' | null>(null);

function picked([item]: MediaSummary[]): void {
    if (item && picking.value) {
        media.value[item.id] = item;
        form[picking.value] = item.id;
    }
}
</script>

<template>
    <form
        class="max-w-2xl space-y-6 px-4 py-6"
        @submit.prevent="form.put(urls.siteSeo)"
    >
        <PageHeader
            :title="t('seo_settings.title')"
            :description="t('seo_settings.description')"
        />
        <FormField
            :label="t('seo_settings.site_description')"
            :help="t('seo_settings.site_description_help')"
            :error="form.errors.description"
            v-slot="{ field }"
        >
            <textarea
                v-bind="field"
                v-model="form.description"
                rows="3"
                maxlength="320"
                class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            />
        </FormField>
        <div
            v-for="key in ['image', 'logo', 'icon'] as const"
            :key="key"
            class="grid gap-1.5"
        >
            <span class="text-sm font-medium">{{
                t(`seo_settings.${key}`)
            }}</span>
            <div class="flex items-center gap-3">
                <div
                    class="flex h-16 w-28 shrink-0 items-center justify-center overflow-hidden rounded-md border bg-muted"
                >
                    <MediaThumb
                        v-if="form[key] && media[form[key]]"
                        :item="media[form[key]]"
                        :contain="key !== 'image'"
                    />
                </div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    @click="picking = key"
                >
                    {{ t(form[key] ? 'seo.change_image' : 'seo.choose_image') }}
                </Button>
                <Button
                    v-if="form[key]"
                    type="button"
                    variant="ghost"
                    size="sm"
                    @click="form[key] = ''"
                >
                    {{ t('seo.remove_image') }}
                </Button>
            </div>
            <p class="text-xs text-muted-foreground">
                {{ t(`seo_settings.${key}_help`) }}
            </p>
        </div>
        <label
            v-for="key in ['hidden', 'ai_training', 'llms_txt'] as const"
            :key="key"
            class="flex items-start gap-2 text-sm"
        >
            <Checkbox
                class="mt-0.5"
                :model-value="form[key]"
                :disabled="key !== 'hidden' && form.hidden"
                @update:model-value="form[key] = $event === true"
            />
            <span>
                {{ t(`seo_settings.${key}`) }}
                <span class="block text-xs text-muted-foreground">{{
                    t(`seo_settings.${key}_help`)
                }}</span>
            </span>
        </label>
        <Button type="submit" :disabled="form.processing">
            {{ t('common.save') }}
        </Button>
        <MediaPicker
            :open="picking !== null"
            :accept="['image']"
            @update:open="(open: boolean) => !open && (picking = null)"
            @pick="picked"
        />
    </form>
</template>
