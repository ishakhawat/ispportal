<?php

namespace App\Actions\Billing;

use App\Enums\CheckoutStatus;
use App\Models\Checkout;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Payments\GatewayError;
use App\Payments\Gateways;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Turns a gateway callback into a payment, once. The checkout row is locked;
 * a paid checkout is never looked at again, the gateway is asked what happened,
 * its amount must match, and its transaction id can pay only one bill.
 */
class CompleteCheckout
{
    public function __construct(private Gateways $gateways, private RecordPayment $record) {}

    /**
     * @param  array<string, mixed>  $input  the callback's fields
     *
     * @throws GatewayError when the gateway cannot be asked; the checkout stays pending
     */
    public function handle(Checkout $checkout, array $input): Checkout
    {
        return DB::transaction(function () use ($checkout, $input) {
            $checkout = Checkout::query()->lockForUpdate()->findOrFail($checkout->id);

            if (in_array($checkout->status, [CheckoutStatus::Paid, CheckoutStatus::RefundDue], true)) {
                return $checkout;
            }

            $verified = $this->gateways->for($checkout->gateway)->verify($checkout, PaymentMethod::for($checkout->gateway), $input);

            if ($verified === null) {
                return $this->fail($checkout, __('The payment was not completed.'));
            }

            $transaction = $checkout->gateway->value.':'.$verified->transactionId;

            if ($verified->amount !== $checkout->amount || Payment::query()->where('gateway_txn_id', $transaction)->exists()) {
                Log::warning('Online payment did not match its checkout', ['checkout' => $checkout->reference, 'amount' => $verified->amount, 'transaction' => $transaction]);

                return $this->fail($checkout, __('The payment did not match this bill. Contact us with reference :reference.', ['reference' => $checkout->reference]));
            }

            try {
                $this->record->handle($checkout->invoice, $checkout->gateway, $checkout->reference, null, $transaction);
                $checkout->update(['status' => CheckoutStatus::Paid, 'gateway_txn_id' => $transaction, 'failure' => null]);
            } catch (ValidationException) {
                // Paid another way meanwhile: the money is real, so staff refund it.
                Log::warning('Online payment for a bill already paid', ['checkout' => $checkout->reference, 'transaction' => $transaction]);
                $checkout->update(['status' => CheckoutStatus::RefundDue, 'gateway_txn_id' => $transaction]);
            }

            return $checkout;
        });
    }

    private function fail(Checkout $checkout, string $reason): Checkout
    {
        $checkout->update(['status' => CheckoutStatus::Failed, 'failure' => $reason]);

        return $checkout;
    }
}
