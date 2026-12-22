import { expect, test } from 'vite-plus/test';
import { propertiesByName } from './definitions';
import {
    clipShapes,
    filterAmount,
    GLASS,
    glassColor,
    withFilter,
} from './filters';
import { isValidStyleValue } from './styleValue';

test('a slider reads and changes one function, the others stay', () => {
    const value = 'drop-shadow(0 2px 4px rgba(0,0,0,0.3)) blur(4px)';

    expect(filterAmount(value, 'blur')).toBe(4);
    expect(filterAmount(value, 'brightness')).toBe(100);
    expect(filterAmount('brightness(1.2)', 'brightness')).toBe(120);
    expect(filterAmount('blur(var(--soft))', 'blur')).toBeNull();
    expect(withFilter(value, 'blur', 8)).toBe(
        'drop-shadow(0 2px 4px rgba(0,0,0,0.3)) blur(8px)',
    );
    expect(withFilter(value, 'saturate', 150)).toBe(`${value} saturate(150%)`);
    // At its neutral place the function goes, so an empty value clears the property.
    expect(withFilter('blur(8px)', 'blur', 0)).toBe('');
});

test('everything offered may be saved', () => {
    expect(glassColor('#dbeafe')).toBe('#dbeafe99');
    expect(glassColor('var(--color-main)')).toBe('var(--color-main)');
    for (const shape of Object.values(clipShapes)) {
        expect(isValidStyleValue(propertiesByName['clip-path'], shape)).toBe(
            true,
        );
    }

    for (const [name, value] of Object.entries(GLASS)) {
        expect(isValidStyleValue(propertiesByName[name], value)).toBe(true);
    }
});
