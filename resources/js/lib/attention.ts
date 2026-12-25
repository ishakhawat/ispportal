import {
    CircleCheckBig,
    IdCard,
    LifeBuoy,
    ReceiptText,
    RouterIcon,
    Server,
    Share2,
    Undo2,
    UserX,
    WifiOff,
    Wrench,
} from '@lucide/vue';
import type { Component } from 'vue';
import type { AttentionItem } from '@/types';

/** The icon of a "Do now" line and the words on its button: on the dashboard and behind the bell. */
export const attentionLooks: Record<
    AttentionItem['kind'],
    { icon: Component; go: string }
> = {
    outage: { icon: WifiOff, go: 'Open map' },
    router: { icon: RouterIcon, go: 'Routers' },
    upstream: { icon: Share2, go: 'Upstream' },
    server: { icon: Server, go: 'Open' },
    refund: { icon: Undo2, go: 'Refund' },
    approval: { icon: CircleCheckBig, go: 'Review' },
    ticket: { icon: LifeBuoy, go: 'Answer' },
    nid: { icon: IdCard, go: 'Check' },
    job: { icon: Wrench, go: 'Jobs' },
    bill: { icon: ReceiptText, go: 'View bills' },
    suspended: { icon: UserX, go: 'View' },
};
