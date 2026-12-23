<?php

namespace Tests\Feature\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentGateway;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\User;
use App\Models\WalletEntry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WalletTest extends TestCase
{
    use RefreshDatabase;

    private User $reseller;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2027-01-01 10:00', 'Asia/Dhaka'));
        $this->reseller = $this->staffWithRole('Reseller');
        $package = Package::factory()->create(['price' => 100000, 'reseller_price' => 80000]);
        Customer::factory()->count(2)->create(['package_id' => $package->id, 'reseller_id' => $this->reseller->id]);
        $this->artisan('billing:invoice');
    }

    public function test_a_reseller_pays_bills_at_their_price_and_never_with_money_they_do_not_have()
    {
        [$first, $second] = Invoice::query()->orderBy('id')->get()->all();
        $billing = $this->staffWithRole('Billing officer');
        $topUp = ['type' => 'top_up', 'amount' => '1000', 'reference' => 'R-1'];

        $this->actingAs($this->reseller)->post(route('admin.wallets.store', $this->reseller), $topUp)->assertForbidden();
        $this->actingAs($billing)->post(route('admin.wallets.store', $billing), $topUp)->assertForbidden();
        $this->post(route('admin.wallets.store', $this->reseller), $topUp)->assertSessionHasNoErrors();
        $this->post(route('admin.wallets.store', $this->reseller), $topUp)->assertSessionHasErrors('reference');
        $this->post(route('admin.invoices.pay-from-wallet', $first))->assertForbidden();

        $this->actingAs($this->reseller)->get(route('admin.invoices.show', $first))
            ->assertInertia(fn ($page) => $page->where('wallet.enough', true)->where('wallet.cost', '৳800.00')->where('canPay', false));
        $this->post(route('admin.invoices.pay-from-wallet', $first))->assertSessionHasNoErrors();
        $this->assertSame(20000, WalletEntry::balance($this->reseller->id));
        $this->post(route('admin.invoices.pay-from-wallet', $first))->assertSessionHasErrors('invoice');
        $this->post(route('admin.invoices.pay-from-wallet', $second))->assertSessionHasErrors('invoice');

        $this->assertSame([InvoiceStatus::Paid, InvoiceStatus::Unpaid], [$first->refresh()->status, $second->refresh()->status]);
        $this->assertSame(20000, WalletEntry::balance($this->reseller->id));
        $this->assertDatabaseHas('payments', ['invoice_id' => $first->id, 'method' => PaymentGateway::Wallet->value, 'amount' => 100000]);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_a_customer_who_pays_us_earns_their_reseller_the_margin_once()
    {
        $invoice = Invoice::query()->firstOrFail();
        $billing = $this->staffWithRole('Billing officer');

        $this->actingAs($billing)->post(route('admin.invoices.pay', $invoice))->assertSessionHasNoErrors();
        $this->post(route('admin.invoices.pay', $invoice))->assertSessionHasErrors('invoice');
        $this->assertSame(20000, WalletEntry::balance($this->reseller->id));

        $this->post(route('admin.wallets.store', $this->reseller), ['type' => 'take_out', 'amount' => '200', 'note' => 'Paid out in cash'])->assertSessionHasNoErrors();
        $this->assertSame(0, WalletEntry::balance($this->reseller->id));
        $this->get(route('admin.wallets.show', $this->reseller))->assertInertia(fn ($page) => $page->where('stats.earned', '৳200.00')->where('stats.to_pay', '৳800.00')->has('entries.data', 2));
    }

    public function test_a_wallet_is_seen_by_its_reseller_and_company_wide_billing_staff_only()
    {
        $other = $this->staffWithRole('Reseller');
        $customer = Customer::query()->firstOrFail();

        $this->actingAs($other)->get(route('admin.wallets'))->assertRedirect(route('admin.wallets.show', $other));
        $this->get(route('admin.wallets.show', $this->reseller))->assertForbidden();
        $this->post(route('admin.invoices.pay-from-wallet', Invoice::query()->firstOrFail()))->assertForbidden();
        $this->actingAs($this->staffWithRole('Cash collector', $customer->region))->get(route('admin.wallets'))->assertForbidden();
        $this->actingAs($this->staffWithRole('Billing officer'))->get(route('admin.wallets'))->assertInertia(fn ($page) => $page->has('resellers.data', 2));
    }

    public function test_the_wallet_is_not_a_payment_method_anyone_can_turn_on()
    {
        $this->actingAs($this->staffWithRole('Owner'))->put(route('admin.settings.payment-methods.update', 'wallet'), ['enabled' => true, 'mode' => 'live'])->assertNotFound();
    }
}
