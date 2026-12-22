import { elementsByType } from './definitions';
import { findText } from '@/lib/i18n';

/*
 * Names of elements, settings and CSS properties come from the definitions,
 * so their keys are only known at run time. A missing text shows the key.
 */
const lookup = (path: string, fallback: string): string =>
    findText(path) ?? fallback;

export const elementLabel = (type: string): string =>
    elementsByType[type]?.label ?? lookup(`builder.elements.${type}`, type);
export const groupLabel = (group: string): string =>
    lookup(`builder.groups.${group}`, group);
export const settingLabel = (key: string): string =>
    lookup(`builder.settings.${key}`, key);
export const optionLabel = (value: string): string =>
    lookup(`builder.options.${value}`, value);
export const propertyLabel = (name: string): string =>
    lookup(`builder.properties.${name}`, name);
export const styleGroupLabel = (group: string): string =>
    lookup(`builder.style_groups.${group}`, group);
export const breakpointLabel = (key: string): string =>
    lookup(`builder.breakpoints.${key}`, key);
export const stateLabel = (state: string): string =>
    lookup(`builder.states.${state || 'base'}`, state);
