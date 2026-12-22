import { expect, test } from 'vite-plus/test';
import { t } from './i18n';

test('returns the Hungarian text of a key', () => {
    expect(t('auth.login_button')).toBe('Belépés');
});

test('fills in placeholders', () => {
    expect(t('dashboard.welcome', { name: 'Őrs' })).toBe('Szia, Őrs!');
});

test('keeps a placeholder that got no value', () => {
    expect(t('dashboard.welcome')).toBe('Szia, {name}!');
});
