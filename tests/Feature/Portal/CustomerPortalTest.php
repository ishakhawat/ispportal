<?php

namespace Tests\Feature\Portal;

use App\Actions\Radius\SyncRadiusLogin;
use App\Enums\AuditAction;
use App\Enums\ConnectionType;
use App\Enums\Currency;
use App\Enums\InvoiceStatus;
use App\Jobs\DeliverSms;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Pop;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CustomerPortalTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2027-01-27 10:00', 'Asia/Dhaka'));
        $this->customer = $this->customerOn('01711000000', ['code' => 'MRP-10001', 'pppoe_username' => 'rahim', 'pppoe_password' => 'secret12']);
    }

    public function test_a_customer_signs_in_with_a_code_sent_to_their_phone()
    {
        $this->get(route('portal.home'))->assertRedirect(route('portal.login'));

        $this->post(route('portal.send'), ['login' => '+88 01711-000000'])->assertRedirect(route('portal.code'));
        $code = $this->sentCode('01711000000');
        // Before all the bills and bulk SMS, which wait on "low".
        Queue::assertPushedOn('default', DeliverSms::class);

        $this->post(route('portal.verify'), ['code' => $code === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
        $this->assertGuest('customer');

        $this->post(route('portal.verify'), ['code' => $code])->assertRedirect(route('portal.home'));
        $this->assertAuthenticatedAs($this->customer, 'customer');
        // The portal sign-in is not a staff sign-in.
        $this->assertGuest('web');
        $this->get(route('portal.home'))->assertOk()->assertInertia(fn ($page) => $page->component('portal/Home')->where('account.username', 'rahim'));

        // A used code does not work twice.
        $this->post(route('portal.logout'))->assertRedirect(route('portal.login'));
        $this->withSession(['portal.login' => '1711000000'])->post(route('portal.verify'), ['code' => $code])->assertSessionHasErrors('code');
    }

    public function test_an_unknown_number_looks_the_same_and_codes_cannot_be_guessed()
    {
        $this->post(route('portal.send'), ['login' => '01999000000'])->assertRedirect(route('portal.code'));
        Queue::assertNothingPushed();

        $this->post(route('portal.send'), ['login' => '01711000000']);
        $code = $this->sentCode('01711000000');
        $wrong = $code === '000000' ? '111111' : '000000';

        // Five wrong guesses and the code is gone, even the right one.
        foreach (range(1, 5) as $guess) {
            $this->post(route('portal.verify'), ['code' => $wrong])->assertSessionHasErrors('code');
        }
        $this->post(route('portal.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest('customer');

        // Three codes per number in 15 minutes.
        $this->post(route('portal.send'), ['login' => '01711000000'])->assertSessionDoesntHaveErrors();
        $this->post(route('portal.send'), ['login' => '01711000000'])->assertSessionDoesntHaveErrors();
        $this->post(route('portal.send'), ['login' => '01711000000'])->assertSessionHasErrors('login');
    }

    public function test_a_phone_on_several_connections_chooses_only_among_its_own()
    {
        $second = $this->customerOn('01711000000', ['code' => 'MRP-10002']);
        $stranger = $this->customerOn('01811000000', ['code' => 'MRP-10003']);

        $this->post(route('portal.send'), ['login' => '01711000000']);
        $this->post(route('portal.verify'), ['code' => $this->sentCode('01711000000')])->assertRedirect(route('portal.choose'));
        $this->get(route('portal.choose'))->assertInertia(fn ($page) => $page->has('accounts', 2));

        $this->post(route('portal.choose.store'), ['customer' => $stranger->id])->assertSessionHasErrors('customer');
        $this->assertGuest('customer');

        $this->post(route('portal.choose.store'), ['customer' => $second->id])->assertRedirect(route('portal.home'));
        $this->assertAuthenticatedAs($second, 'customer');
    }

    public function test_a_customer_sees_and_pays_only_their_own_bills()
    {
        $other = $this->customerOn('01811000000');
        $this->artisan('billing:invoice');
        [$mine, $theirs] = [Invoice::query()->where('customer_id', $this->customer->id)->sole(), Invoice::query()->where('customer_id', $other->id)->sole()];

        $this->actingAs($this->customer, 'customer');
        $this->get(route('portal.bills'))->assertInertia(fn ($page) => $page->has('invoices.data', 1)->where('invoices.data.0.id', $mine->id));
        $this->get(route('portal.home'))->assertInertia(fn ($page) => $page->where('due.id', $mine->id));

        $this->get(route('portal.bills.pay', $theirs))->assertNotFound();
        $link = $this->get(route('portal.bills.pay', $mine))->assertRedirect()->headers->get('Location');
        $this->get((string) $link)->assertOk()->assertInertia(fn ($page) => $page->component('pay/Invoice'));
    }

    public function test_a_customer_sets_their_router_password_after_an_sms_code_but_never_their_username()
    {
        app(SyncRadiusLogin::class)->handle($this->customer);
        $this->actingAs($this->customer, 'customer');
        $form = ['username' => 'rahim.home', 'password' => 'newpass99'];

        // Checked before any SMS goes out.
        $this->post(route('portal.router.code'), ['password' => 'onlyletters'])->assertSessionHasErrors('password');
        $this->customer->update(['pppoe_username' => 'rahim2027']);
        $this->post(route('portal.router.code'), ['password' => 'rahim2027'])->assertSessionHasErrors('password');
        $this->customer->update(['pppoe_username' => 'rahim']);
        Queue::assertNothingPushed();

        $this->post(route('portal.router.code'), $form)->assertRedirect(route('portal.router'));
        $code = $this->sentCode('01711000000');

        $this->put(route('portal.router.update'), $form)->assertSessionHasErrors('code');
        $this->put(route('portal.router.update'), [...$form, 'code' => $code])->assertSessionDoesntHaveErrors();

        // Only staff change the username, even if the form is made to send one.
        $this->assertSame(['rahim', 'newpass99'], [$this->customer->refresh()->pppoe_username, $this->customer->pppoe_password]);
        // RADIUS takes the new password at once, so the router can dial in with it.
        $this->assertSame(['rahim' => 'newpass99'], DB::table('radcheck')->where('attribute', 'Cleartext-Password')->pluck('value', 'username')->all());
        // Done by the customer, not by any staff member.
        $this->assertNull(AuditLog::query()->where('action', AuditAction::RouterLoginChanged)->sole()->user_id);
    }

    public function test_customers_without_a_router_login_cannot_set_one()
    {
        $dhcp = $this->customerOn('01811000000', ['connection_type' => ConnectionType::Dhcp, 'pppoe_username' => null, 'pppoe_password' => null, 'mac_address' => '3C:84:6A:12:AB:7F']);
        $this->actingAs($dhcp, 'customer');

        $this->get(route('portal.router'))->assertInertia(fn ($page) => $page->where('connection.pppoe', false));
        $this->post(route('portal.router.code'), ['password' => 'newpass99'])->assertForbidden();
    }

    public function test_a_payment_after_midnight_shows_the_companys_date()
    {
        $invoice = Invoice::query()->create(['customer_id' => $this->customer->id, 'period_start' => '2027-01-01', 'period_end' => '2027-02-01', 'due_at' => '2027-01-20', 'currency' => Currency::Bdt, 'subtotal' => 50000, 'vat' => 0, 'total' => 50000]);
        $invoice->forceFill(['status' => InvoiceStatus::Paid, 'paid_at' => CarbonImmutable::parse('2027-01-15 02:00', 'Asia/Dhaka')->utc()])->save();

        $this->actingAs($this->customer, 'customer')->get(route('portal.bills'))
            ->assertInertia(fn ($page) => $page->where('invoices.data.0.paid', '15 Jan 2027'));
    }

    /** @param  array<string, mixed>  $values */
    private function customerOn(string $phone, array $values = []): Customer
    {
        return Customer::factory()->create([
            'pop_id' => Pop::factory()->create()->id,
            'package_id' => Package::factory()->create(['price' => 100000])->id,
            'phone' => $phone,
            'expires_at' => '2027-02-01',
            ...$values,
        ]);
    }

    /** The code in the last SMS sent to the phone. */
    private function sentCode(string $phone): string
    {
        $job = Queue::pushed(DeliverSms::class, fn (DeliverSms $job) => $job->phone === $phone)->last();
        $this->assertNotNull($job);
        preg_match('/\b(\d{6})\b/', $job->text, $match);

        return $match[1];
    }
}
