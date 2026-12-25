<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PackageStatus: string
{
    use HasOptions;

    case Active = 'active';
    case Hidden = 'hidden';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'On sale',
            self::Hidden => 'Hidden',
            self::Archived => 'Archived',
        };
    }

    /** Whether customers see it in the portal and can switch to it. */
    public function offeredToCustomers(): bool
    {
        return $this === self::Active;
    }
}
