<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum BillingCycle: string
{
    use HasOptions;

    case FixedDay = 'fixed_day';
    case Anniversary = 'anniversary';

    public function label(): string
    {
        return match ($this) {
            self::FixedDay => 'Same day each month for everyone',
            self::Anniversary => 'Each customer\'s connection date',
        };
    }
}
