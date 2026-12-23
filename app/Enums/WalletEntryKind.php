<?php

namespace App\Enums;

/** Why money entered or left a reseller's wallet. */
enum WalletEntryKind: string
{
    case TopUp = 'top_up';
    case Bill = 'bill';
    case Commission = 'commission';
    case Correction = 'correction';

    public function label(): string
    {
        return match ($this) {
            self::TopUp => 'Top-up',
            self::Bill => 'Customer bill paid',
            self::Commission => 'Commission',
            self::Correction => 'Correction or payout',
        };
    }
}
