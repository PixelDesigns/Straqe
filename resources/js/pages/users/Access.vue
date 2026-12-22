<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Check, CircleCheck, CircleX, ShieldAlert } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import SystemCheckList from '@/components/SystemCheckList.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { SystemCheck } from '@/types/ui';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('access.title'), href: urls.access }],
    },
});

type Answer = {
    allowed: boolean;
    steps: { ok: boolean; text: string }[];
    advice: string | null;
};

const props = defineProps<{
    users: { id: number; name: string; role: string }[];
    subjects: {
        id: string;
        label: string;
        group: 'page' | 'right' | 'module';
    }[];
    roles: {
        id: number;
        name: string;
        users_count: number;
        can_edit: boolean;
    }[];
    groups: {
        label: string;
        items: {
            key: string;
            label: string;
            developer_only: boolean;
            powerful: boolean;
            roles: number[];
        }[];
    }[];
    checks: SystemCheck[];
}>();

const user = ref('');
const subject = ref('');
const answer = ref<Answer | null>(null);
const failed = ref(false);
const filter = ref('');

const subjectGroups = computed(() =>
    (['page', 'right', 'module'] as const)
        .map((group) => ({
            group,
            items: props.subjects.filter((item) => item.group === group),
        }))
        .filter((group) => group.items.length > 0),
);
const shown = computed(() => {
    const words = filter.value.trim().toLocaleLowerCase('hu');

    return props.groups
        .map((group) => ({
            ...group,
            items: group.items.filter((item) =>
                `${group.label} ${item.label}`
                    .toLocaleLowerCase('hu')
                    .includes(words),
            ),
        }))
        .filter((group) => group.items.length > 0);
});

// Only the answer to the last question counts.
let asked = 0;

watch([user, subject], async () => {
    const question = ++asked;
    answer.value = null;
    failed.value = false;

    if (user.value === '' || subject.value === '') {
        return;
    }

    const query = new URLSearchParams({
        user: user.value,
        subject: subject.value,
    });
    const result = await requestJson<Answer>(
        'GET',
        `${urls.accessExplain}?${query.toString()}`,
    );

    if (question === asked) {
        answer.value = result.ok ? result.data : null;
        failed.value = !result.ok;
    }
});

const select =
    'h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';
</script>

<template>
    <div class="max-w-5xl space-y-10 px-4 py-6">
        <PageHeader
            :title="t('access.title')"
            :description="t('access.description')"
        />

        <section class="max-w-3xl space-y-4" aria-labelledby="access-why">
            <div>
                <h2 id="access-why" class="font-medium">
                    {{ t('access.why') }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{ t('access.why_help') }}
                </p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="access-user">{{ t('access.user') }}</Label>
                    <select id="access-user" v-model="user" :class="select">
                        <option value="">{{ t('access.choose') }}</option>
                        <option
                            v-for="item in users"
                            :key="item.id"
                            :value="String(item.id)"
                        >
                            {{ item.name }} ({{ item.role }})
                        </option>
                    </select>
                </div>
                <div class="grid gap-2">
                    <Label for="access-subject">{{
                        t('access.subject')
                    }}</Label>
                    <select
                        id="access-subject"
                        v-model="subject"
                        :class="select"
                    >
                        <option value="">{{ t('access.choose') }}</option>
                        <optgroup
                            v-for="group in subjectGroups"
                            :key="group.group"
                            :label="t(`access.group_${group.group}`)"
                        >
                            <option
                                v-for="item in group.items"
                                :key="item.id"
                                :value="item.id"
                            >
                                {{ item.label }}
                            </option>
                        </optgroup>
                    </select>
                </div>
            </div>
            <div role="status">
                <div
                    v-if="answer"
                    class="space-y-3 rounded-lg border p-4 text-sm"
                >
                    <p
                        class="flex items-center gap-2 font-semibold"
                        :class="
                            answer.allowed
                                ? 'text-green-700 dark:text-green-500'
                                : 'text-red-700 dark:text-red-500'
                        "
                    >
                        <component
                            :is="answer.allowed ? CircleCheck : CircleX"
                            class="size-5"
                            aria-hidden="true"
                        />
                        {{
                            t(
                                answer.allowed
                                    ? 'access.allowed'
                                    : 'access.denied',
                            )
                        }}
                    </p>
                    <ol class="space-y-2">
                        <li
                            v-for="step in answer.steps"
                            :key="step.text"
                            class="flex gap-2"
                        >
                            <component
                                :is="step.ok ? CircleCheck : CircleX"
                                class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                role="img"
                                :aria-label="
                                    t(step.ok ? 'access.yes' : 'access.no')
                                "
                            />
                            {{ step.text }}
                        </li>
                    </ol>
                    <p v-if="answer.advice" class="border-t pt-3">
                        <span class="font-medium">{{
                            t('access.advice')
                        }}</span>
                        {{ answer.advice }}
                    </p>
                </div>
                <p v-else-if="failed" class="text-sm text-destructive">
                    {{ t('access.failed') }}
                </p>
            </div>
        </section>

        <section class="max-w-3xl space-y-4" aria-labelledby="access-review">
            <div>
                <h2 id="access-review" class="font-medium">
                    {{ t('access.review') }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{ t('access.review_help') }}
                </p>
            </div>
            <SystemCheckList :checks="checks" />
        </section>

        <section class="space-y-4" aria-labelledby="access-matrix">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 id="access-matrix" class="font-medium">
                        {{ t('access.matrix') }}
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{ t('access.matrix_help') }}
                    </p>
                </div>
                <Input
                    v-model="filter"
                    type="search"
                    class="w-64"
                    :placeholder="t('access.filter')"
                    :aria-label="t('access.filter')"
                />
            </div>
            <div class="max-h-[42rem] overflow-auto rounded-lg border">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 z-10 bg-background shadow-sm">
                        <tr>
                            <th scope="col" class="px-3 py-2 text-left">
                                {{ t('access.right') }}
                            </th>
                            <th
                                v-for="role in roles"
                                :key="role.id"
                                scope="col"
                                class="px-3 py-2 text-center font-medium"
                            >
                                <Link
                                    v-if="role.can_edit"
                                    :href="urls.roleEdit(role.id)"
                                    class="underline underline-offset-4"
                                    >{{ role.name }}</Link
                                >
                                <template v-else>{{ role.name }}</template>
                                <span
                                    class="block text-xs font-normal text-muted-foreground"
                                    >{{ role.users_count }}</span
                                >
                            </th>
                        </tr>
                    </thead>
                    <tbody v-for="group in shown" :key="group.label">
                        <tr class="bg-muted/60">
                            <th
                                scope="colgroup"
                                :colspan="roles.length + 1"
                                class="px-3 py-1.5 text-left text-xs font-semibold"
                            >
                                {{ group.label }}
                            </th>
                        </tr>
                        <tr
                            v-for="item in group.items"
                            :key="item.key"
                            class="border-t"
                        >
                            <th
                                scope="row"
                                class="px-3 py-2 text-left font-normal"
                            >
                                {{ item.label }}
                                <ShieldAlert
                                    v-if="item.powerful"
                                    class="ml-1 inline size-3.5 text-amber-700 dark:text-amber-500"
                                    role="img"
                                    :aria-label="t('access.powerful')"
                                />
                            </th>
                            <td
                                v-for="role in roles"
                                :key="role.id"
                                class="px-3 py-2 text-center"
                            >
                                <Check
                                    v-if="item.roles.includes(role.id)"
                                    class="mx-auto size-4 text-green-700 dark:text-green-500"
                                    role="img"
                                    :aria-label="t('access.yes')"
                                />
                                <span
                                    v-else
                                    class="text-muted-foreground"
                                    role="img"
                                    :aria-label="t('access.no')"
                                    >–</span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
