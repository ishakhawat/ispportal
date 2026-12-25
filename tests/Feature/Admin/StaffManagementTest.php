<?php

namespace Tests\Feature\Admin;

use App\Actions\Staff\UpdateStaffAccess;
use App\Enums\AuditAction;
use App\Enums\Scope;
use App\Enums\SettingGroup;
use App\Models\AuditLog;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use App\Notifications\StaffInvitation;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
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

    public function test_the_list_offers_only_the_people_this_manager_may_change()
    {
        $manager = $this->staffWithRole('Manager');
        $officer = $this->staffWithRole('Billing officer');
        // Managers only have View on company settings.
        $stronger = User::factory()->staff(Role::factory()->create(['scope' => Scope::All, 'permissions' => ['settings' => 'manage']]))->create();
        $owner = $this->staffWithRole('Owner');

        $this->actingAs($manager)->get(route('admin.staff.index'))->assertInertia(fn (Assert $page) => $page
            ->where('staff', fn (Collection $staff) => $staff->pluck('can_edit', 'id')->all() == [$manager->id => false, $officer->id => true, $stronger->id => false, $owner->id => false]));
    }

    public function test_the_list_shows_the_last_sign_in_and_where_each_person_works()
    {
        $this->travelTo('2026-12-24 06:00:00');
        $region = Region::factory()->create(['name' => 'Dhaka']);
        $owner = $this->staffWithRole('Owner');
        $reseller = $this->staffWithRole('Reseller', $region);
        $this->travel(-1)->days();
        AuditLog::record(AuditAction::SignedIn, $reseller, by: $reseller);
        $this->travelBack();
        $this->travelTo('2026-12-24 06:00:00');

        $this->actingAs($owner)->get(route('admin.staff.index'))->assertInertia(fn (Assert $page) => $page
            ->where('staff', function (Collection $staff) use ($owner, $reseller) {
                $rows = $staff->keyBy('id');

                return $rows[$owner->id]['works_in'] === 'All regions' && $rows[$owner->id]['last_sign_in'] === null
                    && $rows[$reseller->id]['works_in'] === 'Own customers · Dhaka' && $rows[$reseller->id]['last_sign_in'] === 'Yesterday, 12:00 PM';
            }));
    }

    public function test_only_someone_who_never_signed_in_gets_a_new_invitation()
    {
        Notification::fake();
        $manager = $this->staffWithRole('Manager');
        $officer = $this->staffWithRole('Billing officer');
        $owner = $this->staffWithRole('Owner');

        $this->actingAs($manager)->post(route('admin.staff.invite', $owner))->assertForbidden();
        $this->post(route('admin.staff.invite', $officer))->assertRedirect(route('admin.staff.index'));
        Notification::assertSentToTimes($officer, StaffInvitation::class, 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff.invited', 'subject_id' => $officer->id, 'user_id' => $manager->id]);

        AuditLog::record(AuditAction::SignedIn, $officer, by: $officer);
        $this->post(route('admin.staff.invite', $officer))->assertStatus(422);
        Notification::assertCount(1);
    }

    public function test_emails_carry_the_company_name_and_logo()
    {
        // Not the name in the footer, whatever .env says.
        config(['app.name' => 'The app name']);
        $email = fn () => (string) (new StaffInvitation('token', 'Dhaka Net'))->toMail(User::factory()->make())->render();
        $settings = app(Settings::class);

        $settings->put(SettingGroup::Company, ['name' => 'Dhaka Net']);
        $this->assertMatchesRegularExpression('~logo-mark\.png"[^>]*><br[^>]*>\s*Dhaka Net~', $email());

        $settings->put(SettingGroup::Company, ['logo_path' => 'branding/ours.png']);
        $this->assertMatchesRegularExpression('~branding/ours\.png"[^>]*alt="Dhaka Net"[^>]*>\s*</a>~', $email());
        $this->assertStringContainsString('Powered by Sabiha IT', $email());
        $this->assertStringNotContainsString('Regards', $email());
        $this->assertStringNotContainsString(config('app.name'), strip_tags(preg_replace('~<head>.*?</head>~s', '', $email())));
    }

    public function test_a_broken_mail_server_keeps_the_new_account_and_says_the_email_failed()
    {
        // Nothing listens on port 1.
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        $this->actingAs($this->staffWithRole('Owner'));

        $this->post(route('admin.staff.store'), [
            'name' => 'Rahim Uddin',
            'email' => 'rahim@example.com',
            'role_id' => Role::where('name', 'Manager')->value('id'),
        ])->assertRedirect(route('admin.staff.index'))->assertInertiaFlash('toast.type', 'error');

        $staff = User::where('email', 'rahim@example.com')->firstOrFail();
        $this->post(route('admin.staff.invite', $staff))
            ->assertRedirect(route('admin.staff.index'))->assertInertiaFlash('toast.type', 'error');
        $this->assertSame(1, AuditLog::where('action', 'staff.invited')->count());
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
