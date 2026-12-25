<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    CalendarDays,
    Pencil,
    Plus,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import HoursEditor from '@/components/booking/HoursEditor.vue';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import PriceInput from '@/components/shop/PriceInput.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { confirm } from '@/composables/useConfirm';
import { copyOf, useNestedForm } from '@/composables/useNestedForm';
import { type Hours, type Named, toggled } from '@/lib/booking';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: t('booking.services.title'),
                href: urls.bookingServices,
            },
        ],
    },
});

const KINDS = ['time', 'days', 'group', 'queue', 'request'] as const;
const PAYMENTS = ['none', 'full', 'percent', 'fixed'] as const;

type Session = {
    id: string;
    when: string;
    staff: string | null;
    capacity: number;
    taken: number;
    cancelled: boolean;
};

type Editable = {
    names: Record<string, string>;
    texts: Record<string, string>;
    kind: (typeof KINDS)[number];
    minutes: number | string;
    units_min: number | string;
    units_max: number | string;
    step: number | string | null;
    buffer_before: number | string;
    buffer_after: number | string;
    price: string | null;
    payment: (typeof PAYMENTS)[number];
    deposit: string | null;
    notice_hours: number | string;
    horizon_days: number | string;
    approval: boolean;
    holds: boolean;
    capacity: number | string;
    weeks_max: number | string;
    hours: Hours | null;
    staff: string[] | null;
    locations: string[] | null;
    color: string;
    enabled: boolean;
};

type Service = Editable & {
    id: string;
    title: string;
    price_text: string;
    length_text: string;
    sessions: Session[];
};

const props = defineProps<{
    services: Service[];
    staff: Named[];
    locations: Named[];
    languages: { code: string; name: string }[];
    currency: string;
    /** Whether a provider of online payments is ready. */
    canPay: boolean;
}>();

const blank: Editable = {
    names: {},
    texts: {},
    kind: 'time',
    minutes: 60,
    units_min: 1,
    units_max: 1,
    step: 30,
    buffer_before: 0,
    buffer_after: 0,
    price: null,
    payment: 'none',
    deposit: null,
    notice_hours: 2,
    horizon_days: 60,
    approval: false,
    holds: true,
    capacity: 10,
    weeks_max: 1,
    hours: null,
    staff: null,
    locations: null,
    color: '',
    enabled: true,
};
const { data, errors, isSaving, reset, submit } =
    useNestedForm<Editable>(blank);
const editing = ref<Service | null>(null);
const open = ref(false);
const isTime = computed(() => data.kind === 'time');
/** Only some of the people or the places: the lists show. */
const some = ref({ staff: false, locations: false });

function openForm(service: Service | null): void {
    editing.value = service;
    const values = copyOf(service ?? blank);
    reset(
        Object.fromEntries(
            Object.keys(blank).map((key) => [
                key,
                values[key as keyof Editable],
            ]),
        ) as Editable,
    );
    some.value = { staff: !!data.staff, locations: !!data.locations };
    open.value = true;
}

function save(): void {
    submit(
        editing.value ? 'put' : 'post',
        editing.value
            ? urls.bookingService(editing.value.id)
            : urls.bookingServices,
        {
            changes: {
                step: data.step || null,
                staff: some.value.staff ? data.staff : null,
                locations: some.value.locations ? data.locations : null,
            },
            onSuccess: () => (open.value = false),
        },
    );
}

async function remove(service: Service): Promise<void> {
    if (
        await confirm({
            title: t('booking.services.delete_title'),
            text: t('booking.services.delete_text', { name: service.title }),
            button: t('common.delete'),
            destructive: true,
        })
    ) {
        router.delete(urls.bookingService(service.id), {
            preserveScroll: true,
        });
    }
}

function move(index: number, by: -1 | 1): void {
    const ids = props.services.map((service) => service.id);
    [ids[index], ids[index + by]] = [ids[index + by], ids[index]];
    router.put(urls.bookingServicesOrder, { ids }, { preserveScroll: true });
}

// The dates of a group.
const groupId = ref<string | null>(null);
const group = computed(
    () =>
        props.services.find((service) => service.id === groupId.value) ?? null,
);
const dates = useForm({
    start: '',
    weeks: 1 as number | string,
    capacity: 10 as number | string,
    staff: '',
    location: '',
});

function openDates(service: Service): void {
    groupId.value = service.id;
    dates.reset();
    dates.clearErrors();
    dates.capacity = service.capacity;
}

function addDates(): void {
    if (group.value) {
        dates.post(urls.bookingSessions(group.value.id), {
            preserveScroll: true,
            onSuccess: () => dates.reset('start', 'weeks'),
        });
    }
}

async function cancelDate(session: Session): Promise<void> {
    if (
        await confirm({
            title: t('booking.sessions.cancel_title'),
            text: t(
                session.taken > 0
                    ? 'booking.sessions.cancel_text'
                    : 'booking.sessions.delete_text',
                { when: session.when, count: session.taken },
            ),
            button: t('booking.sessions.cancel'),
            destructive: true,
        })
    ) {
        router.delete(urls.bookingSession(session.id), {
            preserveScroll: true,
        });
    }
}

const pick = (list: Named[]) => [
    { value: '', label: '–' },
    ...list.map((one) => ({ value: one.id, label: one.name })),
];
const steps = [0, 5, 10, 15, 20, 30, 45, 60, 90, 120].map((step) => ({
    value: step,
    label: step
        ? t('booking.services.every', { count: step })
        : t('booking.services.bands'),
}));
const colorOf = (service: Service) =>
    service.color ? { backgroundColor: service.color } : undefined;
</script>

<template>
    <div class="max-w-5xl space-y-6 px-4 py-6">
        <PageHeader
            :title="t('booking.services.title')"
            :description="t('booking.services.description')"
        >
            <Button @click="openForm(null)">
                <Plus />
                {{ t('booking.services.new') }}
            </Button>
        </PageHeader>

        <p
            v-if="services.length === 0"
            class="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            {{ t('booking.services.empty') }}
        </p>
        <ul v-else class="divide-y rounded-lg border">
            <li
                v-for="(service, index) in services"
                :key="service.id"
                class="flex flex-wrap items-center gap-x-4 gap-y-2 p-4"
            >
                <span
                    class="size-3 shrink-0 rounded-full border"
                    :style="colorOf(service)"
                    aria-hidden="true"
                />
                <div class="min-w-48 flex-1">
                    <p class="font-medium">
                        {{ service.title }}
                        <Badge
                            v-if="!service.enabled"
                            variant="secondary"
                            class="ml-2"
                            >{{ t('booking.off') }}</Badge
                        >
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{
                            [
                                t(`booking.kinds.${service.kind}`),
                                service.length_text,
                                service.price_text,
                            ]
                                .filter(Boolean)
                                .join(' · ')
                        }}
                    </p>
                    <p
                        v-if="
                            service.kind === 'group' &&
                            service.sessions.length === 0
                        "
                        class="text-sm text-destructive"
                    >
                        {{ t('booking.sessions.none') }}
                    </p>
                </div>
                <div class="flex items-center gap-1">
                    <Button
                        v-if="service.kind === 'group'"
                        variant="outline"
                        size="sm"
                        @click="openDates(service)"
                    >
                        <CalendarDays />
                        {{ t('booking.sessions.button') }}
                    </Button>
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        :disabled="index === 0"
                        :aria-label="`${t('booking.up')}: ${service.title}`"
                        @click="move(index, -1)"
                    >
                        <ArrowUp />
                    </Button>
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        :disabled="index === services.length - 1"
                        :aria-label="`${t('booking.down')}: ${service.title}`"
                        @click="move(index, 1)"
                    >
                        <ArrowDown />
                    </Button>
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        :aria-label="`${t('booking.edit')}: ${service.title}`"
                        @click="openForm(service)"
                    >
                        <Pencil />
                    </Button>
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        :aria-label="`${t('common.delete')}: ${service.title}`"
                        @click="remove(service)"
                    >
                        <Trash2 />
                    </Button>
                </div>
            </li>
        </ul>

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form class="grid gap-5" @submit.prevent="save">
                    <DialogHeader>
                        <DialogTitle>{{
                            t(
                                editing
                                    ? 'booking.services.edit'
                                    : 'booking.services.new',
                            )
                        }}</DialogTitle>
                        <DialogDescription>{{
                            t(`booking.kinds_help.${data.kind}`)
                        }}</DialogDescription>
                    </DialogHeader>
                    <FormField
                        :label="t('booking.services.kind')"
                        :error="errors.kind"
                        v-slot="{ field }"
                    >
                        <NativeSelect
                            v-bind="field"
                            v-model="data.kind"
                            :options="
                                KINDS.map((kind) => ({
                                    value: kind,
                                    label: t(`booking.kinds.${kind}`),
                                }))
                            "
                        />
                    </FormField>
                    <template
                        v-for="language in languages"
                        :key="language.code"
                    >
                        <FormField
                            :label="
                                languages.length > 1
                                    ? `${t('booking.name')} (${language.name})`
                                    : t('booking.name')
                            "
                            :error="errors[`names.${language.code}`]"
                            v-slot="{ field }"
                        >
                            <Input
                                v-bind="field"
                                v-model="data.names[language.code]"
                                maxlength="160"
                            />
                        </FormField>
                        <FormField
                            :label="
                                languages.length > 1
                                    ? `${t('booking.services.text')} (${language.name})`
                                    : t('booking.services.text')
                            "
                            :error="errors[`texts.${language.code}`]"
                            v-slot="{ field }"
                        >
                            <Input
                                v-bind="field"
                                v-model="data.texts[language.code]"
                                maxlength="1000"
                            />
                        </FormField>
                    </template>

                    <div class="grid items-start gap-4 sm:grid-cols-2">
                        <template v-if="isTime || data.kind === 'group'">
                            <FormField
                                :label="t('booking.services.minutes')"
                                :error="errors.minutes"
                                v-slot="{ field }"
                            >
                                <Input
                                    v-bind="field"
                                    v-model="data.minutes"
                                    type="number"
                                    min="5"
                                    max="1440"
                                    step="5"
                                />
                            </FormField>
                        </template>
                        <template v-if="isTime">
                            <FormField
                                :label="t('booking.services.step')"
                                :error="errors.step"
                                v-slot="{ field }"
                            >
                                <NativeSelect
                                    v-bind="field"
                                    :model-value="data.step ?? 0"
                                    :options="steps"
                                    @update:model-value="
                                        (step) => (data.step = step ?? null)
                                    "
                                />
                            </FormField>
                        </template>
                        <template v-if="isTime || data.kind === 'days'">
                            <FormField
                                :label="
                                    t(
                                        isTime
                                            ? 'booking.services.units_min'
                                            : 'booking.services.days_min',
                                    )
                                "
                                :error="errors.units_min"
                                v-slot="{ field }"
                            >
                                <Input
                                    v-bind="field"
                                    v-model="data.units_min"
                                    type="number"
                                    min="1"
                                    max="366"
                                />
                            </FormField>
                            <FormField
                                :label="
                                    t(
                                        isTime
                                            ? 'booking.services.units_max'
                                            : 'booking.services.days_max',
                                    )
                                "
                                :help="
                                    isTime
                                        ? t('booking.services.units_help')
                                        : undefined
                                "
                                :error="errors.units_max"
                                v-slot="{ field }"
                            >
                                <Input
                                    v-bind="field"
                                    v-model="data.units_max"
                                    type="number"
                                    min="1"
                                    max="366"
                                />
                            </FormField>
                        </template>
                        <template v-if="isTime">
                            <FormField
                                :label="t('booking.services.buffer_before')"
                                :error="errors.buffer_before"
                                v-slot="{ field }"
                            >
                                <Input
                                    v-bind="field"
                                    v-model="data.buffer_before"
                                    type="number"
                                    min="0"
                                    max="480"
                                />
                            </FormField>
                            <FormField
                                :label="t('booking.services.buffer_after')"
                                :error="errors.buffer_after"
                                v-slot="{ field }"
                            >
                                <Input
                                    v-bind="field"
                                    v-model="data.buffer_after"
                                    type="number"
                                    min="0"
                                    max="480"
                                />
                            </FormField>
                        </template>
                        <template
                            v-if="
                                data.kind === 'queue' || data.kind === 'group'
                            "
                        >
                            <FormField
                                :label="
                                    t(
                                        data.kind === 'queue'
                                            ? 'booking.services.numbers'
                                            : 'booking.services.capacity',
                                    )
                                "
                                :error="errors.capacity"
                                v-slot="{ field }"
                            >
                                <Input
                                    v-bind="field"
                                    v-model="data.capacity"
                                    type="number"
                                    min="1"
                                    max="1000"
                                />
                            </FormField>
                        </template>
                        <template v-if="data.kind !== 'request'">
                            <FormField
                                :label="t('booking.services.notice')"
                                :error="errors.notice_hours"
                                v-slot="{ field }"
                            >
                                <Input
                                    v-bind="field"
                                    v-model="data.notice_hours"
                                    type="number"
                                    min="0"
                                    max="2160"
                                />
                            </FormField>
                            <FormField
                                :label="t('booking.services.horizon')"
                                :error="errors.horizon_days"
                                v-slot="{ field }"
                            >
                                <Input
                                    v-bind="field"
                                    v-model="data.horizon_days"
                                    type="number"
                                    min="1"
                                    max="730"
                                />
                            </FormField>
                        </template>
                        <template v-if="isTime">
                            <FormField
                                :label="t('booking.services.weeks')"
                                :help="t('booking.services.weeks_help')"
                                :error="errors.weeks_max"
                                v-slot="{ field }"
                            >
                                <Input
                                    v-bind="field"
                                    v-model="data.weeks_max"
                                    type="number"
                                    min="1"
                                    max="26"
                                />
                            </FormField>
                        </template>
                    </div>

                    <div class="grid items-start gap-4 sm:grid-cols-2">
                        <FormField
                            :label="
                                t(`booking.services.price_${data.kind}`, {
                                    currency,
                                })
                            "
                            :help="t('booking.services.price_help')"
                            :error="errors.price"
                            v-slot="{ field }"
                        >
                            <PriceInput
                                v-bind="field"
                                v-model="data.price"
                                :rate="0"
                                :currency="currency"
                            />
                        </FormField>
                        <template v-if="data.kind !== 'request'">
                            <FormField
                                :label="t('booking.services.payment')"
                                :help="
                                    canPay
                                        ? undefined
                                        : t('booking.services.no_provider')
                                "
                                :error="errors.payment"
                                v-slot="{ field }"
                            >
                                <NativeSelect
                                    v-bind="field"
                                    v-model="data.payment"
                                    :options="
                                        PAYMENTS.map((payment) => ({
                                            value: payment,
                                            label: t(
                                                `booking.payments.${payment}`,
                                            ),
                                        }))
                                    "
                                />
                            </FormField>
                        </template>
                        <template
                            v-if="
                                data.kind !== 'request' &&
                                ['percent', 'fixed'].includes(data.payment)
                            "
                        >
                            <FormField
                                :label="
                                    data.payment === 'percent'
                                        ? t('booking.services.deposit_percent')
                                        : t('booking.services.deposit_fixed', {
                                              currency,
                                          })
                                "
                                :error="errors.deposit"
                                v-slot="{ field }"
                            >
                                <PriceInput
                                    v-bind="field"
                                    v-model="data.deposit"
                                    :rate="0"
                                    :currency="currency"
                                />
                            </FormField>
                        </template>
                    </div>

                    <div v-if="data.kind !== 'request'" class="grid gap-2">
                        <Label class="flex items-center gap-2 font-normal">
                            <Checkbox v-model="data.approval" />
                            {{ t('booking.services.approval') }}
                        </Label>
                        <Label
                            v-if="data.approval"
                            class="ml-6 flex items-center gap-2 font-normal"
                        >
                            <Checkbox v-model="data.holds" />
                            {{ t('booking.services.holds') }}
                        </Label>
                        <Label
                            v-if="data.kind !== 'group'"
                            class="flex items-center gap-2 font-normal"
                        >
                            <Checkbox
                                :model-value="data.hours !== null"
                                @update:model-value="
                                    (on) =>
                                        (data.hours =
                                            on === true
                                                ? {
                                                      mon: [['09:00', '12:00']],
                                                  }
                                                : null)
                                "
                            />
                            {{ t('booking.services.own_hours') }}
                        </Label>
                        <HoursEditor
                            v-if="data.hours !== null && data.kind !== 'group'"
                            v-model="data.hours"
                        />
                    </div>

                    <template v-if="data.kind !== 'group'">
                        <fieldset
                            v-for="part in ['staff', 'locations'] as const"
                            v-show="props[part].length > 0"
                            :key="part"
                            class="grid gap-2"
                        >
                            <Label class="flex items-center gap-2 font-normal">
                                <Checkbox v-model="some[part]" />
                                {{ t(`booking.services.some_${part}`) }}
                            </Label>
                            <div
                                v-if="some[part]"
                                class="ml-6 flex flex-wrap gap-x-6 gap-y-2"
                            >
                                <Label
                                    v-for="one in props[part]"
                                    :key="one.id"
                                    class="flex items-center gap-2 font-normal"
                                >
                                    <Checkbox
                                        :model-value="
                                            (data[part] ?? []).includes(one.id)
                                        "
                                        @update:model-value="
                                            (on) =>
                                                (data[part] = toggled(
                                                    data[part] ?? [],
                                                    one.id,
                                                    on,
                                                ))
                                        "
                                    />
                                    {{ one.name }}
                                </Label>
                            </div>
                        </fieldset>
                    </template>

                    <div class="flex flex-wrap items-center gap-6">
                        <Label class="flex items-center gap-2 font-normal">
                            <Checkbox
                                :model-value="data.color !== ''"
                                @update:model-value="
                                    (on) =>
                                        (data.color =
                                            on === true ? '#2563eb' : '')
                                "
                            />
                            {{ t('booking.services.color') }}
                            <input
                                v-if="data.color"
                                v-model="data.color"
                                type="color"
                                class="h-8 w-12 cursor-pointer rounded border"
                                :aria-label="t('booking.services.color')"
                            />
                        </Label>
                        <Label class="flex items-center gap-2 font-normal">
                            <Checkbox v-model="data.enabled" />
                            {{ t('booking.services.enabled') }}
                        </Label>
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="open = false"
                            >{{ t('common.cancel') }}</Button
                        >
                        <Button type="submit" :disabled="isSaving">{{
                            t('common.save')
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="group !== null"
            @update:open="(on) => (groupId = on ? groupId : null)"
        >
            <DialogContent
                v-if="group"
                class="max-h-[90vh] overflow-y-auto sm:max-w-xl"
            >
                <DialogHeader>
                    <DialogTitle>{{
                        t('booking.sessions.title', { name: group.title })
                    }}</DialogTitle>
                    <DialogDescription>{{
                        t('booking.sessions.help')
                    }}</DialogDescription>
                </DialogHeader>
                <form
                    class="grid items-start gap-4 sm:grid-cols-2"
                    @submit.prevent="addDates"
                >
                    <FormField
                        :label="t('booking.sessions.start')"
                        :error="dates.errors.start"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="dates.start"
                            type="datetime-local"
                            required
                        />
                    </FormField>
                    <FormField
                        :label="t('booking.sessions.weeks')"
                        :error="dates.errors.weeks"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="dates.weeks"
                            type="number"
                            min="1"
                            max="52"
                        />
                    </FormField>
                    <FormField
                        :label="t('booking.services.capacity')"
                        :error="dates.errors.capacity"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="dates.capacity"
                            type="number"
                            min="1"
                            max="1000"
                        />
                    </FormField>
                    <template v-if="staff.length">
                        <FormField
                            :label="t('booking.staff')"
                            :error="dates.errors.staff"
                            v-slot="{ field }"
                        >
                            <NativeSelect
                                v-bind="field"
                                v-model="dates.staff"
                                :options="pick(staff)"
                            />
                        </FormField>
                    </template>
                    <template v-if="locations.length">
                        <FormField
                            :label="t('booking.location')"
                            :error="dates.errors.location"
                            v-slot="{ field }"
                        >
                            <NativeSelect
                                v-bind="field"
                                v-model="dates.location"
                                :options="pick(locations)"
                            />
                        </FormField>
                    </template>
                    <Button
                        type="submit"
                        class="justify-self-start sm:col-span-2"
                        :disabled="dates.processing"
                    >
                        <Plus />
                        {{ t('booking.sessions.add') }}
                    </Button>
                </form>
                <ul class="divide-y rounded-lg border text-sm">
                    <li
                        v-for="session in group.sessions"
                        :key="session.id"
                        class="flex items-center gap-3 px-3 py-2"
                    >
                        <span
                            class="flex-1"
                            :class="{ 'line-through': session.cancelled }"
                            >{{ session.when
                            }}<template v-if="session.staff">
                                · {{ session.staff }}</template
                            ></span
                        >
                        <span class="text-muted-foreground tabular-nums"
                            >{{ session.taken }} / {{ session.capacity }}</span
                        >
                        <Button
                            v-if="!session.cancelled"
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            :aria-label="`${t('booking.sessions.cancel')}: ${session.when}`"
                            @click="cancelDate(session)"
                        >
                            <Trash2 />
                        </Button>
                    </li>
                    <li
                        v-if="group.sessions.length === 0"
                        class="px-3 py-4 text-center text-muted-foreground"
                    >
                        {{ t('booking.sessions.empty') }}
                    </li>
                </ul>
            </DialogContent>
        </Dialog>
    </div>
</template>
