<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum UpstreamType: string
{
    use HasOptions;

    case Iig = 'iig';
    case Bdix = 'bdix';
    case Cache = 'cache';

    public function label(): string
    {
        return match ($this) {
            self::Iig => 'IIG (international)',
            self::Bdix => 'BDIX (local exchange)',
            self::Cache => 'Cache (CDN)',
        };
    }
}
