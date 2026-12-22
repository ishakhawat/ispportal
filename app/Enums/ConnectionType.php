<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * How a customer's router gets online. It must match the "Internet connection
 * type" set on their router.
 */
enum ConnectionType: string
{
    use HasOptions;

    case Pppoe = 'pppoe';
    case Dhcp = 'dhcp';
    case Static = 'static';

    public function label(): string
    {
        return match ($this) {
            self::Pppoe => 'PPPoE',
            self::Dhcp => __('Dynamic IP (DHCP)'),
            self::Static => __('Static IP'),
        };
    }
}
