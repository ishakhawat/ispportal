<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * What happens when a customer uses up the package's fair-use data.
 */
enum AfterLimit: string
{
    use HasOptions;

    case HalfSpeed = 'half';
    case QuarterSpeed = 'quarter';
    case NotifyOnly = 'notify';

    public function label(): string
    {
        return match ($this) {
            self::HalfSpeed => '50% speed',
            self::QuarterSpeed => '25% speed',
            self::NotifyOnly => 'No change, only notify',
        };
    }

    public function percent(): int
    {
        return match ($this) {
            self::HalfSpeed => 50,
            self::QuarterSpeed => 25,
            self::NotifyOnly => 100,
        };
    }
}
