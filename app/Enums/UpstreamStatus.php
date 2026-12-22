<?php

namespace App\Enums;

/**
 * The router port an upstream link lands on, at the last check. The port can be up
 * while the provider has a fault further away; the live use shows that.
 */
enum UpstreamStatus: string
{
    case Unknown = 'unknown';
    case Up = 'up';
    case Down = 'down';
    case Missing = 'missing';

    public function label(): string
    {
        return match ($this) {
            self::Unknown => 'Not known',
            self::Up => 'Port up',
            self::Down => 'Port down',
            self::Missing => 'No such port',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Unknown => 'neutral',
            self::Up => 'success',
            self::Down, self::Missing => 'danger',
        };
    }
}
