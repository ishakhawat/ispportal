<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * DeliverSms sends through the chosen one. Add a case (and its request there)
 * per provider the business signs up with.
 */
enum SmsProvider: string
{
    use HasOptions;

    case Log = 'log';
    case SslWireless = 'ssl_wireless';
    case BulkSmsBd = 'bulksmsbd';

    public function label(): string
    {
        return match ($this) {
            self::Log => 'Test mode (not sent)',
            self::SslWireless => 'SSL Wireless',
            self::BulkSmsBd => 'BulkSMSBD',
        };
    }
}
