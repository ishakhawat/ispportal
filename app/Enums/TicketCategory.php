<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum TicketCategory: string
{
    use HasOptions;

    case NoInternet = 'no_internet';
    case SlowInternet = 'slow_internet';
    case Billing = 'billing';
    case StaticIp = 'static_ip';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::NoInternet => __('No internet'),
            self::SlowInternet => __('Slow internet'),
            self::Billing => __('Bill or payment'),
            self::StaticIp => __('Get a static IP'),
            self::Other => __('Something else'),
        };
    }
}
