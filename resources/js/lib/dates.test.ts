import { expect, test } from 'vite-plus/test';
import { formatDate, formatDateTime } from './dates';

const timezone = 'Europe/Budapest';
const lateEvening = '2026-12-15T23:30:00Z';

test('uses the time zone of the site, not of the browser', () => {
    expect(formatDate(lateEvening, { timezone, date: 'iso' })).toBe(
        '2026-12-16',
    );
});

test('writes Hungarian dates', () => {
    expect(formatDate(lateEvening, { timezone, date: 'numeric' })).toBe(
        '2026. 12. 16.',
    );
    expect(formatDate(lateEvening, { timezone, date: 'long' })).toBe(
        '2026. december 16.',
    );
});

test('adds the time', () => {
    expect(formatDateTime(lateEvening, { timezone, date: 'numeric' })).toBe(
        '2026. 12. 16. 00:30',
    );
});
