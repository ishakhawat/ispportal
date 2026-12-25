<?php

namespace Tests\Feature\Customers;

use App\Enums\ApprovalStatus;
use App\Enums\AuditAction;
use App\Enums\CustomerStatus;
use App\Jobs\ChangeCustomers;
use App\Jobs\DeliverSms;
use App\Jobs\UpdateLiveSessions;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Package;
use App\Models\Pop;
use App\Models\Region;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BulkChangeTest extends TestCase
{
    use RefreshDatabase;

    private Pop $pop;

    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake([UpdateLiveSessions::class]);
        $this->pop = Pop::factory()->create(['name' => 'Mirpur']);
        $this->package = Package::factory()->create();
    }

    public function test_ticked_customers_are_suspended_at_once_and_only_those_staff_may_touch()
    {
        [$first, $second, $untouched] = $this->customers(3);
        [$closed] = $this->customers(1, ['status' => CustomerStatus::Closed]);
        $elsewhere = Customer::factory()->create(['pop_id' => Pop::factory()->create()->id, 'package_id' => $this->package->id]);
        $agent = $this->staffWithRole('Support agent', $this->pop->region);
        $ids = [$first->id, $second->id, $closed->id, $elsewhere->id];

        $this->actingAs($agent)->post(route('admin.customers.bulk', 'bulk_suspend'), ['ids' => $ids])->assertSessionHasErrors('reason');
        $this->post(route('admin.customers.bulk', 'bulk_suspend'), ['ids' => $ids, 'reason' => 'Illegal sharing'])->assertSessionHasNoErrors();

        $status = fn (Customer $customer) => $customer->refresh()->status;
        $this->assertSame([CustomerStatus::Suspended, CustomerStatus::Suspended], [$status($first), $status($second)]);
        $this->assertSame([CustomerStatus::Active, CustomerStatus::Closed, CustomerStatus::Active], [$status($untouched), $status($closed), $status($elsewhere)]);
        // A payment must not undo what staff decided.
        $this->assertFalse($first->suspended_unpaid);
        $this->assertDatabaseHas('radreply', ['customer_id' => $first->id, 'attribute' => 'Mikrotik-Address-List', 'value' => 'unpaid']);
        $log = AuditLog::query()->where('action', AuditAction::CustomerUpdated)->where('subject_id', $first->id)->sole();
        $this->assertSame([$agent->id, 'Illegal sharing'], [$log->user_id, $log->after['reason']]);

        $this->post(route('admin.customers.bulk', 'bulk_suspend'), ['ids' => $ids, 'reason' => 'Again'])->assertSessionHasErrors('ids');
    }

    public function test_more_than_fifty_wait_for_a_second_person_who_gets_exactly_those_asked_for()
    {
        $this->customers(51);
        $asker = $this->staffWithRole('Support agent', $this->pop->region);
        $manager = $this->staffWithRole('Manager');

        $this->actingAs($asker)->get(route('admin.customers.index', ['pop' => $this->pop->id]))->assertInertia(fn ($page) => $page->where('bulk.bulk_suspend', 51));
        $this->post(route('admin.customers.bulk', 'bulk_suspend'), ['all' => '1', 'pop' => $this->pop->id, 'reason' => 'Area closed'])->assertSessionHasNoErrors();

        $this->assertSame(0, Customer::query()->where('status', CustomerStatus::Suspended)->count());
        $approval = Approval::query()->sole();
        $this->assertSame([51, 'Mirpur (51)'], [$approval->after['customers'], $approval->after['pops']]);

        // The asker sees their request but cannot approve it; nor can a colleague of one region.
        $this->get(route('admin.approvals'))->assertInertia(fn ($page) => $page->where('waiting.data.0.subject', '51 customers')->where('waiting.data.0.can_withdraw', true)->where('toAnswer', 0));
        $this->post(route('admin.approvals.approve', $approval))->assertForbidden();
        $this->actingAs($this->staffWithRole('Support agent', Region::factory()->create()))->post(route('admin.approvals.approve', $approval))->assertForbidden();

        [$late] = $this->customers(1);
        $closed = Customer::query()->oldest('id')->first();
        $closed->forceFill(['status' => CustomerStatus::Closed])->save();

        $this->actingAs($manager)->post(route('admin.approvals.approve', $approval))->assertSessionHasNoErrors();

        $this->assertSame(ApprovalStatus::Approved, $approval->refresh()->status);
        $this->assertSame(50, Customer::query()->where('status', CustomerStatus::Suspended)->count());
        $this->assertSame([CustomerStatus::Active, CustomerStatus::Closed], [$late->refresh()->status, $closed->refresh()->status]);
        $this->assertArrayNotHasKey('ids', AuditLog::query()->where('action', AuditAction::ApprovalGranted)->sole()->after);
    }

    public function test_a_large_group_is_split_into_jobs()
    {
        Queue::fake();
        $this->customers(101);

        $this->actingAs(User::factory()->owner()->create())->post(route('admin.customers.bulk', 'bulk_suspend'), ['all' => '1', 'reason' => 'Area closed']);

        // The only one who could approve, so it goes ahead.
        Queue::assertPushed(ChangeCustomers::class, 2);
    }

    public function test_it_needs_both_the_customers_and_the_suspend_permission()
    {
        [$customer] = $this->customers(1);

        foreach (['NOC engineer', 'Reseller', 'Billing officer'] as $role) {
            $this->actingAs($this->staffWithRole($role))->post(route('admin.customers.bulk', 'bulk_suspend'), ['ids' => [$customer->id], 'reason' => 'x'])->assertForbidden();
            $this->get(route('admin.customers.index'))->assertInertia(fn ($page) => $page->missing('bulk.bulk_suspend'));
        }

        $this->assertSame(CustomerStatus::Active, $customer->refresh()->status);
    }

    public function test_staff_restore_who_staff_suspended_but_not_who_did_not_pay()
    {
        [$byStaff] = $this->customers(1, ['status' => CustomerStatus::Suspended]);
        [$unpaid] = $this->customers(1);
        $unpaid->forceFill(['status' => CustomerStatus::Suspended, 'suspended_unpaid' => true])->save();

        $this->actingAs($this->staffWithRole('Support agent', $this->pop->region))
            ->post(route('admin.customers.bulk', 'bulk_restore'), ['all' => '1', 'status' => 'suspended', 'reason' => 'Area open again'])
            ->assertSessionHasNoErrors();

        $this->assertSame([CustomerStatus::Active, CustomerStatus::Suspended], [$byStaff->refresh()->status, $unpaid->refresh()->status]);
        $this->assertDatabaseMissing('radreply', ['customer_id' => $byStaff->id, 'attribute' => 'Mikrotik-Address-List']);
    }

    public function test_offline_now_lists_and_changes_only_customers_whose_line_is_down()
    {
        $this->travelTo(now()->startOfMinute());
        [$online, $dropped, $never] = $this->customers(3);
        $this->customers(1, ['status' => CustomerStatus::Suspended]);
        $elsewhere = Customer::factory()->create(['package_id' => $this->package->id]);
        $session = fn (Customer $customer, array $values) => DB::table('radacct')->insert(['acctuniqueid' => $customer->id, 'username' => $customer->pppoe_username, 'acctstarttime' => now()->subDay(), ...$values]);
        $session($online, ['acctupdatetime' => now()]);
        $session($dropped, ['acctupdatetime' => now()->subHours(2), 'acctstoptime' => now()->subHours(2)]);

        $this->actingAs($this->staffWithRole('Support agent', $this->pop->region))
            ->get(route('admin.customers.index', ['status' => 'offline']))
            ->assertInertia(fn ($page) => $page->where('offline', 2)->where('bulk.bulk_suspend', 2)
                ->where('customers.data', fn ($rows) => $rows->pluck('line.label', 'id')->all() === [$never->id => 'Offline now', $dropped->id => 'Offline 2 hours']));
        $this->get(route('admin.customers.index', ['status' => 'nonsense']))->assertSessionHasErrors('status');

        $this->post(route('admin.customers.bulk', 'bulk_suspend'), ['all' => '1', 'status' => 'offline', 'reason' => 'Line removed'])->assertSessionHasNoErrors();

        $status = fn (Customer $customer) => $customer->refresh()->status;
        $this->assertSame([CustomerStatus::Active, CustomerStatus::Suspended, CustomerStatus::Suspended, CustomerStatus::Active], array_map($status, [$online, $dropped, $never, $elsewhere]));
    }

    public function test_an_sms_goes_once_to_each_person_and_waits_for_the_morning()
    {
        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2027-02-01 23:00', 'Asia/Dhaka'));
        [$first] = $this->customers(1, ['name' => 'Rahim', 'phone' => '01711000001']);
        $this->customers(1, ['phone' => '01711000001']);
        $this->customers(1, ['phone' => '01711000002', 'status' => CustomerStatus::Closed]);

        $this->actingAs($this->staffWithRole('Manager'))->post(route('admin.customers.bulk', 'bulk_sms'), ['all' => '1', 'message' => 'Dear {name}, work tonight.'])->assertSessionHasNoErrors();

        $job = Queue::pushed(ChangeCustomers::class)->sole();
        $this->assertSame([[$first->id], '2027-02-02 09:00'], [$job->ids, $job->delay->setTimezone('Asia/Dhaka')->format('Y-m-d H:i')]);
        app()->call([$job, 'handle']);
        $this->assertSame(['Dear Rahim, work tonight.'], Queue::pushed(DeliverSms::class)->pluck('text')->all());
        // Sign-in codes and reconnections go before them.
        Queue::assertPushedOn('low', ChangeCustomers::class);
        Queue::assertPushedOn('low', DeliverSms::class);

        // Resellers would spend the company's money.
        $this->actingAs($this->staffWithRole('Reseller'))->post(route('admin.customers.bulk', 'bulk_sms'), ['all' => '1', 'message' => 'Hi'])->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<int, Customer>
     */
    private function customers(int $count, array $attributes = []): array
    {
        return Customer::factory()->count($count)->create(['pop_id' => $this->pop->id, 'package_id' => $this->package->id, ...$attributes])->all();
    }
}
