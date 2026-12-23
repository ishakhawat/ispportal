import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    isActive?: boolean;
    /** Lit only on this exact page, not on the pages under it (the Dashboard). */
    exact?: boolean;
    /** Permission area that must be at least "view" for the item to show. */
    area?: string;
    /** Shown instead to those who may "manage" any of these areas (approvals). */
    manages?: string[];
    /** Sub-menu entries; the parent opens and closes them. */
    children?: NavItem[];
};

export type NavGroup = {
    label: string;
    items: NavItem[];
};
