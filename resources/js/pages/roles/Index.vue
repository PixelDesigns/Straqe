<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { toast } from 'vue-sonner';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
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
    layout: { breadcrumbs: [{ title: t('roles.title'), href: urls.roles }] },
});

type RoleRow = {
    id: number;
    name: string;
    is_system: boolean;
    is_developer: boolean;
    requires_two_factor: boolean;
    capability_count: number;
    users_count: number;
};

defineProps<{ roles: RoleRow[] }>();

async function remove(role: RoleRow): Promise<void> {
    if (
        await confirm({
            title: t('roles.delete_title', { name: role.name }),
            text: t('confirm.irreversible'),
            button: t('common.delete'),
            destructive: true,
        })
    ) {
        router.delete(urls.role(role.id), {
            preserveScroll: true,
            onError: (errors) => toast.error(Object.values(errors)[0] ?? ''),
        });
    }
}
</script>

<template>
    <div class="space-y-6 px-4 py-6">
        <PageHeader
            :title="t('roles.title')"
            :description="t('roles.developer_note')"
        >
            <Button as-child>
                <Link :href="urls.roleCreate">
                    <Plus />
                    {{ t('roles.create') }}
                </Link>
            </Button>
        </PageHeader>

        <div class="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ t('common.name') }}</TableHead>
                        <TableHead>{{ t('roles.users_count') }}</TableHead>
                        <TableHead>{{ t('roles.capabilities') }}</TableHead>
                        <TableHead>{{ t('roles.two_factor') }}</TableHead>
                        <TableHead class="w-24">
                            <span class="sr-only">
                                {{ t('common.actions') }}
                            </span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="role in roles" :key="role.id">
                        <TableCell class="font-medium">
                            {{ role.name }}
                            <span
                                v-if="role.is_system"
                                class="font-normal text-muted-foreground"
                            >
                                ({{ t('roles.system') }})
                            </span>
                        </TableCell>
                        <TableCell>{{ role.users_count }}</TableCell>
                        <TableCell>
                            {{
                                role.is_developer
                                    ? t('roles.all_capabilities')
                                    : role.capability_count
                            }}
                        </TableCell>
                        <TableCell>
                            {{
                                t(
                                    role.requires_two_factor
                                        ? 'roles.yes'
                                        : 'roles.no',
                                )
                            }}
                        </TableCell>
                        <TableCell class="text-right whitespace-nowrap">
                            <Button
                                v-if="!role.is_developer"
                                variant="ghost"
                                size="icon"
                                as-child
                            >
                                <Link
                                    :href="urls.roleEdit(role.id)"
                                    :aria-label="`${t('common.edit')}: ${role.name}`"
                                >
                                    <Pencil />
                                </Link>
                            </Button>
                            <Button
                                v-if="!role.is_system"
                                variant="ghost"
                                size="icon"
                                :aria-label="`${t('common.delete')}: ${role.name}`"
                                @click="remove(role)"
                            >
                                <Trash2 />
                            </Button>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
    </div>
</template>
