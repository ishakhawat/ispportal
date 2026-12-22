<?php

namespace App\Payments;

use App\Enums\PaymentGateway;
use App\Enums\PaymentMode;
use App\Enums\SettingGroup;
use App\Models\Checkout;
use App\Models\PaymentMethod;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * SSLCommerz hosted payment page (cards, net banking, wallets). The result the
 * browser posts back carries a val_id; the validation API says what it is worth.
 * Card details are typed only on SSLCommerz's page.
 *
 * shortcut: built from SSLCommerz's published v4 API and tested with faked
 * responses; run the sandbox end to end before going live.
 */
class SslCommerzGateway implements Gateway
{
    public function __construct(private Settings $settings) {}

    public function start(Checkout $checkout, PaymentMethod $method): string
    {
        $customer = $checkout->customer;
        $callback = route('payments.callback', PaymentGateway::SslCommerz);

        try {
            $response = $this->http($method)->asForm()->post('/gwprocess/v4/api.php', [
                ...$this->store($method),
                'total_amount' => Money::toDecimal($checkout->amount),
                'currency' => 'BDT',
                'tran_id' => $checkout->reference,
                'success_url' => $callback,
                'fail_url' => $callback,
                'cancel_url' => $callback,
                'ipn_url' => route('payments.ipn', PaymentGateway::SslCommerz),
                'cus_name' => $customer->name,
                // Customers have no email here; SSLCommerz requires one.
                'cus_email' => $this->settings->get(SettingGroup::Company)['email'] ?: config('mail.from.address'),
                'cus_phone' => $customer->phone,
                'cus_add1' => $customer->address,
                'cus_city' => 'Dhaka',
                'cus_country' => 'Bangladesh',
                'shipping_method' => 'NO',
                'product_name' => __('Internet bill :number', ['number' => $checkout->invoice->number]),
                'product_category' => 'Internet',
                'product_profile' => 'non-physical-goods',
            ])->json();
        } catch (ConnectionException) {
            throw new GatewayError(__('The card gateway could not be reached. Try again in a minute.'));
        }

        if (($response['status'] ?? null) !== 'SUCCESS' || ! is_string($response['GatewayPageURL'] ?? null)) {
            throw new GatewayError(__('The card gateway refused the payment: :message', ['message' => $response['failedreason'] ?? __('no reason given')]));
        }

        $checkout->update(['gateway_payment_id' => $response['sessionkey'] ?? null]);

        return $response['GatewayPageURL'];
    }

    public function find(array $input): ?Checkout
    {
        $reference = $input['tran_id'] ?? null;

        return is_string($reference) && $reference !== ''
            ? Checkout::query()->where('gateway', PaymentGateway::SslCommerz)->where('reference', $reference)->first()
            : null;
    }

    public function resultInput(Checkout $checkout, PaymentMethod $method): array
    {
        try {
            $response = $this->http($method)->get('/validator/api/merchantTransIDvalidationAPI.php', [
                ...$this->store($method),
                'tran_id' => $checkout->reference,
                'format' => 'json',
            ]);
        } catch (ConnectionException) {
            throw new GatewayError(__('The card gateway could not be reached.'));
        }

        if ($response->failed() || $response->json('APIConnect') !== 'DONE') {
            throw $this->unclear();
        }

        $found = $response->json('element');

        foreach (is_array($found) ? $found : [] as $transaction) {
            if (in_array($transaction['status'] ?? null, ['VALID', 'VALIDATED'], true) && is_string($transaction['val_id'] ?? null)) {
                return ['tran_id' => $checkout->reference, 'val_id' => $transaction['val_id']];
            }
        }

        return [];
    }

    public function verify(Checkout $checkout, PaymentMethod $method, array $input): ?VerifiedPayment
    {
        $valId = $input['val_id'] ?? null;

        if (! is_string($valId) || $valId === '') {
            return null;
        }

        try {
            $response = $this->http($method)->get('/validator/api/validationserverAPI.php', [
                ...$this->store($method),
                'val_id' => $valId,
                'format' => 'json',
            ]);
        } catch (ConnectionException) {
            throw new GatewayError(__('The card gateway could not be reached.'));
        }

        $result = $response->json();

        if ($response->failed() || ! is_string($result['status'] ?? null)) {
            throw $this->unclear();
        }

        $paid = in_array($result['status'] ?? null, ['VALID', 'VALIDATED'], true)
            && ($result['tran_id'] ?? null) === $checkout->reference
            && ($result['currency'] ?? null) === 'BDT'
            && is_numeric($result['amount'] ?? null);

        return $paid ? new VerifiedPayment($valId, Money::toMinor(number_format((float) $result['amount'], 2, '.', ''))) : null;
    }

    /** Without a clear no, the money may have moved: the checkout stays pending and is asked about again later. */
    private function unclear(): GatewayError
    {
        return new GatewayError(__(':gateway gave no clear answer.', ['gateway' => 'SSLCommerz']));
    }

    /** @return array{store_id: string, store_passwd: string} */
    private function store(PaymentMethod $method): array
    {
        return ['store_id' => $method->credentials['store_id'] ?? '', 'store_passwd' => $method->credentials['store_password'] ?? ''];
    }

    private function http(PaymentMethod $method): PendingRequest
    {
        $base = $method->mode === PaymentMode::Live ? 'https://securepay.sslcommerz.com' : 'https://sandbox.sslcommerz.com';

        return Http::baseUrl($base)->acceptJson()->timeout(30);
    }
}
