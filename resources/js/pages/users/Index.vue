<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Ellipsis, Plus } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { ref, watch } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import UserDialog from '@/components/UserDialog.vue';
import { confirm } from '@/composables/useConfirm';
import { copyToClipboard } from '@/composables/useCopy';
import { useFormats } from '@/composables/useFormats';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { Paginated } from '@/types/ui';
import type { ManagedUser, RoleOption } from '@/types/users';

defineOptions({
    layout: { breadcrumbs: [{ title: t('users.title'), href: urls.users }] },
});

const props = defineProps<{
    users: Paginated<ManagedUser>;
    search: string;
    roles: RoleOption[];
    languages: Record<string, string>;
    canInvite: boolean;
}>();

const page = usePage();
const format = useFormats();

const dialogOpen = ref(false);
const editedUser = ref<ManagedUser | null>(null);

function openDialog(user: ManagedUser | null): void {
    editedUser.value = user;
    dialogOpen.value = true;
}

const search = ref(props.search);
watch(
    search,
    useDebounceFn((value: string) => {
        router.get(urls.users, value ? { search: value } : {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['users', 'search'],
        });
    }, 300),
);

const options = { preserveScroll: true };

async function disable(user: ManagedUser): Promise<void> {
    if (
        await confirm({
            title: t('users.disable_title', { name: user.name }),
            text: t('users.disable_text'),
            button: t('users.disable'),
        })
    ) {
        router.post(urls.user(user.id, 'disable'), {}, options);
    }
}

async function resetTwoFactor(user: ManagedUser): Promise<void> {
    if (
        await confirm({
            title: t('users.reset_title', { name: user.name }),
            text: t('users.reset_text'),
            button: t('users.reset_two_factor'),
        })
    ) {
        router.post(urls.user(user.id, 'reset-two-factor'), {}, options);
    }
}

async function remove(user: ManagedUser): Promise<void> {
    if (
        await confirm({
            title: t('users.delete_title', { name: user.name }),
            text: t('confirm.irreversible'),
            button: t('common.delete'),
            destructive: true,
        })
    ) {
        router.delete(urls.user(user.id), options);
    }
}

const statusLabels = {
    active: t('users.status_active'),
    invited: t('users.status_invited'),
    disabled: t('users.status_disabled'),
};
</script>

<template>
    <div class="space-y-6 px-4 py-6">
        <PageHeader :title="t('users.title')">
            <Button v-if="canInvite" @click="openDialog(null)">
                <Plus />
                {{ t('users.invite') }}
            </Button>
        </PageHeader>

        <Input
            v-model="search"
            type="search"
            class="max-w-sm"
            :placeholder="t('users.search')"
            :aria-label="t('users.search')"
        />

        <div class="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ t('common.name') }}</TableHead>
                        <TableHead>{{ t('users.role') }}</TableHead>
                        <TableHead>{{ t('common.status') }}</TableHead>
                        <TableHead>{{ t('users.two_factor') }}</TableHead>
                        <TableHead>{{ t('users.last_login') }}</TableHead>
                        <TableHead class="w-12">
                            <span class="sr-only">
                                {{ t('common.actions') }}
                            </span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-if="users.data.length === 0">
                        <TableCell
                            colspan="6"
                            class="py-10 text-center text-muted-foreground"
                        >
                            {{ t('users.empty') }}
                        </TableCell>
                    </TableRow>
                    <TableRow v-for="user in users.data" :key="user.id">
                        <TableCell>
                            <div class="font-medium">
                                {{ user.name }}
                                <span
                                    v-if="user.id === page.props.auth.user.id"
                                    class="font-normal text-muted-foreground"
                                >
                                    ({{ t('users.you') }})
                                </span>
                            </div>
                            <div class="text-muted-foreground">
                                {{ user.email }}
                            </div>
                        </TableCell>
                        <TableCell>{{ user.role.name }}</TableCell>
                        <TableCell>
                            <Badge
                                :variant="
                                    user.status === 'active'
                                        ? 'secondary'
                                        : 'outline'
                                "
                            >
                                {{ statusLabels[user.status] }}
                            </Badge>
                        </TableCell>
                        <TableCell>
                            {{
                                t(
                                    user.two_factor
                                        ? 'users.two_factor_on'
                                        : 'users.two_factor_off',
                                )
                            }}
                        </TableCell>
                        <TableCell class="whitespace-nowrap">
                            {{
                                user.last_login_at
                                    ? format.dateTime(user.last_login_at)
                                    : t('common.never')
                            }}
                        </TableCell>
                        <TableCell>
                            <DropdownMenu
                                v-if="
                                    user.can.update ||
                                    user.can.delete ||
                                    user.can.resend
                                "
                            >
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        :aria-label="`${t('common.actions')}: ${user.name}`"
                                    >
                                        <Ellipsis />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem
                                        v-if="user.can.update"
                                        @select="openDialog(user)"
                                    >
                                        {{ t('common.edit') }}
                                    </DropdownMenuItem>
                                    <template v-if="user.can.resend">
                                        <DropdownMenuItem
                                            @select="
                                                router.post(
                                                    urls.user(
                                                        user.id,
                                                        'invitation',
                                                    ),
                                                    {},
                                                    options,
                                                )
                                            "
                                        >
                                            {{ t('users.resend') }}
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            @select="
                                                copyToClipboard(
                                                    user.invitation_url ?? '',
                                                )
                                            "
                                        >
                                            {{ t('users.copy_link') }}
                                        </DropdownMenuItem>
                                    </template>
                                    <template v-if="user.can.update">
                                        <DropdownMenuItem
                                            v-if="user.two_factor"
                                            @select="resetTwoFactor(user)"
                                        >
                                            {{ t('users.reset_two_factor') }}
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            v-if="user.status === 'disabled'"
                                            @select="
                                                router.post(
                                                    urls.user(
                                                        user.id,
                                                        'enable',
                                                    ),
                                                    {},
                                                    options,
                                                )
                                            "
                                        >
                                            {{ t('users.enable') }}
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            v-if="user.status === 'active'"
                                            @select="disable(user)"
                                        >
                                            {{ t('users.disable') }}
                                        </DropdownMenuItem>
                                    </template>
                                    <template v-if="user.can.delete">
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            variant="destructive"
                                            @select="remove(user)"
                                        >
                                            {{ t('common.delete') }}
                                        </DropdownMenuItem>
                                    </template>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>

        <Pagination :page="users" />
    </div>

    <UserDialog
        v-model:open="dialogOpen"
        :user="editedUser"
        :roles="roles"
        :languages="languages"
    />
</template>
