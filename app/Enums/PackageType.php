<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PackageType: string
{
    use HasOptions;

    case Home = 'home';
    case Business = 'business';
    case Dedicated = 'dedicated';
    case Hotspot = 'hotspot';

    public function label(): string
    {
        return match ($this) {
            self::Home => 'Home',
            self::Business => 'Business',
            self::Dedicated => 'Corporate dedicated',
            self::Hotspot => 'Hotspot',
        };
    }
}
