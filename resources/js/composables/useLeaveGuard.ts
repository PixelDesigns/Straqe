import { router } from '@inertiajs/vue3';
import { useEventListener } from '@vueuse/core';
import { onUnmounted } from 'vue';
import { confirm } from '@/composables/useConfirm';
import { t } from '@/lib/i18n';

/** Asks before the page is left with unsaved changes. */
export function useLeaveGuard(hasChanges: () => boolean): void {
    let isLeaving = false;

    useEventListener(window, 'beforeunload', (event: BeforeUnloadEvent) => {
        if (hasChanges() && !isLeaving) {
            event.preventDefault();
        }
    });

    const stop = router.on('before', (event) => {
        const { visit } = event.detail;

        if (
            isLeaving ||
            visit.method !== 'get' ||
            visit.prefetch ||
            !hasChanges()
        ) {
            return;
        }

        event.preventDefault();
        void confirm({
            title: t('confirm.leave_title'),
            text: t('confirm.leave_text'),
            button: t('confirm.leave_button'),
        }).then((leave) => {
            if (leave) {
                isLeaving = true;
                router.visit(visit.url);
            }
        });
    });

    onUnmounted(stop);
}
