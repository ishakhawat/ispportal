<?php

namespace App\Enums;

/** Whose turn it is. A customer writing on a closed ticket opens it again. */
enum TicketStatus: string
{
    case Open = 'open';
    case Answered = 'answered';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Waiting for reply'),
            self::Answered => __('Answered'),
            self::Closed => __('Closed'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Answered => 'success',
            self::Closed => 'neutral',
        };
    }
}
