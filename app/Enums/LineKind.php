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
}
