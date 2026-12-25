<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Download, Plus, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/FormField.vue';
import LeadSource from '@/components/LeadSource.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import OnlinePayments, {
    type OnlinePayment,
} from '@/components/payments/OnlinePayments.vue';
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
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { confirm } from '@/composables/useConfirm';
import { useFormats } from '@/composables/useFormats';
import type { Named } from '@/lib/booking';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { Paginated } from '@/types/ui';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('booking.list.title'), href: urls.bookings }],
    },
});

type Status = 'pending' | 'unpaid' | 'confirmed' | 'completed' | 'cancelled';
type Booking = {
    id: string;
    number: string;
    service: string;
    kind: string;
    status: Status;
    when: string;
    start: string | null;
    staff: string | null;
    staff_id: string | null;
    location: string | null;
    name: string;
    email: string;
    phone: string;
    note: string | null;
    admin_note: string | null;
    people: number;
    price: string | null;
    due: string | null;
    paid: string | null;
    currency: string;
    series: boolean;
    created_at: string;
    url: string;
    lead: InstanceType<typeof LeadSource>['$props']['lead'] | null;
    payments: OnlinePayment[];
};
type Filters = { view: string; q: string; service: string; staff: string };

const VIEWS = ['upcoming', 'pending', 'past', 'cancelled', 'all'] as const;

const props = defineProps<{
    bookings: Paginated<Booking>;
    filters: Filters;
    pending: number;
    services: (Named & {
        kind: string;
        units_min: number;
        units_max: number;
    })[];
    staff: Named[];
    locations: Named[];
    waits: {
        id: string;
        name: string;
        email: string;
        day: string;
        service_id: string;
        told: boolean;
    }[];
}>();

const format = useFormats();
const query = ref(props.filters.q);
const params = (changes: Partial<Filters>): Record<string, string> =>
    Object.fromEntries(
        Object.entries({ ...props.filters, ...changes }).filter(
            ([, value]) => value,
        ),
    );
const load = (changes: Partial<Filters>): void =>
    router.get(urls.bookings, params(changes), {
        preserveState: true,
        replace: true,
    });
const exportUrl = computed(
    () => `${urls.bookingsExport}?${new URLSearchParams(params({}))}`,
);
const pick = (list: Named[], empty: string) => [
    { value: '', label: empty },
    ...list.map((one) => ({ value: one.id, label: one.name })),
];
const variant = (status: Status) =>
    status === 'confirmed'
        ? 'default'
        : status === 'pending' || status === 'unpaid'
          ? 'outline'
          : 'secondary';

// One booking, opened.
const openId = ref<string | null>(null);
const shown = computed(
    () => props.bookings.data.find((one) => one.id === openId.value) ?? null,
);
const step = ref<'cancel' | 'move' | null>(null);
const change = useForm({
    do: 'note' as 'accept' | 'cancel' | 'complete' | 'move' | 'note',
    message: '',
    start: '',
    staff: '',
    admin_note: '',
});

function show(booking: Booking): void {
    openId.value = booking.id;
    step.value = null;
    change.clearErrors();
    change.message = '';
    change.start = booking.start ?? '';
    change.staff = booking.staff_id ?? '';
    change.admin_note = booking.admin_note ?? '';
}

function send(what: (typeof change)['do']): void {
    if (shown.value) {
        change.do = what;
        change.put(urls.booking(shown.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                step.value = null;

                if (what !== 'note') {
                    openId.value = null;
                }
            },
        });
    }
}

async function remove(booking: Booking): Promise<void> {
    if (
        await confirm({
            title: t('booking.list.delete_title'),
            text: t('booking.list.delete_text', { number: booking.number }),
            button: t('common.delete'),
            destructive: true,
        })
    ) {
        router.delete(urls.booking(booking.id), {
            preserveScroll: true,
            onSuccess: () => (openId.value = null),
        });
    }
}

// Written in by hand.
const isNew = ref(false);
const bookable = computed(() =>
    props.services.filter((one) => one.kind === 'time' || one.kind === 'days'),
);
const written = useForm({
    service: '',
    staff: '',
    location: '',
    start: '',
    units: 1 as number | string,
    name: '',
    email: '',
    phone: '',
    note: '',
    tell: true,
});
const chosen = computed(() =>
    props.services.find((one) => one.id === written.service),
);

function openNew(): void {
    written.reset();
    written.clearErrors();
    written.service = bookable.value[0]?.id ?? '';
    written.units = bookable.value[0]?.units_min ?? 1;
    isNew.value = true;
}

const write = (): void =>
    written.post(urls.bookings, {
        preserveScroll: true,
        onSuccess: () => (isNew.value = false),
    });
</script>

<template>
    <div class="space-y-6 px-4 py-6">
        <PageHeader
            :title="t('booking.list.title')"
            :description="t('booking.list.description')"
        >
            <div class="flex flex-wrap gap-2">
                <Button variant="outline" as-child>
                    <a :href="exportUrl"
                        ><Download />{{ t('booking.list.export') }}</a
                    >
                </Button>
                <Button v-if="bookable.length" @click="openNew">
                    <Plus />
                    {{ t('booking.list.new') }}
                </Button>
            </div>
        </PageHeader>

        <nav
            class="flex gap-1 overflow-x-auto border-b"
            :aria-label="t('common.status')"
        >
            <button
                v-for="view in VIEWS"
                :key="view"
                type="button"
                class="-mb-px cursor-pointer border-b-2 border-transparent px-3 py-2 text-sm whitespace-nowrap text-muted-foreground hover:text-foreground aria-[current=page]:border-foreground aria-[current=page]:text-foreground"
                :aria-current="filters.view === view ? 'page' : undefined"
                @click="load({ view })"
            >
                {{ t(`booking.views.${view}`) }}
                <Badge v-if="view === 'pending' && pending" class="ml-1">{{
                    pending
                }}</Badge>
            </button>
        </nav>

        <div class="flex flex-wrap gap-3">
            <form
                class="relative w-full max-w-xs"
                role="search"
                @submit.prevent="load({ q: query })"
            >
                <Search
                    class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="query"
                    type="search"
                    class="pl-8"
                    :placeholder="t('booking.list.search')"
                    :aria-label="t('booking.list.search')"
                />
            </form>
            <NativeSelect
                v-if="services.length > 1"
                class="w-56"
                :aria-label="t('booking.service')"
                :model-value="filters.service"
                :options="pick(services, t('booking.list.all_services'))"
                @update:model-value="
                    (service) => load({ service: String(service ?? '') })
                "
            />
            <NativeSelect
                v-if="staff.length > 1"
                class="w-48"
                :aria-label="t('booking.staff')"
                :model-value="filters.staff"
                :options="pick(staff, t('booking.list.all_staff'))"
                @update:model-value="
                    (person) => load({ staff: String(person ?? '') })
                "
            />
        </div>

        <p
            v-if="bookings.data.length === 0"
            class="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            {{
                filters.q || filters.service || filters.staff
                    ? t('common.no_results')
                    : t('booking.list.empty')
            }}
        </p>
        <div v-else class="rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ t('booking.when') }}</TableHead>
                        <TableHead>{{ t('booking.service') }}</TableHead>
                        <TableHead>{{ t('booking.customer') }}</TableHead>
                        <TableHead v-if="staff.length">{{
                            t('booking.staff')
                        }}</TableHead>
                        <TableHead>{{ t('common.status') }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="one in bookings.data" :key="one.id">
                        <TableCell>
                            <button
                                type="button"
                                class="cursor-pointer text-left font-medium underline-offset-4 hover:underline"
                                @click="show(one)"
                            >
                                {{ one.when || one.number }}
                            </button>
                        </TableCell>
                        <TableCell>{{ one.service }}</TableCell>
                        <TableCell>
                            {{ one.name }}
                            <span class="block text-xs text-muted-foreground">{{
                                one.phone || one.email
                            }}</span>
                        </TableCell>
                        <TableCell v-if="staff.length">{{
                            one.staff
                        }}</TableCell>
                        <TableCell>
                            <Badge :variant="variant(one.status)">{{
                                t(`booking.statuses.${one.status}`)
                            }}</Badge>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
        <Pagination :page="bookings" />

        <section v-if="waits.length" class="space-y-2">
            <h2 class="font-semibold">{{ t('booking.waits.title') }}</h2>
            <p class="text-sm text-muted-foreground">
                {{ t('booking.waits.help') }}
            </p>
            <ul class="divide-y rounded-lg border text-sm">
                <li
                    v-for="wait in waits"
                    :key="wait.id"
                    class="flex flex-wrap gap-x-4 px-3 py-2"
                >
                    <span class="tabular-nums">{{ wait.day }}</span>
                    <span class="flex-1"
                        >{{ wait.name }} ({{ wait.email }}) –
                        {{
                            services.find((one) => one.id === wait.service_id)
                                ?.name
                        }}</span
                    >
                    <span v-if="wait.told" class="text-muted-foreground">{{
                        t('booking.waits.told')
                    }}</span>
                </li>
            </ul>
        </section>

        <Dialog
            :open="shown !== null"
            @update:open="(on) => (openId = on ? openId : null)"
        >
            <DialogContent
                v-if="shown"
                class="max-h-[90vh] overflow-y-auto sm:max-w-xl"
            >
                <DialogHeader>
                    <DialogTitle>{{ shown.service }}</DialogTitle>
                    <DialogDescription
                        >{{ shown.number }} ·
                        {{ format.dateTime(shown.created_at) }}
                        <template v-if="shown.series">
                            · {{ t('booking.list.series') }}</template
                        ></DialogDescription
                    >
                </DialogHeader>
                <Badge
                    class="justify-self-start"
                    :variant="variant(shown.status)"
                    >{{ t(`booking.statuses.${shown.status}`) }}</Badge
                >
                <dl
                    class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm [&_dt]:text-muted-foreground"
                >
                    <template v-if="shown.when">
                        <dt>{{ t('booking.when') }}</dt>
                        <dd class="font-medium">{{ shown.when }}</dd>
                    </template>
                    <template v-if="shown.staff">
                        <dt>{{ t('booking.staff') }}</dt>
                        <dd>{{ shown.staff }}</dd>
                    </template>
                    <template v-if="shown.location">
                        <dt>{{ t('booking.location') }}</dt>
                        <dd>{{ shown.location }}</dd>
                    </template>
                    <template v-if="shown.people > 1">
                        <dt>{{ t('booking.people') }}</dt>
                        <dd>{{ shown.people }}</dd>
                    </template>
                    <dt>{{ t('booking.customer') }}</dt>
                    <dd>
                        {{ shown.name }}
                        <a
                            v-if="shown.email"
                            class="block underline underline-offset-4"
                            :href="`mailto:${shown.email}`"
                            >{{ shown.email }}</a
                        >
                        <a
                            v-if="shown.phone"
                            class="block underline underline-offset-4"
                            :href="`tel:${shown.phone.replace(/[^0-9+]/g, '')}`"
                            >{{ shown.phone }}</a
                        >
                    </dd>
                    <template v-if="shown.note">
                        <dt>{{ t('booking.note') }}</dt>
                        <dd class="whitespace-pre-line">{{ shown.note }}</dd>
                    </template>
                    <template v-if="shown.price">
                        <dt>{{ t('booking.price') }}</dt>
                        <dd>
                            {{ shown.price }}
                            <span
                                v-if="shown.due || shown.paid"
                                class="block text-muted-foreground"
                                >{{
                                    shown.paid
                                        ? t('booking.list.paid', {
                                              amount: shown.paid,
                                          })
                                        : t('booking.list.due', {
                                              amount: shown.due ?? '',
                                          })
                                }}</span
                            >
                        </dd>
                    </template>
                    <template v-if="shown.lead">
                        <dt>{{ t('booking.list.lead') }}</dt>
                        <dd><LeadSource :lead="shown.lead" /></dd>
                    </template>
                </dl>
                <p
                    v-if="change.errors.do"
                    class="text-sm text-destructive"
                    role="alert"
                >
                    {{ change.errors.do }}
                </p>
                <div v-if="step === null" class="flex flex-wrap gap-2">
                    <Button
                        v-if="
                            shown.status === 'pending' &&
                            shown.kind !== 'request'
                        "
                        :disabled="change.processing"
                        @click="send('accept')"
                        >{{ t('booking.list.accept') }}</Button
                    >
                    <Button
                        v-if="
                            shown.status === 'pending' &&
                            shown.kind === 'request'
                        "
                        :disabled="change.processing"
                        @click="send('accept')"
                        >{{ t('booking.list.accept_request') }}</Button
                    >
                    <Button
                        v-if="shown.status === 'confirmed'"
                        variant="outline"
                        :disabled="change.processing"
                        @click="send('complete')"
                        >{{ t('booking.list.complete') }}</Button
                    >
                    <Button
                        v-if="
                            ['pending', 'confirmed'].includes(shown.status) &&
                            shown.kind === 'time'
                        "
                        variant="outline"
                        @click="step = 'move'"
                        >{{ t('booking.list.move') }}</Button
                    >
                    <Button
                        v-if="
                            ['pending', 'unpaid', 'confirmed'].includes(
                                shown.status,
                            )
                        "
                        variant="outline"
                        @click="step = 'cancel'"
                        >{{
                            t(
                                shown.status === 'pending'
                                    ? 'booking.list.decline'
                                    : 'booking.list.cancel',
                            )
                        }}</Button
                    >
                    <Button variant="ghost" @click="remove(shown)">{{
                        t('common.delete')
                    }}</Button>
                </div>
                <form
                    v-else-if="step === 'cancel'"
                    class="grid gap-3 rounded-lg border p-3"
                    @submit.prevent="send('cancel')"
                >
                    <FormField
                        :label="t('booking.list.message')"
                        :help="
                            shown.email
                                ? t('booking.list.message_help')
                                : t('booking.list.no_email')
                        "
                        :error="change.errors.message"
                        v-slot="{ field }"
                    >
                        <textarea
                            v-bind="field"
                            v-model="change.message"
                            rows="3"
                            maxlength="1000"
                            class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                        />
                    </FormField>
                    <p v-if="shown.paid" class="text-sm">
                        {{ t('booking.list.refund_help') }}
                    </p>
                    <div class="flex gap-2">
                        <Button
                            type="submit"
                            variant="destructive"
                            :disabled="change.processing"
                            >{{ t('booking.list.cancel_sure') }}</Button
                        >
                        <Button
                            type="button"
                            variant="ghost"
                            @click="step = null"
                            >{{ t('common.cancel') }}</Button
                        >
                    </div>
                </form>
                <form
                    v-else
                    class="grid gap-3 rounded-lg border p-3 sm:grid-cols-2"
                    @submit.prevent="send('move')"
                >
                    <FormField
                        :label="t('booking.list.new_time')"
                        :error="change.errors.start"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="change.start"
                            type="datetime-local"
                            required
                        />
                    </FormField>
                    <template v-if="staff.length">
                        <FormField
                            :label="t('booking.staff')"
                            :error="change.errors.staff"
                            v-slot="{ field }"
                        >
                            <NativeSelect
                                v-bind="field"
                                v-model="change.staff"
                                :options="pick(staff, '–')"
                            />
                        </FormField>
                    </template>
                    <div class="flex gap-2 sm:col-span-2">
                        <Button type="submit" :disabled="change.processing">{{
                            t('booking.list.move_sure')
                        }}</Button>
                        <Button
                            type="button"
                            variant="ghost"
                            @click="step = null"
                            >{{ t('common.cancel') }}</Button
                        >
                    </div>
                </form>
                <OnlinePayments
                    v-if="shown.payments.length"
                    :payments="shown.payments"
                    :currency="shown.currency"
                    :help="t('booking.list.refund_note')"
                />
                <form class="grid gap-2" @submit.prevent="send('note')">
                    <FormField
                        :label="t('booking.list.admin_note')"
                        :help="t('booking.list.admin_note_help')"
                        :error="change.errors.admin_note"
                        v-slot="{ field }"
                    >
                        <textarea
                            v-bind="field"
                            v-model="change.admin_note"
                            rows="2"
                            maxlength="2000"
                            class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                        />
                    </FormField>
                    <div class="flex items-center gap-4">
                        <Button
                            type="submit"
                            variant="outline"
                            size="sm"
                            :disabled="change.processing"
                            >{{ t('common.save') }}</Button
                        >
                        <a
                            class="text-sm underline underline-offset-4"
                            :href="shown.url"
                            target="_blank"
                            rel="noopener"
                            >{{ t('booking.list.page') }}</a
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="isNew">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <form class="grid gap-4" @submit.prevent="write">
                    <DialogHeader>
                        <DialogTitle>{{ t('booking.list.new') }}</DialogTitle>
                        <DialogDescription>{{
                            t('booking.list.new_help')
                        }}</DialogDescription>
                    </DialogHeader>
                    <div class="grid items-start gap-4 sm:grid-cols-2">
                        <FormField
                            class="sm:col-span-2"
                            :label="t('booking.service')"
                            :error="written.errors.service"
                            v-slot="{ field }"
                        >
                            <NativeSelect
                                v-bind="field"
                                v-model="written.service"
                                :options="
                                    bookable.map((one) => ({
                                        value: one.id,
                                        label: one.name,
                                    }))
                                "
                            />
                        </FormField>
                        <FormField
                            :label="t('booking.list.start')"
                            :error="written.errors.start"
                            v-slot="{ field }"
                        >
                            <Input
                                v-bind="field"
                                v-model="written.start"
                                type="datetime-local"
                                required
                            />
                        </FormField>
                        <template v-if="(chosen?.units_max ?? 1) > 1">
                            <FormField
                                :label="
                                    t(
                                        chosen?.kind === 'days'
                                            ? 'booking.list.days'
                                            : 'booking.list.units',
                                    )
                                "
                                :error="written.errors.units"
                                v-slot="{ field }"
                            >
                                <Input
                                    v-bind="field"
                                    v-model="written.units"
                                    type="number"
                                    min="1"
                                    :max="chosen?.units_max"
                                />
                            </FormField>
                        </template>
                        <template v-if="staff.length">
                            <FormField
                                :label="t('booking.staff')"
                                :error="written.errors.staff"
                                v-slot="{ field }"
                            >
                                <NativeSelect
                                    v-bind="field"
                                    v-model="written.staff"
                                    :options="pick(staff, '–')"
                                />
                            </FormField>
                        </template>
                        <template v-if="locations.length">
                            <FormField
                                :label="t('booking.location')"
                                :error="written.errors.location"
                                v-slot="{ field }"
                            >
                                <NativeSelect
                                    v-bind="field"
                                    v-model="written.location"
                                    :options="pick(locations, '–')"
                                />
                            </FormField>
                        </template>
                        <FormField
                            class="sm:col-span-2"
                            :label="t('booking.name')"
                            :error="written.errors.name"
                            v-slot="{ field }"
                        >
                            <Input
                                v-bind="field"
                                v-model="written.name"
                                maxlength="160"
                                autocomplete="off"
                                required
                            />
                        </FormField>
                        <FormField
                            :label="t('booking.email')"
                            :error="written.errors.email"
                            v-slot="{ field }"
                        >
                            <Input
                                v-bind="field"
                                v-model="written.email"
                                type="email"
                                maxlength="190"
                                autocomplete="off"
                            />
                        </FormField>
                        <FormField
                            :label="t('booking.phone')"
                            :error="written.errors.phone"
                            v-slot="{ field }"
                        >
                            <Input
                                v-bind="field"
                                v-model="written.phone"
                                maxlength="60"
                                autocomplete="off"
                            />
                        </FormField>
                        <FormField
                            class="sm:col-span-2"
                            :label="t('booking.note')"
                            :error="written.errors.note"
                            v-slot="{ field }"
                        >
                            <Input
                                v-bind="field"
                                v-model="written.note"
                                maxlength="2000"
                            />
                        </FormField>
                    </div>
                    <Label
                        v-if="written.email"
                        class="flex items-center gap-2 font-normal"
                    >
                        <Checkbox v-model="written.tell" />
                        {{ t('booking.list.tell') }}
                    </Label>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="isNew = false"
                            >{{ t('common.cancel') }}</Button
                        >
                        <Button type="submit" :disabled="written.processing">{{
                            t('common.save')
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
