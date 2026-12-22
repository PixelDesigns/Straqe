/** The scroll animation of an element (M12.4, M17.2); the same as App\Builder\Rendering\Animation. */
export const SCROLL_TYPES = [
    'scroll-parallax',
    'scroll-fade',
    'scroll-zoom',
] as const;
export const ANIMATION_TYPES = [
    'fade',
    'slide-up',
    'slide-down',
    'slide-left',
    'slide-right',
    'zoom',
    'lines',
    ...SCROLL_TYPES,
] as const;
export const ANIMATION_DURATIONS = ['300', '600', '1000'] as const;
export const ANIMATION_DELAYS = ['0', '150', '300', '600'] as const;
export const ANIMATION_STAGGERS = ['0', '100', '200'] as const;
export const ANIMATION_STRENGTHS = ['1', '2', '3'] as const;

export type Animation = {
    type: (typeof ANIMATION_TYPES)[number];
    duration: string;
    delay: string;
    repeat: boolean;
    stagger: string;
    strength: string;
};

/** Tied to the scrolling itself: CSS alone, nothing to play. */
export const isScrollType = (type: string): boolean =>
    (SCROLL_TYPES as readonly string[]).includes(type);

const oneOf = (
    allowed: readonly string[],
    value: unknown,
    fallback: string,
): string =>
    typeof value === 'string' && allowed.includes(value) ? value : fallback;

export function cleanAnimation(animation: unknown): Animation | null {
    if (typeof animation !== 'object' || animation === null) {
        return null;
    }

    const item = animation as Record<string, unknown>;

    if (!(ANIMATION_TYPES as readonly unknown[]).includes(item.type)) {
        return null;
    }

    return {
        type: item.type as Animation['type'],
        duration: oneOf(ANIMATION_DURATIONS, item.duration, '600'),
        delay: oneOf(ANIMATION_DELAYS, item.delay, '0'),
        repeat: item.repeat === true,
        stagger: oneOf(ANIMATION_STAGGERS, item.stagger, '0'),
        strength: oneOf(ANIMATION_STRENGTHS, item.strength, '2'),
    };
}

export function animationAttributes(animation: unknown): string {
    const clean = cleanAnimation(animation);

    if (clean === null) {
        return '';
    }

    if (isScrollType(clean.type)) {
        return ` data-cms-scroll="${clean.type.slice(7)}" data-cms-strength="${clean.strength}"`;
    }

    return (
        ` data-cms-animate="${clean.type}" data-cms-duration="${clean.duration}" data-cms-delay="${clean.delay}"` +
        (clean.stagger !== '0' && clean.type !== 'lines'
            ? ` data-cms-stagger="${clean.stagger}"`
            : '') +
        (clean.repeat ? ' data-cms-repeat' : '')
    );
}

/** The same movement for "Lejátszás" on the canvas, with the Web Animations API. */
export function animationKeyframes(type: Animation['type']): Keyframe[] {
    const from: Partial<Record<Animation['type'], string>> = {
        fade: 'none',
        'slide-up': 'translateY(2rem)',
        'slide-down': 'translateY(-2rem)',
        'slide-left': 'translateX(2rem)',
        'slide-right': 'translateX(-2rem)',
        zoom: 'scale(.92)',
        lines: 'translateY(.6em)',
    };

    return [
        { opacity: 0, transform: from[type] ?? 'none' },
        { opacity: 1, transform: 'none' },
    ];
}
