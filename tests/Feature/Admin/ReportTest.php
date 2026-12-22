<?php

namespace Tests\Feature\Admin;

use App\Enums\Currency;
use App\Enums\CustomerStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentGateway;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Pop;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private Pop $here;

    private Pop $away;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->here, $this->away] = Pop::factory()->count(2)->sequence(['name' => 'A Here'], ['name' => 'B Away'])->create();
        $package = Package::factory()->create(['price' => 100000]);

        $this->travelTo(CarbonImmutable::parse('2026-11-10 10:00', 'Asia/Dhaka'));
        $old = $this->customer($this->here, $package, '=HYPERLINK("http://evil")');
        $gone = $this->customer($this->here, $package, 'Gone');
        $this->bill($old, 100000, '2026-11-15', paid: false);

        // 00:30 on 1 December in Dhaka is still November in UTC: it belongs to December.
        $this->travelTo(CarbonImmutable::parse('2026-12-01 00:30', 'Asia/Dhaka'));
        $new = $this->customer($this->away, $package, 'New');
        $this->bill($new, 80000, '2026-12-01', paid: true);
        $this->bill($old, 20000, '2027-01-05', paid: false);

        $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'Asia/Dhaka'));
        $gone->update(['status' => CustomerStatus::Closed]);
    }

    public function test_a_month_counts_by_the_companys_calendar_and_ages_unpaid_bills()
    {
        $this->actingAs($this->staffWithRole('Manager'))->get(route('admin.reports'))
            ->assertInertia(fn (AssertableInertia $page) => $page->component('admin/Reports')
                ->where('month', '2026-12')
                ->has('months', 12)
                ->where('totals', ['active' => 2, 'joined' => 1, 'left' => 1])
                ->where('money.billed', '৳1,000.00')
                ->where('money.paid_percent', 80)
                ->where('money.collected', '৳800.00')
                ->where('money.unpaid', '৳1,200.00')
                ->where('money.monthly_value', '৳2,000.00')
                ->where('money.average', '৳1,000.00')
                ->where('money.methods', [['method' => 'Cash', 'count' => 1, 'amount' => '৳800.00']])
                // Due 15 November is 37 days late; due 5 January is not due yet.
                ->where('money.ageing.0.amount', '৳200.00')
                ->where('money.ageing.1.count', 0)
                ->where('money.ageing.2.amount', '৳1,000.00')
                ->where('pops.0.money.unpaid', '৳1,200.00')
                ->where('pops.1.money', ['billed' => '৳800.00', 'paid_percent' => 100, 'collected' => '৳800.00', 'unpaid' => '৳0.00']));

        $this->get(route('admin.reports', ['month' => '2026-11']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('totals.joined', 2)->where('money.billed', '৳1,000.00')->where('money.collected', '৳0.00'));
        $this->get(route('admin.reports', ['month' => '2020-01']))->assertSessionHasErrors('month');
    }

    public function test_downloads_list_the_month_and_names_never_run_as_formulas()
    {
        $this->actingAs($this->staffWithRole('Billing officer'));

        $bills = $this->get(route('admin.reports.bills', '2026-12'))->assertOk()->streamedContent();
        $this->assertStringContainsString('800.00,0.00,800.00,BDT,Paid', $bills);
        $this->assertStringContainsString("\"'=HYPERLINK(", $bills);
        $this->assertCount(4, explode("\n", $bills)); // header, two bills, the last line's end

        $payments = $this->get(route('admin.reports.payments', '2026-12'))->assertOk()->streamedContent();
        $this->assertStringContainsString('"2026-12-01 00:30"', $payments);
        $this->get(route('admin.reports.payments', '1999-01'))->assertNotFound();
    }

    public function test_amounts_and_downloads_need_billing_and_no_reports_no_page()
    {
        $this->actingAs($this->staffWithRole('NOC engineer'));
        $this->get(route('admin.reports'))->assertInertia(fn (AssertableInertia $page) => $page->where('money', null)->where('pops.0.money', null)->where('totals.active', 2));
        $this->get(route('admin.reports.bills', '2026-12'))->assertForbidden();
        $this->get(route('admin.reports.payments', '2026-12'))->assertForbidden();

        $this->actingAs($this->staffWithRole('Support agent', $this->here->region));
        $this->get(route('admin.reports'))->assertForbidden();
    }

    public function test_a_regional_viewer_reports_only_their_region()
    {
        $viewer = $this->staffWithRole('Support agent', $this->here->region);
        $viewer->role?->update(['permissions' => ['reports' => 'view', 'billing' => 'view']]);

        $this->actingAs($viewer)->get(route('admin.reports'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('pops', 1)->where('totals', ['active' => 1, 'joined' => 0, 'left' => 1])->where('money.collected', '৳0.00'));
        $this->assertStringNotContainsString('New', $this->get(route('admin.reports.bills', '2026-12'))->streamedContent());
    }

    private function customer(Pop $pop, Package $package, string $name): Customer
    {
        return Customer::factory()->for($pop)->for($package)->create(['region_id' => $pop->region_id, 'name' => $name, 'status' => CustomerStatus::Active]);
    }

    private function bill(Customer $customer, int $total, string $due, bool $paid): void
    {
        $invoice = Invoice::query()->create([
            'customer_id' => $customer->id, 'period_start' => $due, 'period_end' => CarbonImmutable::parse($due)->addMonth(), 'due_at' => $due,
            'currency' => Currency::Bdt, 'subtotal' => $total, 'vat' => 0, 'total' => $total,
            'status' => $paid ? InvoiceStatus::Paid : InvoiceStatus::Unpaid,
        ]);

        if ($paid) {
            Payment::query()->create(['invoice_id' => $invoice->id, 'customer_id' => $customer->id, 'method' => PaymentGateway::Cash, 'amount' => $total, 'paid_at' => now()]);
        }
    }
}
