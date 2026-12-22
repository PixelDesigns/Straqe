import { toast } from 'vue-sonner';
import { t } from '@/lib/i18n';

/** The clipboard API needs HTTPS, so a failure has to be visible. */
export async function copyToClipboard(text: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(text);
        toast.success(t('common.copied'));
    } catch {
        toast.error(t('common.copy_failed'));
    }
}
