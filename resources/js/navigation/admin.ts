import {
    BarChart3,
    Boxes,
    Building2,
    Cable,
    CircleCheckBig,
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
    Wallet,
    Wrench,
} from '@lucide/vue';
import { dashboard } from '@/routes';
import {
    approvals,
    billing,
    jobs,
    liveMap,
    network,
    reports,
    staticIps,
    tickets,
    upstream,
    wallets,
} from '@/routes/admin';
import { edit as settings } from '@/routes/admin/settings';
import { index as paymentMethods } from '@/routes/admin/settings/payment-methods';
import { index as activity } from '@/routes/admin/activity';
import { index as customers } from '@/routes/admin/customers';
import { index as fiberBoxes } from '@/routes/admin/fiber-boxes';
import { index as packages } from '@/routes/admin/packages';
import { index as pops } from '@/routes/admin/pops';
import { index as roles } from '@/routes/admin/roles';
import { index as staff } from '@/routes/admin/staff';
import type { AccessLevel, BreadcrumbItem, NavGroup } from '@/types';
import { menuBreadcrumbs } from '@/navigation/menu';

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
            {
                title: 'Approvals',
                href: approvals(),
                icon: CircleCheckBig,
                manages: ['refunds', 'packages', 'suspend'],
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
            {
                title: 'Technician jobs',
                href: jobs(),
                icon: Wrench,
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
                title: 'Fiber boxes',
                href: fiberBoxes(),
                icon: Cable,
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
                title: 'Reseller wallets',
                href: wallets(),
                icon: Wallet,
                area: 'wallets',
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
                    (!item.area || (access[item.area] ?? 'none') !== 'none') &&
                    (!item.manages ||
                        item.manages.some((area) => access[area] === 'manage')),
            ),
        }))
        .filter((group) => group.items.length > 0);
}

/** Breadcrumbs for an admin page. */
export const adminBreadcrumbs = (url: string): BreadcrumbItem[] =>
    menuBreadcrumbs(adminNavigation, url);
