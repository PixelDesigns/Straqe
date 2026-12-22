import icons from '../../builder/icons.json';

/** The icons of the Icon element; the same SVG as App\Builder\Elements\Icons. */
const set = icons as Record<string, string>;

export const iconNames: string[] = Object.keys(set);

export function iconSvg(name: string): string {
    const inner = Object.hasOwn(set, name) ? set[name] : null;

    return inner === null
        ? ''
        : `<svg class="b-icon-svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">${inner}</svg>`;
}
