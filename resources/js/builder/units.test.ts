import { expect, test } from 'vite-plus/test';
import { joinLength, splitLength } from './units';

test('a plain length is a number and a unit', () => {
    expect(splitLength('1.5rem')).toEqual({ number: '1.5', unit: 'rem' });
    expect(splitLength('-.5EM')).toEqual({ number: '-.5', unit: 'em' });
    expect(splitLength('100%')).toEqual({ number: '100', unit: '%' });
    expect(splitLength('12')).toEqual({ number: '12', unit: '' });
    expect(splitLength('auto')).toBeNull();
    expect(splitLength('var(--space-m)')).toBeNull();
    expect(splitLength('clamp(1rem, 2vw, 2rem)')).toBeNull();
    expect(splitLength('1rem 2rem')).toBeNull();
});

test('a number typed in gets the picked unit, anything else stays', () => {
    expect(joinLength('16', 'px')).toBe('16px');
    expect(joinLength(' 2.5 ', 'rem')).toBe('2.5rem');
    expect(joinLength('1.4', '')).toBe('1.4');
    expect(joinLength('auto', 'px')).toBe('auto');
    expect(joinLength('var(--space-s)', 'rem')).toBe('var(--space-s)');
    expect(joinLength('', 'px')).toBe('');
});
