<?php

namespace Tests\Feature\Admin;

use App\Models\Region;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_support_agent_opens_customers_but_not_refunds_settings_or_staff()
    {
        $agent = $this->staffWithRole('Support agent', Region::factory()->create());

        $this->actingAs($agent)->get(route('admin.customers.index'))->assertOk();
        $this->get(route('admin.settings.edit', 'company'))->assertForbidden();
        $this->get(route('admin.staff.index'))->assertForbidden();

        $this->assertTrue(Gate::forUser($agent)->allows('manage-customers'));
        $this->assertTrue(Gate::forUser($agent)->denies('view-refunds'));
        $this->assertTrue(Gate::forUser($agent)->denies('manage-refunds'));
    }

    public function test_menu_access_is_shared_with_the_page()
    {
        $agent = $this->staffWithRole('Support agent', Region::factory()->create());

        $this->actingAs($agent)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('auth.access.customers', 'manage')
            ->where('auth.access.refunds', 'none')
            ->missing('auth.user.password'));
    }

    public function test_regional_staff_only_see_staff_in_their_own_region()
    {
        $dhaka = Region::factory()->create();
        $sylhet = Region::factory()->create();
        $manager = $this->staffWithRole('Support agent', $dhaka);
        $manager->role->update(['permissions' => ['staff' => 'view']]);
        $colleague = $this->staffWithRole('Field technician', $dhaka);
        $this->staffWithRole('Field technician', $sylhet);

        $this->actingAs($manager)->get(route('admin.staff.index'))->assertInertia(fn (Assert $page) => $page
            ->has('staff', 2)
            ->where('staff.0.id', fn ($id) => in_array($id, [$manager->id, $colleague->id]))
            ->where('staff.1.id', fn ($id) => in_array($id, [$manager->id, $colleague->id])));
    }

    public function test_regional_role_without_a_region_sees_only_itself()
    {
        $agent = $this->staffWithRole('Support agent');
        $this->staffWithRole('Field technician');

        $this->assertSame([$agent->id], User::visibleTo($agent)->pluck('id')->all());
    }

    public function test_staff_without_two_factor_are_sent_to_set_it_up()
    {
        $owner = User::factory()->owner()->create([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
        ]);

        $this->actingAs($owner)->get(route('dashboard'))->assertRedirect(route('security.edit'));
    }

    public function test_the_two_factor_requirement_can_be_switched_off_for_local_development()
    {
        config(['auth.staff_two_factor' => false]);

        $owner = User::factory()->owner()->create([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
        ]);

        $this->actingAs($owner)->get(route('dashboard'))->assertOk();
    }

    public function test_turned_off_staff_are_signed_out_on_their_next_request()
    {
        $owner = User::factory()->owner()->inactive()->create();

        $this->actingAs($owner)->get(route('dashboard'))->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_staff_without_a_role_only_see_the_dashboard()
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->get(route('admin.customers.index'))->assertForbidden();
    }
}
