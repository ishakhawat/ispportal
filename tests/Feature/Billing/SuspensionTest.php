<?php

namespace Tests\Feature\Billing;

use App\Actions\Billing\BillingAccess;
use App\Actions\Billing\RecordPayment;
use App\Actions\Radius\SyncRadiusLogin;
use App\Enums\CustomerStatus;
use App\Enums\PaymentGateway;
use App\Enums\SettingGroup;
use App\Enums\SmsEvent;
use App\Enums\SmsProvider;
use App\Jobs\DeliverSms;
use App\Jobs\UpdateLiveSessions;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\IpBlock;
use App\Models\Package;
use App\Models\Pop;
use App\Models\Router;
use App\Models\StaticIp;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

/**
 * Default rules: grace 5 days, reminder 2 days before due. The customer has paid until
 * 1 Feb, so their bill for February is due 1 Feb and they are suspended on 6 Feb.
 */
class SuspensionTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        app(Settings::class)->put(SettingGroup::Billing, ['late_fee' => 5000, 'reconnection_fee' => 10000]);
        $this->at('2027-01-27 10:00');
        $pop = Pop::factory()->create();
        $this->customer = Customer::factory()->create([
            'pop_id' => $pop->id,
            'package_id' => Package::factory()->create(['price' => 100000])->id,
            'expires_at' => '2027-02-01',
            'pppoe_username' => 'rahim',
        ]);
        // Their router login, as the customer form writes it.
        app(SyncRadiusLogin::class)->handle($this->customer);
        $this->artisan('billing:invoice');
    }

    public function test_a_bill_is_texted_once_reminded_once_in_daytime_and_the_customer_suspended_after_grace()
    {
        $this->assertSms('bill of Tk 1,000 is due on 1 Feb');

        $this->at('2027-01-30 03:00');
        $this->artisan('billing:remind');
        Queue::assertPushed(DeliverSms::class, 1);

        $this->at('2027-01-30 10:00');
        $this->artisan('billing:remind');
        $this->artisan('billing:remind');
        $this->assertSms('please pay Tk 1,000 by 1 Feb');
        Queue::assertPushed(DeliverSms::class, 2);

        $this->at('2027-02-05 00:05');
        $this->artisan('billing:suspend');
        $this->assertSame(CustomerStatus::Active, $this->customer->refresh()->status);

        $this->at('2027-02-06 00:05');
        $this->artisan('billing:suspend');
        $this->artisan('billing:suspend');

        $this->customer->refresh();
        $this->assertSame([CustomerStatus::Suspended, true], [$this->customer->status, $this->customer->suspended_unpaid]);
        $this->assertSame('unpaid', DB::table('radreply')->where('attribute', 'Mikrotik-Address-List')->value('value'));
        Queue::assertPushed(UpdateLiveSessions::class, fn (UpdateLiveSessions $job) => $job->usernames === ['rahim'] && $job->rateLimit === null);
        $this->assertSame([5000], InvoiceLine::query()->whereNull('invoice_id')->pluck('amount')->all());
        $this->assertSms('paused for an unpaid bill of Tk 1,000');
    }

    public function test_paying_restores_the_customer_and_a_late_payment_is_not_billed_for_past_days()
    {
        $this->at('2027-02-06 00:05');
        $this->artisan('billing:suspend');

        $this->at('2027-03-10 10:00');
        $this->actingAs($this->staffWithRole('Billing officer'))
            ->post(route('admin.invoices.pay', Invoice::query()->sole()))
            ->assertSessionHasNoErrors();

        $this->customer->refresh();
        $this->assertSame([CustomerStatus::Active, false, null], [$this->customer->status, $this->customer->suspended_unpaid, $this->customer->suspended_at]);
        $this->assertNull(DB::table('radreply')->where('attribute', 'Mikrotik-Address-List')->value('value'));
        $this->assertSms('We received Tk 1,000');
        $this->assertSms('your internet is back on');

        // Paid until 1 Mar, which has passed: the next bill starts today, 10 Mar – 1 Apr (22 of 31 days), plus both fees.
        $this->artisan('billing:invoice');
        $next = Invoice::query()->latest('id')->firstOrFail();
        $this->assertSame(['2027-03-10', '2027-04-01'], [$next->period_start->toDateString(), $next->period_end->toDateString()]);
        $this->assertSame(70968 + 5000 + 10000, $next->total);
    }

    public function test_a_payment_made_while_the_suspension_job_runs_keeps_the_customer_online()
    {
        $this->at('2027-02-06 00:05');
        // What the job read before the payment.
        $invoice = Invoice::query()->with('customer')->sole();
        app(RecordPayment::class)->handle($invoice, PaymentGateway::Cash, null, null);

        app(BillingAccess::class)->suspend($invoice->customer, $invoice);

        $this->assertSame(CustomerStatus::Active, $this->customer->refresh()->status);
        $this->assertSame(0, InvoiceLine::query()->whereNull('invoice_id')->count());
    }

    public function test_no_reminder_is_sent_when_reminder_days_is_0()
    {
        app(Settings::class)->put(SettingGroup::Billing, ['reminder_days' => 0]);

        foreach (['2027-02-01 10:00', '2027-02-03 10:00'] as $late) {
            $this->at($late);
            $this->artisan('billing:remind')->assertSuccessful();
        }

        Queue::assertPushed(DeliverSms::class, 1); // Only the bill itself.
    }

    public function test_one_customers_error_stops_nobody_elses_bill_reminder_or_suspension()
    {
        Exceptions::fake();
        [$broken, $other] = Customer::factory()->count(2)->create([
            'pop_id' => $this->customer->pop_id, 'package_id' => $this->customer->package_id, 'expires_at' => '2027-02-01',
        ])->all();
        $fails = true;
        Invoice::saving(function (Invoice $invoice) use (&$fails, $broken) {
            throw_if($fails && $invoice->customer_id === $broken->id, RuntimeException::class, 'broken');
        });
        Customer::saving(function (Customer $customer) use ($broken) {
            throw_if($customer->id === $broken->id, RuntimeException::class, 'broken');
        });

        $this->artisan('billing:invoice')->assertSuccessful();
        $this->assertSame([0, 1], [$broken->invoices()->count(), $other->invoices()->count()]);

        $fails = false;
        $this->artisan('billing:invoice');
        $fails = true;
        $this->at('2027-01-31 10:00');
        $this->artisan('billing:remind')->assertSuccessful();
        $this->assertNull($broken->invoices()->sole()->reminded_at);
        $this->assertNotNull($other->invoices()->sole()->reminded_at);

        $this->at('2027-02-06 00:05');
        $this->artisan('billing:suspend')->assertSuccessful();
        $this->assertSame([CustomerStatus::Active, CustomerStatus::Suspended], [$broken->refresh()->status, $other->refresh()->status]);

        // Each one is in the log for staff to fix.
        Exceptions::assertReportedCount(3);
    }

    public function test_staff_suspensions_are_not_undone_by_a_payment()
    {
        $this->customer->forceFill(['status' => CustomerStatus::Suspended])->save();

        $this->actingAs($this->staffWithRole('Billing officer'))
            ->post(route('admin.invoices.pay', Invoice::query()->sole()))
            ->assertSessionHasNoErrors();

        $this->assertSame(CustomerStatus::Suspended, $this->customer->refresh()->status);
        $this->assertSame(0, InvoiceLine::query()->whereNull('invoice_id')->count());
    }

    public function test_a_suspended_customer_keeps_their_static_ip_30_days()
    {
        $block = IpBlock::factory()->create(['router_id' => Router::factory()->create(['pop_id' => $this->customer->pop_id])->id]);
        $this->customer->staticIp()->create(['ip_block_id' => $block->id, 'ip' => '203.0.113.5', 'price' => 30000, 'assigned_at' => now()]);

        $this->at('2027-02-06 00:05');
        $this->artisan('billing:suspend');
        $this->assertSame('203.0.113.5', DB::table('radreply')->where('attribute', 'Framed-IP-Address')->value('value'));

        $this->at('2027-03-08 00:04');
        $this->artisan('billing:suspend');
        $this->assertSame($this->customer->id, StaticIp::query()->sole()->customer_id);

        $this->at('2027-03-08 01:05');
        $this->artisan('billing:suspend');
        $this->assertNull(StaticIp::query()->sole()->customer_id);
    }

    public function test_switched_off_messages_are_not_sent_and_providers_must_accept_them()
    {
        $settings = app(Settings::class);
        $events = $settings->get(SettingGroup::Sms)['events'];
        $events[SmsEvent::DueReminder->value]['enabled'] = false;
        $settings->put(SettingGroup::Sms, ['events' => $events, 'provider' => SmsProvider::BulkSmsBd->value, 'api_key' => 'test-key', 'sender_id' => '8809600000000']);

        $this->at('2027-01-30 10:00');
        $this->artisan('billing:remind');
        Queue::assertPushed(DeliverSms::class, 1);

        Http::fake(['bulksmsbd.net/*' => Http::sequence()->push(['response_code' => 202])->push(['response_code' => 1007])]);
        $job = new DeliverSms('01711000000', 'Hello');
        $job->handle($settings);
        Http::assertSent(fn ($request) => $request['number'] === '8801711000000' && $request['message'] === 'Hello' && $request['api_key'] === 'test-key');

        $this->expectException(RuntimeException::class);
        $job->handle($settings);
    }

    #[TestWith(['+8801711000000'])]
    #[TestWith(['8801711000000'])]
    #[TestWith(['1711000000'])]
    public function test_a_number_saved_another_way_still_gets_its_sms(string $phone)
    {
        app(Settings::class)->put(SettingGroup::Sms, ['provider' => SmsProvider::BulkSmsBd->value, 'api_key' => 'test-key', 'sender_id' => '8809600000000']);
        Http::fake(['bulksmsbd.net/*' => Http::response(['response_code' => 202])]);

        (new DeliverSms($phone, 'Hello'))->handle(app(Settings::class));

        Http::assertSent(fn ($request) => $request['number'] === '8801711000000');
    }

    private function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'Asia/Dhaka'));
    }

    private function assertSms(string $text): void
    {
        Queue::assertPushed(DeliverSms::class, fn (DeliverSms $job) => $job->phone === $this->customer->phone && str_contains($job->text, $text));
    }
}
