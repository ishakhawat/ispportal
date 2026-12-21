<?php

namespace Tests\Feature\Billing;

use App\Actions\Billing\RecordPayment;
use App\Enums\CheckoutStatus;
use App\Enums\CustomerStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentGateway;
use App\Http\Controllers\Pay\QuickPayController;
use App\Models\Checkout;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Pop;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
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
        $this->get('/')->assertRedirect('/pay');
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
            ->assertInertia(fn ($page) => $page->where('status', 'paid')->where('paidUntil', 'Mar 1, 2027'));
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
            ->assertInertia(fn ($page) => $page->where('refunds.0.transaction', 'bkash:TRX5'));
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
        $known = fn () => ['paymentID' => 'PAY1', 'merchantInvoiceNumber' => Checkout::query()->value('reference'), 'currency' => 'BDT'];

        Http::fake([
            self::BKASH.'/token/grant' => Http::response(['id_token' => 'test-token', 'expires_in' => 3600]),
            self::BKASH.'/create' => Http::response(['statusCode' => '0000', 'paymentID' => 'PAY1', 'bkashURL' => 'https://sandbox.payment.bkash.com/?paymentId=PAY1']),
            self::BKASH.'/execute' => fn () => Http::response([...$known(), ...$execute]),
            self::BKASH.'/payment/status' => fn () => Http::response([...$known(), ...$status]),
        ]);
    }
}
