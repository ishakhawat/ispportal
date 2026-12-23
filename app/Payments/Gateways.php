<?php

namespace App\Payments;

use App\Enums\PaymentGateway;
use InvalidArgumentException;

/**
 * Picks the gateway class for a payment method.
 */
class Gateways
{
    public function for(PaymentGateway $gateway): Gateway
    {
        return match ($gateway) {
            PaymentGateway::Bkash => app(BkashGateway::class),
            PaymentGateway::SslCommerz => app(SslCommerzGateway::class),
            PaymentGateway::Nagad => app(NagadGateway::class),
            PaymentGateway::Cash, PaymentGateway::Wallet => throw new InvalidArgumentException('Cash is not paid online.'),
        };
    }

    /** @return list<PaymentGateway> */
    public static function online(): array
    {
        return [PaymentGateway::Bkash, PaymentGateway::Nagad, PaymentGateway::SslCommerz];
    }
}
