<script setup lang="ts">
import {
    ArrowDown,
    ArrowUp,
    Copy,
    FileUp,
    ImagePlus,
    Plus,
    Settings2,
    Trash2,
} from '@lucide/vue';
import { computed, nextTick, ref, useId, useTemplateRef } from 'vue';
import { toast } from 'vue-sonner';
import { MAX_POINTS, readNumber } from '@/builder/chartData';
import type { ChartPoint } from '@/builder/chartData';
import { editedPoint, storedPoint, tablePoints } from '@/builder/chartTable';
import type { StoredPoint } from '@/builder/chartTable';
import MediaPicker from '@/components/media/MediaPicker.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useBuilder } from '@/composables/useBuilder';
import { findText, intlLocale, t } from '@/lib/i18n';
import type { MediaSummary } from '@/types/media';

/**
 * The rows of a chart as a small table: name, value and, where the kind has
 * one, a second value; the rest (own text, colours, picture) opens under the
 * row. Cells copied from a spreadsheet fill the rows from where they are
 * pasted, a CSV file replaces them all.
 */
const props = defineProps<{ kind: string; modelValue: unknown }>();
const emit = defineEmits<{
    'update:modelValue': [rows: StoredPoint[] | null];
}>();
const builder = useBuilder();
const id = useId();
const table = useTemplateRef<HTMLElement>('table');
const file = useTemplateRef<HTMLInputElement>('file');

const rows = computed<ChartPoint[]>(() =>
    (Array.isArray(props.modelValue) ? props.modelValue : []).map(editedPoint),
);
/** The kinds that read a second number of each row. */
const second = computed(() => findText(`builder.chart.to.${props.kind}`));
const first = computed(
    () => findText(`builder.chart.value.${props.kind}`) ?? '',
);
const opened = ref<number | null>(null);
const picking = ref<number | null>(null);

const save = (next: ChartPoint[]): void =>
    emit(
        'update:modelValue',
        next.length > 0 ? next.slice(0, MAX_POINTS).map(storedPoint) : null,
    );
const change = (index: number, patch: Partial<ChartPoint>): void =>
    save(
        rows.value.map((row, at) =>
            at === index ? { ...row, ...patch } : row,
        ),
    );

// A number as it is being typed: "12," is not one yet, but must not jump away.
const typing = ref<{
    index: number;
    part: 'value' | 'to';
    text: string;
} | null>(null);
const locale = intlLocale() === 'hu-HU' ? 'hu' : 'en';

const shown = (index: number, part: 'value' | 'to'): string =>
    typing.value?.index === index && typing.value.part === part
        ? typing.value.text
        : locale === 'en'
          ? rows.value[index][part]
          : rows.value[index][part].replace('.', ',');
const wrong = (index: number, part: 'value' | 'to'): boolean =>
    typing.value?.index === index &&
    typing.value.part === part &&
    typing.value.text.trim() !== '' &&
    readNumber(typing.value.text, locale) === '';

function type(index: number, part: 'value' | 'to', text: string): void {
    typing.value = { index, part, text };
    change(index, { [part]: readNumber(text, locale) });
}

function focusOn(index: number): void {
    void nextTick(() =>
        table.value
            ?.querySelectorAll<HTMLInputElement>('[data-label]')
            [index]?.focus(),
    );
}

function add(): void {
    save([...rows.value, editedPoint({})]);
    focusOn(rows.value.length);
}

function copy(index: number): void {
    save(rows.value.toSpliced(index + 1, 0, { ...rows.value[index] }));
    opened.value = null;
}

function move(index: number, by: number): void {
    const next = [...rows.value];
    next.splice(index + by, 0, ...next.splice(index, 1));
    opened.value = opened.value === index ? index + by : null;
    save(next);
}

function remove(index: number): void {
    save(rows.value.toSpliced(index, 1));
    opened.value = null;
    focusOn(Math.min(index, rows.value.length - 2));
}

/** Several cells at once: over the rows from this one on. A single word is pasted as always. */
function paste(event: ClipboardEvent, index: number): void {
    const text = event.clipboardData?.getData('text/plain') ?? '';

    if (!/[\t\n]/.test(text.trim())) {
        return;
    }

    event.preventDefault();
    typing.value = null;
    const found = tablePoints(text, locale);
    const next = [...rows.value];
    found.forEach((point, at) => {
        next[index + at] = {
            ...(next[index + at] ?? editedPoint({})),
            ...editedPoint(point),
            // What a spreadsheet does not hold stays.
            color: next[index + at]?.color ?? '',
            color2: next[index + at]?.color2 ?? '',
            ink: next[index + at]?.ink ?? '',
            image: next[index + at]?.image ?? '',
        };
    });
    save(next);
    toast.success(t('builder.chart.pasted', { count: found.length }));
}

async function read(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const chosen = input.files?.[0];
    input.value = '';

    if (!chosen) {
        return;
    }

    const bytes =
        chosen.size > 1_000_000
            ? new ArrayBuffer(0)
            : await chosen.arrayBuffer();
    let text: string;

    try {
        text = new TextDecoder('utf-8', { fatal: true }).decode(bytes);
    } catch {
        // Saved by a Hungarian Excel.
        text = new TextDecoder('windows-1250').decode(bytes);
    }

    const found = tablePoints(text, locale).filter((point) => point.value);

    if (found.length === 0) {
        toast.error(t('builder.chart.no_rows'));

        return;
    }

    typing.value = null;
    opened.value = null;
    save(found.map(editedPoint));
    toast.success(t('builder.chart.pasted', { count: found.length }));
}

function picked([item]: MediaSummary[]): void {
    if (picking.value !== null && item) {
        change(picking.value, { image: item.id });
        void builder.loadMedia([item.id]);
    }
}

const colors = computed(() =>
    (['bars', 'compare', 'mirror'].includes(props.kind)
        ? (['color', 'color2', 'ink'] as const)
        : ['ring', 'radial', 'stacked', 'rating'].includes(props.kind)
          ? (['color'] as const)
          : (['color', 'ink'] as const)
    ).filter((part) => part !== 'ink' || props.kind !== 'mirror'),
);
const grid = computed(() =>
    second.value
        ? 'grid-cols-[minmax(0,1fr)_4.25rem_4.25rem_1.75rem]'
        : 'grid-cols-[minmax(0,1fr)_5rem_1.75rem]',
);
</script>

<template>
    <div ref="table" class="grid gap-2">
        <div
            v-if="rows.length"
            class="grid gap-1.5 text-xs text-muted-foreground"
            :class="grid"
            aria-hidden="true"
        >
            <span>{{ t('builder.chart.label') }}</span>
            <span>{{ first }}</span>
            <span v-if="second">{{ second }}</span>
        </div>
        <ul class="grid gap-1.5">
            <li v-for="(row, index) in rows" :key="index" class="grid gap-1.5">
                <div class="grid items-center gap-1.5" :class="grid">
                    <Input
                        data-label
                        class="h-8 px-2"
                        :model-value="row.label"
                        maxlength="200"
                        :aria-label="
                            t('builder.chart.cell', {
                                number: index + 1,
                                name: t('builder.chart.label'),
                            })
                        "
                        @update:model-value="
                            change(index, { label: String($event) })
                        "
                        @paste="paste($event, index)"
                    />
                    <template
                        v-for="part in ['value', 'to'] as const"
                        :key="part"
                    >
                        <Input
                            v-if="part === 'value' || second"
                            class="h-8 px-2 text-right tabular-nums"
                            inputmode="decimal"
                            :model-value="shown(index, part)"
                            :aria-invalid="wrong(index, part) || undefined"
                            :aria-label="
                                t('builder.chart.cell', {
                                    number: index + 1,
                                    name:
                                        part === 'to' && second
                                            ? second
                                            : first,
                                })
                            "
                            @update:model-value="
                                String($event) !== shown(index, part) &&
                                type(index, part, String($event))
                            "
                            @blur="typing = null"
                            @paste="paste($event, index)"
                        />
                    </template>
                    <button
                        type="button"
                        class="flex size-7 items-center justify-center rounded-md text-muted-foreground outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring aria-expanded:bg-muted aria-expanded:text-foreground"
                        :aria-expanded="opened === index"
                        :aria-controls="`${id}-${index}`"
                        :aria-label="
                            t('builder.chart.more', { number: index + 1 })
                        "
                        :title="t('builder.chart.more_title')"
                        @click="opened = opened === index ? null : index"
                    >
                        <Settings2 class="size-3.5" aria-hidden="true" />
                    </button>
                </div>
                <div
                    v-if="opened === index"
                    :id="`${id}-${index}`"
                    class="grid gap-2.5 rounded-lg border p-2.5"
                >
                    <label
                        v-if="kind !== 'timeline'"
                        class="grid gap-1 text-xs font-medium"
                    >
                        {{ t('builder.chart.text') }}
                        <Input
                            class="h-8 px-2 font-normal"
                            :model-value="row.text"
                            maxlength="80"
                            :placeholder="t('builder.chart.text_placeholder')"
                            @update:model-value="
                                change(index, { text: String($event) })
                            "
                        />
                    </label>
                    <div
                        v-for="part in colors"
                        :key="part"
                        class="grid grid-cols-[1fr_auto_6.5rem] items-center gap-1.5 text-xs font-medium"
                    >
                        <span>{{ t(`builder.chart.${part}`) }}</span>
                        <input
                            type="color"
                            class="size-8 cursor-pointer rounded-md border border-input bg-transparent p-1"
                            :class="row[part] === '' && 'opacity-40'"
                            :aria-label="t(`builder.chart.${part}`)"
                            :value="
                                /^#[0-9a-f]{6}$/i.test(row[part])
                                    ? row[part]
                                    : '#808080'
                            "
                            @input="
                                change(index, {
                                    [part]: ($event.target as HTMLInputElement)
                                        .value,
                                })
                            "
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            :disabled="row[part] === ''"
                            @click="change(index, { [part]: '' })"
                            >{{ t('builder.chart.color_off') }}</Button
                        >
                    </div>
                    <div
                        v-if="kind === 'meter'"
                        class="flex items-center gap-2 text-xs"
                    >
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="picking = index"
                        >
                            <img
                                v-if="builder.media[row.image]"
                                :src="builder.media[row.image].url"
                                alt=""
                                class="size-5 rounded object-cover"
                            />
                            <ImagePlus v-else aria-hidden="true" />
                            {{ t('builder.chart.image') }}
                        </Button>
                        <Button
                            v-if="row.image"
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="change(index, { image: '' })"
                            >{{ t('builder.remove_media') }}</Button
                        >
                    </div>
                    <div class="flex justify-end gap-0.5">
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            :disabled="index === 0"
                            :aria-label="
                                t('builder.chart.up', { number: index + 1 })
                            "
                            @click="move(index, -1)"
                            ><ArrowUp
                        /></Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            :disabled="index === rows.length - 1"
                            :aria-label="
                                t('builder.chart.down', { number: index + 1 })
                            "
                            @click="move(index, 1)"
                            ><ArrowDown
                        /></Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            :disabled="rows.length >= MAX_POINTS"
                            :aria-label="
                                t('builder.chart.copy', { number: index + 1 })
                            "
                            @click="copy(index)"
                            ><Copy
                        /></Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            class="hover:text-destructive"
                            :aria-label="
                                t('builder.chart.remove', { number: index + 1 })
                            "
                            @click="remove(index)"
                            ><Trash2
                        /></Button>
                    </div>
                </div>
            </li>
        </ul>
        <div class="flex flex-wrap gap-1.5">
            <Button
                type="button"
                variant="outline"
                size="sm"
                :disabled="rows.length >= MAX_POINTS"
                @click="add"
            >
                <Plus aria-hidden="true" />{{ t('builder.chart.add') }}
            </Button>
            <Button
                type="button"
                variant="outline"
                size="sm"
                @click="file?.click()"
            >
                <FileUp aria-hidden="true" />{{ t('builder.chart.file') }}
            </Button>
            <input
                ref="file"
                type="file"
                accept=".csv,.txt,.tsv,text/csv"
                class="hidden"
                :aria-label="t('builder.chart.file')"
                @change="read"
            />
        </div>
        <p class="text-xs text-muted-foreground">
            {{ t('builder.chart.help') }}
        </p>
        <MediaPicker
            :open="picking !== null"
            :accept="['image']"
            @update:open="(open: boolean) => !open && (picking = null)"
            @pick="picked"
        />
    </div>
</template>
