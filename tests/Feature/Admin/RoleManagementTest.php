<?php

namespace Tests\Feature\Admin;

use App\Enums\AccessLevel;
use App\Enums\Area;
use App\Enums\Scope;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> every area at $level, or no access where that level does not exist */
    private function all(string $level): array
    {
        return collect(Area::cases())->mapWithKeys(fn (Area $area) => [
            $area->value => in_array(AccessLevel::from($level), $area->levels(), true) ? $level : 'none',
        ])->all();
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
        $this->assertSame(AccessLevel::View, $role->level(Area::Billing));
        $this->assertSame(AccessLevel::None, $role->level(Area::Refunds));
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

    public function test_levels_that_do_nothing_are_refused_and_old_ones_count_as_the_next_lower()
    {
        $this->actingAs($this->staffWithRole('Owner'))->post(route('admin.roles.store'), [
            'name' => 'Odd',
            'scope' => 'all',
            'permissions' => ['refunds' => 'view', 'reports' => 'manage', 'billing' => 'view'],
        ])->assertSessionHasErrors(['permissions.refunds', 'permissions.reports'])->assertSessionDoesntHaveErrors('permissions.billing');

        $old = Role::factory()->make(['permissions' => ['refunds' => 'view', 'reports' => 'manage']]);
        $this->assertSame(AccessLevel::None, $old->level(Area::Refunds));
        $this->assertSame(AccessLevel::View, $old->level(Area::Reports));
    }

    public function test_the_form_locks_access_the_editor_does_not_have()
    {
        // Managers only have View on company settings.
        $this->actingAs($this->staffWithRole('Manager'))->get(route('admin.roles.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('groups.3.areas.0.value', 'settings')
                ->where('groups.3.areas.0.levels.1.disabled', false)
                ->where('groups.3.areas.0.levels.2.disabled', true)
                ->where('groups.0.areas.0.levels.2.disabled', false));
    }

    public function test_the_list_says_what_each_role_can_change_and_see()
    {
        $this->actingAs($this->staffWithRole('Owner'))->get(route('admin.roles.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('roles.2.name', 'Cash collector')
                ->where('roles.2.manages', ['Invoices & payments'])
                ->where('roles.2.views', ['Customers']));
    }

    public function test_choices_that_cannot_work_together_are_refused()
    {
        $this->actingAs($this->staffWithRole('Owner'));
        $save = fn (string $scope, array $permissions) => $this->post(route('admin.roles.store'), ['name' => 'Odd', 'scope' => $scope, 'permissions' => $permissions]);

        $save('all', ['suspend' => 'manage'])->assertSessionHasErrors('permissions.suspend');
        $save('all', ['customers' => 'view', 'refunds' => 'manage'])->assertSessionHasErrors('permissions.refunds');
        $save('region', ['packages' => 'manage'])->assertSessionHasErrors('permissions.packages');
        $save('own', ['settings' => 'manage'])->assertSessionHasErrors('permissions.settings');
        $save('all', ['customers' => 'view', 'billing' => 'view', 'refunds' => 'manage', 'packages' => 'manage'])->assertSessionHasNoErrors();
    }

    public function test_a_regional_role_never_manages_company_wide_things_whatever_is_saved()
    {
        $lead = $this->staffWithRole('Support agent', Region::factory()->create());
        $lead->role->update(['permissions' => ['packages' => 'manage', 'settings' => 'manage']]);

        $this->actingAs($lead)->get(route('admin.packages.index'))->assertOk();
        $this->get(route('admin.packages.create'))->assertForbidden();
        $this->put(route('admin.settings.update', 'tax'))->assertForbidden();
    }

    public function test_nobody_changes_a_role_or_person_with_more_access_than_theirs()
    {
        $manager = $this->staffWithRole('Manager');
        // Managers only have View on company settings.
        $stronger = Role::factory()->create(['scope' => Scope::All, 'permissions' => ['settings' => 'manage']]);
        $colleague = User::factory()->staff($stronger)->create();
        $unused = Role::factory()->create(['scope' => Scope::All, 'permissions' => ['settings' => 'manage']]);

        $this->actingAs($manager)->get(route('admin.roles.edit', $stronger))->assertForbidden();
        $this->delete(route('admin.roles.destroy', $unused))->assertForbidden();
        $this->put(route('admin.staff.update', $colleague), ['role_id' => $manager->role_id, 'is_active' => false])->assertForbidden();
        $this->assertTrue($colleague->fresh()->is_active);
        $this->get(route('admin.roles.edit', Role::where('name', 'Billing officer')->first()))->assertOk();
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
