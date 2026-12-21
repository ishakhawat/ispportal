<?php

namespace App\Enums;

enum CheckoutStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    // The gateway took the money but the bill was already paid another way: staff refund it.
    case RefundDue = 'refund_due';
}
