<?php

namespace Tests\Feature\Customers;

use App\Enums\ApprovalAction;
use App\Enums\AuditAction;
use App\Enums\CustomerStatus;
use App\Enums\PackageStatus;
use App\Jobs\UpdateLiveSessions;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Package;
use App\Models\Pop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MoveCustomersTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    private Package $old;

    private Package $new;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake([UpdateLiveSessions::class]);
        $this->pop = Pop::factory()->create(['name' => 'Mirpur']);
        $this->old = Package::factory()->create(['name' => 'Old 10M', 'price' => 50_000]);
        $this->new = Package::factory()->create(['name' => 'New 20M', 'price' => 80_000, 'download_kbps' => 20_000]);
    }

    public function test_customers_move_with_their_speed_and_pay_the_new_price_only_from_the_next_bill()
    {
        [$active, $suspended] = [...$this->customers(1, ['expires_at' => now()->addDays(20)]), ...$this->customers(1, ['status' => CustomerStatus::Suspended])];
        $other = Customer::factory()->create(['pop_id' => $this->pop->id, 'package_id' => Package::factory()->create()->id]);
        $elsewhere = Customer::factory()->create(['pop_id' => Pop::factory()->create()->id, 'package_id' => $this->old->id]);
        $this->new->regions()->sync([$this->pop->region_id]);
        $manager = $this->staffWithRole('Manager');

        $this->actingAs($manager)->get(route('admin.packages.edit', $this->old))->assertInertia(fn ($page) => $page
            ->where('move.customers', 3)
            ->where('move.packages', fn ($packages) => collect($packages)->firstWhere('value', (string) $this->new->id)['customers'] === 2));
        $this->move(['reason' => ''])->assertSessionHasErrors('reason');
        $this->move()->assertSessionHasNoErrors();

        $this->assertSame([$this->new->id, $this->new->id], [$active->refresh()->package_id, $suspended->refresh()->package_id]);
        $this->assertSame(CustomerStatus::Suspended, $suspended->status);
        // Not offered in their region, or not on the old package.
        $this->assertSame($this->old->id, $elsewhere->refresh()->package_id);
        $this->assertNotSame($this->new->id, $other->refresh()->package_id);
        $this->assertStringContainsString('20M', (string) \DB::table('radreply')->where('customer_id', $active->id)->where('attribute', 'Mikrotik-Rate-Limit')->value('value'));
        $this->assertSame([0, 0], [InvoiceLine::query()->count(), Invoice::query()->count()]);
        $log = AuditLog::query()->where('action', AuditAction::CustomerUpdated)->where('subject_id', $active->id)->sole();
        $this->assertSame([$manager->id, 'Old 10M', 'New 20M', 'Old package ends'], [$log->user_id, $log->before['package'], $log->after['package'], $log->after['reason']]);

        $this->move()->assertSessionHasErrors('package_id');
    }

    public function test_more_than_fifty_wait_for_a_second_person_and_do_not_replace_a_waiting_price()
    {
        $customers = $this->customers(51);
        $asker = $this->staffWithRole('Manager');
        $approver = $this->staffWithRole('Manager');
        $price = Approval::query()->create([
            'action' => ApprovalAction::PriceChange, 'subject_type' => $this->old->getMorphClass(), 'subject_id' => $this->old->id,
            'before' => ['price' => 50_000, 'reseller_price' => null], 'after' => ['price' => 60_000, 'reseller_price' => null], 'status' => 'waiting', 'requested_by' => $approver->id,
        ]);

        $this->actingAs($asker);
        $this->move()->assertSessionHasNoErrors();

        $this->assertSame(51, $this->old->customers()->count());
        $this->assertSame('waiting', $price->refresh()->status->value);
        $approval = Approval::query()->where('action', ApprovalAction::BulkMove)->sole();
        $this->post(route('admin.approvals.approve', $approval))->assertForbidden();
        $this->get(route('admin.packages.edit', $this->old))->assertInertia(fn ($page) => $page
            ->where('waitingPrice.by', $approver->name)
            ->where('move.waiting', fn (string $text) => str_contains($text, '51 customers to New 20M')));
        $this->get(route('admin.approvals'))->assertInertia(fn ($page) => $page
            ->where('approvals.data.0.subject', '51 customers')
            ->where('approvals.data.0.changes.0', ['label' => 'Package', 'from' => 'Old 10M', 'to' => 'New 20M']));

        // One changes package while it waits: they keep what they chose.
        $chosen = Package::factory()->create();
        $customers[0]->forceFill(['package_id' => $chosen->id])->save();
        $this->actingAs($approver)->post(route('admin.approvals.approve', $approval))->assertSessionHasNoErrors();

        $this->assertSame([0, 50], [$this->old->customers()->count(), $this->new->customers()->count()]);
        $this->assertSame($chosen->id, $customers[0]->refresh()->package_id);
        $this->assertSame([], array_intersect(['ids', 'from_id', 'to_id'], array_keys(AuditLog::query()->where('action', AuditAction::ApprovalGranted)->sole()->after)));
    }

    public function test_it_needs_both_permissions_and_a_package_that_takes_customers()
    {
        $this->customers(1);

        foreach (['Support agent', 'NOC engineer', 'Billing officer', 'Reseller'] as $role) {
            $this->actingAs($this->staffWithRole($role));
            $this->move()->assertForbidden();
        }

        $this->actingAs($this->staffWithRole('Manager'));
        $this->move(['package_id' => $this->old->id])->assertSessionHasErrors('package_id');
        $this->new->update(['status' => PackageStatus::Archived]);
        $this->move()->assertSessionHasErrors('package_id');

        $this->assertSame(1, $this->old->customers()->count());
    }

    /** @param  array<string, mixed>  $values */
    private function move(array $values = []): TestResponse
    {
        return $this->post(route('admin.packages.move', $this->old), ['package_id' => $this->new->id, 'reason' => 'Old package ends', ...$values]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<int, Customer>
     */
    private function customers(int $count, array $attributes = []): array
    {
        return Customer::factory()->count($count)->create(['pop_id' => $this->pop->id, 'package_id' => $this->old->id, ...$attributes])->all();
    }
}
