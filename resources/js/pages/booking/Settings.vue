<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Plus, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import HoursEditor from '@/components/booking/HoursEditor.vue';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { confirm } from '@/composables/useConfirm';
import { useNestedForm } from '@/composables/useNestedForm';
import { type Hours, toggled } from '@/lib/booking';
import { t, type TranslationKey } from '@/lib/i18n';
import { urls } from '@/lib/urls';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: t('booking.settings.title'),
                href: urls.bookingSettings,
            },
        ],
    },
});

type Person = {
    id: string | null;
    name: string;
    role: string;
    email: string;
    locations: string[] | null;
    hours: Hours | null;
    enabled: boolean;
};
type Place = {
    id: string | null;
    name: string;
    address: string;
    hours: Hours | null;
    enabled: boolean;
};
type DayOff = {
    id?: string;
    first: string;
    last: string;
    name: string;
    staff_id: string | null;
    location_id: string | null;
};
type Letter = {
    kind: 'received' | 'confirmed' | 'cancelled' | 'completed' | 'reminder';
    enabled: boolean;
    texts: {
        locale: string;
        subject: string;
        body: string;
        default_subject: string;
        default_body: string;
    }[];
};
type Rules = {
    currency: string;
    notify: string;
    cancel_hours: number | string;
    reminder_hours: number | string;
    choose_staff: boolean;
    phone: 'hidden' | 'optional' | 'required';
    wait: boolean;
    gateways: string[];
    pay_minutes: number | string;
};

const props = defineProps<{
    hours: Hours;
    staff: Person[];
    locations: Place[];
    daysOff: DayOff[];
    letters: Letter[];
    tags: string[];
    rules: Rules;
    fallbackNotify: string;
    currencies: string[];
    gateways: { key: string; ready: boolean }[];
    languages: { code: string; name: string }[];
    feed: string | null;
    address: string;
}>();

const TABS = [
    'hours',
    'staff',
    'locations',
    'days-off',
    'letters',
    'rules',
    'calendar',
] as const;
type Tab = (typeof TABS)[number];
const tab = ref<Tab>(
    TABS.find((one) => `#${one}` === window.location.hash) ?? 'hours',
);

function choose(next: Tab): void {
    tab.value = next;
    window.history.replaceState(window.history.state, '', `#${next}`);
}

function step(by: 1 | -1): void {
    choose(TABS[(TABS.indexOf(tab.value) + by + TABS.length) % TABS.length]);
    document.getElementById(`booking-tab-${tab.value}`)?.focus();
}

const hours = useNestedForm({ hours: props.hours });
const staff = useNestedForm({ list: props.staff });
const locations = useNestedForm({ list: props.locations });
const daysOff = useNestedForm({ list: props.daysOff });
const letters = useNestedForm({ letters: props.letters });
const rules = useNestedForm<Rules>(props.rules);

/** What was saved comes back, with the ids of the new ones. */
const save = {
    hours: () =>
        hours.submit('put', urls.bookingSettingsPart('hours'), {
            onSuccess: () => hours.reset({ hours: props.hours }),
        }),
    staff: () =>
        staff.submit('put', urls.bookingSettingsPart('staff'), {
            onSuccess: () => staff.reset({ list: props.staff }),
        }),
    locations: () =>
        locations.submit('put', urls.bookingSettingsPart('locations'), {
            onSuccess: () => locations.reset({ list: props.locations }),
        }),
    daysOff: () =>
        daysOff.submit('put', urls.bookingSettingsPart('days-off'), {
            onSuccess: () => daysOff.reset({ list: props.daysOff }),
        }),
    letters: () =>
        letters.submit('put', urls.bookingSettingsPart('letters'), {
            onSuccess: () => letters.reset({ letters: props.letters }),
        }),
    rules: () =>
        rules.submit('put', urls.bookingSettingsPart('rules'), {
            onSuccess: () => rules.reset(props.rules),
        }),
};

function swap<T>(list: T[], index: number, by: 1 | -1): void {
    [list[index], list[index + by]] = [list[index + by], list[index]];
}

const saved = (id: string | null): id is string => id !== null;
const placeOptions = () => [
    { value: '', label: t('booking.settings.everywhere') },
    ...props.locations
        .filter((one) => saved(one.id))
        .map((one) => ({ value: one.id ?? '', label: one.name })),
];
const staffOptions = () => [
    { value: '', label: t('booking.settings.everybody') },
    ...props.staff
        .filter((one) => saved(one.id))
        .map((one) => ({ value: one.id ?? '', label: one.name })),
];

async function renewFeed(on: boolean): Promise<void> {
    if (
        props.feed === null ||
        (await confirm({
            title: t('booking.settings.feed_new'),
            text: t('booking.settings.feed_sure'),
            button: t(
                on
                    ? 'booking.settings.feed_new'
                    : 'booking.settings.feed_remove',
            ),
        }))
    ) {
        router.post(urls.bookingFeed, { on }, { preserveScroll: true });
    }
}
</script>

<template>
    <div class="max-w-4xl space-y-6 px-4 py-6">
        <PageHeader
            :title="t('booking.settings.title')"
            :description="t('booking.settings.description')"
        >
            <Button variant="outline" as-child>
                <a :href="address" target="_blank" rel="noopener">{{
                    t('booking.settings.open')
                }}</a>
            </Button>
        </PageHeader>

        <div
            role="tablist"
            :aria-label="t('booking.settings.title')"
            class="flex flex-wrap gap-1 border-b"
            @keydown.right.prevent="step(1)"
            @keydown.left.prevent="step(-1)"
        >
            <button
                v-for="item in TABS"
                :id="`booking-tab-${item}`"
                :key="item"
                type="button"
                role="tab"
                :aria-selected="tab === item"
                :aria-controls="`booking-panel-${item}`"
                :tabindex="tab === item ? 0 : -1"
                class="-mb-px cursor-pointer border-b-2 px-3 py-2 text-sm font-medium"
                :class="
                    tab === item
                        ? 'border-primary text-foreground'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                @click="choose(item)"
            >
                {{ t(`booking.settings.tabs.${item}` as TranslationKey) }}
            </button>
        </div>

        <form
            v-show="tab === 'hours'"
            id="booking-panel-hours"
            role="tabpanel"
            aria-labelledby="booking-tab-hours"
            class="space-y-4"
            @submit.prevent="save.hours"
        >
            <p class="text-sm text-muted-foreground">
                {{ t('booking.settings.hours_help') }}
            </p>
            <HoursEditor v-model="hours.data.hours" />
            <p
                v-if="hours.errors.value.hours"
                role="alert"
                class="text-sm text-destructive"
            >
                {{ hours.errors.value.hours }}
            </p>
            <Button type="submit" :disabled="hours.isSaving.value">{{
                t('common.save')
            }}</Button>
        </form>

        <form
            v-show="tab === 'staff'"
            id="booking-panel-staff"
            role="tabpanel"
            aria-labelledby="booking-tab-staff"
            class="space-y-4"
            @submit.prevent="save.staff"
        >
            <p class="text-sm text-muted-foreground">
                {{ t('booking.settings.staff_help') }}
            </p>
            <p
                v-if="staff.errors.value.list"
                role="alert"
                class="text-sm text-destructive"
            >
                {{ staff.errors.value.list }}
            </p>
            <section
                v-for="(one, index) in staff.data.list"
                :key="one.id ?? `new-${index}`"
                class="space-y-4 rounded-lg border p-4"
            >
                <div class="grid items-start gap-4 sm:grid-cols-3">
                    <FormField
                        :label="t('booking.name')"
                        :error="staff.errors.value[`list.${index}.name`]"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="one.name"
                            maxlength="160"
                            required
                        />
                    </FormField>
                    <FormField
                        :label="t('booking.settings.role')"
                        :error="staff.errors.value[`list.${index}.role`]"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="one.role"
                            maxlength="160"
                        />
                    </FormField>
                    <FormField
                        :label="t('booking.email')"
                        :help="t('booking.settings.staff_email_help')"
                        :error="staff.errors.value[`list.${index}.email`]"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="one.email"
                            type="email"
                            maxlength="190"
                        />
                    </FormField>
                </div>
                <fieldset
                    v-if="props.locations.length > 1"
                    class="flex flex-wrap items-center gap-x-6 gap-y-2"
                >
                    <legend class="mb-2 text-sm font-medium">
                        {{ t('booking.settings.works_at') }}
                    </legend>
                    <Label
                        v-for="place in props.locations"
                        :key="place.id ?? ''"
                        class="flex items-center gap-2 font-normal"
                    >
                        <Checkbox
                            :model-value="
                                (one.locations ?? []).includes(place.id ?? '')
                            "
                            @update:model-value="
                                (on) =>
                                    (one.locations = toggled(
                                        one.locations ?? [],
                                        place.id ?? '',
                                        on,
                                    ))
                            "
                        />
                        {{ place.name }}
                    </Label>
                </fieldset>
                <Label class="flex items-center gap-2 font-normal">
                    <Checkbox
                        :model-value="one.hours !== null"
                        @update:model-value="
                            (on) =>
                                (one.hours =
                                    on === true ? { ...props.hours } : null)
                        "
                    />
                    {{ t('booking.settings.own_hours') }}
                </Label>
                <HoursEditor v-if="one.hours !== null" v-model="one.hours" />
                <div class="flex flex-wrap items-center gap-2">
                    <Label class="mr-auto flex items-center gap-2 font-normal">
                        <Checkbox v-model="one.enabled" />
                        {{ t('booking.settings.bookable') }}
                    </Label>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        :disabled="index === 0"
                        :aria-label="`${t('booking.up')}: ${one.name}`"
                        @click="swap(staff.data.list, index, -1)"
                        ><ArrowUp
                    /></Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        :disabled="index === staff.data.list.length - 1"
                        :aria-label="`${t('booking.down')}: ${one.name}`"
                        @click="swap(staff.data.list, index, 1)"
                        ><ArrowDown
                    /></Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        :aria-label="`${t('common.delete')}: ${one.name}`"
                        @click="staff.data.list.splice(index, 1)"
                        ><Trash2
                    /></Button>
                </div>
            </section>
            <div class="flex gap-2">
                <Button
                    type="button"
                    variant="outline"
                    @click="
                        staff.data.list.push({
                            id: null,
                            name: '',
                            role: '',
                            email: '',
                            locations: null,
                            hours: null,
                            enabled: true,
                        })
                    "
                    ><Plus />{{ t('booking.settings.add_staff') }}</Button
                >
                <Button type="submit" :disabled="staff.isSaving.value">{{
                    t('common.save')
                }}</Button>
            </div>
        </form>

        <form
            v-show="tab === 'locations'"
            id="booking-panel-locations"
            role="tabpanel"
            aria-labelledby="booking-tab-locations"
            class="space-y-4"
            @submit.prevent="save.locations"
        >
            <p class="text-sm text-muted-foreground">
                {{ t('booking.settings.locations_help') }}
            </p>
            <p
                v-if="locations.errors.value.list"
                role="alert"
                class="text-sm text-destructive"
            >
                {{ locations.errors.value.list }}
            </p>
            <section
                v-for="(one, index) in locations.data.list"
                :key="one.id ?? `new-${index}`"
                class="space-y-4 rounded-lg border p-4"
            >
                <div class="grid items-start gap-4 sm:grid-cols-2">
                    <FormField
                        :label="t('booking.name')"
                        :error="locations.errors.value[`list.${index}.name`]"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="one.name"
                            maxlength="160"
                            required
                        />
                    </FormField>
                    <FormField
                        :label="t('booking.settings.address')"
                        :error="locations.errors.value[`list.${index}.address`]"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="one.address"
                            maxlength="300"
                        />
                    </FormField>
                </div>
                <Label class="flex items-center gap-2 font-normal">
                    <Checkbox
                        :model-value="one.hours !== null"
                        @update:model-value="
                            (on) =>
                                (one.hours =
                                    on === true ? { ...props.hours } : null)
                        "
                    />
                    {{ t('booking.settings.own_hours') }}
                </Label>
                <HoursEditor v-if="one.hours !== null" v-model="one.hours" />
                <div class="flex items-center gap-2">
                    <Label class="mr-auto flex items-center gap-2 font-normal">
                        <Checkbox v-model="one.enabled" />
                        {{ t('booking.settings.bookable') }}
                    </Label>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        :aria-label="`${t('common.delete')}: ${one.name}`"
                        @click="locations.data.list.splice(index, 1)"
                        ><Trash2
                    /></Button>
                </div>
            </section>
            <div class="flex gap-2">
                <Button
                    type="button"
                    variant="outline"
                    @click="
                        locations.data.list.push({
                            id: null,
                            name: '',
                            address: '',
                            hours: null,
                            enabled: true,
                        })
                    "
                    ><Plus />{{ t('booking.settings.add_location') }}</Button
                >
                <Button type="submit" :disabled="locations.isSaving.value">{{
                    t('common.save')
                }}</Button>
            </div>
        </form>

        <form
            v-show="tab === 'days-off'"
            id="booking-panel-days-off"
            role="tabpanel"
            aria-labelledby="booking-tab-days-off"
            class="space-y-4"
            @submit.prevent="save.daysOff"
        >
            <p class="text-sm text-muted-foreground">
                {{ t('booking.settings.days_off_help') }}
            </p>
            <div
                v-for="(one, index) in daysOff.data.list"
                :key="one.id ?? `new-${index}`"
                class="grid items-start gap-3 rounded-lg border p-4 sm:grid-cols-3"
            >
                <FormField
                    :label="t('booking.settings.first')"
                    :error="daysOff.errors.value[`list.${index}.first`]"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="one.first"
                        type="date"
                        required
                        @change="one.last ||= one.first"
                    />
                </FormField>
                <FormField
                    :label="t('booking.settings.last')"
                    :error="daysOff.errors.value[`list.${index}.last`]"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="one.last"
                        type="date"
                        :min="one.first"
                        required
                    />
                </FormField>
                <FormField
                    :label="t('booking.settings.reason')"
                    :help="t('booking.settings.reason_help')"
                    :error="daysOff.errors.value[`list.${index}.name`]"
                    v-slot="{ field }"
                >
                    <Input v-bind="field" v-model="one.name" maxlength="160" />
                </FormField>
                <NativeSelect
                    v-if="props.staff.length"
                    :aria-label="t('booking.staff')"
                    :model-value="one.staff_id ?? ''"
                    :options="staffOptions()"
                    @update:model-value="
                        (id) => (one.staff_id = String(id ?? '') || null)
                    "
                />
                <NativeSelect
                    v-if="props.locations.length"
                    :aria-label="t('booking.location')"
                    :model-value="one.location_id ?? ''"
                    :options="placeOptions()"
                    @update:model-value="
                        (id) => (one.location_id = String(id ?? '') || null)
                    "
                />
                <Button
                    type="button"
                    variant="ghost"
                    class="justify-self-start"
                    @click="daysOff.data.list.splice(index, 1)"
                    ><Trash2 />{{ t('common.delete') }}</Button
                >
            </div>
            <div class="flex gap-2">
                <Button
                    type="button"
                    variant="outline"
                    @click="
                        daysOff.data.list.push({
                            first: '',
                            last: '',
                            name: '',
                            staff_id: null,
                            location_id: null,
                        })
                    "
                    ><Plus />{{ t('booking.settings.add_day_off') }}</Button
                >
                <Button type="submit" :disabled="daysOff.isSaving.value">{{
                    t('common.save')
                }}</Button>
            </div>
        </form>

        <form
            v-show="tab === 'letters'"
            id="booking-panel-letters"
            role="tabpanel"
            aria-labelledby="booking-tab-letters"
            class="space-y-4"
            @submit.prevent="save.letters"
        >
            <p class="text-sm text-muted-foreground">
                {{ t('booking.settings.letters_help') }}
                <code v-for="tag in tags" :key="tag" class="mr-2">{{
                    tag
                }}</code>
            </p>
            <section
                v-for="(letter, index) in letters.data.letters"
                :key="letter.kind"
                class="space-y-4 rounded-lg border p-4"
            >
                <Label class="flex items-center gap-2 font-semibold">
                    <Checkbox v-model="letter.enabled" />
                    {{ t(`booking.letters.${letter.kind}`) }}
                </Label>
                <template v-if="letter.enabled">
                    <div
                        v-for="(text, at) in letter.texts"
                        :key="text.locale"
                        class="grid gap-3"
                    >
                        <p
                            v-if="languages.length > 1"
                            class="text-sm font-medium"
                        >
                            {{
                                languages.find(
                                    (one) => one.code === text.locale,
                                )?.name
                            }}
                        </p>
                        <FormField
                            :label="t('booking.settings.subject')"
                            :error="
                                letters.errors.value[
                                    `letters.${index}.texts.${at}.subject`
                                ]
                            "
                            v-slot="{ field }"
                        >
                            <Input
                                v-bind="field"
                                v-model="text.subject"
                                maxlength="200"
                                :placeholder="text.default_subject"
                            />
                        </FormField>
                        <FormField
                            :label="t('booking.settings.body')"
                            :error="
                                letters.errors.value[
                                    `letters.${index}.texts.${at}.body`
                                ]
                            "
                            v-slot="{ field }"
                        >
                            <textarea
                                v-bind="field"
                                v-model="text.body"
                                rows="5"
                                maxlength="5000"
                                :placeholder="text.default_body"
                                class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                            />
                        </FormField>
                    </div>
                </template>
            </section>
            <Button type="submit" :disabled="letters.isSaving.value">{{
                t('common.save')
            }}</Button>
        </form>

        <form
            v-show="tab === 'rules'"
            id="booking-panel-rules"
            role="tabpanel"
            aria-labelledby="booking-tab-rules"
            class="space-y-5"
            @submit.prevent="save.rules"
        >
            <div class="grid items-start gap-4 sm:grid-cols-2">
                <FormField
                    :label="t('booking.settings.notify')"
                    :help="
                        t('booking.settings.notify_help', {
                            email: fallbackNotify,
                        })
                    "
                    :error="rules.errors.value.notify"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="rules.data.notify"
                        type="email"
                        maxlength="190"
                    />
                </FormField>
                <FormField
                    :label="t('booking.settings.phone')"
                    :error="rules.errors.value.phone"
                    v-slot="{ field }"
                >
                    <NativeSelect
                        v-bind="field"
                        v-model="rules.data.phone"
                        :options="
                            (['hidden', 'optional', 'required'] as const).map(
                                (value) => ({
                                    value,
                                    label: t(
                                        `booking.settings.phones.${value}`,
                                    ),
                                }),
                            )
                        "
                    />
                </FormField>
                <FormField
                    :label="t('booking.settings.cancel_hours')"
                    :help="t('booking.settings.cancel_help')"
                    :error="rules.errors.value.cancel_hours"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="rules.data.cancel_hours"
                        type="number"
                        min="0"
                        max="720"
                    />
                </FormField>
                <FormField
                    :label="t('booking.settings.reminder_hours')"
                    :help="t('booking.settings.reminder_help')"
                    :error="rules.errors.value.reminder_hours"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="rules.data.reminder_hours"
                        type="number"
                        min="0"
                        max="336"
                    />
                </FormField>
                <FormField
                    :label="t('booking.settings.currency')"
                    :error="rules.errors.value.currency"
                    v-slot="{ field }"
                >
                    <NativeSelect
                        v-bind="field"
                        v-model="rules.data.currency"
                        :options="
                            currencies.map((value) => ({ value, label: value }))
                        "
                    />
                </FormField>
                <FormField
                    :label="t('booking.settings.pay_minutes')"
                    :help="t('booking.settings.pay_help')"
                    :error="rules.errors.value.pay_minutes"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="rules.data.pay_minutes"
                        type="number"
                        min="15"
                        max="1440"
                    />
                </FormField>
            </div>
            <fieldset class="grid gap-2">
                <legend class="mb-2 text-sm font-medium">
                    {{ t('booking.settings.gateways') }}
                </legend>
                <Label
                    v-for="gateway in gateways"
                    :key="gateway.key"
                    class="flex items-center gap-2 font-normal"
                >
                    <Checkbox
                        :model-value="rules.data.gateways.includes(gateway.key)"
                        :disabled="!gateway.ready"
                        @update:model-value="
                            (on) =>
                                (rules.data.gateways = toggled(
                                    rules.data.gateways,
                                    gateway.key,
                                    on,
                                ))
                        "
                    />
                    {{
                        t(`payments.gateways.${gateway.key}` as TranslationKey)
                    }}
                    <span
                        v-if="!gateway.ready"
                        class="text-xs text-muted-foreground"
                        >{{ t('booking.settings.not_ready') }}</span
                    >
                </Label>
                <p class="text-xs text-muted-foreground">
                    {{ t('booking.settings.gateways_help') }}
                </p>
            </fieldset>
            <Label class="flex items-center gap-2 font-normal">
                <Checkbox v-model="rules.data.choose_staff" />
                {{ t('booking.settings.choose_staff') }}
            </Label>
            <Label class="flex items-center gap-2 font-normal">
                <Checkbox v-model="rules.data.wait" />
                {{ t('booking.settings.wait') }}
            </Label>
            <Button type="submit" :disabled="rules.isSaving.value">{{
                t('common.save')
            }}</Button>
        </form>

        <div
            v-show="tab === 'calendar'"
            id="booking-panel-calendar"
            role="tabpanel"
            aria-labelledby="booking-tab-calendar"
            class="space-y-4"
        >
            <p class="text-sm text-muted-foreground">
                {{ t('booking.settings.feed_help') }}
            </p>
            <FormField
                v-if="props.feed"
                :label="t('booking.settings.feed')"
                v-slot="{ field }"
            >
                <Input
                    v-bind="field"
                    :model-value="props.feed ?? ''"
                    class="font-mono text-xs"
                    readonly
                    @focus="($event.target as HTMLInputElement).select()"
                />
            </FormField>
            <div class="flex gap-2">
                <Button
                    type="button"
                    variant="outline"
                    @click="renewFeed(true)"
                    >{{
                        t(
                            props.feed
                                ? 'booking.settings.feed_new'
                                : 'booking.settings.feed_create',
                        )
                    }}</Button
                >
                <Button
                    v-if="props.feed"
                    type="button"
                    variant="ghost"
                    @click="renewFeed(false)"
                    >{{ t('booking.settings.feed_remove') }}</Button
                >
            </div>
        </div>
    </div>
</template>
