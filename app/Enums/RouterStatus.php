<?php

namespace App\Enums;

/**
 * A router's state at its last health check.
 */
enum RouterStatus: string
{
    case Unknown = 'unknown';
    case Online = 'online';
    case HighLoad = 'high_load';
    case Unreachable = 'unreachable';

    /** CPU load (percent) from which a router counts as under high load. */
    public const HIGH_LOAD = 85;

    public function label(): string
    {
        return match ($this) {
            self::Unknown => 'Not checked yet',
            self::Online => 'Online',
            self::HighLoad => 'High load',
            self::Unreachable => 'Unreachable',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Unknown => 'neutral',
            self::Online => 'success',
            self::HighLoad => 'warning',
            self::Unreachable => 'danger',
        };
    }
}
