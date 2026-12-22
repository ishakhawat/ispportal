<?php

namespace App\Payments;

use App\Models\Checkout;
use App\Models\PaymentMethod;

/**
 * An online payment gateway. Nothing a customer's browser sends is believed:
 * verify() asks the gateway's server what really happened.
 */
interface Gateway
{
    /**
     * Opens a payment at the gateway and returns the page to send the customer to.
     * Sets the checkout's gateway_payment_id when the gateway gives one.
     *
     * @throws GatewayError
     */
    public function start(Checkout $checkout, PaymentMethod $method): string;

    /**
     * The checkout a callback is about, from the identifier the gateway sends back.
     *
     * @param  array<string, mixed>  $input
     */
    public function find(array $input): ?Checkout;

    /**
     * The fields a lost callback would have carried, asked of the gateway, so a
     * payment whose customer never came back can still be verified.
     *
     * @return array<string, mixed>
     *
     * @throws GatewayError
     */
    public function resultInput(Checkout $checkout, PaymentMethod $method): array;

    /**
     * Confirms with the gateway that the checkout was paid; null when it was not.
     *
     * @param  array<string, mixed>  $input  the callback's fields
     *
     * @throws GatewayError when the gateway cannot be reached or gives no clear answer
     */
    public function verify(Checkout $checkout, PaymentMethod $method, array $input): ?VerifiedPayment;
}
