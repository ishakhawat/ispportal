<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum CustomerStatus: string
{
    use HasOptions;

    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Waiting for installation'),
            self::Active => __('Active'),
            self::Suspended => __('Suspended'),
            self::Closed => __('Disconnected'),
        };
    }

    /** Badge colour; the label always goes with it. */
    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'info',
            self::Active => 'success',
            self::Suspended => 'danger',
            self::Closed => 'neutral',
        };
    }
}
