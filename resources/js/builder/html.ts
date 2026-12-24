/** The same rules as App\Builder\Rendering\Html. */

const ENTITIES: Record<string, string> = {
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;',
};

export function escapeHtml(text: string): string {
    return text.replace(/[&<>"']/g, (character) => ENTITIES[character]);
}

/** PHP's trim(): only these characters, so both sides cut the same. */
/** Like PHP's rawurlencode(): everything but letters, digits and "-_.~" as %XX. */
export function rawUrlEncode(text: string): string {
    try {
        return encodeURIComponent(text).replace(
            /[!'()*]/g,
            (sign) => `%${sign.charCodeAt(0).toString(16).toUpperCase()}`,
        );
    } catch {
        return '';
    }
}

export function phpTrim(text: string): string {
    // oxlint-disable-next-line no-control-regex
    return text.replace(/^[ \t\n\r\0\x0B]+|[ \t\n\r\0\x0B]+$/g, '');
}

/** Bytes, like PHP's strlen(). */
export function byteLength(text: string): number {
    return new TextEncoder().encode(text).length;
}

export function safeHref(url: string): string | null {
    const trimmed = phpTrim(url);

    // oxlint-disable-next-line no-control-regex
    if (trimmed === '' || /[\x00-\x1f]/.test(trimmed)) {
        return null;
    }

    if (
        /^(?:https?:|mailto:|tel:)/i.test(trimmed) ||
        (trimmed.startsWith('/') && !trimmed.startsWith('//')) ||
        trimmed.startsWith('#') ||
        trimmed.startsWith('?')
    ) {
        return trimmed;
    }

    return null;
}

const RESERVED_ATTRIBUTES = [
    'id',
    'class',
    'style',
    'href',
    'src',
    'srcset',
    'srcdoc',
    'formaction',
    'action',
];

export function isAttributeName(name: string): boolean {
    return (
        /^[a-zA-Z_:][a-zA-Z0-9_:.-]{0,63}$/.test(name) &&
        !/^on/i.test(name) &&
        !RESERVED_ATTRIBUTES.includes(name.toLowerCase())
    );
}

export function isCssId(id: string): boolean {
    return /^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/.test(id);
}

export function isElementId(id: unknown): id is string {
    return typeof id === 'string' && /^[a-z0-9]{4,12}$/.test(id);
}
