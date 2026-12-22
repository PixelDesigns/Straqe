import { expect, test } from 'vite-plus/test';
import { localized } from './localized';

test('a text speaks the language of the page', () => {
    const text = { hu: 'Menü', en: 'Menu' };

    expect(localized(text, 'hu')).toBe('Menü');
    expect(localized(text, 'en')).toBe('Menu');
    expect(localized(text, 'sk')).toBe('Menu');
    expect(localized({ hu: 'Menü' }, 'sk')).toBe('Menü');
});

test('anything else stays as it is', () => {
    expect(localized('Menü', 'en')).toBe('Menü');
    expect(localized(['a'], 'en')).toEqual(['a']);
    expect(localized(true, 'en')).toBe(true);
    expect(localized(undefined, 'en')).toBeUndefined();
});
