<?php

namespace Tests\Feature\Customers;

use App\Enums\AuditAction;
use App\Enums\Scope;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Pop;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
