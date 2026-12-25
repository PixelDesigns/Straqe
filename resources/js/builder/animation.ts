/** The scroll animation of an element (M12.4, M17.2); the same as App\Builder\Rendering\Animation. */
export const SCROLL_TYPES = [
    'scroll-parallax',
    'scroll-fade',
    'scroll-zoom',
] as const;
/** Moved by resources/builder/scripts/motion.js. */
export const MOTION_TYPES = [
    'frame',
    'expand',
    'lit',
    'window',
    'frost',
    'color',
    'pointer',
    'tilt',
    'light',
] as const;
/** Its text piece by piece; the children cannot follow each other there. */
export const TEXT_TYPES = ['lines', 'words', 'letters'] as const;
export const ANIMATION_TYPES = [
    'fade',
    'slide-up',
    'slide-down',
    'slide-left',
    'slide-right',
    'zoom',
    'blur',
    'clip',
    ...TEXT_TYPES,
    ...SCROLL_TYPES,
    ...MOTION_TYPES,
] as const;
/** What more a type can be told; the first is what it does unasked, and is not kept. */
export const ANIMATION_OPTIONS: Partial<
    Record<string, Partial<Record<AnimationOption, readonly string[]>>>
> = {
    clip: {
        shape: ['up', 'down', 'left', 'right', 'circle', 'diamond', 'diagonal'],
    },
    expand: { mode: ['grow', 'shrink'], hold: ['none', 'short', 'long'] },
    lit: {
        by: ['words', 'letters', 'lines'],
        hold: ['none', 'short', 'long'],
    },
    window: { hold: ['none', 'short', 'long'] },
    frost: { tone: ['dark', 'light'], hold: ['none', 'short', 'long'] },
    light: { tone: ['light', 'dark'] },
};
/** Only on wide screens, unless asked for on phones too. */
export const WIDE_TYPES: readonly string[] = ['frame', 'expand', 'window'];
export const ANIMATION_EASES = [
    'soft',
    'smooth',
    'standard',
    'bounce',
] as const;
export const ANIMATION_DURATIONS = ['300', '600', '1000', '1500'] as const;
export const ANIMATION_DELAYS = ['0', '150', '300', '600'] as const;
export const ANIMATION_STAGGERS = ['0', '100', '200'] as const;
export const ANIMATION_STRENGTHS = ['1', '2', '3'] as const;

export type AnimationOption = 'shape' | 'mode' | 'hold' | 'by' | 'tone';

export type Animation = {
    type: (typeof ANIMATION_TYPES)[number];
    duration: string;
    delay: string;
    repeat: boolean;
    stagger: string;
    strength: string;
    /** Unset: as the design says. */
    ease?: string;
    small?: boolean;
} & Partial<Record<AnimationOption, string>>;

/** Tied to the scrolling itself: CSS alone, nothing to play. */
export const isScrollType = (type: string): boolean =>
    (SCROLL_TYPES as readonly string[]).includes(type);

/** Moved by the scrolling or the mouse, with a script of its own. */
export const isMotionType = (type: string): boolean =>
    (MOTION_TYPES as readonly string[]).includes(type);
export const isTextType = (type: string): boolean =>
    (TEXT_TYPES as readonly string[]).includes(type);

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

    const clean: Animation = {
        type: item.type as Animation['type'],
        duration: oneOf(ANIMATION_DURATIONS, item.duration, '600'),
        delay: oneOf(ANIMATION_DELAYS, item.delay, '0'),
        repeat: item.repeat === true,
        stagger: oneOf(ANIMATION_STAGGERS, item.stagger, '0'),
        strength: oneOf(ANIMATION_STRENGTHS, item.strength, '2'),
    };

    if (
        !isScrollType(clean.type) &&
        !isMotionType(clean.type) &&
        (ANIMATION_EASES as readonly unknown[]).includes(item.ease)
    ) {
        clean.ease = item.ease as string;
    }

    for (const [key, choices] of optionsOf(clean.type)) {
        const chosen = item[key];

        if (typeof chosen === 'string' && choices.slice(1).includes(chosen)) {
            clean[key] = chosen;
        }
    }

    if (WIDE_TYPES.includes(clean.type) && item.small === true) {
        clean.small = true;
    }

    return clean;
}

export const optionsOf = (
    type: string,
): [AnimationOption, readonly string[]][] =>
    Object.entries(ANIMATION_OPTIONS[type] ?? {}) as [
        AnimationOption,
        readonly string[],
    ][];

export function animationAttributes(animation: unknown): string {
    const clean = cleanAnimation(animation);

    if (clean === null) {
        return '';
    }

    const options = optionsOf(clean.type)
        .map(([key]) => (clean[key] ? ` data-cms-${key}="${clean[key]}"` : ''))
        .join('');

    if (isMotionType(clean.type)) {
        return ` data-cms-motion="${clean.type}" data-cms-strength="${clean.strength}"${options}${clean.small ? ' data-cms-small' : ''}`;
    }

    if (isScrollType(clean.type)) {
        return ` data-cms-scroll="${clean.type.slice(7)}" data-cms-strength="${clean.strength}"`;
    }

    return (
        ` data-cms-animate="${clean.type}" data-cms-duration="${clean.duration}" data-cms-delay="${clean.delay}"` +
        (clean.stagger !== '0' && !isTextType(clean.type)
            ? ` data-cms-stagger="${clean.stagger}"`
            : '') +
        (clean.ease ? ` data-cms-ease="${clean.ease}"` : '') +
        options +
        (clean.repeat ? ' data-cms-repeat' : '')
    );
}

const CLIPS: Record<string, [string, string]> = {
    up: ['inset(100% 0 0 0)', 'inset(0 0 0 0)'],
    down: ['inset(0 0 100% 0)', 'inset(0 0 0 0)'],
    left: ['inset(0 0 0 100%)', 'inset(0 0 0 0)'],
    right: ['inset(0 100% 0 0)', 'inset(0 0 0 0)'],
    circle: ['circle(0)', 'circle(75%)'],
    diamond: [
        'polygon(50% 50%,50% 50%,50% 50%,50% 50%)',
        'polygon(50% -50%,150% 50%,50% 150%,-50% 50%)',
    ],
    diagonal: [
        'polygon(0 100%,0 100%,0 100%)',
        'polygon(0 -100%,0 100%,200% 100%)',
    ],
};

/** The same movement for "Lejátszás" on the canvas, with the Web Animations API; null where only the page can show it. */
export function animationKeyframes(animation: Animation): Keyframe[] | null {
    const { type } = animation;

    if (type === 'clip') {
        const [from, to] = CLIPS[animation.shape ?? 'up'];

        return [{ clipPath: from }, { clipPath: to }];
    }

    if (type === 'expand') {
        const card = { clipPath: 'inset(0 9% round 32px)' };
        const full = { clipPath: 'inset(0 0% round 0px)' };

        return animation.mode === 'shrink' ? [full, card] : [card, full];
    }

    if (isScrollType(type) || isMotionType(type)) {
        return null;
    }

    const from: Partial<Record<Animation['type'], string>> = {
        'slide-up': 'translateY(2rem)',
        'slide-down': 'translateY(-2rem)',
        'slide-left': 'translateX(2rem)',
        'slide-right': 'translateX(-2rem)',
        zoom: 'scale(.92)',
        lines: 'translateY(.6em)',
        words: 'translateY(.6em)',
        letters: 'translateY(.6em)',
    };

    return [
        {
            opacity: 0,
            transform: from[type] ?? 'none',
            filter: type === 'blur' ? 'blur(12px)' : 'none',
        },
        { opacity: 1, transform: 'none', filter: 'none' },
    ];
}
