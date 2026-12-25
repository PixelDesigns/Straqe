import { expect, test } from 'vite-plus/test';
import { propertiesByName } from './definitions';
import type { Design } from './design';
import {
    searchVariables,
    shortValue,
    variableChoices,
    variableName,
} from './variables';

const design: Design = {
    colors: [{ key: 'brand', label: 'Brand', value: '#123456' }],
    variables: [
        { key: 'text-m', label: '', value: '1rem', group: 'size' },
        { key: 'space-m', label: '', value: '1.5rem', group: 'spacing' },
        { key: 'radius', label: 'Corners', value: '8px' },
        { key: 'shade', label: '', value: '#eeeeee', group: 'other' },
    ],
    fonts: [],
    base: {},
};
const names = (property: string): string[] =>
    variableChoices(design, propertiesByName[property]).flatMap((group) =>
        group.items.map((item) => item.name),
    );

test('the fitting group stands first, the others after it', () => {
    expect(names('padding-top')).toEqual(['space-m', 'text-m', 'radius']);
    expect(names('font-size')).toEqual(['text-m', 'space-m', 'radius']);
    expect(names('row-gap')[0]).toBe('space-m');
    expect(names('border-radius')[0]).toBe('radius');
});

test('a color field gets the colors, and the variables that hold one', () => {
    expect(names('color')).toEqual(['color-brand', 'shade']);
    expect(names('display')).toEqual([]);
});

test('a value that is one variable is known by its name', () => {
    expect(variableName('var(--space-m)')).toBe('space-m');
    expect(variableName('calc(var(--space-m) * 2)')).toBeNull();
    expect(variableName('16px')).toBeNull();
});

test('the search looks at the name, the label and the value', () => {
    const choices = variableChoices(design, propertiesByName['border-radius']);
    const found = (query: string): string[] =>
        searchVariables(choices, query).flatMap((group) =>
            group.items.map((item) => item.name),
        );

    expect(found('corn')).toEqual(['radius']);
    expect(found('1.5')).toEqual(['space-m']);
    expect(found('space 8px')).toEqual([]);
});

test('a fluid size is shown by its two ends', () => {
    expect(shortValue('clamp(1.125rem, 0.9696rem + 0.66vw, 1.5rem)')).toBe(
        '1.125rem – 1.5rem',
    );
    expect(shortValue('clamp(1rem, 1rem + 0vw, 1rem)')).toBe('1rem');
    expect(shortValue('8px')).toBe('8px');
});
