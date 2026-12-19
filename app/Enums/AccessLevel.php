<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum AccessLevel: string
{
    use HasOptions;

    case None = 'none';
    case View = 'view';
    case Manage = 'manage';

    public function label(): string
    {
        return match ($this) {
            self::None => 'No access',
            self::View => 'View',
            self::Manage => 'Manage',
        };
    }

    /** Manage includes View; View includes None. */
    public function includes(self $other): bool
    {
        return $this->rank() >= $other->rank();
    }

    private function rank(): int
    {
        return match ($this) {
            self::None => 0,
            self::View => 1,
            self::Manage => 2,
        };
    }
}
