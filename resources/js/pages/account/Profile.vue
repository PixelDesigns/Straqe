<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: t('settings.profile'),
                href: urls.profile,
            },
        ],
    },
});

const props = defineProps<{
    language: string;
    languages: Record<string, string>;
    bio: string | null;
}>();

const page = usePage();
const user = computed(() => page.props.auth.user);
/** Another address needs the password: it opens the account. */
const email = ref(user.value.email);
const language = ref(props.language);
</script>

<template>
    <Head :title="t('settings.profile')" />

    <h1 class="sr-only">{{ t('settings.profile') }}</h1>

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            :title="t('settings.profile')"
            :description="t('settings.profile_description')"
        />

        <Form
            :action="urls.profile"
            method="patch"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="name">{{ t('common.name') }}</Label>
                <Input
                    id="name"
                    class="mt-1 block w-full"
                    name="name"
                    :default-value="user.name"
                    required
                    autocomplete="name"
                />
                <InputError class="mt-2" :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">{{ t('common.email') }}</Label>
                <Input
                    id="email"
                    type="email"
                    class="mt-1 block w-full"
                    name="email"
                    :default-value="user.email"
                    required
                    autocomplete="username"
                    @update:model-value="email = String($event)"
                />
                <InputError class="mt-2" :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="bio">{{ t('settings.bio') }}</Label>
                <textarea
                    id="bio"
                    name="bio"
                    rows="3"
                    maxlength="500"
                    class="mt-1 block w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring"
                    aria-describedby="bio-help"
                    :value="props.bio ?? ''"
                />
                <p id="bio-help" class="text-xs text-muted-foreground">
                    {{ t('settings.bio_help') }}
                </p>
                <InputError class="mt-2" :message="errors.bio" />
            </div>

            <div v-if="email !== user.email" class="grid gap-2">
                <Label for="current_password">{{
                    t('settings.email_password')
                }}</Label>
                <PasswordInput
                    id="current_password"
                    name="current_password"
                    required
                    autocomplete="current-password"
                />
                <InputError class="mt-2" :message="errors.current_password" />
            </div>

            <div class="grid gap-2">
                <Label for="language">{{ t('settings.language') }}</Label>
                <NativeSelect
                    id="language"
                    v-model="language"
                    name="language"
                    aria-describedby="language-help"
                    :options="
                        Object.entries(languages).map(([value, label]) => ({
                            value,
                            label,
                        }))
                    "
                />
                <p id="language-help" class="text-sm text-muted-foreground">
                    {{ t('settings.language_help') }}
                </p>
                <InputError class="mt-2" :message="errors.language" />
            </div>

            <div class="flex items-center gap-4">
                <Button
                    :disabled="processing"
                    data-test="update-profile-button"
                    >{{ t('common.save') }}</Button
                >
            </div>
        </Form>
    </div>
</template>
