import { intlLocale } from '@/lib/i18n';
import type { SiteFormats } from '@/types/ui';

/**
 * Formats an ISO 8601 timestamp in the time zone and date format of the site.
 * Hungarian writes "2026. 12. 16." on its own, English "16/12/2026".
 */
export function formatDate(iso: string, formats: SiteFormats): string {
    const date = new Date(iso);
    const timeZone = formats.timezone;

    if (formats.date === 'iso') {
        // The Swedish locale writes dates as 2026-12-16.
        return new Intl.DateTimeFormat('sv-SE', { timeZone }).format(date);
    }

    return new Intl.DateTimeFormat(intlLocale(), {
        timeZone,
        year: 'numeric',
        month: formats.date === 'long' ? 'long' : '2-digit',
        day: formats.date === 'long' ? 'numeric' : '2-digit',
    }).format(date);
}

export function formatDateTime(iso: string, formats: SiteFormats): string {
    const time = new Intl.DateTimeFormat(intlLocale(), {
        timeZone: formats.timezone,
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(iso));

    return `${formatDate(iso, formats)} ${time}`;
}
