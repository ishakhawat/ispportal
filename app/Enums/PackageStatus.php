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
            self::Active => 'Active',
            self::Hidden => 'Hidden from customers',
            self::Archived => 'Archived',
        };
    }

    /** Badge colour; the label always goes with it. */
    public function tone(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Hidden => 'warning',
            self::Archived => 'neutral',
        };
    }

    /** Whether customers see it in the portal and can switch to it. */
    public function offeredToCustomers(): bool
    {
        return $this === self::Active;
    }
}
