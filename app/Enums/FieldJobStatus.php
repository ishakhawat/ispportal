<?php

namespace App\Enums;

enum FieldJobStatus: string
{
    case Open = 'open';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'To do',
            self::Done => 'Done',
            self::Cancelled => 'Cancelled',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Done => 'success',
            self::Cancelled => 'neutral',
        };
    }
}
