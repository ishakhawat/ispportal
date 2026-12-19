<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;
use Carbon\CarbonInterface;

enum BoostNights: string
{
    use HasOptions;

    case Every = 'every';
    case Weekend = 'weekend';

    public function label(): string
    {
        return match ($this) {
            self::Every => 'Every night',
            self::Weekend => 'Thu & Fri nights only',
        };
    }

    /** $evening is the date the night begins on (Thursday night runs into Friday morning). */
    public function includes(CarbonInterface $evening): bool
    {
        return $this === self::Every || in_array($evening->dayOfWeek, [CarbonInterface::THURSDAY, CarbonInterface::FRIDAY], true);
    }
}
