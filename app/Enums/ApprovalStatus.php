<?php

namespace App\Enums;

enum ApprovalStatus: string
{
    case Waiting = 'waiting';
    case Approved = 'approved';
    case Declined = 'declined';
    // Taken back by the person who asked, or replaced by a newer request.
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Waiting',
            self::Approved => 'Approved',
            self::Declined => 'Declined',
            self::Withdrawn => 'Withdrawn',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Waiting => 'warning',
            self::Approved => 'success',
            self::Declined => 'danger',
            self::Withdrawn => 'neutral',
        };
    }
}
