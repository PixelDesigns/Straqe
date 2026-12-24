import { expect, test } from 'vite-plus/test';
import { elements, elementsByType, properties } from './definitions';
import {
    elementDefaults,
    otherSection,
    placedProperties,
    sectionProperties,
    styleProfile,
    styleProfiles,
    styleSections,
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

test('every element names a style profile that exists, and a profile only groups that exist', () => {
    const keys = styleSections.map((section) => section.key);

    for (const [name, profile] of Object.entries(styleProfiles)) {
        expect(
            profile.groups.filter((key) => !keys.includes(key)),
            name,
        ).toEqual([]);
        // Hiding on a breakpoint (display) and the place in a flex parent are for every element.
        expect(profile.groups, name).toEqual(
            expect.arrayContaining(['layout', 'spacing', 'child', 'position']),
        );
        // The tag is chosen in a group the profile has.
        expect(
            profile.tag === undefined || profile.groups.includes(profile.tag),
            name,
        ).toBe(true);
    }

    for (const element of elements) {
        if (element.styles !== undefined) {
            expect(Object.keys(styleProfiles), element.type).toContain(
                element.styles,
            );
        }
    }
});

test('a heading starts with its typography, a container with its layout and without typography', () => {
    expect(styleProfile(elementsByType.heading.styles).groups[0]).toBe(
        'typography',
    );
    expect(styleProfile(elementsByType.text.styles).groups[0]).toBe(
        'typography',
    );
    expect(styleProfile(elementsByType.section.styles).groups[0]).toBe(
        'layout',
    );
    expect(styleProfile(elementsByType.container.styles).groups).not.toContain(
        'typography',
    );
    expect(styleProfile(elementsByType.image.styles).groups).not.toContain(
        'typography',
    );
    expect(styleProfile(undefined)).toBe(styleProfiles.widget);
    // The level of a heading is chosen at the top of its typography.
    expect(styleProfile(elementsByType.heading.styles).tag).toBe('typography');
    expect(styleProfile(elementsByType.heading.styles).groups).toEqual(
        styleProfiles.text.groups,
    );
    expect(styleProfile(elementsByType.text.styles).tag).toBeUndefined();
});
