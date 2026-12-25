<?php

namespace Tests\Feature\Admin;

use App\Enums\ApprovalStatus;
use App\Enums\AuditAction;
use App\Enums\CheckoutStatus;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Checkout;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Pop;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $asker;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->actingAs($this->asker = $this->staffWithRole('Manager'));
    }

    public function test_a_new_price_waits_for_someone_else_while_the_rest_is_saved()
    {
        $package = Package::factory()->create(['price' => 100000, 'reseller_price' => null]);
        $other = $this->staffWithRole('Manager');

        $this->savePrice($package, '1200', ['download_mbps' => '50'])->assertSessionHasNoErrors();

        $this->assertSame([100000, 50000], [$package->refresh()->price, $package->download_kbps]);
        $approval = Approval::query()->sole();
        $this->get(route('admin.packages.edit', $package))->assertInertia(fn ($page) => $page->where('waitingPrice', ['now' => '৳1,000.00', 'new' => '৳1,200.00', 'by' => $this->asker->name]));

        // Not by the person who asked, nor by staff who may only look at packages.
        $this->post(route('admin.approvals.approve', $approval))->assertForbidden();
        $this->actingAs($this->staffWithRole('Billing officer'));
        $this->post(route('admin.approvals.approve', $approval))->assertForbidden();
        $this->post(route('admin.approvals.decline', $approval))->assertForbidden();
        $this->get(route('admin.approvals'))->assertForbidden();
        $this->assertSame(100000, $package->refresh()->price);

        $this->actingAs($other)->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('attention.0.title', '1 request waiting for approval'));
        $this->get(route('admin.approvals'))->assertInertia(fn ($page) => $page
            ->where('waiting.data.0.changes', [['label' => 'Price', 'from' => '৳1,000', 'to' => '৳1,200', 'note' => '৳200 more a month']])
            ->where('waiting.data.0.can_approve', true)
            ->where('toAnswer', 1)
            ->where('answered.data', []));
        $this->post(route('admin.approvals.approve', $approval))->assertSessionHasNoErrors();

        $this->assertSame(120000, $package->refresh()->price);
        $this->assertSame([ApprovalStatus::Approved, $other->id], [$approval->refresh()->status, $approval->decided_by]);
        $log = AuditLog::query()->where('action', AuditAction::ApprovalGranted)->sole();
        $this->assertSame([$other->id, 100000, 120000, $this->asker->name], [$log->user_id, $log->before['price'], $log->after['price'], $log->after['asked_by']]);
    }

    public function test_a_replaced_or_answered_request_cannot_be_approved()
    {
        $package = Package::factory()->create(['price' => 100000, 'reseller_price' => null]);
        $other = $this->staffWithRole('Manager');

        $this->savePrice($package, '1200');
        $this->savePrice($package, '1200');
        $first = Approval::query()->sole();
        // Saving something else does not touch the request.
        $this->savePrice($package, '1000');
        $this->assertSame(ApprovalStatus::Waiting, $first->refresh()->status);
        $this->savePrice($package, '10');

        $this->actingAs($other)->post(route('admin.approvals.approve', $first))->assertSessionHasErrors('approval');
        $this->assertSame(100000, $package->refresh()->price);

        $second = Approval::query()->latest('id')->first();
        $this->post(route('admin.approvals.decline', $second))->assertSessionHasNoErrors();
        $this->post(route('admin.approvals.approve', $second))->assertSessionHasErrors('approval');

        $this->actingAs($this->asker);
        $this->savePrice($package, '900');
        $this->post(route('admin.approvals.decline', Approval::query()->latest('id')->first()));

        $this->assertSame([ApprovalStatus::Withdrawn, ApprovalStatus::Declined, ApprovalStatus::Withdrawn], Approval::query()->orderBy('id')->pluck('status')->all());

        // Answered requests leave the waiting cards and can be filtered.
        $this->get(route('admin.approvals'))->assertInertia(fn ($page) => $page->has('waiting.data', 0)->where('toAnswer', 0)->has('answered.data', 3)->where('answered.data.0.decided_by', 'You'));
        $this->get(route('admin.approvals', ['status' => 'declined']))->assertInertia(fn ($page) => $page->has('answered.data', 1)->where('answered.data.0.id', $second->id)->where('answered.data.0.decided_by', $other->name));
        $this->get(route('admin.approvals', ['status' => 'waiting']))->assertSessionHasErrors('status');
        $this->assertSame(100000, $package->refresh()->price);
    }

    public function test_the_only_person_who_could_approve_is_not_locked_out()
    {
        $package = Package::factory()->create(['price' => 100000, 'reseller_price' => null]);
        $this->staffWithRole('Billing officer');
        $this->staffWithRole('Manager')->forceFill(['is_active' => false])->save();

        $this->savePrice($package, '1200');

        $this->assertSame(120000, $package->refresh()->price);
        $this->assertTrue(AuditLog::query()->where('action', AuditAction::ApprovalNotNeeded)->exists());
    }

    public function test_a_large_refund_is_recorded_only_after_a_second_person_agrees()
    {
        $checkout = $this->refundDue(500001);
        $other = $this->staffWithRole('Manager');
        $refund = route('admin.checkouts.refund', $checkout);

        $this->post($refund, ['reference' => 'RF1'])->assertSessionHasErrors('reference');
        $this->post(route('admin.checkouts.refund-approval', $checkout))->assertSessionHasNoErrors();
        $this->post($refund, ['reference' => 'RF1'])->assertSessionHasErrors('reference');
        $this->get(route('admin.billing'))->assertInertia(fn ($page) => $page->where('refunds.0.approval', ['status' => 'waiting', 'by' => $this->asker->name]));

        // Refund rights in another region do not reach this customer.
        $regional = Role::factory()->with(['refunds' => 'manage', 'customers' => 'view'])->create(['scope' => 'region']);
        $this->actingAs(User::factory()->staff($regional, Region::factory()->create())->create())
            ->post(route('admin.approvals.approve', Approval::query()->sole()))->assertForbidden();

        $this->actingAs($other)->post(route('admin.approvals.approve', Approval::query()->sole()))->assertSessionHasNoErrors();
        $this->assertSame(CheckoutStatus::RefundDue, $checkout->refresh()->status);

        $this->actingAs($this->asker)->post($refund, ['reference' => 'RF1'])->assertSessionHasNoErrors();
        $this->assertSame(CheckoutStatus::Refunded, $checkout->refresh()->status);
    }

    public function test_a_refund_at_the_limit_needs_no_second_person()
    {
        $checkout = $this->refundDue(500000);
        $this->staffWithRole('Manager');

        $this->post(route('admin.checkouts.refund-approval', $checkout))->assertNotFound();
        $this->post(route('admin.checkouts.refund', $checkout), ['reference' => 'RF1'])->assertSessionHasNoErrors();

        $this->assertSame(CheckoutStatus::Refunded, $checkout->refresh()->status);
    }

    /** @param  array<string, string>  $values */
    private function savePrice(Package $package, string $price, array $values = [])
    {
        return $this->put(route('admin.packages.update', $package), [
            'name' => $package->name, 'type' => 'home', 'status' => 'active', 'download_mbps' => '20', 'upload_mbps' => '20',
            'night_boost' => '0', 'price' => $price, 'self_upgrade' => '1', ...$values,
        ]);
    }

    private function refundDue(int $amount): Checkout
    {
        $customer = Customer::factory()->create(['pop_id' => Pop::factory()->create()->id, 'package_id' => Package::factory()->create(['price' => $amount])->id]);
        $invoice = Invoice::query()->create([
            'customer_id' => $customer->id, 'period_start' => now(), 'period_end' => now()->addMonth(), 'due_at' => now(), 'status' => 'unpaid', 'currency' => 'BDT', 'subtotal' => $amount, 'vat' => 0, 'total' => $amount,
        ]);

        return Checkout::query()->create([
            'reference' => 'ref', 'invoice_id' => $invoice->id, 'customer_id' => $customer->id, 'gateway' => 'bkash', 'amount' => $amount,
            'currency' => 'BDT', 'status' => CheckoutStatus::RefundDue, 'gateway_payment_id' => 'PAY1', 'gateway_txn_id' => 'bkash:TRX1',
        ]);
    }
}
