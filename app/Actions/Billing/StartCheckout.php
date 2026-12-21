<?php

namespace App\Actions\Billing;

use App\Enums\CheckoutStatus;
use App\Enums\Currency;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentGateway;
use App\Models\Checkout;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Payments\GatewayError;
use App\Payments\Gateways;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Opens an online payment for the whole of an unpaid invoice and returns the
 * gateway page to send the customer to.
 */
class StartCheckout
{
    public function __construct(private Gateways $gateways) {}

    /** @throws ValidationException */
    public function handle(Invoice $invoice, PaymentGateway $gateway): string
    {
        $method = PaymentMethod::for($gateway);

        if (! $method->enabled || ! in_array($gateway, self::methodsFor($invoice), true)) {
            throw ValidationException::withMessages(['gateway' => __(':method is not available for this bill.', ['method' => $gateway->label()])]);
        }

        $checkout = Checkout::query()->create([
            // 20 characters: the shortest limit among the gateways (Nagad's order id).
            'reference' => Str::lower(Str::random(20)),
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'gateway' => $gateway,
            'amount' => $invoice->total,
            'currency' => $invoice->currency,
            'status' => CheckoutStatus::Pending,
        ]);

        try {
            return $this->gateways->for($gateway)->start($checkout, $method);
        } catch (GatewayError $e) {
            $checkout->update(['status' => CheckoutStatus::Failed, 'failure' => $e->getMessage()]);

            throw ValidationException::withMessages(['gateway' => $e->getMessage()]);
        }
    }

    /**
     * Online methods switched on for this bill: only unpaid bills in taka.
     *
     * @return list<PaymentGateway>
     */
    public static function methodsFor(Invoice $invoice): array
    {
        if ($invoice->status !== InvoiceStatus::Unpaid || $invoice->currency !== Currency::Bdt) {
            return [];
        }

        $enabled = PaymentMethod::query()->where('enabled', true)->pluck('gateway')->all();

        return array_values(array_filter(Gateways::online(), fn (PaymentGateway $gateway) => in_array($gateway, $enabled, true)));
    }
}
