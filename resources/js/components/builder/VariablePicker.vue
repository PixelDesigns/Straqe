<script setup lang="ts">
import { Check, Search } from '@lucide/vue';
import {
    PopoverContent,
    PopoverPortal,
    PopoverRoot,
    PopoverTrigger,
} from 'reka-ui';
import { computed, nextTick, ref, watch } from 'vue';
import { searchVariables, shortValue } from '@/builder/variables';
import type { VariableChoices } from '@/builder/variables';
import { t } from '@/lib/i18n';
import VariableIcon from './VariableIcon.vue';

/**
 * The variables of the design to choose from: an icon at the end of a field
 * that opens a searchable list with each one's name and value.
 */
const props = defineProps<{
    choices: VariableChoices;
    /** The value of the field now. */
    current: string;
    /** The field's name, for the button's label. */
    label: string;
}>();
const emit = defineEmits<{ pick: [value: string] }>();

const open = ref(false);
const query = ref('');
const list = ref<HTMLElement | null>(null);
const found = computed(() => searchVariables(props.choices, query.value));
const bound = computed(() => props.current.includes('var(--'));
const hasColor = computed(() =>
    props.choices.some((group) => group.group === 'color'),
);

watch(open, async (now) => {
    if (now) {
        query.value = '';
        await nextTick();
        list.value
            ?.querySelector('[aria-selected="true"]')
            ?.scrollIntoView({ block: 'nearest' });
    }
});

function pick(value: string): void {
    emit('pick', value);
    open.value = false;
}

/** Arrows walk between the search box and the rows; Enter in the box takes the first one. */
function walk(event: KeyboardEvent): void {
    const rows = [
        ...(list.value?.querySelectorAll<HTMLElement>('[role=option]') ?? []),
    ];
    const at = rows.indexOf(event.target as HTMLElement);

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        rows[Math.min(at + 1, rows.length - 1)]?.focus();
    } else if (event.key === 'ArrowUp' && at >= 0) {
        event.preventDefault();

        if (at === 0) {
            (event.currentTarget as HTMLElement)
                .querySelector('input')
                ?.focus();
        } else {
            rows[at - 1].focus();
        }
    } else if (event.key === 'Enter' && at < 0) {
        event.preventDefault();
        const first = found.value[0]?.items[0];

        if (first && query.value.trim() !== '') {
            pick(first.value);
        }
    }
}
</script>

<template>
    <PopoverRoot v-model:open="open">
        <PopoverTrigger as-child>
            <button
                type="button"
                class="-mr-1 flex size-6 shrink-0 items-center justify-center rounded outline-none hover:bg-background hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring aria-expanded:bg-background aria-expanded:text-primary"
                :class="bound ? 'text-primary' : 'text-muted-foreground'"
                :title="t('builder.variables.choose')"
                :aria-label="t('builder.variables.choose_for', { name: label })"
            >
                <VariableIcon :bound="bound" class="size-4" />
            </button>
        </PopoverTrigger>
        <PopoverPortal>
            <PopoverContent
                align="end"
                :side-offset="6"
                :collision-padding="8"
                class="z-50 flex max-h-[min(22rem,var(--reka-popover-content-available-height))] w-72 flex-col overflow-hidden rounded-lg border bg-popover text-popover-foreground shadow-lg outline-none"
                :aria-label="t('builder.variables.choose_for', { name: label })"
                @keydown="walk"
            >
                <div class="flex items-center gap-2 border-b px-3">
                    <Search class="size-4 shrink-0 text-muted-foreground" />
                    <input
                        v-model="query"
                        type="search"
                        class="h-10 min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-muted-foreground"
                        :placeholder="t('builder.variables.search')"
                        :aria-label="t('builder.variables.search')"
                        spellcheck="false"
                        autocomplete="off"
                    />
                </div>
                <div
                    ref="list"
                    role="listbox"
                    :aria-label="t('builder.variables.choose')"
                    class="min-h-0 flex-1 overflow-y-auto p-1"
                >
                    <div
                        v-for="group in found"
                        :key="group.group"
                        role="group"
                        :aria-label="
                            t(`builder.variables.groups.${group.group}`)
                        "
                    >
                        <p
                            class="px-2 pt-2 pb-1 text-xs font-medium text-muted-foreground"
                            aria-hidden="true"
                        >
                            {{ t(`builder.variables.groups.${group.group}`) }}
                        </p>
                        <button
                            v-for="item in group.items"
                            :key="item.value"
                            type="button"
                            role="option"
                            tabindex="-1"
                            :aria-selected="item.value === current.trim()"
                            class="flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-[13px] outline-none hover:bg-accent focus:bg-accent aria-selected:font-medium aria-selected:text-primary"
                            :title="`${item.name}: ${item.shown}`"
                            @click="pick(item.value)"
                        >
                            <span
                                v-if="hasColor"
                                class="size-4 shrink-0 rounded-sm border border-black/10"
                                :style="{ background: item.shown }"
                            />
                            <span class="max-w-[60%] min-w-0 shrink-0 truncate">
                                {{ item.label || item.name }}
                            </span>
                            <span
                                class="ml-auto min-w-0 truncate text-xs text-muted-foreground"
                                >{{ shortValue(item.shown) }}</span
                            >
                            <Check
                                v-if="item.value === current.trim()"
                                class="size-3.5 shrink-0"
                            />
                        </button>
                    </div>
                    <p
                        v-if="found.length === 0"
                        class="px-2 py-4 text-center text-sm text-muted-foreground"
                    >
                        {{
                            t(
                                choices.length
                                    ? 'builder.variables.none_found'
                                    : 'builder.variables.empty',
                            )
                        }}
                    </p>
                </div>
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
