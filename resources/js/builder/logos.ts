import type { ShownPage } from './types';

/** A logo for certain pages; the same rules as App\Builder\Rendering\Logos. */
export type LogoRule = {
    image: string;
    scrolled: string;
    alt: string;
    url: string;
    pages: string[];
    below: boolean;
    types: string[];
};

const isId = (id: unknown): id is string =>
    typeof id === 'string' && /^[0-9a-hjkmnp-tv-z]{26}$/.test(id);
const strings = (value: unknown): string[] =>
    (Array.isArray(value) ? value : []).filter(
        (one): one is string => typeof one === 'string',
    );

/** What the panel edits: a rule may still wait for its picture. */
export function logoRules(rules: unknown): LogoRule[] {
    return (Array.isArray(rules) ? rules : [])
        .filter(
            (rule): rule is Record<string, unknown> =>
                typeof rule === 'object' && rule !== null,
        )
        .map((rule) => ({
            image: isId(rule.image) ? rule.image : '',
            scrolled: isId(rule.scrolled) ? rule.scrolled : '',
            alt: typeof rule.alt === 'string' ? rule.alt : '',
            url: typeof rule.url === 'string' ? rule.url : '',
            pages: strings(rule.pages).filter(isId),
            below: rule.below === true,
            types: strings(rule.types),
        }));
}

/** The one for the page shown: named itself, then under the nearest page named, then by its content type. */
export function pickLogo(rules: unknown, page: ShownPage): LogoRule | null {
    const list = logoRules(rules).filter((rule) => rule.image !== '');
    const among = (rule: LogoRule, ids: string[]): boolean =>
        rule.pages.some((id) => ids.includes(id));

    return (
        list.find((rule) => among(rule, page.ids)) ??
        page.above
            .map((ids) => list.find((rule) => rule.below && among(rule, ids)))
            .find((rule) => rule !== undefined) ??
        list.find((rule) => rule.types.includes(page.type)) ??
        null
    );
}
