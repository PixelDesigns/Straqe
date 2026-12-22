<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import TranslationLinks from '@/components/content/TranslationLinks.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useFormats } from '@/composables/useFormats';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('forms.title'), href: urls.forms }],
    },
});

defineProps<{
    forms: {
        id: string;
        name: string;
        fields: number;
        submissions: number;
        unread: number;
        updated_at: string;
        locale: string;
        translations: Record<string, string>;
    }[];
    canManage: boolean;
    /** Empty on a one-language site. */
    languages: { code: string; name: string }[];
}>();

const formats = useFormats();
const name = ref('');

function create(): void {
    if (name.value.trim()) {
        router.post(urls.forms, { name: name.value.trim() });
    }
}
</script>

<template>
    <div class="max-w-5xl space-y-6 px-4 py-6">
        <PageHeader
            :title="t('forms.title')"
            :description="t('forms.description')"
        />

        <form
            v-if="canManage"
            class="flex max-w-md gap-2"
            @submit.prevent="create"
        >
            <Input
                v-model="name"
                maxlength="100"
                :placeholder="t('forms.new_placeholder')"
                :aria-label="t('forms.new')"
            />
            <Button type="submit"><Plus />{{ t('forms.new') }}</Button>
        </form>

        <p
            v-if="forms.length === 0"
            class="rounded-md border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            {{ t('forms.empty') }}
        </p>
        <Table v-else>
            <TableHeader>
                <TableRow>
                    <TableHead>{{ t('forms.name') }}</TableHead>
                    <TableHead class="text-right">{{
                        t('forms.field_count')
                    }}</TableHead>
                    <TableHead class="text-right">{{
                        t('forms.submission_count')
                    }}</TableHead>
                    <TableHead>{{ t('forms.updated') }}</TableHead>
                    <TableHead
                        ><span class="sr-only">{{
                            t('common.edit')
                        }}</span></TableHead
                    >
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow v-for="item in forms" :key="item.id">
                    <TableCell class="font-medium">
                        <Link
                            :href="urls.formSubmissions(item.id)"
                            class="hover:underline"
                        >
                            {{ item.name }}
                        </Link>
                        <TranslationLinks
                            v-if="languages.length > 1 && canManage"
                            :languages="languages"
                            :current="item.locale"
                            :translations="item.translations"
                            :edit-url="(id) => urls.formEdit(id)"
                            :translate-url="`${urls.form(item.id)}/translate`"
                        />
                    </TableCell>
                    <TableCell class="text-right tabular-nums">{{
                        item.fields
                    }}</TableCell>
                    <TableCell class="text-right tabular-nums">
                        <Link
                            :href="urls.formSubmissions(item.id)"
                            class="hover:underline"
                        >
                            {{ item.submissions }}
                        </Link>
                        <span
                            v-if="item.unread"
                            class="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-xs font-medium text-primary-foreground"
                            >{{
                                t('forms.unread_count', {
                                    count: String(item.unread),
                                })
                            }}</span
                        >
                    </TableCell>
                    <TableCell class="text-muted-foreground">{{
                        formats.dateTime(item.updated_at)
                    }}</TableCell>
                    <TableCell class="text-right">
                        <Link
                            v-if="canManage"
                            :href="urls.formEdit(item.id)"
                            class="text-sm text-primary hover:underline"
                        >
                            {{ t('common.edit') }}
                        </Link>
                    </TableCell>
                </TableRow>
            </TableBody>
        </Table>
    </div>
</template>
