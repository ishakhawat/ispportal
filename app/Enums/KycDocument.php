<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * The KYC images kept for each customer. The value is also the column name.
 */
enum KycDocument: string
{
    use HasOptions;

    case NidFront = 'nid_front';
    case NidBack = 'nid_back';
    case Photo = 'photo';

    public function label(): string
    {
        return match ($this) {
            self::NidFront => 'NID front',
            self::NidBack => 'NID back',
            self::Photo => 'Customer photo',
        };
    }
}
