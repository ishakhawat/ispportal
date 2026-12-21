<?php

namespace App\Http\Controllers\Pay;

use App\Actions\Billing\CompleteCheckout;
use App\Enums\PaymentGateway;
use App\Http\Controllers\Controller;
use App\Models\Checkout;
use App\Payments\GatewayError;
use App\Payments\Gateways;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Where gateways send customers back (and SSLCommerz its server-to-server IPN).
 * Whatever the request says, CompleteCheckout asks the gateway before crediting.
 */
class PaymentCallbackController extends Controller
{
    public function __construct(private Gateways $gateways, private CompleteCheckout $complete) {}

    public function callback(Request $request, PaymentGateway $gateway): RedirectResponse
    {
        $checkout = $this->complete($request, $gateway);

        return $checkout
            ? redirect()->to(QuickPayController::resultLink($checkout))
            : redirect()->route('pay.find')->withErrors(['code' => __('We could not match that payment. If money left your account, contact us.')]);
    }

    public function ipn(Request $request, PaymentGateway $gateway): Response
    {
        $this->complete($request, $gateway);

        return response('OK');
    }

    private function complete(Request $request, PaymentGateway $gateway): ?Checkout
    {
        /** @var array<string, mixed> $input */
        $input = $request->all();
        $checkout = $this->gateways->for($gateway)->find($input);

        if (! $checkout) {
            return null;
        }

        try {
            return $this->complete->handle($checkout, $input);
        } catch (GatewayError $e) {
            // Still pending: the result page says we are checking, and the next callback or IPN settles it.
            Log::warning('Could not verify an online payment', ['checkout' => $checkout->reference, 'error' => $e->getMessage()]);

            return $checkout;
        }
    }
}
