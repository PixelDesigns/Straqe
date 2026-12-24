import { escapeHtml, isCssId, phpTrim } from './html';

/*
 * What an element tells assistive technology beside its content (D-138):
 * the browser's twin of App\Builder\Rendering\Accessibility. A change here
 * is a change there too (tests/fixtures/builder/82-accessibility).
 */
export const A11Y_OPTIONS = [
    'label',
    'labelledby',
    'describedby',
    'role',
    'hidden',
] as const;

export type A11yOption = (typeof A11Y_OPTIONS)[number];

export const A11Y_ROLES = [
    'region',
    'group',
    'navigation',
    'complementary',
    'search',
    'form',
    'list',
    'figure',
    'note',
    'status',
    'alert',
    'none',
] as const;

export type A11y = {
    label?: string;
    labelledby?: string;
    describedby?: string;
    role?: string;
    hidden?: true;
};

const NAMELESS_TAGS = ['div', 'span'];
const MAX_LABEL = 200;

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

export function cleanA11y(value: unknown, allowed: string[]): A11y {
    if (!isRecord(value)) {
        return {};
    }

    const clean: A11y = {};
    const label = typeof value.label === 'string' ? phpTrim(value.label) : '';

    if (allowed.includes('label') && label !== '') {
        // By characters, like mb_substr().
        clean.label = Array.from(label).slice(0, MAX_LABEL).join('');
    }

    for (const key of ['labelledby', 'describedby'] as const) {
        const id = value[key];

        if (allowed.includes(key) && typeof id === 'string' && isCssId(id)) {
            clean[key] = id;
        }
    }

    if (
        allowed.includes('role') &&
        typeof value.role === 'string' &&
        (A11Y_ROLES as readonly string[]).includes(value.role)
    ) {
        clean.role = value.role;
    }

    if (allowed.includes('hidden') && value.hidden === true) {
        clean.hidden = true;
    }

    return clean;
}

/** The attributes of the element's own tag. */
export function a11yAttributes(
    value: unknown,
    allowed: string[],
    tag: string,
): string {
    const set = cleanA11y(value, allowed);

    if (Object.keys(set).length === 0) {
        return '';
    }

    const named = set.label !== undefined || set.labelledby !== undefined;
    const role =
        set.role ??
        (named && allowed.includes('role') && NAMELESS_TAGS.includes(tag)
            ? 'group'
            : null);

    return (
        (role === null ? '' : ` role="${role}"`) +
        (set.label === undefined
            ? ''
            : ` aria-label="${escapeHtml(set.label)}"`) +
        (set.labelledby === undefined
            ? ''
            : ` aria-labelledby="${set.labelledby}"`) +
        (set.describedby === undefined
            ? ''
            : ` aria-describedby="${set.describedby}"`) +
        (set.hidden ? ' aria-hidden="true"' : '')
    );
}
