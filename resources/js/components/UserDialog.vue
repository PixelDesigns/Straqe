<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import FormField from '@/components/FormField.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { ManagedUser, RoleOption } from '@/types/users';

/** Invites someone when there is no user, edits the user otherwise. */
const props = defineProps<{
    user: ManagedUser | null;
    roles: RoleOption[];
    languages: Record<string, string>;
}>();
const open = defineModel<boolean>('open', { required: true });

const form = useForm({ name: '', email: '', role_id: 0, language: '' });

watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    form.clearErrors();
    form.name = props.user?.name ?? '';
    form.email = props.user?.email ?? '';
    form.language = props.user?.language ?? document.documentElement.lang;
    // Never preselects the developer role, which comes first.
    form.role_id =
        props.user?.role.id ?? props.roles[props.roles.length - 1]?.id ?? 0;
});

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
        },
    };

    if (props.user) {
        form.put(urls.user(props.user.id), options);
    } else {
        form.post(urls.users, options);
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <form class="space-y-6" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>
                        {{ t(user ? 'users.edit_title' : 'users.invite') }}
                    </DialogTitle>
                    <DialogDescription :class="{ 'sr-only': user }">
                        {{ user ? user.email : t('users.invite_description') }}
                    </DialogDescription>
                </DialogHeader>
                <FormField
                    :label="t('common.name')"
                    :error="form.errors.name"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="form.name"
                        required
                        autocomplete="off"
                    />
                </FormField>
                <FormField
                    :label="t('common.email')"
                    :error="form.errors.email"
                    v-slot="{ field }"
                >
                    <Input
                        v-bind="field"
                        v-model="form.email"
                        type="email"
                        required
                        autocomplete="off"
                    />
                </FormField>
                <FormField
                    :label="t('users.role')"
                    :error="form.errors.role_id"
                    v-slot="{ field }"
                >
                    <NativeSelect
                        v-bind="field"
                        v-model="form.role_id"
                        :options="
                            roles.map((role) => ({
                                value: role.id,
                                label: role.name,
                            }))
                        "
                    />
                </FormField>
                <FormField
                    :label="t('settings.language')"
                    :help="user ? undefined : t('users.language_help')"
                    :error="form.errors.language"
                    v-slot="{ field }"
                >
                    <NativeSelect
                        v-bind="field"
                        v-model="form.language"
                        :options="
                            Object.entries(languages).map(([value, label]) => ({
                                value,
                                label,
                            }))
                        "
                    />
                </FormField>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="open = false"
                    >
                        {{ t('common.cancel') }}
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        <Spinner v-if="form.processing" />
                        {{ t(user ? 'common.save' : 'users.invite_button') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
