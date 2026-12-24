<?php

namespace Tests\Feature\Network;

use App\Enums\ConnectionType;
use App\Enums\CustomerStatus;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\FiberBox;
use App\Models\FieldJob;
use App\Models\Pop;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FiberBoxTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $values */
    private function customer(FiberBox $box, ?int $port, bool $online = false, array $values = []): Customer
    {
        $customer = Customer::factory()->create(['pop_id' => $box->pop_id, 'fiber_box_id' => $port ? $box->id : null, 'fiber_port' => $port, 'latitude' => 23.8, 'longitude' => 90.36, ...$values]);

        if ($online) {
            DB::table('radacct')->insert(['acctuniqueid' => "s{$customer->id}", 'username' => $customer->pppoe_username, 'acctstarttime' => now()->subDay(), 'acctupdatetime' => now()]);
        }

        return $customer;
    }

    /** @return array<string, mixed> what the customer form sends */
    private function form(Customer $customer, mixed ...$changes): array
    {
        return [...$customer->only(['name', 'phone', 'address', 'pop_id', 'package_id', 'pppoe_username', 'fiber_box_id', 'fiber_port', 'drop_length']),
            'status' => $customer->status->value, 'connection_type' => $customer->connection_type->value, ...$changes];
    }

    public function test_network_staff_add_edit_and_delete_boxes_in_their_own_region()
    {
        $pop = Pop::factory()->create();
        $values = ['pop_id' => $pop->id, 'code' => ' mrp-b4 ', 'ports' => 8, 'place' => 'Road 7', 'latitude' => '23.8', 'longitude' => '90.36'];

        $this->actingAs($this->staffWithRole('Support agent', $pop->region))->post(route('admin.fiber-boxes.store'), $values)->assertForbidden();
        $this->actingAs($this->staffWithRole('NOC engineer'))->post(route('admin.fiber-boxes.store'), [...$values, 'ports' => 12])->assertSessionHasErrors('ports');
        $this->post(route('admin.fiber-boxes.store'), $values)->assertSessionHasNoErrors();
        $box = FiberBox::query()->sole();
        $this->assertSame('MRP-B4', $box->code);
        $this->post(route('admin.fiber-boxes.store'), $values)->assertSessionHasErrors('code');

        $elsewhere = $this->staffWithRole('Support agent', Pop::factory()->create()->region);
        $this->actingAs($elsewhere)->get(route('admin.fiber-boxes.show', $box))->assertForbidden();
        $this->get(route('admin.fiber-boxes.index'))->assertInertia(fn ($page) => $page->has('boxes.data', 0));

        // Someone on port 12 of 16: it cannot shrink, move away or be deleted.
        $this->actingAs($this->staffWithRole('NOC engineer'))->put(route('admin.fiber-boxes.update', $box), [...$values, 'ports' => 16])->assertSessionHasNoErrors();
        $customer = $this->customer($box, 12);
        $this->put(route('admin.fiber-boxes.update', $box), $values)->assertSessionHasErrors('ports');
        $this->put(route('admin.fiber-boxes.update', $box), [...$values, 'ports' => 16, 'pop_id' => Pop::factory()->create()->id])->assertSessionHasErrors('pop_id');
        $this->delete(route('admin.fiber-boxes.destroy', $box));
        $this->assertModelExists($box);

        $this->delete(route('admin.customers.fiber-port.destroy', $customer))->assertSessionHasNoErrors();
        $this->delete(route('admin.fiber-boxes.destroy', $box))->assertRedirect(route('admin.fiber-boxes.index'));
        $this->assertModelMissing($box);
        $this->assertSame(['fiber_box.created', 'fiber_box.updated', 'customer.fiber_port_changed', 'fiber_box.deleted'], AuditLog::query()->orderBy('id')->pluck('action')->map->value->all());
        $this->actingAs($this->staffWithRole('Owner'))->get(route('admin.activity.index'))->assertInertia(fn ($page) => $page->where('logs.data.0.subject', 'MRP-B4'));
    }

    public function test_two_customers_never_share_a_port()
    {
        $box = FiberBox::factory()->create();
        $first = $this->customer($box, 3);
        $second = $this->customer($box, null);
        $noc = $this->staffWithRole('NOC engineer');
        $connect = fn (array $values) => $this->put(route('admin.customers.fiber-port.update', $second), ['fiber_box_id' => $box->id, ...$values]);

        $this->actingAs($noc);
        $this->get(route('admin.fiber-boxes.show', $box))->assertInertia(fn ($page) => $page
            ->has('ports', 8)->where('ports.2.customer.id', $first->id)->where('ports.0.used', false)->missing('candidates')
            ->reloadOnly('candidates', fn ($page) => $page->has('candidates', 1)->where('candidates.0.id', $second->id)));
        $connect(['fiber_port' => 3])->assertSessionHasErrors('fiber_port');
        $connect(['fiber_port' => 9])->assertSessionHasErrors('fiber_port');
        $connect([])->assertSessionHasErrors('fiber_port');
        $connect(['fiber_box_id' => FiberBox::factory()->create()->id, 'fiber_port' => 1])->assertSessionHasErrors('fiber_box_id');
        $connect(['fiber_port' => 4])->assertSessionHasNoErrors();
        $this->assertSame([$box->id, 4], [$second->refresh()->fiber_box_id, $second->fiber_port]);

        $this->actingAs($this->staffWithRole('Field technician', $box->pop->region));
        $connect(['fiber_port' => 5])->assertForbidden();

        $this->expectException(UniqueConstraintViolationException::class);
        $second->update(['fiber_port' => 3]);
    }

    public function test_the_customer_form_sets_the_port_and_leaving_the_pop_or_the_company_frees_it()
    {
        $box = FiberBox::factory()->create();
        $this->customer($box, 1);
        $customer = $this->customer($box, null);
        $this->actingAs($this->staffWithRole('Manager'));
        $save = fn (array $form) => $this->put(route('admin.customers.update', $customer), $form);

        $this->get(route('admin.customers.edit', $customer))->assertInertia(fn ($page) => $page->has('boxes', 1)->where('boxes.0.free', range(2, 8)));
        $this->get(route('admin.customers.edit', [$customer, 'pop' => Pop::factory()->create()->id]))->assertInertia(fn ($page) => $page->has('boxes', 0));

        $save($this->form($customer, fiber_box_id: $box->id, fiber_port: 1))->assertSessionHasErrors('fiber_port');
        $save($this->form($customer, fiber_box_id: $box->id, fiber_port: 2, drop_length: 45))->assertSessionHasNoErrors();
        $this->assertSame([$box->id, 2, 45], array_values($customer->refresh()->only(['fiber_box_id', 'fiber_port', 'drop_length'])));
        // Their own port stays free to them.
        $save($this->form($customer))->assertSessionHasNoErrors();
        $this->get(route('admin.customers.show', $customer))->assertInertia(fn ($page) => $page->where('customer.fiber_box.code', $box->code)->where('customer.fiber_port', 2));

        // A box of the old POP is refused; saying nothing about the box frees the port.
        $other = Pop::factory()->create(['region_id' => $box->pop->region_id]);
        $save($this->form($customer, pop_id: $other->id))->assertSessionHasErrors('fiber_box_id');
        $customer->update(['pop_id' => $other->id]);
        $this->assertSame([null, null, null], array_values($customer->refresh()->only(['fiber_box_id', 'fiber_port', 'drop_length'])));

        $customer->update(['pop_id' => $box->pop_id, 'fiber_box_id' => $box->id, 'fiber_port' => 2]);
        $save($this->form($customer, status: 'closed'))->assertSessionHasNoErrors();
        $this->assertSame([null, null], [$customer->refresh()->fiber_box_id, $customer->fiber_port]);
        $this->put(route('admin.customers.fiber-port.update', $customer), ['fiber_box_id' => $box->id, 'fiber_port' => 2])->assertStatus(422);
    }

    public function test_a_technician_notes_the_port_when_finishing_a_job()
    {
        $box = FiberBox::factory()->create();
        $customer = $this->customer($box, null, values: ['status' => CustomerStatus::Pending]);
        $technician = $this->staffWithRole('Field technician', $box->pop->region);
        $job = FieldJob::query()->create(['customer_id' => $customer->id, 'type' => 'installation', 'status' => 'open', 'created_by' => $technician->id]);

        $this->actingAs($technician)->get(route('admin.jobs.show', $job))->assertInertia(fn ($page) => $page->has('boxes', 1));
        $this->post(route('admin.jobs.finish', $job), ['result' => 'Done', 'fiber_box_id' => FiberBox::factory()->create()->id, 'fiber_port' => 1])->assertSessionHasErrors('fiber_box_id');
        $this->post(route('admin.jobs.finish', $job), ['result' => 'Done', 'fiber_box_id' => $box->id, 'fiber_port' => 6, 'drop_length' => 80])->assertSessionHasNoErrors();

        // The place saved before stays: the technician sent none.
        $this->assertSame([$box->id, 6, 80, 23.8], array_values($customer->refresh()->only(['fiber_box_id', 'fiber_port', 'drop_length', 'latitude'])));
        $this->assertSame(CustomerStatus::Active, $customer->status);
    }

    public function test_the_map_says_which_part_to_check_from_who_else_is_offline()
    {
        $pop = Pop::factory()->create();
        [$some, $dead, $single, $quiet] = FiberBox::factory()->count(4)->sequence(['code' => 'X-B1'], ['code' => 'X-B2'], ['code' => 'X-B3'], ['code' => 'X-B10'])->create(['pop_id' => $pop->id]);
        $this->customer($some, 1, online: true);
        $this->customer($some, 2);
        $this->customer($dead, 1);
        $this->customer($dead, 2);
        $this->customer($single, 1);
        $this->customer($single, null);
        $this->customer($quiet, 1, values: ['connection_type' => ConnectionType::Static]);

        $faults = fn () => $this->get(route('admin.live-map', ['pop' => $pop->id]))->inertiaProps();
        $this->actingAs($this->staffWithRole('Support agent', $pop->region));
        $props = $faults();
        $this->assertSame(['some_homes', 'box', 'alone', 'not_reported'], array_column($props['boxes'], 'fault'));
        $this->assertSame(['none', 'home_cable', 'box', 'box', 'alone', 'no_box', 'not_reported'], array_column($props['customers'], 'fault'));
        $this->assertSame([1, 1], [$props['boxes'][0]['online'], $props['boxes'][0]['offline']]);

        // The last one online leaves: now it is the zone, not each cable.
        DB::table('radacct')->update(['acctstoptime' => now()]);
        $this->assertSame(['zone', 'zone', 'zone', 'not_reported'], array_column($faults()['boxes'], 'fault'));
    }

    public function test_the_list_shows_each_port_by_zone_and_finds_boxes_with_trouble_or_room()
    {
        $pop = Pop::factory()->create(['name' => 'Mirpur']);
        $agrabad = Pop::factory()->create(['name' => 'Agrabad', 'region_id' => $pop->region_id]);
        [$ten, $nine, $full] = FiberBox::factory()->count(3)->sequence(['code' => 'M-B10'], ['code' => 'M-B9'], ['code' => 'M-B1'])->create(['pop_id' => $pop->id]);
        FiberBox::factory()->create(['pop_id' => $agrabad->id, 'code' => 'Z-B1']);
        FiberBox::factory()->create(['code' => 'ELSEWHERE']);
        $this->customer($nine, 1, online: true);
        $this->customer($nine, 2);
        $this->customer($nine, 3, values: ['status' => CustomerStatus::Suspended]);
        $this->customer($nine, 4, values: ['connection_type' => ConnectionType::Static]);
        $this->customer($nine, null);
        // A router's session counts by its MAC, not by a username.
        $dhcp = $this->customer($ten, 8, values: ['connection_type' => ConnectionType::Dhcp, 'pppoe_username' => null, 'mac_address' => '3C:84:6A:12:AB:7F']);
        DB::table('radacct')->insert(['acctuniqueid' => 'dhcp', 'username' => $dhcp->mac_address, 'acctstarttime' => now()->subDay(), 'acctupdatetime' => now()]);
        foreach (range(1, 8) as $port) {
            $this->customer($full, $port, online: true);
        }

        $props = fn (array $filters = []) => $this->get(route('admin.fiber-boxes.index', $filters))->assertOk()->inertiaProps();
        $codes = fn (array $filters) => array_column($props($filters)['boxes']['data'], 'code');
        $this->actingAs($this->staffWithRole('Support agent', $pop->region));

        $all = $props();
        $this->assertSame(['Z-B1', 'M-B1', 'M-B9', 'M-B10'], array_column($all['boxes']['data'], 'code'));
        $this->assertSame(['online', 'offline', 'suspended', 'unknown', 'free', 'free', 'free', 'free'], $all['boxes']['data'][2]['ports']);
        $this->assertSame(['all' => 4, 'offline' => 1, 'free' => 3, 'full' => 1], $all['counts']);
        $this->assertSame(['boxes' => 4, 'ports' => 32, 'used' => 13], $all['total']);

        $this->assertSame(['M-B9'], $codes(['status' => 'offline']));
        $this->assertSame(['M-B1'], $codes(['status' => 'full']));
        $this->assertSame(['M-B9', 'M-B10'], $codes(['status' => 'free', 'pop' => $pop->id]));
        $this->assertSame(['all' => 1, 'offline' => 0, 'free' => 1, 'full' => 0], $props(['search' => 'Z-B'])['counts']);
    }
}
