<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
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
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: t('shop.coupons.title'), href: urls.shopCoupons },
        ],
    },
});

type Coupon = {
    id: string;
    code: string;
    kind: 'percent' | 'fixed' | 'shipping';
    percent: number | null;
    amount: string | null;
    amount_text: string | null;
    min_total: string | null;
    max_uses: number | null;
    used: number;
    once_per_email: boolean;
    not_on_sale: boolean;
    categories: string[];
    starts_at: string | null;
    ends_at: string | null;
    enabled: boolean;
    note: string | null;
};

const props = defineProps<{
    coupons: Coupon[];
    categories: { group: string; name: string; depth: number }[];
    currency: string;
}>();

const editing = ref<Coupon | null>(null);
const open = ref(false);
const blank = {
    code: '',
    kind: 'percent' as Coupon['kind'],
    percent: 10 as number | string,
    amount: '',
    min_total: '',
    max_uses: '' as number | string,
    once_per_email: false,
    not_on_sale: false,
    categories: [] as string[],
    starts_at: '',
    ends_at: '',
    enabled: true,
    note: '',
};
const form = useForm({ ...blank });

function openForm(coupon: Coupon | null): void {
    editing.value = coupon;
    form.clearErrors();
    Object.assign(
        form,
        coupon === null
            ? { ...blank, categories: [] }
            : {
                  code: coupon.code,
                  kind: coupon.kind,
                  percent: coupon.percent ?? '',
                  amount: coupon.amount ?? '',
                  min_total: coupon.min_total ?? '',
                  max_uses: coupon.max_uses ?? '',
                  once_per_email: coupon.once_per_email,
                  not_on_sale: coupon.not_on_sale,
                  categories: [...coupon.categories],
                  starts_at: coupon.starts_at ?? '',
                  ends_at: coupon.ends_at ?? '',
                  enabled: coupon.enabled,
                  note: coupon.note ?? '',
              },
    );
    open.value = true;
}

function save(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    };

    if (editing.value) {
        form.put(urls.shopCoupon(editing.value.id), options);
    } else {
        form.post(urls.shopCoupons, options);
    }
}

async function remove(coupon: Coupon): Promise<void> {
    if (
        await confirm({
            title: t('shop.coupons.delete_title'),
            text: t('shop.coupons.delete_text', { code: coupon.code }),
            button: t('common.delete'),
            destructive: true,
        })
    ) {
        router.delete(urls.shopCoupon(coupon.id), { preserveScroll: true });
    }
}

function toggle(group: string, on: boolean | 'indeterminate'): void {
    form.categories =
        on === true
            ? [...form.categories, group]
            : form.categories.filter((item) => item !== group);
}

const value = (coupon: Coupon): string =>
    coupon.kind === 'percent'
        ? `${coupon.percent}%`
        : coupon.kind === 'fixed'
          ? (coupon.amount_text ?? '')
          : t('shop.coupons.kinds.shipping');
const period = (coupon: Coupon): string =>
    coupon.starts_at === null && coupon.ends_at === null
        ? t('shop.coupons.always')
        : [coupon.starts_at, coupon.ends_at]
              .map((at) => (at ? at.replace('T', ' ') : '…'))
              .join(' – ');
const kinds = (['percent', 'fixed', 'shipping'] as const).map((kind) => ({
    value: kind,
    label: t(`shop.coupons.kinds.${kind}`),
}));
</script>

<template>
    <div class="max-w-5xl space-y-6 px-4 py-6">
        <PageHeader
            :title="t('shop.coupons.title')"
            :description="t('shop.coupons.description')"
        >
            <Button @click="openForm(null)">
                <Plus />
                {{ t('shop.coupons.new') }}
            </Button>
        </PageHeader>

        <div class="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{
                            t('shop.coupons.fields.code')
                        }}</TableHead>
                        <TableHead>{{ t('shop.coupons.value') }}</TableHead>
                        <TableHead>{{ t('shop.coupons.uses') }}</TableHead>
                        <TableHead>{{ t('shop.coupons.period') }}</TableHead>
                        <TableHead class="w-20" />
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="coupon in props.coupons" :key="coupon.id">
                        <TableCell>
                            <span class="font-mono font-medium">{{
                                coupon.code
                            }}</span>
                            <Badge
                                v-if="!coupon.enabled"
                                variant="secondary"
                                class="ml-2"
                                >{{ t('shop.coupons.off') }}</Badge
                            >
                            <span
                                v-if="coupon.note"
                                class="block text-xs text-muted-foreground"
                                >{{ coupon.note }}</span
                            >
                        </TableCell>
                        <TableCell>{{ value(coupon) }}</TableCell>
                        <TableCell class="tabular-nums">{{
                            coupon.max_uses === null
                                ? coupon.used
                                : `${coupon.used} / ${coupon.max_uses}`
                        }}</TableCell>
                        <TableCell class="text-muted-foreground">{{
                            period(coupon)
                        }}</TableCell>
                        <TableCell class="text-right">
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="`${t('shop.coupons.edit')}: ${coupon.code}`"
                                @click="openForm(coupon)"
                            >
                                <Pencil />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="`${t('common.delete')}: ${coupon.code}`"
                                @click="remove(coupon)"
                            >
                                <Trash2 />
                            </Button>
                        </TableCell>
                    </TableRow>
                    <TableRow v-if="props.coupons.length === 0">
                        <TableCell
                            colspan="5"
                            class="py-6 text-center text-muted-foreground"
                        >
                            {{ t('shop.coupons.empty') }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <form class="grid gap-4" @submit.prevent="save">
                    <DialogHeader>
                        <DialogTitle>{{
                            t(
                                editing
                                    ? 'shop.coupons.edit'
                                    : 'shop.coupons.new',
                            )
                        }}</DialogTitle>
                        <DialogDescription>{{
                            t('shop.coupons.form_help')
                        }}</DialogDescription>
                    </DialogHeader>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormField
                            :label="t('shop.coupons.fields.code')"
                            :error="form.errors.code"
                            v-slot="{ field }"
                        >
                            <Input
                                v-bind="field"
                                v-model="form.code"
                                class="font-mono uppercase"
                                maxlength="40"
                                spellcheck="false"
                                autocomplete="off"
                                required
                            />
                        </FormField>
                        <FormField
                            :label="t('shop.coupons.fields.kind')"
                            :error="form.errors.kind"
                            v-slot="{ field }"
                        >
                            <NativeSelect
                                v-bind="field"
                                v-model="form.kind"
                                :options="kinds"
                            />
                        </FormField>
                        <FormField
                            v-if="form.kind === 'percent'"
                            :label="t('shop.coupons.fields.percent')"
                            :error="form.errors.percent"
                            v-slot="{ field }"
                        >
                            <Input
                                v-bind="field"
                                v-model="form.percent"
                                type="number"
                                min="1"
                                max="100"
                                required
                            />
                        </FormField>
                        <FormField
                            v-if="form.kind === 'fixed'"
                            :label="
                                t('shop.coupons.fields.amount', { currency })
                            "
                            :error="form.errors.amount"
                            v-slot="{ field }"
                        >
                            <Input
                                v-bind="field"
                                v-model="form.amount"
                                inputmode="decimal"
                                required
                            />
                        </FormField>
                        <FormField
                            class="sm:col-span-2"
                            :label="
                                t('shop.coupons.fields.min_total', { currency })
                            "
                            :help="t('shop.coupons.min_total_help')"
                            :error="form.errors.min_total"
                            v-slot="{ field }"
                        >
                            <Input
                                v-bind="field"
                                v-model="form.min_total"
                                inputmode="decimal"
                            />
                        </FormField>
                        <FormField
                            class="sm:col-span-2"
                            :label="t('shop.coupons.fields.max_uses')"
                            :help="t('shop.coupons.max_uses_help')"
                            :error="form.errors.max_uses"
                            v-slot="{ field }"
                        >
                            <Input
                                v-bind="field"
                                v-model="form.max_uses"
                                type="number"
                                min="1"
                            />
                        </FormField>
                        <FormField
                            :label="t('shop.coupons.fields.starts_at')"
                            :error="form.errors.starts_at"
                            v-slot="{ field }"
                        >
                            <Input
                                v-bind="field"
                                v-model="form.starts_at"
                                type="datetime-local"
                            />
                        </FormField>
                        <FormField
                            :label="t('shop.coupons.fields.ends_at')"
                            :error="form.errors.ends_at"
                            v-slot="{ field }"
                        >
                            <Input
                                v-bind="field"
                                v-model="form.ends_at"
                                type="datetime-local"
                            />
                        </FormField>
                    </div>
                    <Label class="flex items-center gap-2 font-normal">
                        <Checkbox v-model="form.once_per_email" />
                        {{ t('shop.coupons.fields.once_per_email') }}
                    </Label>
                    <Label class="flex items-center gap-2 font-normal">
                        <Checkbox v-model="form.not_on_sale" />
                        {{ t('shop.coupons.fields.not_on_sale') }}
                    </Label>
                    <fieldset v-if="categories.length" class="grid gap-2">
                        <legend class="text-sm font-medium">
                            {{ t('shop.coupons.fields.categories') }}
                        </legend>
                        <p class="text-xs text-muted-foreground">
                            {{ t('shop.coupons.categories_help') }}
                        </p>
                        <div
                            class="grid max-h-48 gap-1 overflow-y-auto rounded-md border p-2"
                        >
                            <Label
                                v-for="category in categories"
                                :key="category.group"
                                class="flex items-center gap-2 font-normal"
                                :style="{
                                    paddingLeft: `${category.depth * 1.25}rem`,
                                }"
                            >
                                <Checkbox
                                    :model-value="
                                        form.categories.includes(category.group)
                                    "
                                    @update:model-value="
                                        (on) => toggle(category.group, on)
                                    "
                                />
                                {{ category.name }}
                            </Label>
                        </div>
                    </fieldset>
                    <FormField
                        :label="t('shop.coupons.fields.note')"
                        :error="form.errors.note"
                        v-slot="{ field }"
                    >
                        <Input
                            v-bind="field"
                            v-model="form.note"
                            maxlength="200"
                        />
                    </FormField>
                    <Label class="flex items-center gap-2 font-normal">
                        <Checkbox v-model="form.enabled" />
                        {{ t('shop.coupons.fields.enabled') }}
                    </Label>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="open = false"
                            >{{ t('common.cancel') }}</Button
                        >
                        <Button type="submit" :disabled="form.processing">{{
                            t('common.save')
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
