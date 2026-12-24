<?php

namespace Tests\Feature\Billing;

use App\Actions\StaticIps\AssignStaticIp;
use App\Actions\StaticIps\ReleaseStaticIp;
use App\Enums\AuditAction;
use App\Enums\BillingCycle;
use App\Enums\CustomerStatus;
use App\Enums\InvoiceStatus;
use App\Enums\LineKind;
use App\Enums\SettingGroup;
use App\Jobs\DeliverSms;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\IpBlock;
use App\Models\Package;
use App\Models\Pop;
use App\Models\Router;
use App\Support\BillDocument;
use App\Support\BillingCalendar;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Money: periods end on the 1st (the default billing day), and January has 31 days,
 * so 10 days of a ৳1,000 package is 100000 × 10 / 31 = 32258 paisa.
 */
class BillingTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2027-01-22 10:00', 'Asia/Dhaka'));
        $this->pop = Pop::factory()->create();
        $this->package = Package::factory()->create(['name' => 'Home 20M', 'price' => 100000]);
    }

    public function test_a_first_bill_covers_only_the_days_to_the_billing_day_with_vat_and_is_issued_once()
    {
        app(Settings::class)->put(SettingGroup::Tax, ['vat_enabled' => true, 'vat_rate' => 1500, 'prices_include_vat' => false]);
        $customer = $this->customer();
        $this->staticIp($customer, 30000);
        $this->customer(['status' => CustomerStatus::Pending]);
        $this->customer(['expires_at' => '2027-03-01']);

        $this->artisan('billing:invoice')->assertSuccessful();
        $this->artisan('billing:invoice')->assertSuccessful();

        $invoice = Invoice::query()->sole();
        $this->assertSame($customer->id, $invoice->customer_id);
        $this->assertSame(['2027-01-22', '2027-02-01', '2027-01-22'], [$invoice->period_start->toDateString(), $invoice->period_end->toDateString(), $invoice->due_at->toDateString()]);
        $this->assertSame([32258, 9677], $invoice->lines()->orderBy('id')->pluck('amount')->all());
        $this->assertSame([41935, 6290, 48225], [$invoice->subtotal, $invoice->vat, $invoice->total]);
        $this->assertSame('INV-2701-'.str_pad((string) $invoice->id, 6, '0', STR_PAD_LEFT), $invoice->number);
    }

    public function test_prices_that_include_vat_keep_the_total_and_an_anniversary_cycle_bills_a_whole_month()
    {
        $settings = app(Settings::class);
        $settings->put(SettingGroup::Tax, ['vat_enabled' => true, 'vat_rate' => 1500, 'prices_include_vat' => true]);
        $settings->put(SettingGroup::Billing, ['cycle' => BillingCycle::Anniversary->value]);
        $this->customer();

        $this->artisan('billing:invoice');

        $invoice = Invoice::query()->sole();
        $this->assertSame('2027-02-22', $invoice->period_end->toDateString());
        // 100000 × 15 / 115 = 13043.48
        $this->assertSame([100000, 13043, 100000], [$invoice->subtotal, $invoice->vat, $invoice->total]);

        // The tax number is printed only on a bill that has VAT.
        $settings->put(SettingGroup::Tax, ['vat_registration_no' => '000111222-0101']);
        $this->assertSame('000111222-0101', app(BillDocument::class)->for($invoice)['company']['vat_number']);
        $this->assertNull(app(BillDocument::class)->for($invoice->fill(['vat' => 0]))['company']['vat_number']);
    }

    public function test_cash_moves_paid_time_to_the_end_of_the_period_and_the_next_bill_goes_out_5_days_before()
    {
        $customer = $this->customer();
        $this->artisan('billing:invoice');
        $invoice = Invoice::query()->sole();
        $collector = $this->staffWithRole('Cash collector', $this->pop->region);

        $this->actingAs($collector)->get(route('admin.invoices.show', $invoice))->assertOk();
        $this->actingAs($collector)
            ->post(route('admin.invoices.pay', $invoice), ['reference' => 'R-1001'])
            ->assertSessionHasNoErrors();
        $this->actingAs($collector)
            ->post(route('admin.invoices.pay', $invoice))
            ->assertSessionHasErrors('invoice');

        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);
        $this->assertSame('2027-02-01', $customer->refresh()->expires_at?->toDateString());
        $this->assertSame(1, $invoice->payments()->count());
        $this->assertSame(['amount' => 32258, 'paid_until' => '2027-02-01'], array_intersect_key(
            AuditLog::query()->where('action', AuditAction::PaymentRecorded)->sole()->after,
            array_flip(['amount', 'paid_until']),
        ));

        $this->travelTo(CarbonImmutable::parse('2027-01-26 10:00', 'Asia/Dhaka'));
        $this->artisan('billing:invoice');
        $this->assertSame(1, Invoice::query()->count());

        $this->travelTo(CarbonImmutable::parse('2027-01-27 10:00', 'Asia/Dhaka'));
        $this->artisan('billing:invoice');
        $next = Invoice::query()->latest('id')->firstOrFail();
        $this->assertSame(['2027-02-01', '2027-03-01', 100000], [$next->period_start->toDateString(), $next->period_end->toDateString(), $next->total]);
    }

    public function test_a_static_ip_or_upgrade_mid_period_is_charged_for_the_days_left_and_a_release_is_credited()
    {
        $customer = $this->customer(['expires_at' => '2027-02-01']);
        $faster = Package::factory()->create(['price' => 150000]);
        $block = IpBlock::factory()->create(['router_id' => Router::factory()->create(['pop_id' => $this->pop->id])->id]);

        $staticIp = app(AssignStaticIp::class)->handle($customer, $block, null, 30000);
        $this->actingAs($this->staffWithRole('Manager'))
            ->put(route('admin.customers.update', $customer), $this->form($customer, ['package_id' => $faster->id]))
            ->assertSessionHasNoErrors();
        $this->actingAs($this->staffWithRole('Manager'))
            ->put(route('admin.customers.update', $customer), $this->form($customer, ['package_id' => $this->package->id, 'reason' => 'Back to old plan']))
            ->assertSessionHasNoErrors();

        $this->travelTo(CarbonImmutable::parse('2027-01-25 10:00', 'Asia/Dhaka'));
        app(ReleaseStaticIp::class)->handle($staticIp->refresh());

        // Static IP 10 days, upgrade 10 days (the move back gives nothing back), released with 7 days left.
        $this->assertSame([9677, 16129, -6774], InvoiceLine::query()->orderBy('id')->pluck('amount')->all());

        $this->travelTo(CarbonImmutable::parse('2027-01-27 10:00', 'Asia/Dhaka'));
        $this->artisan('billing:invoice');

        $invoice = Invoice::query()->sole();
        $this->assertSame(100000 + 9677 + 16129 - 6774, $invoice->total);
        $this->assertSame(0, InvoiceLine::query()->whereNull('invoice_id')->count());
    }

    public function test_credit_larger_than_the_bill_pays_it_and_the_rest_waits_for_the_next_one()
    {
        $customer = $this->customer(['expires_at' => '2027-02-01']);
        InvoiceLine::query()->create(['customer_id' => $customer->id, 'kind' => LineKind::StaticIp, 'description' => 'Static IP released', 'amount' => -150000]);

        $this->travelTo(CarbonImmutable::parse('2027-01-27 10:00', 'Asia/Dhaka'));
        $this->artisan('billing:invoice');

        $bill = Invoice::query()->sole();
        $this->assertSame([0, 0, InvoiceStatus::Paid], [$bill->subtotal, $bill->total, $bill->status]);
        $this->assertSame('2027-03-01', $customer->refresh()->expires_at?->toDateString());
        $this->assertSame([-50000], InvoiceLine::query()->whereNull('invoice_id')->pluck('amount')->all());
        Queue::assertNotPushed(DeliverSms::class);

        $this->travelTo(CarbonImmutable::parse('2027-02-24 10:00', 'Asia/Dhaka'));
        $this->artisan('billing:invoice');

        $next = Invoice::query()->latest('id')->firstOrFail();
        $this->assertSame([50000, InvoiceStatus::Unpaid], [$next->total, $next->status]);
    }

    public function test_a_customer_new_from_another_system_starts_from_their_paid_date()
    {
        $manager = $this->staffWithRole('Manager');

        $this->actingAs($manager)
            ->post(route('admin.customers.store'), [...$this->form(), 'paid_until' => '2027-02-10'])
            ->assertSessionHasNoErrors();
        $customer = Customer::query()->sole();
        $this->assertSame('2027-02-10', $customer->expires_at?->toDateString());

        $this->actingAs($manager)
            ->put(route('admin.customers.update', $customer), $this->form($customer, ['paid_until' => '2027-12-01']))
            ->assertSessionHasErrors('paid_until');
    }

    public function test_only_billing_staff_in_the_customers_region_see_bills()
    {
        $customer = $this->customer();
        $this->artisan('billing:invoice');
        $invoice = Invoice::query()->sole();

        $this->actingAs($this->staffWithRole('Billing officer'))
            ->get(route('admin.billing'))
            ->assertInertia(fn ($page) => $page->where('counts.unpaid', 1)->where('invoices.data.0.customer.id', $customer->id));
        $this->actingAs($this->staffWithRole('Billing officer'))
            ->get(route('admin.billing', ['status' => 'paid']))
            ->assertInertia(fn ($page) => $page->has('invoices.data', 0));

        $elsewhere = $this->staffWithRole('Cash collector', Pop::factory()->create()->region);
        $this->actingAs($elsewhere)->get(route('admin.billing'))->assertInertia(fn ($page) => $page->where('counts.unpaid', 0));
        $this->actingAs($elsewhere)->get(route('admin.invoices.show', $invoice))->assertForbidden();
        $this->actingAs($elsewhere)->post(route('admin.invoices.pay', $invoice))->assertForbidden();

        $support = $this->staffWithRole('Support agent', $this->pop->region);
        // Support agents can look up a bill but not take money.
        $this->actingAs($support)->get(route('admin.invoices.show', $invoice))->assertInertia(fn ($page) => $page->where('canPay', false));
        $this->actingAs($support)->post(route('admin.invoices.pay', $invoice))->assertForbidden();
        $this->actingAs($this->staffWithRole('Field technician', $this->pop->region))->get(route('admin.billing'))->assertForbidden();
        $this->assertSame(InvoiceStatus::Unpaid, $invoice->refresh()->status);
    }

    public function test_the_list_starts_with_the_bills_that_are_late_the_longest()
    {
        $bill = function (string $due, array $customer = []): Invoice {
            $customer = $this->customer($customer);

            return Invoice::query()->create([
                'customer_id' => $customer->id, 'number' => sprintf('INV-2601-%06d', $customer->id), 'period_start' => $due, 'period_end' => CarbonImmutable::parse($due)->addMonth(),
                'due_at' => $due, 'status' => InvoiceStatus::Unpaid, 'currency' => 'BDT', 'subtotal' => 100000, 'vat' => 0, 'total' => 100000,
            ]);
        };
        $today = app(BillingCalendar::class)->today();
        $soon = $bill($today->addDays(2)->toDateString());
        $late = $bill($today->subDays(9)->toDateString(), ['status' => CustomerStatus::Suspended]);
        $now = $bill($today->toDateString());
        $collector = $this->staffWithRole('Cash collector', $this->pop->region);
        $ids = fn (array $query, array $expected) => $this->get(route('admin.billing', $query))->assertOk()
            ->assertInertia(fn ($page) => $page->where('invoices.data', fn ($rows) => $rows->pluck('id')->all() === $expected));

        $this->actingAs($collector)->get(route('admin.billing'))->assertInertia(fn ($page) => $page
            ->where('filters.status', 'unpaid')
            ->where('invoices.data', fn ($rows) => $rows->pluck('id')->all() === [$late->id, $now->id, $soon->id] && $rows->pluck('days_late')->all() === [9, 0, -2])
            ->where('invoices.data.0.customer.status.label', 'Suspended')
            ->where('invoices.data.1.customer.status', null)
            ->where('stats.unpaid', '৳3,000')->where('stats.overdue', '৳1,000')->where('stats.not_late', '৳2,000')
            ->where('counts', ['unpaid' => 3, 'overdue' => 1, 'paid' => 0, 'all' => 3])
            ->where('canPay', true));

        $this->from(route('admin.billing'))->post(route('admin.invoices.pay', $late), ['reference' => 'R-7'])->assertRedirect(route('admin.billing'));
        $ids([], [$now->id, $soon->id]);
        $ids(['status' => 'overdue'], []);
        $ids(['status' => 'all'], [$now->id, $late->id, $soon->id]);
        $ids(['status' => 'paid'], [$late->id]);
        $this->get(route('admin.billing', ['status' => 'paid']))->assertInertia(fn ($page) => $page->where('invoices.data.0.paid', ['at' => $today->format('j M Y'), 'method' => 'Cash']));

        // A bill number finds the bill, but never one from another region.
        $ids(['status' => 'all', 'search' => $soon->number], [$soon->id]);
        $this->actingAs($this->staffWithRole('Cash collector', Pop::factory()->create()->region));
        $ids(['status' => 'all', 'search' => $soon->number], []);

        $this->actingAs($this->staffWithRole('Support agent', $this->pop->region))->get(route('admin.billing'))->assertInertia(fn ($page) => $page->where('canPay', false));
    }

    public function test_cash_can_be_recorded_until_it_is_switched_off()
    {
        $this->customer();
        $this->artisan('billing:invoice');
        $invoice = Invoice::query()->sole();
        $owner = $this->staffWithRole('Owner');

        // On without ever being saved, so a new install can take cash.
        $this->actingAs($owner)->get(route('admin.invoices.show', $invoice))->assertInertia(fn ($page) => $page->where('canPay', true));

        $this->put(route('admin.settings.payment-methods.update', 'cash'), ['enabled' => false, 'mode' => 'sandbox'])->assertSessionHasNoErrors();

        $this->get(route('admin.invoices.show', $invoice))->assertInertia(fn ($page) => $page->where('canPay', false));
        $this->post(route('admin.invoices.pay', $invoice))->assertForbidden();
        $this->assertSame(InvoiceStatus::Unpaid, $invoice->refresh()->status);
    }

    /** @param  array<string, mixed>  $attributes */
    private function customer(array $attributes = []): Customer
    {
        return Customer::factory()->create(['pop_id' => $this->pop->id, 'package_id' => $this->package->id, ...$attributes]);
    }

    private function staticIp(Customer $customer, int $price): void
    {
        $block = IpBlock::factory()->create(['router_id' => Router::factory()->create(['pop_id' => $this->pop->id])->id]);
        $customer->staticIp()->create(['ip_block_id' => $block->id, 'ip' => '203.0.113.5', 'price' => $price, 'assigned_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(?Customer $customer = null, array $overrides = []): array
    {
        return [
            'name' => $customer->name ?? 'Rahim Uddin',
            'phone' => $customer->phone ?? '01711000000',
            'address' => $customer->address ?? 'House 12, Mirpur 10',
            'pop_id' => $this->pop->id,
            'package_id' => $customer->package_id ?? $this->package->id,
            'status' => 'active',
            'connection_type' => 'pppoe',
            'pppoe_username' => $customer->pppoe_username ?? 'rahim',
            'pppoe_password' => '',
            'nid' => '',
            ...$overrides,
        ];
    }
}
