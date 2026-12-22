/** The scroll animation of an element (M12.4); the same as App\Builder\Rendering\Animation. */
export const ANIMATION_TYPES = [
    'fade',
    'slide-up',
    'slide-down',
    'slide-left',
    'slide-right',
    'zoom',
] as const;
export const ANIMATION_DURATIONS = ['300', '600', '1000'] as const;
export const ANIMATION_DELAYS = ['0', '150', '300', '600'] as const;

export type Animation = {
    type: (typeof ANIMATION_TYPES)[number];
    duration: string;
    delay: string;
    repeat: boolean;
};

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
        duration: (ANIMATION_DURATIONS as readonly unknown[]).includes(
            item.duration,
        )
            ? String(item.duration)
            : '600',
        delay: (ANIMATION_DELAYS as readonly unknown[]).includes(item.delay)
            ? String(item.delay)
            : '0',
        repeat: item.repeat === true,
    };
}

export function animationAttributes(animation: unknown): string {
    const clean = cleanAnimation(animation);

    return clean === null
        ? ''
        : ` data-cms-animate="${clean.type}" data-cms-duration="${clean.duration}" data-cms-delay="${clean.delay}"${clean.repeat ? ' data-cms-repeat' : ''}`;
}

/** The same movement for "Lejátszás" on the canvas, with the Web Animations API. */
export function animationKeyframes(type: Animation['type']): Keyframe[] {
    const from: Record<Animation['type'], string> = {
        fade: 'none',
        'slide-up': 'translateY(2rem)',
        'slide-down': 'translateY(-2rem)',
        'slide-left': 'translateX(2rem)',
        'slide-right': 'translateX(-2rem)',
        zoom: 'scale(.92)',
    };

    return [
        { opacity: 0, transform: from[type] },
        { opacity: 1, transform: 'none' },
    ];
}
