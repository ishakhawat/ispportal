<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum BoostSpeed: string
{
    use HasOptions;

    case OneAndHalf = '1.5';
    case Double = '2';
    case Triple = '3';

    public function label(): string
    {
        return "{$this->value} × normal";
    }

    /** Whole percent, so speeds stay integers: 150, 200, 300. */
    public function percent(): int
    {
        return (int) round((float) $this->value * 100);
    }
}
