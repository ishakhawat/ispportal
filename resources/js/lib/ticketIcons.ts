import {
    Gauge,
    MessageCircle,
    Network,
    ReceiptText,
    WifiOff,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';

/** By App\Enums\TicketCategory value. */
export const ticketIcons: Record<string, LucideIcon> = {
    no_internet: WifiOff,
    slow_internet: Gauge,
    billing: ReceiptText,
    static_ip: Network,
    other: MessageCircle,
};
