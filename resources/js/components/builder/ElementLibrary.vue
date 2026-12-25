<script setup lang="ts">
import { Blocks, LayoutTemplate } from '@lucide/vue';
import { computed } from 'vue';
import { elements } from '@/builder/definitions';
import { elementIcon, elementTone } from '@/builder/icons';
import { elementLabel, groupLabel } from '@/builder/labels';
import { useBuilder } from '@/composables/useBuilder';
import { t } from '@/lib/i18n';

const props = defineProps<{ asDeveloper: boolean }>();
const builder = useBuilder();

const groups = computed(() => {
    const found = new Map<string, typeof elements>();

    // A client adds whole sections from templates, no single elements.
    for (const element of props.asDeveloper ? elements : []) {
        // Something a switched-off module would draw (a form) is not offered.
        const missing = element.settings.some(
            (setting) =>
                (setting.type === 'embed' &&
                    !(setting.source && setting.source in builder.embeds)) ||
                (setting.type === 'module' &&
                    !builder.knows(setting.source) &&
                    // One that can also be picked works on any page.
                    !element.settings.some((other) => other.type === 'embed')),
        );

        // An accordion's item or a tab comes only with its parent.
        if (
            !missing &&
            !element.hidden &&
            // What belongs to a kind of page is offered only there (the language switcher in a header or footer).
            (!element.only || element.only.includes(builder.entryType)) &&
            (!element.developerOnly || props.asDeveloper)
        ) {
            found.set(element.group, [
                ...(found.get(element.group) ?? []),
                element,
            ]);
        }
    }

    return [...found.entries()];
});

// The client only sees the templates allowed for them (M4.5).
const visibleTemplates = computed(() =>
    builder.templates.value.filter((item) => props.asDeveloper || item.client),
);

function dragStart(event: DragEvent, type: string): void {
    if (event.dataTransfer) {
        event.dataTransfer.setData('application/x-builder-new', type);
        event.dataTransfer.effectAllowed = 'copy';
    }
}
</script>

<template>
    <div class="space-y-4 p-3">
        <p v-if="!asDeveloper" class="text-xs text-muted-foreground">
            {{
                t(
                    visibleTemplates.length
                        ? 'builder.client.add_help'
                        : 'builder.client.no_templates',
                )
            }}
        </p>
        <section v-for="[group, items] in groups" :key="group">
            <h3
                class="mb-1.5 text-xs font-medium text-muted-foreground uppercase"
            >
                {{ groupLabel(group) }}
            </h3>
            <div class="grid grid-cols-2 gap-1.5">
                <button
                    v-for="element in items"
                    :key="element.type"
                    type="button"
                    draggable="true"
                    class="flex flex-col items-center gap-1 rounded-md border bg-background px-2 py-2.5 text-xs hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring focus-visible:outline-none"
                    :title="
                        t('builder.add', { name: elementLabel(element.type) })
                    "
                    @click="builder.add(element.type)"
                    @dragstart="dragStart($event, element.type)"
                >
                    <component
                        :is="elementIcon(element.type)"
                        :class="['duo-icon size-5', elementTone(element.type)]"
                    />
                    {{ elementLabel(element.type) }}
                </button>
            </div>
        </section>
        <section v-if="visibleTemplates.length > 0">
            <h3
                class="mb-1.5 text-xs font-medium text-muted-foreground uppercase"
            >
                {{ t('builder.sections.templates') }}
            </h3>
            <ul class="grid gap-1">
                <li v-for="item in visibleTemplates" :key="item.id">
                    <button
                        type="button"
                        class="flex w-full items-center gap-2 rounded-md border bg-background px-2 py-1.5 text-left text-xs hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring focus-visible:outline-none"
                        :title="t('builder.sections.insert_template')"
                        @click="builder.insertTemplate(item.id)"
                    >
                        <LayoutTemplate
                            class="size-4 shrink-0 text-muted-foreground"
                        />
                        <span class="truncate">{{ item.title }}</span>
                    </button>
                </li>
            </ul>
        </section>
        <section v-if="asDeveloper && builder.globalSections.value.length > 0">
            <h3
                class="mb-1.5 text-xs font-medium text-muted-foreground uppercase"
            >
                {{ t('builder.sections.globals') }}
            </h3>
            <ul class="grid gap-1">
                <li v-for="item in builder.globalSections.value" :key="item.id">
                    <button
                        type="button"
                        class="flex w-full items-center gap-2 rounded-md border bg-background px-2 py-1.5 text-left text-xs hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring focus-visible:outline-none"
                        :title="t('builder.sections.insert_global')"
                        @click="builder.insertGlobal(item.id)"
                    >
                        <Blocks class="size-4 shrink-0 text-muted-foreground" />
                        <span class="truncate">{{ item.title }}</span>
                    </button>
                </li>
            </ul>
        </section>
    </div>
</template>
