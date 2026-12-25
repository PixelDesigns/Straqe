<script setup lang="ts">
import { X } from '@lucide/vue';
import { computed, ref, useId } from 'vue';
import { elementsByType } from '@/builder/definitions';
import { breakpointLabel, stateLabel } from '@/builder/labels';
import type { BuilderNode } from '@/builder/types';
import { useBuilder } from '@/composables/useBuilder';
import { t } from '@/lib/i18n';
import { elementDefaults, styleProfile } from '@/builder/styleLayout';
import StateOptions from './StateOptions.vue';
import StyleMapEditor from './StyleMapEditor.vue';

const props = defineProps<{ node: BuilderNode }>();
const builder = useBuilder();
const id = useId();
const newClass = ref('');
const classError = ref(false);

const nodeClasses = computed(() =>
    (props.node.classes ?? [])
        .map((classId) =>
            builder.classes.value.find((item) => item.id === classId),
        )
        .filter((item) => item !== undefined),
);
const target = computed(() =>
    builder.styleTarget.value
        ? builder.classes.value.find(
              (item) => item.id === builder.styleTarget.value,
          )
        : undefined,
);
/** With several elements selected their styles change together (a class is one anyway). */
const others = computed(() =>
    target.value
        ? []
        : builder.selectedNodes.value
              .filter((node) => node.id !== props.node.id)
              .map((node) => node.style),
);
/** What the element type sets by itself, shown where nothing is set. */
const defaults = computed(() =>
    elementDefaults(elementsByType[props.node.type]?.css ?? ''),
);
const profile = computed(() =>
    styleProfile(elementsByType[props.node.type]?.styles),
);
/** A background video belongs to the element itself: not to a class, a state or a screen size. */
const video = computed(() =>
    !target.value &&
    elementsByType[props.node.type]?.settings.some(
        (setting) => setting.panel === 'background',
    )
        ? {
              current: (): string | null => {
                  const id = props.node.settings.video;

                  return typeof id === 'string' && id !== '' ? id : null;
              },
              set: (id: string | null): void => {
                  if (id === null) {
                      delete props.node.settings.video;
                  } else {
                      props.node.settings.video = id;
                  }
              },
          }
        : undefined,
);
/** The tags to choose from, where the profile puts the choice into a group (a heading's level). */
const tags = computed(() =>
    profile.value.tag && !target.value
        ? (elementsByType[props.node.type]?.tags ?? [])
        : [],
);
const tag = computed(
    () => props.node.tag ?? elementsByType[props.node.type]?.defaultTag ?? '',
);

/** Every selected element of the same kind gets it; the default is not stored. */
function setTag(chosen: string): void {
    const nodes = [
        props.node,
        ...builder.selectedNodes.value.filter(
            (node) =>
                node.id !== props.node.id && node.type === props.node.type,
        ),
    ];

    for (const node of nodes) {
        if (chosen === elementsByType[node.type]?.defaultTag) {
            delete node.tag;
        } else {
            node.tag = chosen;
        }
    }
}

const available = computed(() =>
    builder.classes.value
        .filter((item) => !(props.node.classes ?? []).includes(item.id))
        .map((item) => item.name),
);

function add(): void {
    classError.value = !builder.addClass(newClass.value);

    if (!classError.value) {
        newClass.value = '';
    }
}
</script>

<template>
    <div class="space-y-3 p-3">
        <div class="grid gap-1.5">
            <label :for="`${id}-class`" class="text-sm font-medium">{{
                t('builder.classes')
            }}</label>
            <div class="flex flex-wrap gap-1.5">
                <button
                    type="button"
                    class="rounded-md border px-2 py-0.5 text-xs aria-pressed:border-primary aria-pressed:bg-primary aria-pressed:text-primary-foreground"
                    :aria-pressed="builder.styleTarget.value === null"
                    @click="builder.styleTarget.value = null"
                >
                    {{ t('builder.this_element') }}
                </button>
                <span
                    v-for="item in nodeClasses"
                    :key="item.id"
                    class="inline-flex items-center overflow-hidden rounded-md border text-xs"
                    :class="{
                        'border-primary': builder.styleTarget.value === item.id,
                    }"
                >
                    <button
                        type="button"
                        class="px-2 py-0.5 aria-pressed:bg-primary aria-pressed:text-primary-foreground"
                        :aria-pressed="builder.styleTarget.value === item.id"
                        :title="t('builder.edit_class', { name: item.name })"
                        @click="builder.styleTarget.value = item.id"
                    >
                        .c-{{ item.name }}
                    </button>
                    <button
                        type="button"
                        class="flex size-6 items-center justify-center border-l text-muted-foreground hover:text-destructive"
                        :aria-label="
                            t('builder.remove_class', { name: item.name })
                        "
                        @click="builder.removeClass(item.id)"
                    >
                        <X class="size-3" />
                    </button>
                </span>
            </div>
            <form class="flex gap-1.5" @submit.prevent="add">
                <input
                    :id="`${id}-class`"
                    v-model="newClass"
                    :list="`${id}-classes`"
                    :placeholder="t('builder.class_placeholder')"
                    :aria-invalid="classError || undefined"
                    spellcheck="false"
                    autocomplete="off"
                    class="h-8 min-w-0 flex-1 rounded-md border border-input bg-transparent px-2 text-sm outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring aria-invalid:border-destructive"
                    @input="classError = false"
                />
                <datalist :id="`${id}-classes`">
                    <option
                        v-for="name in available"
                        :key="name"
                        :value="name"
                    />
                </datalist>
            </form>
            <p v-if="classError" class="text-xs text-destructive">
                {{ t('builder.class_name_help') }}
            </p>
        </div>

        <div class="grid gap-1.5">
            <span :id="`${id}-state`" class="text-sm font-medium">{{
                t('builder.state')
            }}</span>
            <StateOptions
                v-model="builder.state.value"
                :labelledby="`${id}-state`"
                :style-map="target ? target.style : node.style"
                :breakpoint="builder.breakpoint.value"
            />
            <p class="text-xs text-muted-foreground">
                {{
                    t('builder.editing_target', {
                        target: target
                            ? `.c-${target.name}`
                            : t('builder.this_element'),
                        breakpoint: breakpointLabel(builder.breakpoint.value),
                        state: stateLabel(builder.state.value),
                    })
                }}
            </p>
            <p
                v-if="builder.state.value === ':parent-hover'"
                class="text-xs text-muted-foreground"
            >
                {{ t('builder.parent_hover_help') }}
            </p>
        </div>
        <p
            v-if="others.length"
            class="rounded-md bg-muted/60 px-3 py-2 text-xs text-muted-foreground"
        >
            {{ t('builder.selection.style_help') }}
        </p>

        <StyleMapEditor
            :key="target?.id ?? node.id"
            :style-map="target ? target.style : node.style"
            :others="others"
            :breakpoint="builder.breakpoint.value"
            :state="builder.state.value"
            :design="builder.design"
            :defaults="defaults"
            :profile="target ? undefined : profile"
            :video="video"
        >
            <template v-if="tags.length > 1" #[`before-${profile.tag}`]>
                <div
                    class="grid min-h-8 grid-cols-[minmax(5.5rem,36%)_minmax(0,1fr)] items-start gap-3"
                >
                    <span
                        :id="`${id}-tag`"
                        class="pt-2 text-[13px] leading-tight font-medium text-primary"
                        >{{ t('builder.tag') }}</span
                    >
                    <div
                        role="radiogroup"
                        :aria-labelledby="`${id}-tag`"
                        class="grid grid-cols-4 gap-1"
                    >
                        <button
                            v-for="one in tags"
                            :key="one"
                            type="button"
                            role="radio"
                            :aria-checked="one === tag"
                            class="h-8 rounded-md border border-input bg-muted/70 text-xs font-semibold uppercase outline-none hover:border-ring focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring aria-checked:border-primary aria-checked:bg-primary aria-checked:text-primary-foreground"
                            @click="setTag(one)"
                        >
                            {{ one }}
                        </button>
                    </div>
                </div>
            </template>
        </StyleMapEditor>
    </div>
</template>
