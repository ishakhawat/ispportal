import {
    BarChart3,
    Boxes,
    CreditCard,
    House,
    IdCard,
    KeyRound,
    LifeBuoy,
    LockKeyhole,
} from '@lucide/vue';
import { t } from '@/lib/i18n';
import {
    bills,
    home,
    nid,
    packages,
    password,
    router,
    support,
    usage,
} from '@/routes/portal';
import type { NavGroup } from '@/types';

/** The customer portal menu, in the page's language. Titles and icons are defined here only. */
export const portalNavigation = (): NavGroup[] => [
    {
        label: t('My account'),
        items: [
            { title: t('Overview'), href: home(), icon: House, exact: true },
            { title: t('Bills & payments'), href: bills(), icon: CreditCard },
            { title: t('Usage'), href: usage(), icon: BarChart3 },
            { title: t('Packages'), href: packages(), icon: Boxes },
            { title: t('Router login'), href: router(), icon: KeyRound },
            { title: t('NID'), href: nid(), icon: IdCard },
            { title: t('Support'), href: support(), icon: LifeBuoy },
            {
                title: t('Account password'),
                href: password(),
                icon: LockKeyhole,
            },
        ],
    },
];
