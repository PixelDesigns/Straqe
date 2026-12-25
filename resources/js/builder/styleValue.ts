import { byteLength } from './html';
import type { StyleProperty } from './types';

/** The same rules as App\Builder\Styles\StyleValue. */

const FORBIDDEN =
    /[;{}<>\\]|\/\*|\*\/|@|url\(|expression|javascript:|!important/i;
const LENGTH_TOKEN =
    '(?:-?(?:\\d+|\\d*\\.\\d+)(?:px|rem|em|%|vw|vh|svh|dvh|ch|fr|deg|s|ms)?|auto|none|normal|fit-content|min-content|max-content|inherit|var\\(--[a-z0-9-]+\\))';
const LENGTH = new RegExp(`^${LENGTH_TOKEN}(?:\\s+${LENGTH_TOKEN}){0,3}$`, 'i');
const LENGTH_FUNCTION = /^(?:calc|clamp|min|max)\([a-z0-9\s.,%+\-*/()]+\)$/i;
const PATTERNS: Record<string, RegExp> = {
    number: /^(?:-?(?:\d+|\d*\.\d+)|var\(--[a-z0-9-]+\))$/i,
    color: /^(?:#[0-9a-f]{3,8}|(?:rgb|rgba|hsl|hsla|oklch|oklab)\([0-9a-z\s.,%/+-]*\)|var\(--[a-z0-9-]+\)|[a-z]{3,20})$/i,
    text: /^[a-z0-9\s.,%#()\-+*/'"_]+$/i,
    gradient: /^(?:linear|radial|conic)-gradient\([a-z0-9\s.,%#()\-+*/]+\)$/i,
    image: /^(?:none|media:[0-9a-hjkmnp-tv-z]{26}|(?:linear|radial|conic)-gradient\([a-z0-9\s.,%#()\-+*/]+\))$/i,
};
const MAX_LENGTH = 300;

export function isValidStyleValue(
    property: StyleProperty,
    value: string,
): boolean {
    if (
        value === '' ||
        value.length > MAX_LENGTH ||
        /[^\x20-\x7e]/.test(value) ||
        FORBIDDEN.test(value)
    ) {
        return false;
    }

    switch (property.kind) {
        case 'keyword':
            return (property.values ?? []).includes(value);
        case 'length':
            return LENGTH.test(value) || LENGTH_FUNCTION.test(value);
        default:
            return PATTERNS[property.kind]?.test(value) ?? false;
    }
}

export function isSafeCss(css: string): boolean {
    if (
        byteLength(css) > 20000 ||
        /<\/|@import|expression[ \t\n\r\f\v]*\(|javascript:|behavior[ \t\n\r\f\v]*:|-moz-binding/i.test(
            css,
        )
    ) {
        return false;
    }

    for (const match of css.matchAll(/url\([ \t\n\r\f]*['"]?([^'")]*)/gi)) {
        if (!match[1].startsWith('/media/')) {
            return false;
        }
    }

    return true;
}
