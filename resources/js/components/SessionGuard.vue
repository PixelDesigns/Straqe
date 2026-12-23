<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { t } from '@/lib/i18n';
import { urls } from '@/lib/urls';

/**
 * A warning before the session runs out, with a way to stay (WCAG 2.2.1):
 * a page left open while somebody builds a menu or a form would lose the
 * work with the next save. The clock starts again with every answer of the
 * server; staying is one small request.
 */
const WARN_SECONDS = 120;
const page = usePage();
const minutes = computed(() => Number(page.props.sessionMinutes) || 0);
const state = ref<'fine' | 'soon' | 'over'>('fine');
let last = Date.now();
let timer: number | undefined;
let stopListening: (() => void) | undefined;

function touched(): void {
    last = Date.now();
    state.value = 'fine';
}

function check(): void {
    if (minutes.value <= 0) {
        return;
    }

    const left = minutes.value * 60 - (Date.now() - last) / 1000;
    state.value = left <= 0 ? 'over' : left <= WARN_SECONDS ? 'soon' : 'fine';
}

async function stay(): Promise<void> {
    try {
        const answer = await fetch(urls.sessionKeep, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (answer.ok) {
            touched();
        } else {
            state.value = 'over';
        }
    } catch {
        // No network right now: the dialog stays, the button can be pressed again.
    }
}

onMounted(() => {
    timer = window.setInterval(check, 15000);
    stopListening = router.on('finish', touched);
    window.addEventListener('cms:server', touched);
});

onBeforeUnmount(() => {
    window.clearInterval(timer);
    stopListening?.();
    window.removeEventListener('cms:server', touched);
});
</script>

<template>
    <Dialog :open="state !== 'fine'">
        <DialogContent
            class="sm:max-w-md"
            :show-close-button="false"
            @escape-key-down.prevent
            @pointer-down-outside.prevent
            @interact-outside.prevent
        >
            <DialogHeader>
                <DialogTitle>
                    {{
                        t(
                            state === 'over'
                                ? 'session.over_title'
                                : 'session.soon_title',
                        )
                    }}
                </DialogTitle>
                <DialogDescription>
                    {{
                        t(
                            state === 'over'
                                ? 'session.over_text'
                                : 'session.soon_text',
                        )
                    }}
                </DialogDescription>
            </DialogHeader>
            <DialogFooter>
                <a
                    v-if="state === 'over'"
                    :href="urls.login"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex h-9 items-center rounded-md border px-4 text-sm font-medium hover:bg-accent"
                >
                    {{ t('session.login') }}
                </a>
                <Button type="button" @click="stay">
                    {{
                        t(state === 'over' ? 'session.resume' : 'session.stay')
                    }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
