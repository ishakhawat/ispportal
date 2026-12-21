<?php

namespace App\Payments;

/**
 * What the gateway's server confirmed: its transaction id and the amount in paisa.
 */
final readonly class VerifiedPayment
{
    public function __construct(public string $transactionId, public int $amount) {}
}
