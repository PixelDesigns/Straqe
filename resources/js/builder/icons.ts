import {
    AppWindow,
    Blocks,
    ChevronsRight,
    LayoutList,
    Code,
    Heading,
    Image,
    Images,
    ShoppingBag,
    ShoppingCart,
    SlidersHorizontal,
    Tag,
    Undo2,
    Link,
    List,
    Minus,
    PanelsTopLeft,
    Pilcrow,
    Repeat,
    Languages,
    GalleryHorizontal,
    PictureInPicture2,
    ListCollapse,
    PanelTop,
    Rows3,
    Shapes,
    FolderOpen,
    Share,
    Share2,
    Menu,
    ClipboardList,
    Search,
    Puzzle,
    RectangleHorizontal,
    Square,
    SquareDashed,
    Text,
    Video,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { elementsByType } from './definitions';

const ICONS: Record<string, LucideIcon> = {
    section: AppWindow,
    container: SquareDashed,
    block: Square,
    'link-box': Link,
    heading: Heading,
    text: Pilcrow,
    richtext: Text,
    list: List,
    image: Image,
    video: Video,
    button: RectangleHorizontal,
    divider: Minus,
    code: Code,
    'global-section': Blocks,
    'template-content': PanelsTopLeft,
    'query-loop': Repeat,
    menu: Menu,
    'language-switcher': Languages,
    breadcrumbs: ChevronsRight,
    repeater: LayoutList,
    icon: Shapes,
    accordion: ListCollapse,
    'accordion-item': Rows3,
    tabs: FolderOpen,
    tab: PanelTop,
    slider: GalleryHorizontal,
    popup: PictureInPicture2,
    social: Share2,
    share: Share,
    'cart-link': ShoppingCart,
    'withdrawal-link': Undo2,
    'product-price': Tag,
    'product-gallery': Images,
    gallery: Images,
    'product-buy': ShoppingBag,
    'product-filter': SlidersHorizontal,
    form: ClipboardList,
    'search-form': Search,
};

export const elementIcon = (type: string): LucideIcon =>
    ICONS[type] ?? (elementsByType[type]?.site ? Puzzle : Square);

/*
 * A soft colour per group of elements: the outline in the colour, the inside
 * of the shape filled with it faintly (.duo-icon in app.css). Whole class
 * names, so Tailwind finds them.
 */
const TONES: Record<string, string> = {
    layout: 'text-blue-600 dark:text-blue-400',
    text: 'text-violet-600 dark:text-violet-400',
    media: 'text-emerald-600 dark:text-emerald-400',
    action: 'text-orange-600 dark:text-orange-400',
    other: 'text-slate-500 dark:text-slate-400',
    site: 'text-pink-600 dark:text-pink-400',
};

export const elementTone = (type: string): string =>
    TONES[elementsByType[type]?.group ?? 'other'] ?? TONES.other;
