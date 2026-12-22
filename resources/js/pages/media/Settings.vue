<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import FormField from '@/components/FormField.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { MediaKind } from '@/types/media';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: t('media_settings.title'), href: urls.siteMedia },
        ],
    },
});

const props = defineProps<{
    values: { allowed_types: string[]; max_upload_mb: number };
    types: { extension: string; kind: MediaKind }[];
    server: {
        driver: string;
        formats: string[];
        upload_max_filesize: string;
        post_max_size: string;
        memory_limit: string;
        sizes: {
            name: string;
            width: number;
            height: number | null;
            crop: boolean;
        }[];
        max_dimension: number;
    };
    limit: number;
}>();
const form = useForm({ ...props.values });

const groups = computed(() =>
    (['image', 'document', 'video', 'audio'] as const).map((kind) => ({
        kind,
        types: props.types.filter((type) => type.kind === kind),
    })),
);

function toggle(extension: string, on: boolean): void {
    form.allowed_types = on
        ? [...form.allowed_types, extension]
        : form.allowed_types.filter((item) => item !== extension);
}
</script>

<template>
    <form
        class="max-w-2xl space-y-8 px-4 py-6"
        @submit.prevent="form.put(urls.siteMedia)"
    >
        <PageHeader
            :title="t('media_settings.title')"
            :description="t('media_settings.description')"
        />

        <fieldset class="space-y-3">
            <legend class="mb-2 text-sm font-medium">
                {{ t('media_settings.allowed_types') }}
            </legend>
            <div v-for="group in groups" :key="group.kind" class="space-y-1.5">
                <p class="text-sm text-muted-foreground">
                    {{ t(`media.kinds.${group.kind}`) }}
                </p>
                <div class="flex flex-wrap gap-x-5 gap-y-2">
                    <label
                        v-for="type in group.types"
                        :key="type.extension"
                        class="flex items-center gap-2 text-sm uppercase"
                    >
                        <Checkbox
                            :model-value="
                                form.allowed_types.includes(type.extension)
                            "
                            @update:model-value="
                                (on) => toggle(type.extension, on === true)
                            "
                        />
                        {{ type.extension }}
                    </label>
                </div>
            </div>
            <p class="text-sm text-muted-foreground">
                {{ t('media_settings.allowed_help') }}
            </p>
            <InputError :message="form.errors.allowed_types" />
        </fieldset>

        <FormField
            :label="t('media_settings.max_upload')"
            :help="t('media_settings.max_upload_help')"
            :error="form.errors.max_upload_mb"
            v-slot="{ field }"
        >
            <Input
                v-bind="field"
                v-model="form.max_upload_mb"
                type="number"
                min="1"
                :max="limit"
                required
                class="max-w-40"
            />
        </FormField>

        <Button type="submit" :disabled="form.processing">
            {{ t('common.save') }}
        </Button>

        <section class="space-y-2 border-t pt-6 text-sm">
            <h2 class="font-medium">{{ t('media_settings.server') }}</h2>
            <p>
                {{ t('media_settings.driver') }}: {{ server.driver }} ·
                {{ t('media_settings.formats') }}:
                {{ server.formats.join(', ').toUpperCase() }}
            </p>
            <p class="text-muted-foreground">
                {{
                    t('media_settings.php_limits', {
                        upload: server.upload_max_filesize,
                        post: server.post_max_size,
                        memory: server.memory_limit,
                    })
                }}
            </p>
            <p class="text-muted-foreground">
                {{
                    t('media_settings.max_dimension', {
                        px: server.max_dimension,
                    })
                }}
            </p>
            <h3 class="pt-2 font-medium">{{ t('media_settings.sizes') }}</h3>
            <ul class="flex flex-wrap gap-1.5">
                <li v-for="size in server.sizes" :key="size.name">
                    <Badge variant="outline">
                        {{ size.name }}: {{ size.width
                        }}{{ size.height ? ` × ${size.height}` : '' }} ({{
                            t(
                                size.crop
                                    ? 'media_settings.crop'
                                    : 'media_settings.proportional',
                            )
                        }})
                    </Badge>
                </li>
            </ul>
        </section>
    </form>
</template>
