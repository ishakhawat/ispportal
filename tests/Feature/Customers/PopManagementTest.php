<?php

namespace Tests\Feature\Customers;

use App\Enums\AuditAction;
use App\Enums\ConnectionType;
use App\Enums\CustomerStatus;
use App\Enums\RouterStatus;
use App\Enums\Scope;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\FiberBox;
use App\Models\Pop;
use App\Models\Region;
use App\Models\Role;
use App\Models\Router;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PopManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_manager_adds_and_renames_a_pop_and_both_are_logged()
    {
        $region = Region::factory()->create();
        $manager = $this->staffWithRole('Manager');

        $this->actingAs($manager)
            ->post(route('admin.pops.store'), ['region_id' => $region->id, 'name' => 'Mirpur', 'code' => ' mrp '])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.pops.index'));

        $pop = Pop::sole();
        $this->assertSame('MRP', $pop->code);

        $this->actingAs($manager)
            ->put(route('admin.pops.update', $pop), ['region_id' => $region->id, 'name' => 'Mirpur 10', 'code' => 'MRP'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Mirpur 10', $pop->refresh()->name);
        $this->assertSame(1, AuditLog::where('action', AuditAction::PopCreated)->count());
        $this->assertSame('Mirpur 10', AuditLog::where('action', AuditAction::PopUpdated)->sole()->after['name']);
    }

    public function test_codes_are_unique_letters_and_names_unique_within_a_region()
    {
        $pop = Pop::factory()->create(['name' => 'Mirpur', 'code' => 'MRP']);
        $manager = $this->staffWithRole('Manager');

        $this->actingAs($manager)
            ->post(route('admin.pops.store'), ['region_id' => $pop->region_id, 'name' => 'Mirpur', 'code' => 'MRP'])
            ->assertSessionHasErrors(['name', 'code']);

        $this->actingAs($manager)
            ->post(route('admin.pops.store'), ['region_id' => $pop->region_id, 'name' => 'Uttara', 'code' => 'U1'])
            ->assertSessionHasErrors('code');

        // The same name is fine in another region.
        $this->actingAs($manager)
            ->post(route('admin.pops.store'), ['region_id' => Region::factory()->create()->id, 'name' => 'Mirpur', 'code' => 'MRQ'])
            ->assertSessionHasNoErrors();
    }

    public function test_regional_staff_see_only_their_regions_pops_and_cannot_change_them_without_manage_access()
    {
        $mine = Pop::factory()->create();
        Pop::factory()->create();
        $agent = $this->staffWithRole('Support agent', $mine->region);

        $this->actingAs($agent)->get(route('admin.pops.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/pops/Index')
                ->has('pops', 1)
                ->where('pops.0.id', $mine->id)
                ->where('canManage', false));

        $this->actingAs($agent)
            ->post(route('admin.pops.store'), ['region_id' => $mine->region_id, 'name' => 'New', 'code' => 'NEW'])
            ->assertForbidden();

        $this->actingAs($this->staffWithRole('Billing officer'))->get(route('admin.pops.index'))->assertForbidden();
    }

    public function test_pops_have_no_delete_route()
    {
        $pop = Pop::factory()->create();

        $this->actingAs($this->staffWithRole('Manager'))
            ->delete('/admin/pops/'.$pop->id)
            ->assertMethodNotAllowed();
    }

    public function test_a_pop_takes_its_customers_to_its_new_region_and_only_all_region_staff_edit_regions()
    {
        $customer = Customer::factory()->create();
        $pop = $customer->pop;
        $manager = $this->staffWithRole('Manager');

        $this->actingAs($manager)->post(route('admin.regions.store'), ['name' => 'Cumilla', 'code' => 'cum'])->assertSessionHasNoErrors();
        $region = Region::query()->where('code', 'CUM')->sole();
        $this->put(route('admin.pops.update', $pop), ['region_id' => $region->id, 'name' => $pop->name, 'code' => $pop->code])->assertSessionHasNoErrors();
        $this->put(route('admin.regions.update', $region), ['name' => 'Comilla', 'code' => 'CUM'])->assertSessionHasNoErrors();

        $this->assertSame([$region->id, 'Comilla'], [$customer->refresh()->region_id, $customer->region->name]);

        $regional = User::factory()->staff(Role::factory()->create(['scope' => Scope::Region, 'permissions' => ['network' => 'manage']]), $region)->create();
        $this->actingAs($regional)->post(route('admin.regions.store'), ['name' => 'Feni', 'code' => 'FEN'])->assertForbidden();
        $this->get(route('admin.pops.index'))->assertInertia(fn (Assert $page) => $page->where('canManage', true)->where('allRegions', null));
    }

    public function test_each_pop_shows_who_is_online_its_worst_router_and_its_free_ports()
    {
        [$first, $second] = [Region::factory()->create(['name' => 'Alpha']), Region::factory()->create(['name' => 'Beta'])];
        $quiet = Pop::factory()->create(['region_id' => $second->id, 'name' => 'Aaa']);
        $pop = Pop::factory()->create(['region_id' => $first->id, 'name' => 'Zzz']);
        $box = FiberBox::factory()->create(['pop_id' => $pop->id, 'ports' => 8]);
        FiberBox::factory()->create(['pop_id' => $pop->id, 'ports' => 16]);
        $customer = fn (array $values = []) => Customer::factory()->create(['pop_id' => $pop->id, 'region_id' => $first->id, ...$values]);
        $online = $customer(['fiber_box_id' => $box->id, 'fiber_port' => 1]);
        $customer(['fiber_box_id' => $box->id, 'fiber_port' => 2]);
        $customer(['status' => CustomerStatus::Suspended]);
        $customer(['connection_type' => ConnectionType::Static]);
        DB::table('radacct')->insert(['acctuniqueid' => 'a', 'username' => $online->pppoe_username, 'acctstarttime' => now()->subDay(), 'acctupdatetime' => now()]);
        foreach ([RouterStatus::Online, RouterStatus::HighLoad, RouterStatus::Unreachable] as $status) {
            Router::factory()->create(['pop_id' => $pop->id])->forceFill(['status' => $status])->save();
        }

        $pops = $this->actingAs($this->staffWithRole('NOC engineer'))->get(route('admin.pops.index'))->assertOk()->inertiaProps('pops');

        // Region by region.
        $this->assertSame([$pop->id, $quiet->id], array_column($pops, 'id'));
        $this->assertSame([4, 1, 1, 2, 22], [$pops[0]['customers'], $pops[0]['online'], $pops[0]['offline'], $pops[0]['boxes'], $pops[0]['free_ports']]);
        $this->assertSame(['label' => '1 of 3 unreachable', 'tone' => 'danger'], $pops[0]['routers']);
        $this->assertSame([0, 0, 0, 0, 0], [$pops[1]['customers'], $pops[1]['online'], $pops[1]['offline'], $pops[1]['boxes'], $pops[1]['free_ports']]);
        $this->assertSame('No router yet', $pops[1]['routers']['label']);
    }
}
