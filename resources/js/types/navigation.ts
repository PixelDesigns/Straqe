import type { InertiaLinkProps } from '@inertiajs/vue3';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: string;
};

/** Registered on the server, see App\Core\Navigation\Navigation. */
export type NavGroup = {
    label: string;
    items: (NavItem & { icon: string; children?: NavItem[] })[];
};
