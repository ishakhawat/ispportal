<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Which records a role sees: everything, its own region, or only its own customers.
 */
enum Scope: string
{
    use HasOptions;

    case All = 'all';
    case Region = 'region';
    case Own = 'own';

    public function label(): string
    {
        return match ($this) {
            self::All => 'All regions',
            self::Region => 'Own region',
            self::Own => 'Own customers only',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::All => 'Everything in the company.',
            self::Region => 'Only what belongs to the region of the staff member.',
            self::Own => 'For resellers: only the customers they brought in.',
        };
    }

    /** All includes Region; Region includes Own. */
    public function includes(self $other): bool
    {
        return $this->rank() >= $other->rank();
    }

    private function rank(): int
    {
        return match ($this) {
            self::Own => 0,
            self::Region => 1,
            self::All => 2,
        };
    }
}
