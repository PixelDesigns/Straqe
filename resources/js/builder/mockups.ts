/*
 * Small drawings of what a choice looks like (a gallery's layouts, where a
 * list's icons sit), for the settings marked "visual" in an element.json:
 * the panel shows them instead of a list of names. One drawing per choice,
 * on a 48 × 36 canvas, in the color of the text around it.
 */

/** A rounded box, a circle or a path, each with how strongly it shows (0–1). */
export type MockupShape =
    | {
          kind: 'box';
          x: number;
          y: number;
          w: number;
          h: number;
          o: number;
          r: number;
      }
    | { kind: 'dot'; x: number; y: number; r: number; o: number }
    | { kind: 'path'; d: string; o: number };

const SOFT = 0.16;
const MID = 0.42;
const STRONG = 0.85;

const box = (
    x: number,
    y: number,
    w: number,
    h: number,
    o = MID,
    r = 1.5,
): MockupShape => ({
    kind: 'box',
    x,
    y,
    w,
    h,
    o,
    r,
});
const dot = (x: number, y: number, r: number, o = MID): MockupShape => ({
    kind: 'dot',
    x,
    y,
    r,
    o,
});
const path = (d: string, o = STRONG): MockupShape => ({ kind: 'path', d, o });
const line = (x: number, y: number, w: number, o = MID): MockupShape =>
    box(x, y, w, 1.6, o, 0.8);

/** A card of text: a soft box with two lines and whoever said it. */
const card = (x: number, y: number, w: number, h: number): MockupShape[] => [
    box(x, y, w, h, SOFT, 2),
    line(x + 2, y + 2.5, w - 4),
    line(x + 2, y + 5.5, w - 6),
    dot(x + 3, y + h - 3, 1.3, STRONG),
];

/** A picture with a play mark in its middle. */
const tile = (x: number, y: number, w: number, h: number): MockupShape[] => {
    const cx = x + w / 2;
    const cy = y + h / 2;
    const s = Math.min(w, h) / 5;

    return [
        box(x, y, w, h, MID, 1.5),
        path(
            `M${cx - s * 0.7} ${cy - s}L${cx + s} ${cy}L${cx - s * 0.7} ${cy + s}Z`,
            1,
        ),
    ];
};

const arrows = (y: number): MockupShape[] => [
    path(`M5 ${y - 2.5}L2.5 ${y}L5 ${y + 2.5}`, STRONG),
    path(`M43 ${y - 2.5}L45.5 ${y}L43 ${y + 2.5}`, STRONG),
];

/** A phone, and which part of it the menu covers. */
const phone = (x: number, y: number, w: number, h: number): MockupShape[] => [
    box(15, 2, 18, 32, SOFT, 3),
    box(15 + x, 2 + y, w, h, STRONG, 2),
];

/** The frame of a video with these proportions, as large as fits. */
const frame = (w: number, h: number): MockupShape[] => {
    const scale = Math.min(40 / w, 28 / h);

    return tile(
        24 - (w * scale) / 2,
        18 - (h * scale) / 2,
        w * scale,
        h * scale,
    );
};

const slides = (count: number): MockupShape[] => {
    const width = (40 - (count - 1) * 2) / count;

    return [
        ...Array.from({ length: count }, (_, at) =>
            box(4 + at * (width + 2), 6, width, 18),
        ),
        dot(21, 29.5, 1.2, STRONG),
        dot(24, 29.5, 1.2),
        dot(27, 29.5, 1.2),
    ];
};

const rows = (marker: (y: number) => MockupShape[], x = 12): MockupShape[] =>
    [9, 17, 25].flatMap((y) => [...marker(y), line(x, y, 26)]);

const check = (x: number, y: number): MockupShape =>
    path(
        `M${x - 2} ${y + 0.8}L${x - 0.6} ${y + 2.2}L${x + 2} ${y - 0.8}`,
        STRONG,
    );

/** By "element.setting.choice". */
export const mockups: Record<string, MockupShape[]> = {
    'gallery.layout.grid': [4, 18, 32].flatMap((x) => [
        box(x, 5, 12, 12),
        box(x, 19, 12, 12),
    ]),
    'gallery.layout.masonry': [
        box(4, 5, 12, 16),
        box(4, 23, 12, 8),
        box(18, 5, 12, 9),
        box(18, 16, 12, 15),
        box(32, 5, 12, 13),
        box(32, 20, 12, 11),
    ],
    'gallery.layout.justified': [
        box(4, 5, 16, 12),
        box(22, 5, 9, 12),
        box(33, 5, 11, 12),
        box(4, 19, 10, 12),
        box(16, 19, 18, 12),
        box(36, 19, 8, 12),
    ],
    'gallery.layout.bento': [
        box(4, 5, 19, 26),
        box(25, 5, 19, 12),
        box(25, 19, 9, 12),
        box(36, 19, 8, 12),
    ],
    'gallery.layout.showcase': [
        box(4, 4, 40, 19),
        box(4, 25, 8.5, 7, STRONG),
        box(14.5, 25, 8.5, 7),
        box(25, 25, 8.5, 7),
        box(35.5, 25, 8.5, 7),
    ],
    'gallery.layout.carousel': [
        box(8, 8, 9.5, 20),
        box(19.25, 8, 9.5, 20),
        box(30.5, 8, 9.5, 20),
        ...arrows(18),
    ],
    'gallery.caption_style.below': [
        box(8, 4, 32, 20),
        line(8, 27, 22),
        line(8, 30.5, 14, SOFT + 0.1),
    ],
    'gallery.caption_style.overlay': [
        box(8, 5, 32, 26),
        box(8, 23, 32, 8, STRONG, 1.5),
    ],

    'testimonials.layout.cards': [4, 18, 32].flatMap((x) => card(x, 9, 12, 18)),
    'testimonials.layout.rows': [
        ...[-6, 10, 26, 42].flatMap((x) => card(x, 5, 14, 11)),
        ...[2, 18, 34].flatMap((x) => card(x, 20, 14, 11)),
    ],
    'testimonials.layout.columns': [
        ...[-3, 12, 27].flatMap((y) => card(4, y, 12, 13)),
        ...[4, 19].flatMap((y) => card(18, y, 12, 13)),
        ...[-3, 12, 27].flatMap((y) => card(32, y, 12, 13)),
    ],
    'testimonials.layout.photo-row': [4, 18, 32].flatMap((x) => [
        box(x, 5, 12, 26, SOFT, 2),
        box(x, 5, 12, 11, MID, 2),
        line(x + 2, 19.5, 8),
        line(x + 2, 22.5, 6),
        line(x + 2, 27, 5, STRONG),
    ]),
    'testimonials.layout.bento': [
        ...card(4, 5, 23, 12),
        ...card(29, 5, 15, 12),
        ...card(4, 19, 14, 12),
        ...card(20, 19, 24, 12),
    ],
    'testimonials.layout.avatars': [
        dot(12, 8, 3.2),
        dot(20, 8, 3.2),
        dot(28, 8, 3.8, STRONG),
        dot(36, 8, 3.2),
        box(8, 15, 32, 16, SOFT, 2),
        line(11, 19, 26),
        line(11, 22.5, 22),
        line(11, 27, 10, STRONG),
    ],
    'testimonials.layout.photo': [
        box(4, 5, 16, 26, MID, 2),
        line(24, 9, 20),
        line(24, 13, 18),
        line(24, 17, 20),
        line(24, 21, 12),
        line(24, 28, 9, STRONG),
    ],

    'video-gallery.layout.grid': [4, 18, 32].flatMap((x) => [
        ...tile(x, 5, 12, 12),
        ...tile(x, 19, 12, 12),
    ]),
    'video-gallery.layout.carousel': [
        ...tile(8, 9, 9.5, 18),
        ...tile(19.25, 9, 9.5, 18),
        ...tile(30.5, 9, 9.5, 18),
        ...arrows(18),
    ],
    'video-gallery.layout.stack': [
        ...tile(9, 3, 30, 14),
        ...tile(9, 19, 30, 14),
    ],

    'video.ratio.16:9': frame(16, 9),
    'video.ratio.4:3': frame(4, 3),
    'video.ratio.1:1': frame(1, 1),
    'video.ratio.9:16': frame(9, 16),
    'video.playback.inline': [
        line(6, 5, 30),
        ...tile(6, 9, 36, 18),
        line(6, 30, 22),
    ],
    'video.playback.popup': [
        box(2, 2, 44, 32, SOFT, 2),
        ...tile(9, 8, 30, 20),
        path('M40 5L43 8M43 5L40 8', 1),
    ],

    'list.layout.vertical': rows((y) => [dot(8, y + 0.8, 1.3, STRONG)]),
    'list.layout.horizontal': [5, 19, 33].flatMap((x) => [
        dot(x + 1, 18, 1.3, STRONG),
        line(x + 4, 17.2, 7),
    ]),
    'list.marker.bullet': rows((y) => [dot(8, y + 0.8, 1.3, STRONG)]),
    'list.marker.icon': rows((y) => [check(8, y)]),
    'list.marker.none': rows(() => [], 8),
    'list.icon_side.left': rows((y) => [check(8, y)]),
    'list.icon_side.right': [9, 17, 25].flatMap((y) => [
        line(8, y, 26),
        check(40, y),
    ]),

    'menu.direction.horizontal': [4, 15, 26, 37].map((x) =>
        line(x, 17.2, 8, x === 4 ? STRONG : MID),
    ),
    'menu.direction.vertical': [8, 14, 20, 26].map((y) =>
        line(14, y, 20, y === 8 ? STRONG : MID),
    ),
    'menu.mobile.dropdown': phone(0, 6, 18, 14),
    'menu.mobile.drawer-left': phone(0, 0, 11, 32),
    'menu.mobile.drawer-right': phone(7, 0, 11, 32),
    'menu.mobile.fullscreen': phone(0, 0, 18, 32),

    'slider.per_view.1': slides(1),
    'slider.per_view.2': slides(2),
    'slider.per_view.3': slides(3),
    'slider.per_view.4': slides(4),

    'language-switcher.layout.row': [
        box(6, 14, 10, 8, STRONG, 2),
        box(19, 14, 10, 8, SOFT + 0.1, 2),
        box(32, 14, 10, 8, SOFT + 0.1, 2),
    ],
    'language-switcher.layout.dropdown': [
        box(12, 5, 24, 8, STRONG, 2),
        box(12, 15, 24, 16, SOFT, 2),
        line(15, 19, 12),
        line(15, 24.5, 14),
    ],

    'icon.shape.none': [
        path(
            'M24 10L26.6 15.6L32.6 16.3L28.2 20.5L29.3 26.5L24 23.5L18.7 26.5L19.8 20.5L15.4 16.3L21.4 15.6Z',
        ),
    ],
    'icon.shape.circle': [
        dot(24, 18, 13, SOFT + 0.06),
        path(
            'M24 11.5L26.2 16.2L31.2 16.8L27.5 20.3L28.4 25.3L24 22.8L19.6 25.3L20.5 20.3L16.8 16.8L21.8 16.2Z',
        ),
    ],
    'icon.shape.square': [
        box(11, 5, 26, 26, SOFT + 0.06, 4),
        path(
            'M24 11.5L26.2 16.2L31.2 16.8L27.5 20.3L28.4 25.3L24 22.8L19.6 25.3L20.5 20.3L16.8 16.8L21.8 16.2Z',
        ),
    ],

    'button.icon_position.before': [
        box(6, 11, 36, 14, SOFT + 0.06, 7),
        dot(14, 18, 2.4, STRONG),
        line(20, 17.2, 15),
    ],
    'button.icon_position.after': [
        box(6, 11, 36, 14, SOFT + 0.06, 7),
        line(13, 17.2, 15),
        dot(34, 18, 2.4, STRONG),
    ],

    'booking-form.layout.list': [4, 14, 24].flatMap((y) => [
        box(5, y, 38, 8, SOFT + 0.06, 1.5),
        line(9, y + 3.2, 18, STRONG),
    ]),
    'booking-form.layout.cards': [4, 26].flatMap((x) =>
        [4, 19].flatMap((y) => [
            box(x, y, 18, 12, SOFT + 0.06, 1.5),
            line(x + 3, y + 3.5, 9, STRONG),
            line(x + 3, y + 7, 11),
        ]),
    ),
    'booking-form.layout.side': [
        ...[4, 14, 24].map((y) => box(3, y, 26, 8, SOFT + 0.06, 1.5)),
        box(32, 4, 13, 20, MID, 1.5),
        line(34, 8, 8, STRONG),
        line(34, 13, 9, STRONG),
    ],
    'booking-form.layout.rail': [
        ...[6, 14, 22].flatMap((y) => [
            dot(5, y, 1.5, STRONG),
            line(8, y - 0.8, 7),
        ]),
        box(17, 4, 1, 28, MID, 0.5),
        ...[4, 14, 24].map((y) => box(21, y, 24, 8, SOFT + 0.06, 1.5)),
    ],
    'event-program.layout.vertical': [5, 14.5, 24].flatMap((y) => [
        line(4, y + 1, 7),
        dot(15, y + 2, 1.8, STRONG),
        box(20, y, 24, 7, SOFT + 0.06, 1.5),
        line(22, y + 2.7, 14),
    ]),
    'event-program.layout.alternating': [
        box(23.4, 3, 1.2, 30, SOFT + 0.06, 0.6),
        ...[4, 14.5, 25].flatMap((y, index) => [
            dot(24, y + 3, 1.8, STRONG),
            box(index % 2 ? 29 : 3, y, 16, 7, MID, 1.5),
        ]),
    ],
    'event-program.layout.carousel': [
        ...[-7, 9, 25, 41].flatMap((x) => [
            box(x, 6, 14, 19, SOFT + 0.06, 1.5),
            line(x + 2, 9, 7, STRONG),
            line(x + 2, 13, 10),
        ]),
        dot(21, 30, 1.6, STRONG),
        dot(27, 30, 1.6, STRONG),
    ],
    'event-program.layout.grid': [
        ...[3, 17.5, 32].map((x) => line(x, 4, 9, STRONG)),
        box(3, 8, 42, 4, SOFT + 0.06, 1),
        box(3, 14, 13, 18, MID, 1.5),
        box(17.5, 14, 13, 8, MID, 1.5),
        box(17.5, 24, 13, 8, MID, 1.5),
        box(32, 14, 13, 13, MID, 1.5),
    ],
    'event-program.layout.steps': [
        box(8, 11.4, 32, 1.2, SOFT + 0.06, 0.6),
        ...[8, 24, 40].flatMap((x) => [
            dot(x, 12, 3.6, STRONG),
            line(x - 5, 19, 10),
            line(x - 5, 23, 10, SOFT + 0.06),
        ]),
    ],
    'event-program.layout.cards': [3, 25].flatMap((x) =>
        [3, 19].flatMap((y) => [
            box(x, y, 20, 14, SOFT + 0.06, 1.5),
            box(x + 2.5, y + 2.5, 4, 4, STRONG, 1),
            line(x + 2.5, y + 9, 12),
        ]),
    ),
    'event-list.layout.rows': [4, 14, 24].flatMap((y) => [
        box(3, y, 7, 8, STRONG, 1.5),
        line(14, y + 1.5, 18),
        line(14, y + 5, 12, SOFT + 0.06),
        box(36, y, 9, 8, MID, 1.5),
    ]),
    'event-list.layout.cards': [3, 17.5, 32].flatMap((x) => [
        box(x, 5, 13, 26, SOFT + 0.06, 1.5),
        box(x, 5, 13, 10, MID, 1.5),
        line(x + 2, 18, 8, STRONG),
        line(x + 2, 22, 6),
    ]),
    'event-list.layout.compact': [6, 13, 20, 27].flatMap((y) => [
        line(4, y, 22, STRONG),
        line(32, y, 12),
    ]),
    'event-list.layout.month': [
        line(4, 4, 14, STRONG),
        ...[0, 1, 2].flatMap((row) =>
            [0, 1, 2, 3, 4].map((column) =>
                box(
                    4 + column * 8.2,
                    9 + row * 8,
                    7.2,
                    7,
                    (row * 5 + column) % 6 === 2 ? STRONG : SOFT + 0.06,
                    1,
                ),
            ),
        ),
    ],

    'content-slides.layout.slide-overlay': [
        box(3, 5, 42, 26, MID, 2),
        box(6, 13, 17, 14, 1, 1.5),
    ],
    'content-slides.layout.slide-side': [
        box(3, 6, 22, 24, MID, 2),
        line(29, 11, 14, STRONG),
        line(29, 16, 16),
        line(29, 19.5, 12),
        box(29, 24, 9, 3.5, STRONG, 1.5),
    ],
    'content-slides.layout.slide-stacked': [
        box(6, 3, 36, 19, MID, 2),
        line(6, 25, 18, STRONG),
        line(6, 29, 28),
    ],
    'content-slides.layout.slide-peek': [
        box(-6, 10, 12, 15, SOFT, 2),
        box(9, 6, 30, 23, MID, 2),
        box(42, 10, 12, 15, SOFT, 2),
    ],
    'content-slides.layout.slide-cards': [3, 17.5, 32].flatMap((x) => [
        box(x, 4, 13, 24, MID, 2),
        line(x + 2, 22, 8, 1),
        line(x + 2, 25, 5, STRONG),
    ]),
    'content-slides.layout.tiles-bento': [
        box(3, 4, 27, 18, MID, 2),
        box(32, 4, 13, 8, MID, 2),
        box(32, 14, 13, 8, MID, 2),
        box(3, 24, 27, 8, MID, 2),
        box(32, 24, 13, 8, MID, 2),
    ],
    'content-slides.layout.tiles-mosaic': [
        box(3, 4, 20, 28, MID, 2),
        box(25, 4, 20, 13, MID, 2),
        box(25, 19, 20, 13, MID, 2),
    ],
    'content-slides.layout.steps': [
        line(3, 7, 13, STRONG),
        line(3, 11, 15),
        line(3, 14, 11),
        line(3, 20, 13),
        line(3, 26, 13),
        box(21, 4, 24, 28, MID, 2),
    ],
    'content-slides.layout.panels': [
        box(3, 5, 9, 26, MID, 2),
        box(14, 5, 20, 26, MID, 2),
        line(16.5, 22, 11, 1),
        line(16.5, 26, 8, STRONG),
        box(36, 5, 9, 26, MID, 2),
    ],
    'chart.kind.bars': [
        box(4, 6, 14, 5, STRONG),
        box(4, 15, 25, 5, STRONG),
        box(4, 24, 40, 5, STRONG),
    ],
    'chart.kind.compare': [
        box(4, 5, 24, 4, STRONG),
        box(4, 10, 34, 4, MID),
        box(4, 20, 32, 4, STRONG),
        box(4, 25, 40, 4, MID),
    ],
    'chart.kind.mirror': [
        box(14, 5, 9, 5, STRONG),
        box(25, 5, 12, 5, MID),
        box(7, 12, 16, 5, STRONG),
        box(25, 12, 15, 5, MID),
        box(4, 19, 19, 5, STRONG),
        box(25, 19, 18, 5, MID),
        box(11, 26, 12, 5, STRONG),
        box(25, 26, 10, 5, MID),
    ],
    'chart.kind.ring': [
        path('M14 9a9 9 0 1 0 0.01 0', SOFT),
        path('M14 9a9 9 0 1 1 -9 9', STRONG),
        path('M35 9a9 9 0 1 0 0.01 0', SOFT),
        path('M35 9a9 9 0 0 1 6.4 15.4', STRONG),
    ],
    'chart.kind.radial': [
        path('M24 3a15 15 0 1 1 -15 15', STRONG),
        path('M24 8a10 10 0 1 1 0 20', MID),
        path('M24 13a5 5 0 0 1 5 5', STRONG),
    ],
    'chart.kind.meter': [
        box(4, 9, 3, 6, STRONG, 0.75),
        box(8, 9, 3, 6, STRONG, 0.75),
        box(12, 9, 3, 6, STRONG, 0.75),
        box(16, 9, 3, 6, STRONG, 0.75),
        box(20, 9, 3, 6, STRONG, 0.75),
        box(24, 9, 3, 6, STRONG, 0.75),
        box(28, 9, 3, 6, STRONG, 0.75),
        box(32, 9, 3, 6, STRONG, 0.75),
        box(36, 9, 3, 6, SOFT, 0.75),
        box(40, 9, 3, 6, SOFT, 0.75),
        box(4, 21, 3, 6, STRONG, 0.75),
        box(8, 21, 3, 6, STRONG, 0.75),
        box(12, 21, 3, 6, STRONG, 0.75),
        box(16, 21, 3, 6, STRONG, 0.75),
        box(20, 21, 3, 6, STRONG, 0.75),
        box(24, 21, 3, 6, SOFT, 0.75),
        box(28, 21, 3, 6, SOFT, 0.75),
        box(32, 21, 3, 6, SOFT, 0.75),
        box(36, 21, 3, 6, SOFT, 0.75),
        box(40, 21, 3, 6, SOFT, 0.75),
    ],
    'chart.kind.timeline': [
        box(4, 5, 14, 5, STRONG),
        box(16, 14, 17, 5, STRONG),
        box(30, 23, 10, 5, STRONG),
        path('M43 23l2.5 2.5-2.5 2.5-2.5-2.5z', STRONG),
    ],
    'chart.kind.bullet': [
        box(4, 6, 18, 9, MID, 0),
        box(22, 6, 12, 9, 0.28, 0),
        box(34, 6, 10, 9, SOFT, 0),
        box(4, 9, 24, 3, STRONG, 0.5),
        box(33, 5, 1.5, 11, 1, 0),
        box(4, 21, 14, 9, MID, 0),
        box(18, 21, 14, 9, 0.28, 0),
        box(32, 21, 12, 9, SOFT, 0),
        box(4, 24, 30, 3, STRONG, 0.5),
        box(28, 20, 1.5, 11, 1, 0),
    ],
    'chart.kind.stacked': [
        box(4, 9, 18, 9, STRONG, 1),
        box(23, 9, 11, 9, MID, 1),
        box(35, 9, 6, 9, 0.28, 1),
        box(42, 9, 2, 9, SOFT, 1),
        dot(6, 26, 1.75, STRONG),
        line(10, 26, 10, MID),
        dot(27, 26, 1.75, MID),
        line(31, 26, 10, MID),
    ],
    'chart.kind.rating': [
        path(
            'M8 13l1.2 2.5 2.7.3-2 1.9.5 2.7-2.4-1.3-2.4 1.3.5-2.7-2-1.9 2.7-.3z',
            STRONG,
        ),
        path(
            'M16 13l1.2 2.5 2.7.3-2 1.9.5 2.7-2.4-1.3-2.4 1.3.5-2.7-2-1.9 2.7-.3z',
            STRONG,
        ),
        box(24, 6, 20, 3, STRONG, 1),
        box(24, 12, 12, 3, MID, 1),
        box(24, 18, 7, 3, MID, 1),
        box(24, 24, 4, 3, MID, 1),
        box(24, 30, 2, 2, MID, 1),
    ],
    'chart.way.horizontal': [
        box(4, 6, 16, 5, STRONG),
        box(4, 15, 28, 5, STRONG),
        box(4, 24, 40, 5, STRONG),
    ],
    'chart.way.vertical': [
        box(8, 20, 7, 12, STRONG),
        box(20, 12, 7, 20, STRONG),
        box(32, 4, 7, 28, STRONG),
    ],
    'chart.way.auto': [
        box(3, 19, 5, 13, STRONG),
        box(11, 12, 5, 20, STRONG),
        box(19, 5, 5, 27, STRONG),
        box(30, 9, 15, 23, SOFT, 2),
        box(33, 13, 5, 3, STRONG, 1),
        box(33, 19, 7, 3, STRONG, 1),
        box(33, 25, 9, 3, STRONG, 1),
    ],
    'chart.labels.auto': [
        line(3, 8, 9, STRONG),
        box(15, 5, 14, 6, MID),
        line(3, 18, 9, STRONG),
        box(15, 15, 10, 6, MID),
        box(33, 3, 12, 28, SOFT, 2),
        line(35, 9, 6, STRONG),
        box(35, 12, 8, 4, MID, 1),
        line(35, 21, 6, STRONG),
        box(35, 24, 6, 4, MID, 1),
    ],
    'chart.labels.inline': [
        line(3, 10, 11, STRONG),
        box(18, 7, 26, 6, MID),
        line(3, 24, 11, STRONG),
        box(18, 21, 17, 6, MID),
    ],
    'chart.labels.stacked': [
        line(4, 6, 16, STRONG),
        box(4, 9, 40, 6, MID),
        line(4, 22, 13, STRONG),
        box(4, 25, 28, 6, MID),
    ],
    'chart.labels.inside': [
        box(4, 5, 40, 11, MID),
        line(8, 10.5, 16, 1),
        box(4, 20, 29, 11, MID),
        line(8, 25.5, 13, 1),
    ],
    'content-slides.layout.split': [
        box(0, 4, 24, 28, STRONG, 0),
        box(24, 4, 24, 28, MID, 0),
        dot(3.5, 14, 1, 0.4),
        dot(3.5, 18, 1, 0.4),
        dot(3.5, 22, 1, 0.4),
    ],
    'content-slides.layout.folds': [
        box(3, 5, 5, 26, MID, 1.5),
        box(10, 5, 24, 26, MID, 1.5),
        line(13, 25, 13, 1),
        box(36, 5, 4, 26, MID, 1.5),
        box(42, 5, 4, 26, MID, 1.5),
    ],
    'content-slides.layout.deck': [
        box(12, 24, 24, 8, SOFT, 2),
        box(9.5, 19, 29, 10, SOFT + 0.1, 2),
        box(7, 4, 34, 20, MID, 2),
        line(11, 9, 20, 1),
        line(11, 13, 24, STRONG),
    ],
    'content-slides.layout.icon-cards': [3, 17.5, 32].flatMap((x) => [
        box(x, 5, 13, 25, SOFT, 2),
        dot(x + 4, 10, 2, STRONG),
        line(x + 2, 16, 8),
        line(x + 2, 19, 6),
        dot(x + 10, 26, 1.8, STRONG),
    ]),
    'content-slides.layout.topic-tabs': [
        box(3, 4, 11, 5, STRONG, 2.5),
        box(16, 4, 11, 5, SOFT, 2.5),
        box(29, 4, 11, 5, SOFT, 2.5),
        box(3, 12, 18, 20, MID, 2),
        ...[14, 20, 26].flatMap((y) => [check(27, y), line(31, y, 13)]),
    ],
    'content-slides.layout.tiles-hero': [
        box(3, 4, 11, 13, MID, 1.5),
        box(3, 19, 11, 13, MID, 1.5),
        box(34, 4, 11, 13, MID, 1.5),
        box(34, 19, 11, 13, MID, 1.5),
        line(17, 13, 14, STRONG),
        line(18.5, 17, 11),
        box(20, 21, 8, 3.5, STRONG, 1.5),
    ],
    'content-slides.layout.logo-wall': [
        ...[-3, 9, 21, 33, 45].map((x) => box(x, 10, 9, 5, MID, 1.5)),
        ...[-8, 4, 16, 28, 40].map((x) => box(x, 21, 9, 5, MID, 1.5)),
    ],
    'content-slides.mosaic.tall': [
        box(4, 4, 19, 28),
        box(25, 4, 19, 13),
        box(25, 19, 19, 13),
    ],
    'content-slides.mosaic.even': [4, 25].flatMap((x) => [
        box(x, 4, 19, 13),
        box(x, 19, 19, 13),
    ]),
    'content-slides.mosaic.wide': [
        box(4, 4, 40, 13),
        box(4, 19, 19, 13),
        box(25, 19, 19, 13),
    ],
    'content-slides.hero.eight': [
        box(2, 4, 4, 28),
        box(8, 4, 8, 14),
        box(18, 4, 5, 14),
        box(25, 4, 8, 14),
        box(35, 4, 7, 14),
        box(44, 4, 3, 28),
        box(8, 20, 8, 12),
        line(19, 25, 12, STRONG),
        box(35, 20, 7, 12),
    ],
    'content-slides.hero.four': [
        box(3, 4, 11, 13),
        box(3, 19, 11, 13),
        box(34, 4, 11, 13),
        box(34, 19, 11, 13),
        line(17, 17, 14, STRONG),
    ],
    // How an element moves: where it is in the end, and faint, where it comes from.
    'animation.type.fade': [box(12, 9, 24, 18, SOFT), box(16, 12, 16, 12, MID)],
    'animation.type.slide-up': [
        box(12, 5, 24, 15, MID),
        box(12, 16, 24, 15, SOFT),
        path('M24 32V24M21 27l3-3 3 3'),
    ],
    'animation.type.slide-down': [
        box(12, 16, 24, 15, MID),
        box(12, 5, 24, 15, SOFT),
        path('M24 4v8M21 9l3 3 3-3'),
    ],
    'animation.type.slide-left': [
        box(6, 10, 22, 16, MID),
        box(18, 10, 22, 16, SOFT),
        path('M44 18h-9M38 15l-3 3 3 3'),
    ],
    'animation.type.slide-right': [
        box(20, 10, 22, 16, MID),
        box(8, 10, 22, 16, SOFT),
        path('M4 18h9M10 15l3 3-3 3'),
    ],
    'animation.type.zoom': [
        box(8, 6, 32, 24, SOFT),
        box(15, 11, 18, 14, MID),
        path('M13 13V10h3M35 23v3h-3'),
    ],
    'animation.type.blur': [
        box(8, 6, 32, 24, 0.1, 6),
        box(11, 8, 26, 20, 0.14, 5),
        box(15, 11, 18, 14, MID, 3),
    ],
    'animation.type.clip': [
        box(10, 5, 28, 26, SOFT),
        box(10, 16, 28, 15, STRONG),
        path('M24 13V7M21 10l3-3 3 3', MID),
    ],
    'animation.type.lines': [
        line(8, 9, 32, STRONG),
        line(8, 15, 28),
        line(8, 21, 30, SOFT),
        path('M24 31v-5M22 28l2-2 2 2'),
    ],
    'animation.type.words': [
        line(6, 17, 10, STRONG),
        line(19, 17, 9),
        line(31, 20, 11, SOFT),
    ],
    'animation.type.letters': [
        ...[6, 11, 16].map((x) => box(x, 13, 3.5, 9, STRONG, 0.8)),
        ...[21, 26].map((x) => box(x, 14.5, 3.5, 9, MID, 0.8)),
        ...[31, 36].map((x) => box(x, 17, 3.5, 9, SOFT, 0.8)),
    ],
    'animation.type.lit': [
        line(7, 10, 34, STRONG),
        line(7, 17, 16, STRONG),
        line(25, 17, 14, SOFT),
        line(7, 24, 28, SOFT),
    ],
    'animation.type.scroll-parallax': [
        box(7, 5, 15, 20, SOFT),
        box(26, 11, 15, 20, MID),
        path('M44 26V14M42 16l2-2 2 2'),
    ],
    'animation.type.scroll-fade': [
        box(10, 4, 28, 8, MID),
        box(10, 14, 28, 8, 0.26),
        box(10, 24, 28, 8, 0.12),
    ],
    'animation.type.scroll-zoom': [
        box(9, 3, 30, 13, MID),
        box(16, 21, 16, 10, SOFT),
        path('M44 27V11M42 13l2-2 2 2'),
    ],
    'animation.type.frame': [
        box(8, 6, 32, 24, SOFT),
        path('M8 26l10-11 8 8 5-5 9 8v4H8Z', MID),
        path('M35 9v7M33 14l2 2 2-2'),
    ],
    'animation.type.expand': [
        box(3, 6, 42, 24, SOFT, 0),
        box(12, 9, 24, 18, MID, 4),
        path('M9 18H5M7 16l-2 2 2 2M39 18h4M41 16l2 2-2 2'),
    ],
    'animation.type.window': [
        box(3, 4, 42, 28, SOFT, 1),
        box(18, 12, 12, 12, STRONG),
        path('M15 10l-6-4M9 10V6h4M33 26l6 4M39 26v4h-4', MID),
    ],
    'animation.type.frost': [
        path('M4 30l12-14 9 9 6-6 13 11Z', MID),
        box(4, 17, 40, 15, 0.3, 2),
        line(10, 22, 22, STRONG),
        line(10, 26, 16, STRONG),
    ],
    'animation.type.color': [
        box(4, 3, 40, 14, SOFT, 0),
        box(4, 19, 40, 14, MID, 0),
        line(9, 9, 18, STRONG),
        line(9, 25, 18, STRONG),
    ],
    'animation.type.pointer': [
        box(8, 6, 28, 22, SOFT),
        box(11, 9, 22, 16, MID),
        path('M33 20l9 4-4 1.4L36.5 30Z'),
    ],
    'animation.type.tilt': [
        path('M11 10l25-4v25l-25-5Z', MID),
        path('M33 20l9 4-4 1.4L36.5 30Z'),
    ],
    'animation.type.light': [
        box(8, 6, 32, 24, SOFT),
        dot(27, 17, 9, 0.22),
        dot(27, 17, 5, 0.35),
        path('M27 17l9 4-4 1.4L30.5 27Z'),
    ],
    'animation.shape.up': [
        box(12, 4, 24, 28, SOFT),
        box(12, 18, 24, 14, MID),
        path('M24 15V8M21 11l3-3 3 3'),
    ],
    'animation.shape.down': [
        box(12, 4, 24, 28, SOFT),
        box(12, 4, 24, 14, MID),
        path('M24 21v7M21 25l3 3 3-3'),
    ],
    'animation.shape.left': [
        box(8, 6, 32, 24, SOFT),
        box(24, 6, 16, 24, MID),
        path('M21 18h-8M16 15l-3 3 3 3'),
    ],
    'animation.shape.right': [
        box(8, 6, 32, 24, SOFT),
        box(8, 6, 16, 24, MID),
        path('M27 18h8M32 15l3 3-3 3'),
    ],
    'animation.shape.circle': [box(8, 6, 32, 24, SOFT), dot(24, 18, 9, MID)],
    'animation.shape.diamond': [
        box(8, 6, 32, 24, SOFT),
        path('M24 8l11 10-11 10-11-10Z', MID),
    ],
    'animation.shape.diagonal': [
        box(8, 6, 32, 24, SOFT),
        path('M8 6l32 24H8Z', MID),
    ],
    'reading-progress.place.top': [
        box(4, 3, 40, 30, SOFT, 2.5),
        box(4, 3, 24, 3, STRONG, 0),
        line(9, 13, 26),
        line(9, 18, 30),
        line(9, 23, 20),
    ],
    'reading-progress.place.bottom': [
        box(4, 3, 40, 30, SOFT, 2.5),
        line(9, 9, 26),
        line(9, 14, 30),
        line(9, 19, 20),
        box(4, 30, 24, 3, STRONG, 0),
    ],
    'reading-progress.place.inline': [
        box(4, 3, 40, 30, SOFT, 2.5),
        line(9, 8, 26),
        box(9, 14, 30, 3, MID, 1.5),
        box(9, 14, 18, 3, STRONG, 1.5),
        line(9, 22, 30),
        line(9, 27, 20),
    ],
};

export const mockup = (
    element: string,
    setting: string,
    choice: string,
): MockupShape[] | undefined => mockups[`${element}.${setting}.${choice}`];

/** The arrow of a mouse, its tip at x, y. */
const cursor = (x: number, y: number): MockupShape =>
    path(`M${x} ${y}v10.5l2.6-2.4 1.7 3.9 2-.9-1.7-3.8 3.6-.2Z`, 1);

/** The states a style can be given for, by the key of the style variant ("" is the plain one). */
export const stateDrawings: Record<string, MockupShape[]> = {
    '': [box(9, 12, 30, 12, MID, 3), line(16, 17.2, 16, STRONG)],
    ':hover': [
        box(9, 9, 30, 12, STRONG, 3),
        line(16, 14.2, 16, SOFT),
        cursor(29, 17),
    ],
    ':parent-hover': [
        box(4, 3, 40, 30, SOFT, 3),
        path(
            'M7 3h34a3 3 0 0 1 3 3v24a3 3 0 0 1-3 3h-34a3 3 0 0 1-3-3v-24a3 3 0 0 1 3-3',
            MID,
        ),
        box(9, 8, 20, 10, STRONG, 2.5),
        cursor(33, 19),
    ],
    ':focus-visible': [
        path(
            'M10 8h28a5 5 0 0 1 5 5v10a5 5 0 0 1-5 5h-28a5 5 0 0 1-5-5v-10a5 5 0 0 1 5-5',
            1,
        ),
        box(9, 12, 30, 12, MID, 3),
        line(16, 17.2, 16, STRONG),
    ],
    ':active': [
        box(12, 13, 24, 9, STRONG, 2.5),
        path('M7 10l-2.5-2', MID),
        path('M6 17.5h-3', MID),
        path('M41 10l2.5-2', MID),
        path('M42 17.5h3', MID),
        cursor(27, 18),
    ],
    ':scrolled': [
        box(4, 3, 40, 30, SOFT, 2.5),
        box(4, 3, 40, 7, STRONG, 2.5),
        line(9, 15, 22),
        line(9, 19, 16),
        path('M37 15v12', STRONG),
        path('M34 24l3 3 3-3', STRONG),
    ],
};

/** What can stand behind an element (BackgroundEditor). */
export const backgroundDrawings: Record<
    'color' | 'image' | 'video' | 'gradient',
    MockupShape[]
> = {
    color: [box(6, 5, 36, 26, MID, 3)],
    image: [
        box(6, 5, 36, 26, SOFT, 3),
        dot(16, 13, 3, STRONG),
        path('M8 29l10-9 6 5 7-8 9 12Z', MID),
    ],
    video: [box(6, 5, 36, 26, SOFT, 3), path('M20 11.5v13l11-6.5Z', STRONG)],
    gradient: [
        box(6, 5, 9, 26, 0.12, 0),
        box(15, 5, 9, 26, 0.32, 0),
        box(24, 5, 9, 26, 0.56, 0),
        box(33, 5, 9, 26, STRONG, 0),
    ],
};
