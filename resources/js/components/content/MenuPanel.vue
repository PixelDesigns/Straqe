<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

/** "Menübe" (M11.2): put the entry into a menu without leaving the editor. */
type Menu = {
    id: string;
    name: string;
    contains: boolean;
    items: { id: string; label: string; depth: number }[];
};

const props = defineProps<{ menus: Menu[]; entryId: string }>();

const menuId = ref(props.menus[0]?.id ?? '');
const parentId = ref('');
const busy = ref(false);
const menu = computed(() =>
    props.menus.find((item) => item.id === menuId.value),
);
const already = computed(() =>
    props.menus.filter((item) => item.contains).map((item) => item.name),
);

watch(menuId, () => (parentId.value = ''));

function add(): void {
    busy.value = true;
    router.post(
        `${urls.menus}/${menuId.value}/entries`,
        { entry_id: props.entryId, parent_id: parentId.value || null },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
}
</script>

<template>
    <section class="space-y-3 rounded-lg border p-4">
        <h2 class="text-sm font-semibold">{{ t('editor.menu.title') }}</h2>
        <p v-if="already.length" class="text-xs text-muted-foreground">
            {{ t('editor.menu.already', { names: already.join(', ') }) }}
        </p>
        <NativeSelect
            v-if="menus.length > 1"
            v-model="menuId"
            :aria-label="t('editor.menu.menu')"
            :options="
                menus.map((item) => ({ value: item.id, label: item.name }))
            "
        />
        <NativeSelect
            v-model="parentId"
            :aria-label="t('editor.menu.parent')"
            :options="[
                { value: '', label: t('editor.menu.top') },
                ...(menu?.items ?? [])
                    .filter((item) => item.depth < 3)
                    .map((item) => ({
                        value: item.id,
                        label: t('editor.menu.under', {
                            label: '– '.repeat(item.depth - 1) + item.label,
                        }),
                    })),
            ]"
        />
        <div class="flex items-center justify-between gap-2">
            <Button
                type="button"
                size="sm"
                variant="outline"
                :disabled="busy || !menuId"
                @click="add"
            >
                {{ t('editor.menu.add') }}
            </Button>
            <Link
                :href="`${urls.menus}?menu=${menuId}`"
                class="text-xs text-muted-foreground underline-offset-4 hover:underline"
            >
                {{ t('editor.menu.manage') }}
            </Link>
        </div>
    </section>
</template>
