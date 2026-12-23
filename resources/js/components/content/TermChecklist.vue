<script setup lang="ts">
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { matches } from '@/lib/search';
import { urls } from '@/lib/urls';
import type { TaxonomyOptions, TermOption } from '@/types/content';

const props = withDefaults(
    defineProps<{ taxonomy: TaxonomyOptions; multiple?: boolean }>(),
    { multiple: true },
);
const ids = defineModel<string[]>({ required: true });

const query = ref('');
const isSaving = ref(false);
const visible = computed(() =>
    props.taxonomy.terms.filter((term) => matches(term.name, query.value)),
);
const canAdd = computed(
    () =>
        props.taxonomy.can_create &&
        query.value.trim() !== '' &&
        !props.taxonomy.terms.some(
            (term) =>
                term.name.toLowerCase() === query.value.trim().toLowerCase(),
        ),
);

function toggle(id: string, checked: boolean): void {
    ids.value = checked
        ? [...ids.value, id]
        : ids.value.filter((item) => item !== id);
}

/** Makes a new term out of what was typed into the search. */
async function add(): Promise<void> {
    if (!canAdd.value || isSaving.value) {
        return;
    }

    isSaving.value = true;
    const result = await requestJson<TermOption>(
        'POST',
        urls.terms(props.taxonomy.key),
        { name: query.value.trim() },
    );
    isSaving.value = false;

    if (result.ok) {
        // The list is shared by every field that uses this taxonomy.
        // oxlint-disable-next-line vue/no-mutating-props
        props.taxonomy.terms.push(result.data);
        ids.value = [...ids.value, result.data.id];
        query.value = '';
    } else {
        toast.error(Object.values(result.errors)[0]?.[0] ?? '');
    }
}
</script>

<template>
    <NativeSelect
        v-if="!multiple"
        :aria-label="taxonomy.singular"
        :model-value="ids[0] ?? ''"
        :options="[
            { value: '', label: t('common.none') },
            ...taxonomy.terms.map((term) => ({
                value: term.id,
                label: '– '.repeat(term.depth) + term.name,
            })),
        ]"
        @update:model-value="(id) => (ids = id ? [String(id)] : [])"
    />
    <div v-else class="space-y-2">
        <div class="flex gap-2">
            <Input
                v-model="query"
                type="search"
                :placeholder="t('common.search')"
                :aria-label="`${t('common.search')}: ${taxonomy.plural}`"
                class="h-8"
                @keydown.enter.prevent="add"
            />
            <Button
                v-if="canAdd"
                type="button"
                variant="outline"
                size="sm"
                :disabled="isSaving"
                @click="add"
            >
                {{ t('common.add') }}
            </Button>
        </div>
        <div
            v-if="visible.length"
            class="max-h-52 space-y-2.5 overflow-y-auto rounded-md border p-3"
        >
            <Label
                v-for="term in visible"
                :key="term.id"
                class="flex items-center gap-2 font-normal"
                :style="{ marginLeft: `${term.depth * 1.25}rem` }"
            >
                <Checkbox
                    :model-value="ids.includes(term.id)"
                    @update:model-value="
                        (checked) => toggle(term.id, checked === true)
                    "
                />
                {{ term.name }}
            </Label>
        </div>
    </div>
</template>
