<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PaymentMode: string
{
    use HasOptions;

    case Sandbox = 'sandbox';
    case Live = 'live';

    public function label(): string
    {
        return match ($this) {
            self::Sandbox => 'Sandbox (test payments)',
            self::Live => 'Live (real money)',
        };
    }
}
