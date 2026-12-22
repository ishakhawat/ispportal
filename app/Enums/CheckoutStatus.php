<?php

namespace App\Enums;

enum CheckoutStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    // The gateway took the money but the bill was already paid another way: staff refund it.
    case RefundDue = 'refund_due';
    case Refunded = 'refunded';

    /** The gateway's money is accounted for: asking again must never credit it twice. */
    public function isSettled(): bool
    {
        return in_array($this, [self::Paid, self::RefundDue, self::Refunded], true);
    }
}
