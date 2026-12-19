<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Every currency here has 2 decimal places, so money is stored ×100.
 */
enum Currency: string
{
    use HasOptions;

    case Bdt = 'BDT';
    case Inr = 'INR';
    case Npr = 'NPR';
    case Pkr = 'PKR';
    case Lkr = 'LKR';
    case Myr = 'MYR';
    case Sgd = 'SGD';
    case Aed = 'AED';
    case Sar = 'SAR';
    case Qar = 'QAR';
    case Gbp = 'GBP';
    case Usd = 'USD';
    case Eur = 'EUR';

    public function label(): string
    {
        return "{$this->name()} ({$this->value})";
    }

    public function symbol(): string
    {
        return match ($this) {
            self::Bdt => '৳',
            self::Inr => '₹',
            self::Npr => 'Rs',
            self::Pkr => 'Rs',
            self::Lkr => 'Rs',
            self::Myr => 'RM',
            self::Sgd => 'S$',
            self::Aed => 'AED',
            self::Sar => 'SAR',
            self::Qar => 'QAR',
            self::Gbp => '£',
            self::Usd => '$',
            self::Eur => '€',
        };
    }

    private function name(): string
    {
        return match ($this) {
            self::Bdt => 'Bangladeshi taka',
            self::Inr => 'Indian rupee',
            self::Npr => 'Nepalese rupee',
            self::Pkr => 'Pakistani rupee',
            self::Lkr => 'Sri Lankan rupee',
            self::Myr => 'Malaysian ringgit',
            self::Sgd => 'Singapore dollar',
            self::Aed => 'UAE dirham',
            self::Sar => 'Saudi riyal',
            self::Qar => 'Qatari riyal',
            self::Gbp => 'Pound sterling',
            self::Usd => 'US dollar',
            self::Eur => 'Euro',
        };
    }
}
