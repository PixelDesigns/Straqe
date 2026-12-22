<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { onMounted, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import MediaPicker from '@/components/media/MediaPicker.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { MediaSummary } from '@/types/media';

/** Settings → E-mail: the look every outgoing mail shares, with a preview. */
const props = defineProps<{
    look: { brand_color: string; logo: string; footer: string };
}>();

const appearance = ref({ ...props.look });
const appearanceErrors = ref<Record<string, string>>({});
const savingLook = ref(false);
const picking = ref(false);
// A new address each save: the frame shows the saved look.
const previewKey = ref(0);
const previewHtml = ref('');

async function loadPreview(): Promise<void> {
    const response = await fetch(urls.siteMailPreview, {
        headers: { Accept: 'text/html' },
    });
    previewHtml.value = response.ok ? await response.text() : '';
}

onMounted(loadPreview);
watch(previewKey, loadPreview);

function pickLogo(items: MediaSummary[]): void {
    appearance.value.logo = items[0]?.url ?? appearance.value.logo;
}

function saveLook(): void {
    savingLook.value = true;
    router.put(
        urls.siteMailLook,
        { ...appearance.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                previewKey.value++;
                appearanceErrors.value = {};
            },
            onError: (errors) => (appearanceErrors.value = errors),
            onFinish: () => (savingLook.value = false),
        },
    );
}
</script>

<template>
    <form class="space-y-6" @submit.prevent="saveLook">
        <Heading
            variant="small"
            :title="t('site.mail_look_title')"
            :description="t('site.mail_look_description')"
        />
        <div class="grid gap-2">
            <label for="mail-logo" class="text-sm font-medium">{{
                t('site.mail_logo')
            }}</label>
            <div class="flex gap-2">
                <Input
                    id="mail-logo"
                    v-model="appearance.logo"
                    placeholder="https://"
                    aria-describedby="mail-logo-help"
                />
                <Button type="button" variant="outline" @click="picking = true">
                    {{ t('site.mail_logo_pick') }}
                </Button>
            </div>
            <p id="mail-logo-help" class="text-sm text-muted-foreground">
                {{ t('site.mail_logo_help') }}
            </p>
            <p v-if="appearanceErrors.logo" class="text-sm text-destructive">
                {{ appearanceErrors.logo }}
            </p>
        </div>
        <div class="grid gap-2">
            <label for="mail-color" class="text-sm font-medium">{{
                t('site.mail_brand_color')
            }}</label>
            <div class="flex items-center gap-2">
                <input
                    v-model="appearance.brand_color"
                    type="color"
                    class="h-9 w-12 cursor-pointer rounded-md border border-input bg-background p-1"
                    :aria-label="t('site.mail_brand_color')"
                />
                <Input
                    id="mail-color"
                    v-model="appearance.brand_color"
                    class="w-32 font-mono"
                    aria-describedby="mail-color-help"
                />
            </div>
            <p id="mail-color-help" class="text-sm text-muted-foreground">
                {{ t('site.mail_brand_color_help') }}
            </p>
            <p
                v-if="appearanceErrors.brand_color"
                class="text-sm text-destructive"
            >
                {{ appearanceErrors.brand_color }}
            </p>
        </div>
        <div class="grid gap-2">
            <label for="mail-footer" class="text-sm font-medium">{{
                t('site.mail_footer')
            }}</label>
            <textarea
                id="mail-footer"
                v-model="appearance.footer"
                rows="3"
                maxlength="500"
                aria-describedby="mail-footer-help"
                class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            />
            <p id="mail-footer-help" class="text-sm text-muted-foreground">
                {{ t('site.mail_footer_help') }}
            </p>
        </div>
        <Button type="submit" :disabled="savingLook">
            {{ t('common.save') }}
        </Button>
        <div class="overflow-hidden rounded-xl border">
            <p
                class="border-b bg-muted px-3 py-2 text-xs text-muted-foreground"
            >
                {{ t('site.mail_preview') }}
            </p>
            <iframe
                :srcdoc="previewHtml"
                :title="t('site.mail_preview')"
                sandbox=""
                class="h-[28rem] w-full bg-white"
            />
        </div>
        <MediaPicker
            v-model:open="picking"
            :accept="['image']"
            @pick="pickLogo"
        />
    </form>
</template>
