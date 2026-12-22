import { expect, test } from 'vite-plus/test';
import { properties } from './definitions';
import {
    elementDefaults,
    otherSection,
    placedProperties,
    sectionProperties,
} from './styleLayout';

test('every style property has a place in the panel', () => {
    const shown = new Set([
        ...placedProperties,
        ...sectionProperties(otherSection),
    ]);

    expect(properties.filter((item) => !shown.has(item.name))).toEqual([]);
    expect(
        [...placedProperties].filter(
            (name) => !properties.some((item) => item.name === name),
        ),
    ).toEqual([]);
});

test('the defaults of an element type are read from its own rule', () => {
    expect(
        elementDefaults(
            '.b-section{display:flex;align-items:center;padding:4rem 1.5rem}\n.other{color:red}',
        ),
    ).toEqual({
        display: 'flex',
        'align-items': 'center',
        'padding-top': '4rem',
        'padding-right': '1.5rem',
        'padding-bottom': '4rem',
        'padding-left': '1.5rem',
    });
    expect(elementDefaults('')).toEqual({});
});
