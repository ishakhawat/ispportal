<?php

namespace Tests\Feature\Admin;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_sign_ins_are_logged_with_the_ip_address()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::SignedIn->value,
            'user_id' => $user->id,
            'subject_id' => $user->id,
            'ip' => '127.0.0.1',
        ]);
    }

    public function test_owner_sees_changes_in_words()
    {
        $this->travelTo('2026-12-20 09:00:00'); // 3 PM in Dhaka
        $owner = $this->staffWithRole('Owner');
        $region = Region::factory()->create(['name' => 'Sylhet']);
        $tech = $this->staffWithRole('Field technician', $region);

        $this->actingAs($owner)->put(route('admin.staff.update', $tech), [
            'role_id' => Role::where('name', 'Support agent')->value('id'),
            'region_id' => $region->id,
            'is_active' => false,
        ]);

        $this->get(route('admin.activity.index'))->assertInertia(fn (Assert $page) => $page
            ->component('admin/activity/Index')
            ->where('logs.data.0.at', '20 Dec 2026, 3:00 PM')
            ->where('logs.data.0.by', $owner->name)
            ->where('logs.data.0.action', 'Changed staff access')
            ->where('logs.data.0.subject', $tech->name)
            ->where('logs.data.0.changes', [
                ['field' => 'Role', 'from' => 'Field technician', 'to' => 'Support agent'],
                ['field' => 'Status', 'from' => 'Can sign in', 'to' => 'Turned off'],
            ]));
    }

    public function test_role_edits_list_each_permission_change()
    {
        $owner = $this->staffWithRole('Owner');
        $role = Role::where('name', 'Reseller')->first();

        $this->actingAs($owner)->put(route('admin.roles.update', $role), [
            'name' => 'Reseller',
            'scope' => 'own',
            'permissions' => [...$role->permissionMap(), 'billing' => 'manage', 'packages' => 'none'],
        ])->assertSessionHasNoErrors();

        $this->get(route('admin.activity.index', ['action' => AuditAction::RoleUpdated->value]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('logs.data', 1)
                ->where('logs.data.0.changes', [
                    ['field' => 'Packages & prices', 'from' => 'View', 'to' => 'No access'],
                    ['field' => 'Invoices & payments', 'from' => 'View', 'to' => 'Manage'],
                ]));
    }

    public function test_deleted_roles_keep_their_name_in_the_log()
    {
        $owner = $this->staffWithRole('Owner');
        $reseller = Role::where('name', 'Reseller')->first();

        $this->actingAs($owner)->delete(route('admin.roles.destroy', $reseller));

        $this->get(route('admin.activity.index'))->assertInertia(fn (Assert $page) => $page
            ->where('logs.data.0.action', 'Deleted role')
            ->where('logs.data.0.subject', 'Reseller'));
    }

    public function test_staff_without_activity_access_cannot_open_it()
    {
        $agent = $this->staffWithRole('Support agent', Region::factory()->create());

        $this->actingAs($agent)->get(route('admin.activity.index'))->assertForbidden();
    }

    public function test_regional_viewers_only_see_their_regions_activity()
    {
        $dhaka = Region::factory()->create();
        $viewer = $this->staffWithRole('Support agent', $dhaka);
        $viewer->role->update(['permissions' => ['activity' => 'view']]);
        $local = $this->staffWithRole('Field technician', $dhaka);
        $elsewhere = $this->staffWithRole('Field technician', Region::factory()->create());

        AuditLog::record(AuditAction::SignedIn, $local, by: $local);
        AuditLog::record(AuditAction::SignedIn, $elsewhere, by: $elsewhere);

        $this->actingAs($viewer)->get(route('admin.activity.index'))->assertInertia(fn (Assert $page) => $page
            ->has('logs.data', 1)
            ->where('logs.data.0.by', $local->name));
    }

    public function test_unknown_filters_are_rejected()
    {
        $this->actingAs($this->staffWithRole('Owner'))
            ->get(route('admin.activity.index', ['action' => 'drop-table']))
            ->assertSessionHasErrors('action');
    }
}
