import { usePage } from '@inertiajs/vue3';
import { formatDate, formatDateTime } from '@/lib/dates';

export function useFormats() {
    const page = usePage();

    return {
        date: (iso: string): string => formatDate(iso, page.props.formats),
        dateTime: (iso: string): string =>
            formatDateTime(iso, page.props.formats),
    };
}
