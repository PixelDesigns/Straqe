import config from '../../builder/config.json';
import order from '../../builder/elements/order.json';
import type { ElementDefinition, StyleProperty } from './types';

/*
 * The element types and the style catalog, from the same files the server
 * reads (resources/builder). The bundler puts them into the build.
 */
const definitions = import.meta.glob<
    Omit<ElementDefinition, 'template' | 'css'>
>('../../builder/elements/*/element.json', { eager: true, import: 'default' });
const templates = import.meta.glob<string>(
    '../../builder/elements/*/template.liquid',
    { eager: true, query: '?raw', import: 'default' },
);
const styles = import.meta.glob<string>('../../builder/elements/*/style.css', {
    eager: true,
    query: '?raw',
    import: 'default',
});

const folder = (type: string): string => `../../builder/elements/${type}`;

export const elements: ElementDefinition[] = (order as string[]).map(
    (type) => ({
        ...definitions[`${folder(type)}/element.json`],
        // The newline at the end of the file is not part of the HTML.
        template: templates[`${folder(type)}/template.liquid`].replace(
            /\n+$/,
            '',
        ),
        css: (styles[`${folder(type)}/style.css`] ?? '').trim(),
    }),
);

export const elementsByType: Record<string, ElementDefinition> =
    Object.fromEntries(elements.map((element) => [element.type, element]));

/**
 * The site's own elements (site/components), which only the server knows:
 * the builder page hands them over before anything is drawn. Built-in
 * types are never replaced.
 */
export function registerSiteElements(list: ElementDefinition[]): void {
    for (const element of list) {
        const known = elementsByType[element.type];

        if (known && !known.site) {
            continue;
        }

        const definition = { ...element, site: true };

        if (known) {
            elements.splice(elements.indexOf(known), 1, definition);
        } else {
            elements.push(definition);
        }

        elementsByType[element.type] = definition;
    }
}

export const breakpoints: { key: string; max: number }[] = config.breakpoints;
export const states: string[] = config.states;
export const units: string[] = config.units;
export const properties = config.properties as StyleProperty[];
export const propertiesByName: Record<string, StyleProperty> =
    Object.fromEntries(properties.map((property) => [property.name, property]));
