<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Check, Plus } from '@lucide/vue';
import { t } from '@/lib/i18n';

/**
 * The other languages of a listed item (MULTILINGUAL.md 3.): a tick opens
 * the translation, a plus makes it.
 */
const props = defineProps<{
    languages: { code: string; name: string }[];
    current: string;
    translations: Record<string, { id: string; status?: string } | string>;
    /** Where an existing translation opens. */
    editUrl: (id: string) => string;
    /** Where "make the translation" is sent. */
    translateUrl: string;
    /** Instead of opening the translation itself: the list in that language. */
    openUrl?: (code: string) => string;
}>();

const idOf = (code: string): string | null => {
    const found = props.translations[code];

    return typeof found === 'string' ? found : (found?.id ?? null);
};

function translate(code: string): void {
    router.post(props.translateUrl, { locale: code });
}
</script>

<template>
    <div class="mt-1 flex flex-wrap gap-1">
        <template
            v-for="language in languages.filter(
                (item) => item.code !== current,
            )"
            :key="language.code"
        >
            <Link
                v-if="idOf(language.code)"
                :href="
                    openUrl
                        ? openUrl(language.code)
                        : editUrl(idOf(language.code) ?? '')
                "
                class="inline-flex items-center gap-0.5 rounded border px-1.5 py-0.5 font-mono text-[11px] text-foreground uppercase hover:bg-accent"
                :title="t('translations.open', { language: language.name })"
            >
                {{ language.code }}<Check class="size-3 text-green-600" />
            </Link>
            <button
                v-else
                type="button"
                class="inline-flex items-center gap-0.5 rounded border border-dashed px-1.5 py-0.5 font-mono text-[11px] text-muted-foreground uppercase hover:bg-accent hover:text-foreground"
                :title="t('translations.create', { language: language.name })"
                @click="translate(language.code)"
            >
                {{ language.code }}<Plus class="size-3" />
            </button>
        </template>
    </div>
</template>
