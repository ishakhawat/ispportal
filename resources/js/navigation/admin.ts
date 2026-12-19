import {
    BarChart3,
    Boxes,
    CreditCard,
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
    customers,
    liveMap,
    network,
    packages,
    reports,
    roles,
    staff,
    staticIps,
    tickets,
    upstream,
} from '@/routes/admin';
import {
    billingRules,
    company,
    paymentMethods,
    region,
    sms,
    tax,
} from '@/routes/admin/settings';
import type { BreadcrumbItem, NavGroup } from '@/types';
import { toUrl } from '@/lib/utils';

/** The admin menu. Titles and icons are defined here only. */
export const adminNavigation: NavGroup[] = [
    {
        label: 'Overview',
        items: [
            { title: 'Dashboard', href: dashboard(), icon: LayoutDashboard },
            { title: 'Live map', href: liveMap(), icon: MapPin },
        ],
    },
    {
        label: 'Customers',
        items: [
            { title: 'Customers', href: customers(), icon: Users },
            { title: 'Packages', href: packages(), icon: Boxes },
            { title: 'Support tickets', href: tickets(), icon: LifeBuoy },
        ],
    },
    {
        label: 'Network',
        items: [
            { title: 'Network & bandwidth', href: network(), icon: Server },
            { title: 'Static IPs', href: staticIps(), icon: Network },
            { title: 'Upstream & IIG', href: upstream(), icon: Share2 },
        ],
    },
    {
        label: 'Money',
        items: [
            { title: 'Billing & payments', href: billing(), icon: CreditCard },
            { title: 'Reports', href: reports(), icon: BarChart3 },
        ],
    },
    {
        label: 'Administration',
        items: [
            { title: 'Staff', href: staff(), icon: UserCog },
            { title: 'Roles & access', href: roles(), icon: ShieldCheck },
            {
                title: 'Settings',
                href: company(),
                icon: Settings,
                children: [
                    { title: 'Company', href: company() },
                    { title: 'Country & currency', href: region() },
                    { title: 'Payment methods', href: paymentMethods() },
                    { title: 'Billing rules', href: billingRules() },
                    { title: 'Tax & invoices', href: tax() },
                    { title: 'SMS & notifications', href: sms() },
                ],
            },
        ],
    },
];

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

    return [];
}
