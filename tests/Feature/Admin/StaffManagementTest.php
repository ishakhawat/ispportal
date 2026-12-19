<?php

namespace Tests\Feature\Admin;

use App\Actions\Staff\UpdateStaffAccess;
use App\Models\AuditLog;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use App\Notifications\StaffInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StaffManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_invites_staff_who_get_a_link_to_choose_a_password()
    {
        Notification::fake();
        $owner = $this->staffWithRole('Owner');
        $region = Region::factory()->create();
        $role = Role::where('name', 'Support agent')->first();

        $this->actingAs($owner)->post(route('admin.staff.store'), [
            'name' => 'Rahim Uddin',
            'email' => 'rahim@example.com',
            'role_id' => $role->id,
            'region_id' => $region->id,
        ])->assertRedirect(route('admin.staff.index'))->assertSessionHasNoErrors();

        $staff = User::where('email', 'rahim@example.com')->firstOrFail();
        $this->assertSame($role->id, $staff->role_id);
        $this->assertSame($region->id, $staff->region_id);
        Notification::assertSentTo($staff, StaffInvitation::class);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff.invited', 'subject_id' => $staff->id, 'user_id' => $owner->id]);
    }

    public function test_nobody_can_give_a_role_with_more_access_than_their_own()
    {
        $manager = $this->staffWithRole('Manager');

        $this->actingAs($manager)->post(route('admin.staff.store'), [
            'name' => 'New Owner',
            'email' => 'new-owner@example.com',
            'role_id' => Role::where('is_owner', true)->value('id'),
        ])->assertSessionHasErrors('role_id');

        $this->assertDatabaseMissing('users', ['email' => 'new-owner@example.com']);
    }

    public function test_regional_role_needs_a_region()
    {
        $owner = $this->staffWithRole('Owner');

        $this->actingAs($owner)->post(route('admin.staff.store'), [
            'name' => 'No Region',
            'email' => 'no-region@example.com',
            'role_id' => Role::where('name', 'Field technician')->value('id'),
        ])->assertSessionHasErrors('region_id');
    }

    public function test_regional_staff_cannot_add_staff_to_another_region()
    {
        $dhaka = Region::factory()->create();
        $lead = $this->staffWithRole('Support agent', $dhaka);
        $lead->role->update(['permissions' => ['staff' => 'manage', 'customers' => 'view']]);

        $this->actingAs($lead)->post(route('admin.staff.store'), [
            'name' => 'Elsewhere',
            'email' => 'elsewhere@example.com',
            'role_id' => Role::where('name', 'Field technician')->value('id'),
            'region_id' => Region::factory()->create()->id,
        ])->assertSessionHasErrors('region_id');
    }

    public function test_managers_cannot_change_an_owner()
    {
        $manager = $this->staffWithRole('Manager');
        $owner = $this->staffWithRole('Owner');

        $this->actingAs($manager)->put(route('admin.staff.update', $owner), [
            'role_id' => $manager->role_id,
            'is_active' => false,
        ])->assertForbidden();

        $this->assertTrue($owner->fresh()->is_active);
    }

    public function test_nobody_can_change_their_own_access()
    {
        $manager = $this->staffWithRole('Manager');

        $this->actingAs($manager)->put(route('admin.staff.update', $manager), [
            'role_id' => $manager->role_id,
            'is_active' => true,
        ])->assertForbidden();
    }

    public function test_an_owner_can_demote_another_owner()
    {
        $owner = $this->staffWithRole('Owner');
        $otherOwner = $this->staffWithRole('Owner');

        $this->actingAs($owner)->put(route('admin.staff.update', $otherOwner), [
            'role_id' => Role::where('name', 'Manager')->value('id'),
            'is_active' => true,
        ])->assertSessionHasNoErrors();

        $this->assertFalse($otherOwner->fresh()->isOwner());
    }

    /**
     * Over HTTP the editor is always another active owner, so this guards the race
     * where two owners demote each other at the same moment.
     */
    public function test_the_last_active_owner_cannot_be_demoted_or_turned_off()
    {
        $owner = $this->staffWithRole('Owner');
        $this->staffWithRole('Owner')->forceFill(['is_active' => false])->save();
        $update = app(UpdateStaffAccess::class);

        foreach ([
            ['role_id' => Role::where('name', 'Manager')->value('id'), 'region_id' => null, 'is_active' => true],
            ['role_id' => $owner->role_id, 'region_id' => null, 'is_active' => false],
        ] as $change) {
            try {
                $update->handle($owner->fresh(), $change);
                $this->fail('The last owner was changed.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('role_id', $e->errors());
            }
        }

        $this->assertTrue($owner->fresh()->is_active);
        $this->assertTrue($owner->fresh()->isOwner());
    }

    public function test_turning_staff_off_is_audited()
    {
        $owner = $this->staffWithRole('Owner');
        $tech = $this->staffWithRole('Field technician', $region = Region::factory()->create());

        $this->actingAs($owner)->put(route('admin.staff.update', $tech), [
            'role_id' => $tech->role_id,
            'region_id' => $region->id,
            'is_active' => false,
        ])->assertSessionHasNoErrors();

        $this->assertFalse($tech->fresh()->is_active);
        $log = AuditLog::where('action', 'staff.access_changed')->firstOrFail();
        $this->assertTrue($log->before['is_active']);
        $this->assertFalse($log->after['is_active']);
    }
}
