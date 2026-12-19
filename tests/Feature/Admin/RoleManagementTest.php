<?php

namespace Tests\Feature\Admin;

use App\Enums\AccessLevel;
use App\Enums\Area;
use App\Enums\Scope;
use App\Models\Region;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> every area at $level */
    private function all(string $level): array
    {
        return array_fill_keys(array_column(Area::cases(), 'value'), $level);
    }

    public function test_owner_creates_a_role_and_it_is_audited()
    {
        $owner = $this->staffWithRole('Owner');

        $this->actingAs($owner)->post(route('admin.roles.store'), [
            'name' => 'Auditor',
            'description' => 'Reads everything.',
            'scope' => 'all',
            'permissions' => $this->all('view'),
        ])->assertRedirect(route('admin.roles.index'))->assertSessionHasNoErrors();

        $role = Role::where('name', 'Auditor')->firstOrFail();
        $this->assertSame(AccessLevel::View, $role->level(Area::Refunds));
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.created', 'subject_id' => $role->id]);
    }

    public function test_a_role_cannot_get_more_access_than_its_creator()
    {
        // Managers only have View on company settings.
        $manager = $this->staffWithRole('Manager');

        $this->actingAs($manager)->post(route('admin.roles.store'), [
            'name' => 'Too strong',
            'scope' => 'all',
            'permissions' => ['settings' => 'manage'],
        ])->assertSessionHasErrors('permissions');

        $this->assertDatabaseMissing('roles', ['name' => 'Too strong']);
    }

    public function test_unknown_areas_and_levels_are_rejected()
    {
        $owner = $this->staffWithRole('Owner');

        $this->actingAs($owner)->post(route('admin.roles.store'), [
            'name' => 'Odd',
            'scope' => 'all',
            'permissions' => ['everything' => 'manage', 'customers' => 'admin'],
        ])->assertSessionHasErrors(['permissions', 'permissions.customers']);
    }

    public function test_the_owner_role_cannot_be_edited_or_deleted()
    {
        $owner = $this->staffWithRole('Owner');
        $ownerRole = $owner->role;

        $this->actingAs($owner)->get(route('admin.roles.edit', $ownerRole))->assertForbidden();
        $this->put(route('admin.roles.update', $ownerRole), [
            'name' => 'Owner', 'scope' => 'all', 'permissions' => $this->all('none'),
        ])->assertForbidden();
        $this->delete(route('admin.roles.destroy', $ownerRole))->assertForbidden();
    }

    public function test_nobody_can_edit_their_own_role()
    {
        $manager = $this->staffWithRole('Manager');

        $this->actingAs($manager)->put(route('admin.roles.update', $manager->role), [
            'name' => 'Manager', 'scope' => 'all', 'permissions' => $this->all('manage'),
        ])->assertForbidden();
    }

    public function test_only_roles_nobody_holds_can_be_deleted()
    {
        $owner = $this->staffWithRole('Owner');
        $this->staffWithRole('Field technician', Region::factory()->create());
        $technician = Role::where('name', 'Field technician')->first();
        $reseller = Role::where('name', 'Reseller')->first();

        $this->actingAs($owner)->delete(route('admin.roles.destroy', $technician))->assertForbidden();
        $this->delete(route('admin.roles.destroy', $reseller))->assertRedirect(route('admin.roles.index'));

        $this->assertModelExists($technician);
        $this->assertModelMissing($reseller);
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.deleted', 'subject_id' => $reseller->id]);
    }

    public function test_regional_staff_cannot_manage_roles()
    {
        $lead = $this->staffWithRole('Support agent', Region::factory()->create());
        $lead->role->update(['permissions' => ['staff' => 'manage']]);

        $this->actingAs($lead)->get(route('admin.roles.create'))->assertForbidden();
    }

    public function test_is_within_compares_every_area_and_the_scope()
    {
        $boss = Role::factory()->make(['permissions' => ['customers' => 'manage', 'billing' => 'view'], 'scope' => Scope::Region]);

        $this->assertTrue(Role::factory()->make(['permissions' => ['customers' => 'view'], 'scope' => Scope::Own])->isWithin($boss));
        $this->assertFalse(Role::factory()->make(['permissions' => ['billing' => 'manage'], 'scope' => Scope::Region])->isWithin($boss));
        $this->assertFalse(Role::factory()->make(['permissions' => ['customers' => 'view'], 'scope' => Scope::All])->isWithin($boss));
        $this->assertFalse(Role::factory()->owner()->make()->isWithin($boss));
        $this->assertTrue($boss->isWithin(Role::factory()->owner()->make()));
    }
}
