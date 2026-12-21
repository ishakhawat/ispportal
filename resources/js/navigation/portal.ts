import { CreditCard, House, KeyRound } from '@lucide/vue';
import { bills, home, router } from '@/routes/portal';
import type { NavGroup } from '@/types';

/** The customer portal menu. Titles and icons are defined here only. */
export const portalNavigation: NavGroup[] = [
    {
        label: 'My account',
        items: [
            { title: 'Overview', href: home(), icon: House, exact: true },
            { title: 'Bills & payments', href: bills(), icon: CreditCard },
            { title: 'Router login', href: router(), icon: KeyRound },
        ],
    },
];
