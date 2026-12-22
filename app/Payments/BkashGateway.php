<?php

namespace App\Payments;

use App\Enums\PaymentGateway;
use App\Enums\PaymentMode;
use App\Models\Checkout;
use App\Models\PaymentMethod;
use App\Support\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * bKash Tokenized Checkout: create a payment, the customer approves it in bKash,
 * and on the callback we execute it ourselves; bKash's answer is the proof.
 * If execute does not answer clearly, the payment status query decides.
 *
 * shortcut: built from bKash's published tokenized checkout API (v1.2.0-beta) and
 * tested with faked responses; run the sandbox end to end before going live.
 */
class BkashGateway implements Gateway
{
    public function start(Checkout $checkout, PaymentMethod $method): string
    {
        $response = $this->call($method, 'create', [
            'mode' => '0011',
            'payerReference' => (string) $checkout->customer->code,
            'callbackURL' => route('payments.callback', PaymentGateway::Bkash),
            'amount' => Money::toDecimal($checkout->amount),
            'currency' => 'BDT',
            'intent' => 'sale',
            'merchantInvoiceNumber' => $checkout->reference,
        ]);

        if (($response['statusCode'] ?? null) !== '0000' || empty($response['paymentID']) || empty($response['bkashURL'])) {
            throw new GatewayError(__('bKash refused the payment: :message', ['message' => $response['statusMessage'] ?? __('no reason given')]));
        }

        $checkout->update(['gateway_payment_id' => $response['paymentID']]);

        return $response['bkashURL'];
    }

    public function find(array $input): ?Checkout
    {
        $paymentId = $input['paymentID'] ?? null;

        return is_string($paymentId) && $paymentId !== ''
            ? Checkout::query()->where('gateway', PaymentGateway::Bkash)->where('gateway_payment_id', $paymentId)->first()
            : null;
    }

    /** Executing (or the status query behind it) settles an approved payment. */
    public function resultInput(Checkout $checkout, PaymentMethod $method): array
    {
        return ['status' => 'success'];
    }

    public function verify(Checkout $checkout, PaymentMethod $method, array $input): ?VerifiedPayment
    {
        // A cancelled or failed approval cannot be executed; no need to ask.
        if (($input['status'] ?? null) !== 'success') {
            return null;
        }

        $body = ['paymentID' => $checkout->gateway_payment_id];

        try {
            $result = $this->call($method, 'execute', $body);
        } catch (GatewayError) {
            $result = [];
        }

        if (($result['transactionStatus'] ?? null) !== 'Completed') {
            // Executed before (a lost answer) or still processing: the status query is authoritative.
            $executed = isset($result['statusCode']) || isset($result['transactionStatus']);
            $result = $this->call($method, 'payment/status', $body);
            $status = $result['transactionStatus'] ?? null;

            // Without a clear no, the money may have moved: stay pending and ask again later.
            if ($status === null || (! $executed && $status !== 'Completed')) {
                throw new GatewayError(__(':gateway gave no clear answer.', ['gateway' => 'bKash']));
            }
        }

        $paid = ($result['transactionStatus'] ?? null) === 'Completed'
            && ($result['paymentID'] ?? null) === $checkout->gateway_payment_id
            && ($result['merchantInvoiceNumber'] ?? $checkout->reference) === $checkout->reference
            && ($result['currency'] ?? 'BDT') === 'BDT'
            && is_string($result['trxID'] ?? null)
            && is_numeric($result['amount'] ?? null);

        return $paid ? new VerifiedPayment($result['trxID'], Money::toMinor(number_format((float) $result['amount'], 2, '.', ''))) : null;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function call(PaymentMethod $method, string $path, array $body): array
    {
        try {
            $answer = $this->http($method)
                ->withHeaders(['Authorization' => $this->token($method), 'X-App-Key' => $method->credentials['app_key'] ?? ''])
                ->post("/tokenized/checkout/{$path}", $body)
                ->json();

            return is_array($answer) ? $answer : [];
        } catch (ConnectionException) {
            throw new GatewayError(__('bKash could not be reached. Try again in a minute.'));
        }
    }

    /** Grant tokens last an hour; one is shared by every payment until shortly before then. */
    private function token(PaymentMethod $method): string
    {
        $credentials = $method->credentials ?? [];
        $key = 'bkash-token:'.$method->mode->value.':'.hash('sha256', ($credentials['app_key'] ?? '').($credentials['username'] ?? ''));

        if (is_string($token = Cache::get($key))) {
            return $token;
        }

        $response = $this->http($method)
            ->withHeaders(['username' => $credentials['username'] ?? '', 'password' => $credentials['password'] ?? ''])
            ->post('/tokenized/checkout/token/grant', ['app_key' => $credentials['app_key'] ?? '', 'app_secret' => $credentials['app_secret'] ?? ''])
            ->json();

        if (! is_string($response['id_token'] ?? null)) {
            throw new GatewayError(__('bKash refused the merchant keys. Check them in Settings › Payment methods.'));
        }

        Cache::put($key, $response['id_token'], max(60, (int) ($response['expires_in'] ?? 3600) - 300));

        return $response['id_token'];
    }

    private function http(PaymentMethod $method): PendingRequest
    {
        $base = $method->mode === PaymentMode::Live
            ? 'https://tokenized.pay.bka.sh/v1.2.0-beta'
            : 'https://tokenized.sandbox.bka.sh/v1.2.0-beta';

        return Http::baseUrl($base)->acceptJson()->asJson()->timeout(30);
    }
}
