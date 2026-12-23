<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum FieldJobType: string
{
    use HasOptions;

    case Installation = 'installation';
    case Repair = 'repair';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Installation => 'New connection',
            self::Repair => 'Repair',
            self::Other => 'Other visit',
        };
    }
}
