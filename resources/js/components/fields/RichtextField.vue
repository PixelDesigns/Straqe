<script setup lang="ts">
import {
    Bold,
    Heading2,
    Heading3,
    Heading4,
    ImagePlus,
    Italic,
    Link as LinkIcon,
    List,
    ListOrdered,
    Quote,
    Redo2,
    Strikethrough,
    Underline,
    Undo2,
} from '@lucide/vue';
import Image from '@tiptap/extension-image';
import StarterKit from '@tiptap/starter-kit';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import { computed, nextTick, ref, useAttrs, useTemplateRef, watch } from 'vue';
import MediaPicker from '@/components/media/MediaPicker.vue';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import type { FieldValue } from '@/types/content';
import type { MediaSummary } from '@/types/media';

defineOptions({ inheritAttrs: false });

/** "panel": it sits in a panel that scrolls by itself, without the admin's top bar over it. */
defineProps<{ panel?: boolean }>();
const value = defineModel<FieldValue>();
const attrs = useAttrs();

/**
 * Images come from the library only. The id goes with them, so the server
 * knows where a file is used and can point to its current address.
 */
const LibraryImage = Image.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            mediaId: {
                default: null,
                parseHTML: (element: HTMLElement) =>
                    element.getAttribute('data-media-id'),
                renderHTML: (attributes: Record<string, unknown>) =>
                    attributes.mediaId
                        ? { 'data-media-id': attributes.mediaId }
                        : {},
            },
        };
    },
}).configure({ allowBase64: false });

const editor = useEditor({
    content: typeof value.value === 'string' ? value.value : '',
    extensions: [
        StarterKit.configure({
            heading: { levels: [2, 3, 4] },
            link: {
                openOnClick: false,
                // The server adds the safe "rel" to every link.
                HTMLAttributes: { rel: null, target: null },
            },
        }),
        LibraryImage,
    ],
    editorProps: {
        attributes: () => ({
            id: String(attrs.id),
            role: 'textbox',
            'aria-multiline': 'true',
            'aria-labelledby': String(attrs['aria-labelledby']),
            class: 'richtext min-h-40 px-4 py-3 outline-none',
        }),
    },
    onUpdate: ({ editor: changed }) => {
        value.value = changed.isEmpty ? null : changed.getHTML();
    },
});

// Saving, restoring or loading an autosave changes the value from outside.
watch(value, (html) => {
    const text = typeof html === 'string' ? html : '';

    if (
        editor.value &&
        text !== (editor.value.isEmpty ? '' : editor.value.getHTML())
    ) {
        editor.value.commands.setContent(text, { emitUpdate: false });
    }
});

const linkUrl = ref<string | null>(null);
const linkInput = useTemplateRef('linkInput');

async function editLink(): Promise<void> {
    linkUrl.value = String(editor.value?.getAttributes('link').href ?? '');
    await nextTick();
    linkInput.value?.focus();
}

function applyLink(): void {
    const current = editor.value;
    const typed = linkUrl.value?.trim() ?? '';
    // "example.com" is meant as a web address, not as a page of this site.
    const isComplete = /^(https?:|mailto:|tel:|\/|#)/i.test(typed);
    const href = isComplete ? typed : `https://${typed}`;
    const chain = current?.chain().focus();

    if (!typed) {
        chain?.extendMarkRange('link').unsetLink().run();
    } else if (current?.state.selection.empty && !current.isActive('link')) {
        // Nothing to turn into a link, so the address becomes the text too.
        chain
            ?.insertContent({
                type: 'text',
                text: typed,
                marks: [{ type: 'link', attrs: { href } }],
            })
            .run();
    } else {
        chain?.extendMarkRange('link').setLink({ href }).run();
    }

    linkUrl.value = null;
}

const imagePickerOpen = ref(false);

function insertImage([image]: MediaSummary[]): void {
    if (!image) {
        return;
    }

    editor.value
        ?.chain()
        .focus()
        .insertContent({
            type: 'image',
            attrs: { src: image.url, alt: image.alt, mediaId: image.id },
        })
        .run();
}

const buttons = computed(() => {
    const current = editor.value;

    if (!current) {
        return [];
    }

    const run = () => current.chain().focus();
    const headings = { 2: Heading2, 3: Heading3, 4: Heading4 } as const;

    return [
        {
            label: t('fields.bold'),
            icon: Bold,
            active: current.isActive('bold'),
            run: () => run().toggleBold().run(),
        },
        {
            label: t('fields.italic'),
            icon: Italic,
            active: current.isActive('italic'),
            run: () => run().toggleItalic().run(),
        },
        {
            label: t('fields.underline'),
            icon: Underline,
            active: current.isActive('underline'),
            run: () => run().toggleUnderline().run(),
        },
        {
            label: t('fields.strike'),
            icon: Strikethrough,
            active: current.isActive('strike'),
            run: () => run().toggleStrike().run(),
        },
        ...([2, 3, 4] as const).map((level) => ({
            label: t('fields.heading', { level }),
            icon: headings[level],
            active: current.isActive('heading', { level }),
            run: () => run().toggleHeading({ level }).run(),
        })),
        {
            label: t('fields.bullet_list'),
            icon: List,
            active: current.isActive('bulletList'),
            run: () => run().toggleBulletList().run(),
        },
        {
            label: t('fields.ordered_list'),
            icon: ListOrdered,
            active: current.isActive('orderedList'),
            run: () => run().toggleOrderedList().run(),
        },
        {
            label: t('fields.quote'),
            icon: Quote,
            active: current.isActive('blockquote'),
            run: () => run().toggleBlockquote().run(),
        },
        {
            label: t('fields.link'),
            icon: LinkIcon,
            active: current.isActive('link'),
            run: () => void editLink(),
        },
        {
            label: t('fields.image'),
            icon: ImagePlus,
            active: undefined,
            run: () => (imagePickerOpen.value = true),
        },
        {
            label: t('fields.undo'),
            icon: Undo2,
            active: undefined,
            disabled: !current.can().undo(),
            run: () => run().undo().run(),
        },
        {
            label: t('fields.redo'),
            icon: Redo2,
            active: undefined,
            disabled: !current.can().redo(),
            run: () => run().redo().run(),
        },
    ];
});
</script>

<template>
    <div
        class="rounded-md border border-input shadow-xs focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring"
        :class="{ 'border-destructive': $attrs['aria-invalid'] }"
    >
        <div
            role="toolbar"
            :aria-label="t('fields.toolbar')"
            class="z-10 flex flex-wrap gap-0.5 rounded-t-md border-b bg-background p-1"
            :class="panel ? 'sticky top-0' : 'lg:sticky lg:top-[3.75rem]'"
        >
            <Button
                v-for="button in buttons"
                :key="button.label"
                type="button"
                variant="ghost"
                size="icon-sm"
                :title="button.label"
                :aria-label="button.label"
                :aria-pressed="button.active"
                :disabled="button.disabled"
                class="aria-pressed:bg-primary aria-pressed:text-primary-foreground"
                @mousedown.prevent
                @click="button.run"
            >
                <component :is="button.icon" />
            </Button>
        </div>
        <div v-if="linkUrl !== null" class="flex gap-2 border-b p-2">
            <input
                ref="linkInput"
                v-model="linkUrl"
                type="text"
                :aria-label="t('fields.link_url')"
                :placeholder="t('fields.link_placeholder')"
                class="h-8 min-w-0 flex-1 rounded-md border border-input bg-transparent px-3 text-sm outline-none focus-visible:border-ring"
                @keydown.enter.prevent="applyLink"
                @keydown.esc.stop="linkUrl = null"
            />
            <Button type="button" size="sm" @click="applyLink">
                {{ t(linkUrl ? 'fields.link_apply' : 'fields.link_remove') }}
            </Button>
        </div>
        <EditorContent :editor="editor" />
        <MediaPicker
            v-model:open="imagePickerOpen"
            :accept="['image']"
            @pick="insertImage"
        />
    </div>
</template>
