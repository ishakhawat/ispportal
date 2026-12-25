<?php

namespace Tests\Feature\Network;

use App\Enums\RouterStatus;
use App\Models\Customer;
use App\Models\Outage;
use App\Models\Pop;
use App\Models\Router;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LiveMapTest extends TestCase
{
    use RefreshDatabase;

    /** @return Collection<int, Customer> online since yesterday, last reported now */
    private function online(Pop $pop, int $count): Collection
    {
        $customers = Customer::factory()->count($count)->create(['pop_id' => $pop->id, 'region_id' => $pop->region_id]);
        DB::table('radacct')->insert($customers->map(fn (Customer $customer) => [
            'acctuniqueid' => "s{$customer->id}",
            'username' => $customer->pppoe_username,
            'acctstarttime' => now()->subDay(),
            'acctupdatetime' => now(),
        ])->all());

        return $customers;
    }

    public function test_customers_who_drop_together_open_an_outage_that_closes_when_they_are_back()
    {
        $this->freezeSecond();
        [$down, $fine] = Pop::factory()->count(2)->create();
        $dropped = $this->online($down, 6);
        $this->online($fine, 6);
        $this->artisan('network:outages')->assertSuccessful();
        $this->assertDatabaseEmpty('outages');

        // Four switching off is normal life; the fifth is not.
        $names = $dropped->pluck('pppoe_username');
        DB::table('radacct')->whereIn('username', $names->take(4))->update(['acctstoptime' => now()]);
        $this->artisan('network:outages');
        $this->assertDatabaseEmpty('outages');
        DB::table('radacct')->whereIn('username', $names->take(5))->update(['acctstoptime' => now()]);
        $this->artisan('network:outages');
        $this->artisan('network:outages');

        $outage = Outage::query()->sole();
        $this->assertSame([$down->id, 5, 6], [$outage->pop_id, $outage->dropped, $outage->online_before]);

        $regional = $this->staffWithRole('Support agent', $fine->region);
        $this->actingAs($regional)->get(route('admin.live-map'))->assertInertia(fn ($page) => $page->has('pops', 1)->where('pops.0.online', 6)->where('pops.0.outage', null));
        $this->get(route('admin.live-map', ['pop' => $down->id]))->assertNotFound();
        $this->actingAs($this->staffWithRole('NOC engineer'))->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('attention.0.title', "5 customers at {$down->name} went offline together"));

        DB::table('radacct')->update(['acctstoptime' => null]);
        $this->artisan('network:outages');
        $this->assertNotNull($outage->refresh()->ended_at);
    }

    public function test_a_router_that_goes_quiet_without_saying_goodbye_counts_as_an_outage()
    {
        $pop = Pop::factory()->create();
        Router::factory()->create(['pop_id' => $pop->id, 'status' => RouterStatus::Unreachable]);
        $this->online($pop, 5);
        // Never reported since they connected, as some DHCP servers: not a sign of anything.
        DB::table('radacct')->where('username', $this->online(Pop::factory()->create(), 5)->first()->pppoe_username)->update(['acctupdatetime' => null]);

        $this->travel(20)->minutes();
        DB::table('radacct')->whereIn('username', Customer::query()->whereNot('pop_id', $pop->id)->select('pppoe_username'))->whereNotNull('acctupdatetime')->update(['acctupdatetime' => now()]);
        $this->artisan('network:outages');

        $outage = Outage::query()->sole();
        $this->assertSame($pop->id, $outage->pop_id);
        $this->assertStringContainsString('router does not answer', $outage->hint());
    }

    public function test_a_chosen_pop_shows_its_customers_those_with_a_place_first()
    {
        $pop = Pop::factory()->create();
        $customer = $this->online($pop, 2)->last();
        $customer->forceFill(['latitude' => 23.8042, 'longitude' => 90.3667])->save();

        $this->actingAs($this->staffWithRole('Manager'))->get(route('admin.live-map', ['pop' => $pop->id]))
            ->assertInertia(fn ($page) => $page->has('customers', 2)->where('customers.0.online', true)->where('customers.1.latitude', null)
                ->where('customers.0.phone', $customer->phone)->where('customers.0.fault', 'none'));

        $this->put(route('admin.pops.update', $pop), ['region_id' => $pop->region_id, 'name' => 'Mirpur', 'code' => 'MRP', 'latitude' => 'near the market', 'longitude' => '90.36'])->assertSessionHasErrors('latitude');
        $this->put(route('admin.pops.update', $pop), ['region_id' => $pop->region_id, 'name' => 'Mirpur', 'code' => 'MRP', 'latitude' => '23.8', 'longitude' => '90.36'])->assertSessionHasNoErrors();
        $this->assertSame([23.8, 90.36], [$pop->refresh()->latitude, $pop->longitude]);
    }
}
