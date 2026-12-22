<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Plus, Trash2 } from '@lucide/vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

type Profile = { network: string; url: string };

const props = defineProps<{
    profiles: Profile[];
    networks: { key: string; label: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('social.title'), href: urls.social }],
    },
});

const networkOptions = props.networks.map((network) => ({
    value: network.key,
    label: network.label,
}));

const form = useForm<{ profiles: Profile[] }>({
    profiles: props.profiles.map((profile) => ({ ...profile })),
});

function add(): void {
    const used = new Set(form.profiles.map((profile) => profile.network));
    const next =
        props.networks.find((network) => !used.has(network.key)) ??
        props.networks[0];
    form.profiles.push({ network: next.key, url: 'https://' });
}

function move(index: number, by: number): void {
    const target = index + by;

    if (target < 0 || target >= form.profiles.length) {
        return;
    }

    const [profile] = form.profiles.splice(index, 1);
    form.profiles.splice(target, 0, profile);
}

function error(index: number, field: 'network' | 'url'): string | undefined {
    return (form.errors as Record<string, string | undefined>)[
        `profiles.${index}.${field}`
    ];
}

function save(): void {
    form.put(urls.social, { preserveScroll: true });
}
</script>

<template>
    <form class="max-w-3xl space-y-6 px-4 py-6" @submit.prevent="save">
        <PageHeader
            :title="t('social.title')"
            :description="t('social.description')"
        />

        <section class="space-y-3 rounded-xl border bg-card p-5">
            <p
                v-if="form.profiles.length === 0"
                class="text-sm text-muted-foreground"
            >
                {{ t('social.empty') }}
            </p>
            <div
                v-for="(profile, index) in form.profiles"
                :key="index"
                class="grid gap-2 sm:grid-cols-[11rem_1fr_auto]"
            >
                <NativeSelect
                    v-model="profile.network"
                    :aria-label="t('social.network')"
                    :options="networkOptions"
                />
                <div class="grid gap-1 text-sm">
                    <Input
                        v-model="profile.url"
                        type="url"
                        inputmode="url"
                        :aria-label="t('social.url')"
                    />
                    <span
                        v-if="error(index, 'url') || error(index, 'network')"
                        class="text-xs text-destructive"
                        >{{
                            error(index, 'url') ?? error(index, 'network')
                        }}</span
                    >
                </div>
                <div class="flex gap-1">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        :aria-label="t('social.up')"
                        :disabled="index === 0"
                        @click="move(index, -1)"
                    >
                        <ArrowUp class="size-4" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        :aria-label="t('social.down')"
                        :disabled="index === form.profiles.length - 1"
                        @click="move(index, 1)"
                    >
                        <ArrowDown class="size-4" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        :aria-label="t('social.remove')"
                        @click="form.profiles.splice(index, 1)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>
            </div>

            <div class="flex flex-wrap gap-2 pt-2">
                <Button type="button" variant="outline" @click="add">
                    <Plus class="size-4" />
                    {{ t('social.add') }}
                </Button>
                <Button type="submit" :disabled="form.processing">{{
                    t('common.save')
                }}</Button>
            </div>
        </section>
    </form>
</template>
