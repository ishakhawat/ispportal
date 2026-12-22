<?php

namespace App\Enums;

/**
 * What an invoice line charges for.
 */
enum LineKind: string
{
    case Package = 'package';
    case StaticIp = 'static_ip';
    case Upgrade = 'upgrade';
    case LateFee = 'late_fee';
    case Reconnection = 'reconnection';
    // Credit larger than the bill, moved to the next one.
    case Credit = 'credit';
}
