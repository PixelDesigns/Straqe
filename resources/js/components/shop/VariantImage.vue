<script setup lang="ts">
import { ImagePlus, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import MediaPicker from '@/components/media/MediaPicker.vue';
import { useEditorContext } from '@/composables/useEditorContext';
import { t } from '@/lib/i18n';

defineProps<{ label: string }>();
const model = defineModel<string | null>({ required: true });

const context = useEditorContext();
const open = ref(false);
const item = computed(() =>
    model.value === null ? null : (context.media[model.value] ?? null),
);
</script>

<template>
    <div class="relative size-9">
        <button
            type="button"
            class="flex size-9 items-center justify-center overflow-hidden rounded-md border text-muted-foreground hover:bg-accent"
            :aria-label="`${t('shop.image')}: ${label}`"
            @click="open = true"
        >
            <img
                v-if="item?.thumb"
                :src="item.thumb"
                :alt="item.name"
                class="size-full object-cover"
            />
            <ImagePlus v-else class="size-4" />
        </button>
        <button
            v-if="model !== null"
            type="button"
            class="absolute -top-1.5 -right-1.5 rounded-full border bg-background p-0.5"
            :aria-label="`${t('common.remove')}: ${t('shop.image')}, ${label}`"
            @click="model = null"
        >
            <X class="size-3" />
        </button>
        <MediaPicker
            v-model:open="open"
            :accept="['image']"
            @pick="
                (items) => {
                    items.forEach((picked) => {
                        context.media[picked.id] = picked;
                        model = picked.id;
                    });
                }
            "
        />
    </div>
</template>
