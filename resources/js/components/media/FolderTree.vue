<script setup lang="ts">
import {
    Folder,
    FolderOpen,
    Images,
    LockKeyhole,
    MoreHorizontal,
    Plus,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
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
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { confirm } from '@/composables/useConfirm';
import { requestJson } from '@/lib/http';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';
import type { MediaFolder } from '@/types/media';

const props = defineProps<{ folders: MediaFolder[]; canEdit: boolean }>();
const emit = defineEmits<{ changed: [folders: MediaFolder[]] }>();
/** null for all files, "root" for those outside folders. */
const active = defineModel<string | null>('active', { required: true });

const editing = ref<{ id: string | null; name: string; parent: string } | null>(
    null,
);
const error = ref<string | undefined>();
const saving = ref(false);

/** A folder cannot go into itself or below itself. */
const parentOptions = computed(() => {
    const own = editing.value?.id;
    const blocked = new Set<string>(own ? [own] : []);

    for (const folder of props.folders) {
        if (folder.parent_id && blocked.has(folder.parent_id)) {
            blocked.add(folder.id);
        }
    }

    return [
        { value: '', label: t('media.top_level') },
        ...props.folders
            .filter((folder) => !blocked.has(folder.id))
            .map((folder) => ({
                value: folder.id,
                label: `${'– '.repeat(folder.depth)}${folder.name}`,
            })),
    ];
});

function edit(folder: MediaFolder | null): void {
    error.value = undefined;
    editing.value = folder
        ? { id: folder.id, name: folder.name, parent: folder.parent_id ?? '' }
        : {
              id: null,
              name: '',
              parent:
                  active.value && active.value !== 'root' ? active.value : '',
          };
}

async function save(): Promise<void> {
    if (!editing.value) {
        return;
    }

    saving.value = true;
    const { id, name, parent } = editing.value;
    const body = { name, parent_id: parent || null };
    const result = await requestJson<{ folders: MediaFolder[] }>(
        id ? 'PUT' : 'POST',
        id ? urls.mediaFolder(id) : urls.mediaFolders,
        body,
    );
    saving.value = false;

    if (result.ok) {
        editing.value = null;
        emit('changed', result.data.folders);
    } else {
        error.value =
            Object.values(result.errors)[0]?.[0] ??
            result.message ??
            t('common.error_title');
    }
}

async function protect(folder: MediaFolder): Promise<void> {
    const turnOn = !folder.protected;

    if (
        turnOn &&
        !(await confirm({
            title: t('media.protect_title', { name: folder.name }),
            text: t('media.protect_text'),
            button: t('media.protect'),
        }))
    ) {
        return;
    }

    const result = await requestJson<{ folders: MediaFolder[] }>(
        'PUT',
        `${urls.mediaFolder(folder.id)}/protect`,
        { protected: turnOn },
    );

    if (result.ok) {
        emit('changed', result.data.folders);
        toast.success(t(turnOn ? 'media.protected_on' : 'media.protected_off'));
    } else {
        toast.error(result.message ?? t('common.error_title'));
    }
}

async function remove(folder: MediaFolder): Promise<void> {
    const confirmed = await confirm({
        title: t('media.delete_folder'),
        text: t('media.delete_folder_text', { name: folder.name }),
        button: t('common.delete'),
        destructive: true,
    });

    if (!confirmed) {
        return;
    }

    const result = await requestJson<{ folders: MediaFolder[] }>(
        'DELETE',
        urls.mediaFolder(folder.id),
    );

    if (result.ok) {
        if (active.value === folder.id) {
            active.value = folder.parent_id;
        }

        emit('changed', result.data.folders);
    } else {
        toast.error(result.message ?? t('common.error_title'));
    }
}
</script>

<template>
    <nav :aria-label="t('media.folders')" class="space-y-1 text-sm">
        <div class="flex items-center justify-between px-2 pb-1">
            <h2 class="text-xs font-medium text-muted-foreground uppercase">
                {{ t('media.folders') }}
            </h2>
            <Button
                v-if="canEdit"
                variant="ghost"
                size="icon-sm"
                :title="t('media.new_folder')"
                :aria-label="t('media.new_folder')"
                @click="edit(null)"
            >
                <Plus />
            </Button>
        </div>
        <button
            v-for="choice in [
                { value: null, label: t('media.all_folders'), icon: Images },
                { value: 'root', label: t('media.no_folder'), icon: Folder },
            ]"
            :key="String(choice.value)"
            type="button"
            class="flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left hover:bg-accent"
            :class="{ 'bg-accent font-medium': active === choice.value }"
            :aria-current="active === choice.value ? 'true' : undefined"
            @click="active = choice.value"
        >
            <component :is="choice.icon" class="size-4 shrink-0" />
            {{ choice.label }}
        </button>
        <div
            v-for="folder in folders"
            :key="folder.id"
            class="group flex items-center rounded-md hover:bg-accent"
            :class="{ 'bg-accent font-medium': active === folder.id }"
        >
            <button
                type="button"
                class="flex min-w-0 flex-1 items-center gap-2 py-1.5 pr-1 text-left"
                :style="{ paddingLeft: `${0.5 + folder.depth * 0.875}rem` }"
                :aria-current="active === folder.id ? 'true' : undefined"
                @click="active = folder.id"
            >
                <component
                    :is="active === folder.id ? FolderOpen : Folder"
                    class="size-4 shrink-0"
                />
                <span class="truncate">{{ folder.name }}</span>
                <LockKeyhole
                    v-if="folder.locked"
                    class="size-3.5 shrink-0 text-amber-600"
                    :aria-label="t('media.protected_folder')"
                />
                <span class="ml-auto text-xs text-muted-foreground">
                    {{ folder.count }}
                </span>
            </button>
            <DropdownMenu v-if="canEdit">
                <DropdownMenuTrigger as-child>
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        class="opacity-0 group-focus-within:opacity-100 group-hover:opacity-100 data-[state=open]:opacity-100"
                        :aria-label="
                            t('media.folder_actions', { name: folder.name })
                        "
                    >
                        <MoreHorizontal />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem @select="edit(folder)">
                        {{ t('media.rename_folder') }}
                    </DropdownMenuItem>
                    <DropdownMenuItem @select="protect(folder)">
                        {{
                            folder.protected
                                ? t('media.unprotect')
                                : t('media.protect')
                        }}
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        class="text-destructive"
                        @select="remove(folder)"
                    >
                        {{ t('media.delete_folder') }}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    </nav>

    <Dialog
        :open="editing !== null"
        @update:open="(open) => !open && (editing = null)"
    >
        <DialogContent v-if="editing" class="sm:max-w-md">
            <form class="space-y-4" @submit.prevent="save">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            t(
                                editing.id
                                    ? 'media.rename_folder'
                                    : 'media.new_folder',
                            )
                        }}
                    </DialogTitle>
                    <DialogDescription class="sr-only">
                        {{ t('media.folder_name') }}
                    </DialogDescription>
                </DialogHeader>
                <FormField :label="t('media.folder_name')" v-slot="{ field }">
                    <Input
                        v-bind="field"
                        v-model="editing.name"
                        required
                        maxlength="120"
                        autofocus
                    />
                </FormField>
                <FormField
                    :label="t('media.parent_folder')"
                    :error="error"
                    v-slot="{ field }"
                >
                    <NativeSelect
                        v-bind="field"
                        v-model="editing.parent"
                        :options="parentOptions"
                    />
                </FormField>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="editing = null"
                    >
                        {{ t('common.cancel') }}
                    </Button>
                    <Button type="submit" :disabled="saving">
                        {{ t('common.save') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
