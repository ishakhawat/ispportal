<?php

namespace Tests\Feature\Billing;

use App\Actions\Billing\RecordPayment;
use App\Enums\AuditAction;
use App\Enums\CheckoutStatus;
use App\Enums\CustomerStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentGateway;
use App\Http\Controllers\Pay\QuickPayController;
use App\Models\AuditLog;
use App\Models\Checkout;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Pop;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/**
 * A ৳1,000 bill paid online. Gateway servers are faked; the callbacks are what a
 * browser (or a forger) could send.
 */
class OnlinePaymentTest extends TestCase
{
    use RefreshDatabase;

    private const BKASH = 'tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout';

    private Customer $customer;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2027-01-27 10:00', 'Asia/Dhaka'));
        $this->customer = Customer::factory()->create([
            'pop_id' => Pop::factory()->create()->id,
            'package_id' => Package::factory()->create(['price' => 100000])->id,
            'code' => 'MRP-10001',
            'name' => 'Rahim Uddin',
            'phone' => '01711000000',
            'expires_at' => '2027-02-01',
        ]);
        $this->artisan('billing:invoice');
        $this->invoice = Invoice::query()->sole();

        PaymentMethod::for(PaymentGateway::Bkash)->fill(['enabled' => true, 'mode' => 'sandbox', 'credentials' => [
            'app_key' => 'test-app-key', 'app_secret' => 'test-app-secret', 'username' => 'test-user', 'password' => 'test-pass',
        ]])->save();
        PaymentMethod::for(PaymentGateway::SslCommerz)->fill(['enabled' => true, 'mode' => 'sandbox', 'credentials' => [
            'store_id' => 'test-store', 'store_password' => 'test-store-pass',
        ]])->save();
    }

    public function test_quick_pay_needs_the_customer_id_and_mobile_and_its_links_are_signed()
    {
        $this->get('/')->assertRedirect('/portal');
        $this->get(route('pay.find'))->assertOk();

        $this->post(route('pay.lookup'), ['code' => $this->customer->code, 'phone' => '01911000000'])
            ->assertSessionHasErrors('code');

        $link = $this->post(route('pay.lookup'), ['code' => strtolower((string) $this->customer->code), 'phone' => '+88 01711-000000'])
            ->assertRedirect()->headers->get('Location');

        $this->get((string) $link)->assertInertia(fn ($page) => $page
            ->component('pay/Invoice')
            ->where('invoice.customer', 'Rahim')
            ->where('invoice.total', '৳1,000.00')
            ->where('methods.0.value', 'bkash')
            ->where('methods.1.value', 'sslcommerz'));

        // A bill page without the signature, or another customer's, cannot be opened.
        $this->get(route('pay.invoice', $this->invoice))->assertForbidden();
        $this->post(route('pay.start', [$this->invoice, 'bkash']))->assertForbidden();
    }

    public function test_a_real_bkash_payment_credits_once_and_a_replayed_callback_credits_nothing()
    {
        $this->customer->forceFill(['status' => CustomerStatus::Suspended, 'suspended_unpaid' => true])->save();
        $this->fakeBkash(['transactionStatus' => 'Completed', 'trxID' => 'TRX123', 'amount' => '1000.00']);

        $this->start('bkash')->assertRedirect('https://sandbox.payment.bkash.com/?paymentId=PAY1');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/create') && $request['amount'] === '1000.00'
            && $request['merchantInvoiceNumber'] === Checkout::query()->sole()->reference && $request->header('Authorization') === ['test-token']);

        $this->get(route('payments.callback', ['gateway' => 'bkash', 'paymentID' => 'PAY1', 'status' => 'success']))
            ->assertRedirect();
        $this->get(route('payments.callback', ['gateway' => 'bkash', 'paymentID' => 'PAY1', 'status' => 'success']))
            ->assertRedirect();

        $payment = Payment::query()->sole();
        $this->assertSame(['bkash:TRX123', 100000, null], [$payment->gateway_txn_id, $payment->amount, $payment->received_by]);
        $this->assertSame(InvoiceStatus::Paid, $this->invoice->refresh()->status);
        $this->assertSame(CheckoutStatus::Paid, Checkout::query()->sole()->status);
        $this->assertSame([CustomerStatus::Active, '2027-03-01'], [$this->customer->refresh()->status, $this->customer->expires_at?->toDateString()]);
        Http::assertSentCount(3); // token, create, one execute: the replay never reached bKash

        $this->get(QuickPayController::resultLink(Checkout::query()->sole()))
            ->assertInertia(fn ($page) => $page->where('status', 'paid')->where('paidUntil', '1 Mar 2027'));
    }

    public function test_a_forged_bkash_callback_credits_nothing()
    {
        // The customer never approved: bKash refuses to execute and its status query says so.
        $this->fakeBkash(['statusCode' => '2056', 'statusMessage' => 'Invalid Payment State'], ['transactionStatus' => 'Initiated']);
        $this->start('bkash');

        $this->get(route('payments.callback', ['gateway' => 'bkash', 'paymentID' => 'PAY1', 'status' => 'success']))->assertRedirect();
        $this->get(route('payments.callback', ['gateway' => 'bkash', 'paymentID' => 'NOT-OURS', 'status' => 'success']))
            ->assertRedirect(route('pay.find'));

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(CheckoutStatus::Failed, Checkout::query()->sole()->status);
        $this->assertSame(InvoiceStatus::Unpaid, $this->invoice->refresh()->status);
    }

    public function test_a_bkash_payment_for_a_different_amount_credits_nothing()
    {
        $this->fakeBkash(['transactionStatus' => 'Completed', 'trxID' => 'TRX9', 'amount' => '1.00']);
        $this->start('bkash');

        $this->get(route('payments.callback', ['gateway' => 'bkash', 'paymentID' => 'PAY1', 'status' => 'success']));

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(CheckoutStatus::Failed, Checkout::query()->sole()->status);
    }

    public function test_a_card_payment_is_credited_from_the_validation_api_not_the_posted_fields()
    {
        $this->start('sslcommerz')->assertRedirect('https://sandbox.sslcommerz.com/EasyCheckOut/abc');
        $reference = Checkout::query()->sole()->reference;

        // Forged: the browser says VALID, the validation API does not.
        Http::fake(['sandbox.sslcommerz.com/validator/*' => Http::sequence()
            ->push(['status' => 'INVALID_TRANSACTION'])
            ->push(['status' => 'VALID', 'tran_id' => $reference, 'amount' => '1000.00', 'currency' => 'BDT'])]);
        $this->post(route('payments.callback', 'sslcommerz'), ['tran_id' => $reference, 'val_id' => 'VAL-FAKE', 'status' => 'VALID', 'amount' => '1000.00'])
            ->assertRedirect();
        $this->assertSame(0, Payment::query()->count());

        // Real: the IPN arrives and the validation API confirms it.
        $this->post(route('payments.ipn', 'sslcommerz'), ['tran_id' => $reference, 'val_id' => 'VAL-1'])->assertOk();

        $this->assertSame('sslcommerz:VAL-1', Payment::query()->sole()->gateway_txn_id);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'val_id=VAL-1') && str_contains($request->url(), 'store_id=test-store'));
    }

    public function test_money_for_a_bill_already_paid_in_cash_is_marked_for_refund()
    {
        $this->fakeBkash(['transactionStatus' => 'Completed', 'trxID' => 'TRX5', 'amount' => '1000.00']);
        $this->start('bkash');
        app(RecordPayment::class)->handle($this->invoice, PaymentGateway::Cash, null, null);

        $this->get(route('payments.callback', ['gateway' => 'bkash', 'paymentID' => 'PAY1', 'status' => 'success']));

        $checkout = Checkout::query()->sole();
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame([CheckoutStatus::RefundDue, 'bkash:TRX5'], [$checkout->status, $checkout->gateway_txn_id]);
        $this->actingAs($this->staffWithRole('Billing officer'))->get(route('admin.billing'))
            ->assertInertia(fn ($page) => $page->where('refunds.0.transaction', 'bkash:TRX5')->where('canRefund', false));

        // Billing officers only see refunds; a manager records one, once, with the gateway's reference.
        $refund = route('admin.checkouts.refund', $checkout);
        $this->post($refund, ['reference' => 'RF1'])->assertForbidden();
        $this->actingAs($manager = $this->staffWithRole('Manager'));
        $this->post($refund, ['reference' => ''])->assertSessionHasErrors('reference');
        $this->post($refund, ['reference' => 'RF1'])->assertSessionHasNoErrors();
        $this->post($refund, ['reference' => 'RF2'])->assertSessionHasErrors('reference');

        $checkout->refresh();
        $this->assertSame([CheckoutStatus::Refunded, 'RF1', $manager->id], [$checkout->status, $checkout->refund_reference, $checkout->refunded_by]);
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::RefundRecorded)->count());
        $this->get(route('admin.billing'))->assertInertia(fn ($page) => $page->has('refunds', 0));
        $this->get(QuickPayController::resultLink($checkout))->assertInertia(fn ($page) => $page->where('status', 'refunded'));

        // The callback replayed after the refund credits nothing.
        $this->get(route('payments.callback', ['gateway' => 'bkash', 'paymentID' => 'PAY1', 'status' => 'success']));
        $this->assertSame([1, CheckoutStatus::Refunded], [Payment::query()->count(), $checkout->refresh()->status]);
    }

    public function test_nagad_requests_are_encrypted_and_signed_and_only_a_signed_answer_is_believed()
    {
        [$merchantPrivate, $merchantPublic] = $this->keyPair();
        [$nagadPrivate, $nagadPublic] = $this->keyPair();
        PaymentMethod::for(PaymentGateway::Nagad)->fill(['enabled' => true, 'mode' => 'sandbox', 'credentials' => [
            'merchant_id' => '683002007104225',
            'merchant_private_key' => $merchantPrivate,
            // Pasted without its header lines, as Nagad's panel shows it.
            'nagad_public_key' => preg_replace('/-----[^-]+-----|\s/', '', $nagadPublic),
        ]])->save();
        $base = 'sandbox.mynagad.com:10080/remote-payment-gateway-1.0/api/dfs';
        $reference = fn () => Checkout::query()->latest('id')->value('reference');
        $answer = function (array $data, string $signer) use ($merchantPublic) {
            openssl_public_encrypt((string) json_encode($data), $encrypted, $merchantPublic);
            openssl_sign((string) json_encode($data), $signature, $signer, OPENSSL_ALGO_SHA256);

            return Http::response(['sensitiveData' => base64_encode($encrypted), 'signature' => base64_encode($signature)]);
        };
        $opened = function ($request) use ($nagadPrivate, $merchantPublic): array {
            openssl_private_decrypt(base64_decode($request['sensitiveData']), $plain, $nagadPrivate);
            $this->assertSame(1, openssl_verify($plain, base64_decode($request['signature']), $merchantPublic, OPENSSL_ALGO_SHA256));

            return json_decode($plain, true);
        };
        $impostor = $this->keyPair()[0];
        $initialized = 0;

        Http::fake([
            "{$base}/check-out/initialize/*" => function ($request) use (&$initialized, $answer, $opened, $impostor, $nagadPrivate) {
                return $initialized++ === 0
                    ? $answer(['paymentReferenceId' => 'NREF0', 'challenge' => 'c0'], $impostor)
                    : $answer(['paymentReferenceId' => 'NREF1', 'challenge' => 'c1', 'orderId' => $opened($request)['orderId']], $nagadPrivate);
            },
            "{$base}/check-out/complete/NREF1" => function ($request) use ($opened) {
                $this->assertSame(['currencyCode' => '050', 'amount' => '1000.00', 'challenge' => 'c1'], array_intersect_key($opened($request), array_flip(['currencyCode', 'amount', 'challenge'])));

                return Http::response(['status' => 'Success', 'callBackUrl' => 'https://sandbox-ssl.mynagad.com/redirect/NREF1']);
            },
            "{$base}/verify/payment/NREF1" => fn () => Http::response([
                'status' => 'Success', 'paymentRefId' => 'NREF1', 'orderId' => $reference(), 'merchantId' => '683002007104225',
                'amount' => '1000.00', 'issuerPaymentRefNo' => 'NTX1',
            ]),
        ]);

        // An answer not signed by Nagad is refused before the customer is sent anywhere.
        $this->start('nagad')->assertSessionHasErrors(['gateway' => "Nagad's answer was not signed by Nagad."]);
        $this->assertSame(CheckoutStatus::Failed, Checkout::query()->sole()->status);

        $this->start('nagad')->assertRedirect('https://sandbox-ssl.mynagad.com/redirect/NREF1');
        $this->get(route('payments.callback', ['gateway' => 'nagad', 'payment_ref_id' => 'NREF1', 'status' => 'Success']))->assertRedirect();

        $this->assertSame('nagad:NTX1', Payment::query()->sole()->gateway_txn_id);
    }

    public function test_payments_whose_customer_never_came_back_are_settled_by_the_recheck()
    {
        $this->fakeBkash(['transactionStatus' => 'Completed', 'trxID' => 'TRX7', 'amount' => '1000.00']);
        $this->start('bkash');
        Http::fake(['sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php*' => Http::response(['APIConnect' => 'DONE', 'no_of_trans_found' => 0, 'element' => []])]);
        $this->start('sslcommerz');

        $this->artisan('payments:recheck');
        $this->assertSame(0, Payment::query()->count());

        $this->travel(30)->minutes();
        $this->artisan('payments:recheck');

        $this->assertSame('bkash:TRX7', Payment::query()->sole()->gateway_txn_id);
        $this->assertSame([CheckoutStatus::Paid, CheckoutStatus::Failed], Checkout::query()->orderBy('id')->pluck('status')->all());
    }

    public function test_one_payments_error_does_not_stop_the_recheck_of_the_others()
    {
        Exceptions::fake();
        $this->fakeBkash(['transactionStatus' => 'Completed', 'trxID' => 'TRX8', 'amount' => '1000.00', 'merchantInvoiceNumber' => null]);
        $this->start('bkash');
        $broken = Checkout::query()->sole();
        $this->start('bkash');
        Checkout::updating(function (Checkout $checkout) use ($broken) {
            throw_if($checkout->id === $broken->id, RuntimeException::class, 'broken');
        });

        $this->travel(30)->minutes();
        $this->artisan('payments:recheck')->assertSuccessful();

        // The broken one rolled back whole, so the money can still be credited on the next run.
        $this->assertSame([CheckoutStatus::Pending, CheckoutStatus::Paid], Checkout::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame(1, Payment::query()->count());
        Exceptions::assertReportedCount(1);
    }

    public function test_a_gateway_that_gives_no_clear_answer_leaves_the_payment_pending_until_it_does()
    {
        PaymentMethod::for(PaymentGateway::Nagad)->fill(['enabled' => true, 'mode' => 'sandbox', 'credentials' => ['merchant_id' => '683002007104225']])->save();
        $down = true;
        $answer = function (array $paid) use (&$down) {
            return function () use (&$down, $paid) {
                return $down ? Http::response(['status' => 500, 'message' => 'Internal server error'], 500) : Http::response($paid);
            };
        };
        $paid = ['amount' => '1000.00', 'currency' => 'BDT'];
        Http::fake([
            self::BKASH.'/token/grant' => Http::response(['id_token' => 'test-token', 'expires_in' => 3600]),
            self::BKASH.'/*' => $answer([...$paid, 'transactionStatus' => 'Completed', 'trxID' => 'TRX1', 'paymentID' => 'bkash-id']),
            'sandbox.mynagad.com:10080/*' => $answer([...$paid, 'status' => 'Success', 'paymentRefId' => 'nagad-id', 'orderId' => 'nagad-ref', 'merchantId' => '683002007104225']),
            'sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php*' => $answer(['APIConnect' => 'DONE', 'element' => [['status' => 'VALID', 'val_id' => 'VAL-1']]]),
            'sandbox.sslcommerz.com/validator/api/validationserverAPI.php*' => $answer([...$paid, 'status' => 'VALID', 'tran_id' => 'sslcommerz-ref']),
        ]);

        foreach (['bkash' => ['paymentID' => 'bkash-id', 'status' => 'success'], 'nagad' => ['payment_ref_id' => 'nagad-id'], 'sslcommerz' => ['tran_id' => 'sslcommerz-ref', 'val_id' => 'VAL-1']] as $gateway => $callback) {
            $down = true;
            Payment::query()->delete();
            $this->invoice->refresh()->update(['status' => InvoiceStatus::Unpaid]);
            $checkout = Checkout::query()->create([
                'reference' => "{$gateway}-ref", 'invoice_id' => $this->invoice->id, 'customer_id' => $this->customer->id, 'gateway' => $gateway,
                'amount' => 100000, 'currency' => 'BDT', 'status' => CheckoutStatus::Pending, 'gateway_payment_id' => "{$gateway}-id",
            ]);

            $this->get(route('payments.callback', ['gateway' => $gateway, ...$callback]))->assertRedirect();
            $this->travel(30)->minutes();
            $this->artisan('payments:recheck');
            $this->assertSame(CheckoutStatus::Pending, $checkout->refresh()->status, $gateway);

            $down = false;
            $this->artisan('payments:recheck');
            $this->assertSame([CheckoutStatus::Paid, 1], [$checkout->refresh()->status, Payment::query()->count()], $gateway);
        }
    }

    public function test_a_bill_cannot_be_found_without_a_real_number_or_by_guessing()
    {
        // Without digits this would match every phone.
        $this->post(route('pay.lookup'), ['code' => $this->customer->code, 'phone' => '----------'])->assertSessionHasErrors('phone');

        foreach (range(1, 9) as $guess) {
            $this->post(route('pay.lookup'), ['code' => $this->customer->code, 'phone' => '0191100000'.$guess])->assertSessionHasErrors('code');
        }

        // Neither another address nor another way of writing the ID gives more guesses.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->post(route('pay.lookup'), ['code' => ' mrp-10001', 'phone' => '01711000000'])->assertTooManyRequests();
    }

    public function test_neighbours_signing_in_from_the_same_address_do_not_stop_a_payment()
    {
        foreach (range(1, 21) as $try) {
            $response = $this->post(route('portal.send'), ['login' => '019110000'.str_pad((string) $try, 2, '0', STR_PAD_LEFT)]);
        }
        $response->assertTooManyRequests();

        $this->post(route('pay.lookup'), ['code' => $this->customer->code, 'phone' => '01711000000'])->assertRedirectContains('/pay/invoices/');
    }

    /** @return array{0: string, 1: string} PEM private and public key */
    private function keyPair(): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);

        return [$private, openssl_pkey_get_details($key)['key']];
    }

    private function start(string $gateway): TestResponse
    {
        if ($gateway === 'sslcommerz') {
            Http::fake(['sandbox.sslcommerz.com/gwprocess/*' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/EasyCheckOut/abc', 'sessionkey' => 'abc'])]);
        }

        return $this->post(URL::temporarySignedRoute('pay.start', now()->addHour(), ['invoice' => $this->invoice, 'gateway' => $gateway]));
    }

    /**
     * @param  array<string, mixed>  $execute
     * @param  array<string, mixed>  $status
     */
    private function fakeBkash(array $execute, array $status = []): void
    {
        $known = fn () => ['paymentID' => 'PAY1', 'merchantInvoiceNumber' => Checkout::query()->where('gateway', 'bkash')->value('reference'), 'currency' => 'BDT'];

        Http::fake([
            self::BKASH.'/token/grant' => Http::response(['id_token' => 'test-token', 'expires_in' => 3600]),
            self::BKASH.'/create' => Http::response(['statusCode' => '0000', 'paymentID' => 'PAY1', 'bkashURL' => 'https://sandbox.payment.bkash.com/?paymentId=PAY1']),
            self::BKASH.'/execute' => fn () => Http::response([...$known(), ...$execute]),
            self::BKASH.'/payment/status' => fn () => Http::response([...$known(), ...$status]),
        ]);
    }
}
