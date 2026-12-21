import {
    BarChart3,
    Boxes,
    Building2,
    CreditCard,
    History,
    LayoutDashboard,
    LifeBuoy,
    MapPin,
    Network,
    Server,
    Settings,
    Share2,
    ShieldCheck,
    UserCog,
    Users,
} from '@lucide/vue';
import { dashboard } from '@/routes';
import {
    billing,
    liveMap,
    network,
    reports,
    staticIps,
    tickets,
    upstream,
} from '@/routes/admin';
import { edit as settings } from '@/routes/admin/settings';
import { index as paymentMethods } from '@/routes/admin/settings/payment-methods';
import { index as activity } from '@/routes/admin/activity';
import { index as customers } from '@/routes/admin/customers';
import { index as packages } from '@/routes/admin/packages';
import { index as pops } from '@/routes/admin/pops';
import { index as roles } from '@/routes/admin/roles';
import { index as staff } from '@/routes/admin/staff';
import type { AccessLevel, BreadcrumbItem, NavGroup } from '@/types';
import { toUrl } from '@/lib/utils';

/** The admin menu. Titles and icons are defined here only. */
export const adminNavigation: NavGroup[] = [
    {
        label: 'Overview',
        items: [
            {
                title: 'Dashboard',
                href: dashboard(),
                icon: LayoutDashboard,
                exact: true,
            },
            {
                title: 'Live map',
                href: liveMap(),
                icon: MapPin,
                area: 'network',
            },
        ],
    },
    {
        label: 'Customers',
        items: [
            {
                title: 'Customers',
                href: customers(),
                icon: Users,
                area: 'customers',
            },
            {
                title: 'Packages',
                href: packages(),
                icon: Boxes,
                area: 'packages',
            },
            {
                title: 'Support tickets',
                href: tickets(),
                icon: LifeBuoy,
                area: 'customers',
            },
        ],
    },
    {
        label: 'Network',
        items: [
            {
                title: 'Network & bandwidth',
                href: network(),
                icon: Server,
                area: 'network',
            },
            {
                title: 'POPs',
                href: pops(),
                icon: Building2,
                area: 'network',
            },
            {
                title: 'Static IPs',
                href: staticIps(),
                icon: Network,
                area: 'network',
            },
            {
                title: 'Upstream & IIG',
                href: upstream(),
                icon: Share2,
                area: 'upstream',
            },
        ],
    },
    {
        label: 'Money',
        items: [
            {
                title: 'Billing & payments',
                href: billing(),
                icon: CreditCard,
                area: 'billing',
            },
            {
                title: 'Reports',
                href: reports(),
                icon: BarChart3,
                area: 'reports',
            },
        ],
    },
    {
        label: 'Administration',
        items: [
            { title: 'Staff', href: staff(), icon: UserCog, area: 'staff' },
            {
                title: 'Roles & access',
                href: roles(),
                icon: ShieldCheck,
                area: 'staff',
            },
            {
                title: 'Activity log',
                href: activity(),
                icon: History,
                area: 'activity',
            },
            {
                title: 'Settings',
                href: settings('company'),
                icon: Settings,
                area: 'settings',
                children: [
                    { title: 'Company', href: settings('company') },
                    { title: 'Country & currency', href: settings('region') },
                    { title: 'Payment methods', href: paymentMethods() },
                    { title: 'Billing rules', href: settings('billing') },
                    { title: 'Tax & invoices', href: settings('tax') },
                    { title: 'SMS & notifications', href: settings('sms') },
                ],
            },
        ],
    },
];

/** The menu without the items this user has no access to. */
export function visibleNavigation(
    access: Record<string, AccessLevel>,
): NavGroup[] {
    return adminNavigation
        .map((group) => ({
            ...group,
            items: group.items.filter(
                (item) =>
                    !item.area || (access[item.area] ?? 'none') !== 'none',
            ),
        }))
        .filter((group) => group.items.length > 0);
}

/** Breadcrumbs for a URL, taken from the menu so titles never drift apart. */
export function adminBreadcrumbs(url: string): BreadcrumbItem[] {
    for (const group of adminNavigation) {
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
    const parent = adminNavigation
        .flatMap((group) => group.items)
        .filter((item) => url.startsWith(`${toUrl(item.href)}/`))
        .sort((a, b) => toUrl(b.href).length - toUrl(a.href).length)[0];

    return parent ? [{ title: parent.title, href: parent.href }] : [];
}
