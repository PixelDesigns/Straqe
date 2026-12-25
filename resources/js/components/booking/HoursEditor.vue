<script setup lang="ts">
import { Plus, X } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type Hours, WEEK } from '@/lib/booking';
import { t } from '@/lib/i18n';

/** Opening hours of a week: any number of parts on a day, none is closed. */
const model = defineModel<Hours>({ required: true });

function change(day: (typeof WEEK)[number], parts: [string, string][]): void {
    const next = { ...model.value, [day]: parts };

    if (parts.length === 0) {
        delete next[day];
    }

    model.value = next;
}

function type(
    day: (typeof WEEK)[number],
    index: number,
    side: 0 | 1,
    value: string | number,
): void {
    change(
        day,
        (model.value[day] ?? []).map((part, at) => {
            const next: [string, string] = [...part];

            if (at === index) {
                next[side] = String(value);
            }

            return next;
        }),
    );
}
</script>

<template>
    <div class="divide-y rounded-lg border">
        <div
            v-for="day in WEEK"
            :key="day"
            class="flex flex-wrap items-start gap-3 px-3 py-2"
        >
            <Label class="flex h-9 w-32 items-center gap-2 font-normal">
                <Checkbox
                    :model-value="model[day] !== undefined"
                    @update:model-value="
                        (on) =>
                            change(day, on === true ? [['09:00', '17:00']] : [])
                    "
                />
                {{ t(`booking.days.${day}`) }}
            </Label>
            <p
                v-if="!model[day]"
                class="flex h-9 items-center text-sm text-muted-foreground"
            >
                {{ t('booking.closed') }}
            </p>
            <div v-else class="flex flex-1 flex-wrap items-center gap-2">
                <div
                    v-for="(part, index) in model[day]"
                    :key="index"
                    class="flex items-center gap-1"
                >
                    <Input
                        type="time"
                        class="w-28"
                        :model-value="part[0]"
                        :aria-label="`${t(`booking.days.${day}`)}: ${t('booking.from')}`"
                        @update:model-value="
                            (value) => type(day, index, 0, value)
                        "
                    />
                    <span aria-hidden="true">–</span>
                    <Input
                        type="time"
                        class="w-28"
                        :model-value="part[1]"
                        :aria-label="`${t(`booking.days.${day}`)}: ${t('booking.to')}`"
                        @update:model-value="
                            (value) => type(day, index, 1, value)
                        "
                    />
                    <Button
                        v-if="(model[day]?.length ?? 0) > 1"
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        :aria-label="t('booking.remove_part')"
                        @click="
                            change(
                                day,
                                (model[day] ?? []).filter(
                                    (_, at) => at !== index,
                                ),
                            )
                        "
                    >
                        <X />
                    </Button>
                </div>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    @click="
                        change(day, [...(model[day] ?? []), ['18:00', '20:00']])
                    "
                >
                    <Plus />
                    {{ t('booking.add_part') }}
                </Button>
            </div>
        </div>
    </div>
</template>
