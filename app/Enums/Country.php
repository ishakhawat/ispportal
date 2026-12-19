<?php

namespace App\Enums;

use DateTimeZone;
use Locale;

/**
 * Countries the company can operate in. Add a case to support another one.
 */
enum Country: string
{
    case Bangladesh = 'BD';
    case India = 'IN';
    case Nepal = 'NP';
    case Bhutan = 'BT';
    case Pakistan = 'PK';
    case SriLanka = 'LK';
    case Malaysia = 'MY';
    case Singapore = 'SG';
    case UnitedArabEmirates = 'AE';
    case SaudiArabia = 'SA';
    case Qatar = 'QA';
    case UnitedKingdom = 'GB';
    case UnitedStates = 'US';

    public function label(): string
    {
        return Locale::getDisplayRegion('-'.$this->value, 'en') ?: $this->value;
    }

    /** @return list<string> */
    public function timezones(): array
    {
        return DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $this->value);
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
