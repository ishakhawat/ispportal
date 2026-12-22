<?php

namespace App\Payments;

use App\Enums\PaymentGateway;
use App\Enums\PaymentMode;
use App\Models\Checkout;
use App\Models\PaymentMethod;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use OpenSSLAsymmetricKey;

/**
 * Nagad online payment. What we send is encrypted with Nagad's public key and
 * signed with the merchant's private key; Nagad's answer to initialize is
 * decrypted with ours and its signature checked with Nagad's key. A payment
 * counts only when the verify API says so.
 *
 * shortcut: built from Nagad's published merchant API (v-0.2.0) and tested with
 * faked responses; run the sandbox end to end before going live.
 */
class NagadGateway implements Gateway
{
    public function __construct(private Settings $settings) {}

    public function start(Checkout $checkout, PaymentMethod $method): string
    {
        $merchantId = $method->credentials['merchant_id'] ?? '';
        $init = $this->send($method, "/api/dfs/check-out/initialize/{$merchantId}/{$checkout->reference}", [
            'dateTime' => $this->settings->now()->format('YmdHis'),
        ], [
            'merchantId' => $merchantId,
            'datetime' => $this->settings->now()->format('YmdHis'),
            'orderId' => $checkout->reference,
            'challenge' => bin2hex(random_bytes(20)),
        ]);

        $answer = $this->open($method, $init);

        if (! is_string($answer['paymentReferenceId'] ?? null) || ! is_string($answer['challenge'] ?? null)) {
            throw new GatewayError(__('Nagad refused the payment: :message', ['message' => $init['message'] ?? __('no reason given')]));
        }

        $complete = $this->send($method, "/api/dfs/check-out/complete/{$answer['paymentReferenceId']}", [
            'merchantCallbackURL' => route('payments.callback', PaymentGateway::Nagad),
        ], [
            'merchantId' => $merchantId,
            'orderId' => $checkout->reference,
            'currencyCode' => '050', // BDT
            'amount' => Money::toDecimal($checkout->amount),
            'challenge' => $answer['challenge'],
        ]);

        if (($complete['status'] ?? null) !== 'Success' || ! is_string($complete['callBackUrl'] ?? null)) {
            throw new GatewayError(__('Nagad refused the payment: :message', ['message' => $complete['message'] ?? __('no reason given')]));
        }

        $checkout->update(['gateway_payment_id' => $answer['paymentReferenceId']]);

        return $complete['callBackUrl'];
    }

    public function find(array $input): ?Checkout
    {
        $reference = $input['payment_ref_id'] ?? null;

        return is_string($reference) && $reference !== ''
            ? Checkout::query()->where('gateway', PaymentGateway::Nagad)->where('gateway_payment_id', $reference)->first()
            : null;
    }

    public function resultInput(Checkout $checkout, PaymentMethod $method): array
    {
        return ['payment_ref_id' => $checkout->gateway_payment_id];
    }

    public function verify(Checkout $checkout, PaymentMethod $method, array $input): ?VerifiedPayment
    {
        try {
            $response = $this->http($method)->get("/api/dfs/verify/payment/{$checkout->gateway_payment_id}");
        } catch (ConnectionException) {
            throw new GatewayError(__('Nagad could not be reached.'));
        }

        $result = $response->json();

        // Without a clear no, the money may have moved: stay pending and ask again later.
        if ($response->failed() || ! is_string($result['status'] ?? null)) {
            throw new GatewayError(__(':gateway gave no clear answer.', ['gateway' => 'Nagad']));
        }

        $paid = ($result['status'] ?? null) === 'Success'
            && ($result['paymentRefId'] ?? null) === $checkout->gateway_payment_id
            && ($result['orderId'] ?? null) === $checkout->reference
            && ($result['merchantId'] ?? null) === ($method->credentials['merchant_id'] ?? '')
            && is_numeric($result['amount'] ?? null);

        $transaction = $result['issuerPaymentRefNo'] ?? $checkout->gateway_payment_id;

        return $paid && is_string($transaction)
            ? new VerifiedPayment($transaction, Money::toMinor(number_format((float) $result['amount'], 2, '.', '')))
            : null;
    }

    /**
     * Posts $plain encrypted and signed, next to $fields.
     *
     * @param  array<string, string>  $fields
     * @param  array<string, string>  $plain
     * @return array<string, mixed>
     */
    private function send(PaymentMethod $method, string $path, array $fields, array $plain): array
    {
        $json = (string) json_encode($plain);

        if (! openssl_public_encrypt($json, $encrypted, $this->key($method, 'nagad_public_key', public: true), OPENSSL_PKCS1_PADDING)
            || ! openssl_sign($json, $signature, $this->key($method, 'merchant_private_key', public: false), OPENSSL_ALGO_SHA256)) {
            throw new GatewayError(__('The Nagad keys in Settings › Payment methods cannot be used.'));
        }

        try {
            return $this->http($method)->post($path, [
                ...$fields,
                'sensitiveData' => base64_encode((string) $encrypted),
                'signature' => base64_encode((string) $signature),
            ])->json() ?? [];
        } catch (ConnectionException) {
            throw new GatewayError(__('Nagad could not be reached. Try again in a minute.'));
        }
    }

    /**
     * Nagad's encrypted answer, decrypted with our key and checked with theirs.
     *
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    private function open(PaymentMethod $method, array $response): array
    {
        $data = base64_decode((string) ($response['sensitiveData'] ?? ''), true);
        $signature = base64_decode((string) ($response['signature'] ?? ''), true);

        if ($data === false || $signature === false || ! openssl_private_decrypt($data, $plain, $this->key($method, 'merchant_private_key', public: false), OPENSSL_PKCS1_PADDING)) {
            return [];
        }

        if (openssl_verify((string) $plain, $signature, $this->key($method, 'nagad_public_key', public: true), OPENSSL_ALGO_SHA256) !== 1) {
            throw new GatewayError(__('Nagad\'s answer was not signed by Nagad.'));
        }

        $answer = json_decode((string) $plain, true);

        return is_array($answer) ? $answer : [];
    }

    /** Keys may be pasted with or without their PEM header lines. */
    private function key(PaymentMethod $method, string $name, bool $public): OpenSSLAsymmetricKey
    {
        $key = trim($method->credentials[$name] ?? '');

        if (! str_contains($key, '-----BEGIN')) {
            $type = $public ? 'PUBLIC KEY' : 'PRIVATE KEY';
            $key = "-----BEGIN {$type}-----\n".chunk_split((string) preg_replace('/\s+/', '', $key), 64, "\n")."-----END {$type}-----";
        }

        $loaded = $public ? openssl_pkey_get_public($key) : openssl_pkey_get_private($key);

        if ($loaded === false) {
            throw new GatewayError(__('The Nagad keys in Settings › Payment methods cannot be used.'));
        }

        return $loaded;
    }

    private function http(PaymentMethod $method): PendingRequest
    {
        $base = $method->mode === PaymentMode::Live
            ? 'https://api.mynagad.com'
            : 'http://sandbox.mynagad.com:10080/remote-payment-gateway-1.0';

        return Http::baseUrl($base)
            ->acceptJson()->asJson()->timeout(30)
            ->withHeaders([
                'X-KM-Api-Version' => 'v-0.2.0',
                'X-KM-IP-V4' => (string) request()->ip(),
                'X-KM-Client-Type' => 'PC_WEB',
            ]);
    }
}
