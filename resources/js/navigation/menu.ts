import { toUrl } from '@/lib/utils';
import type { BreadcrumbItem, NavGroup } from '@/types';

/** Breadcrumbs for a URL, taken from the menu so titles never drift apart. */
export function menuBreadcrumbs(
    menu: NavGroup[],
    url: string,
): BreadcrumbItem[] {
    for (const group of menu) {
        for (const item of group.items) {
            const child = item.children?.find((c) => toUrl(c.href) === url);

            if (child) {
                return [
                    { title: item.title, href: item.href },
                    { title: child.title, href: child.href },
                ];
            }

            if (toUrl(item.href) === url) {
                return [{ title: item.title, href: item.href }];
            }
        }
    }

    // Pages below a menu item (e.g. /admin/roles/5/edit) belong to the closest one.
    const parent = menu
        .flatMap((group) => group.items)
        .filter((item) => url.startsWith(`${toUrl(item.href)}/`))
        .sort((a, b) => toUrl(b.href).length - toUrl(a.href).length)[0];

    return parent ? [{ title: parent.title, href: parent.href }] : [];
}
