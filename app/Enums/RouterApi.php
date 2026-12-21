<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * How the portal talks to a router, which follows its RouterOS version.
 */
enum RouterApi: string
{
    use HasOptions;

    case Rest = 'rest';
    case Api = 'api';

    public function label(): string
    {
        return match ($this) {
            self::Rest => 'RouterOS v7 (REST)',
            self::Api => 'RouterOS v6 (API-SSL)',
        };
    }

    public function defaultPort(): int
    {
        return match ($this) {
            self::Rest => 443,
            self::Api => 8729,
        };
    }
}
